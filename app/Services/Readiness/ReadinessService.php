<?php

namespace App\Services\Readiness;

use App\Enums\UserRole;
use App\Models\Readiness\AppTester;
use App\Models\Readiness\Check;
use App\Models\Readiness\ChecklistItem;
use App\Models\Readiness\Member;
use App\Models\Readiness\Milestone;
use App\Models\Readiness\Module;
use App\Models\Readiness\ModuleProgress;
use App\Models\Readiness\Programme;
use App\Models\Readiness\Report;
use App\Models\Readiness\ReportUpdate;
use App\Models\Readiness\TestApp;
use App\Models\Readiness\TestPayment;
use App\Models\Readiness\TestTask;
use App\Models\User;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Client readiness programmes: who is trained, which checklist items a trainer confirmed,
 * how the Google Play closed tests stand, open defects, change requests and incidents,
 * unsettled test payments, and whether the agreed exit criteria are met for sign-off.
 */
class ReadinessService
{
    /** The programmes this user belongs to (active members only), newest first. */
    public function membershipsFor(User $user): Collection
    {
        return Member::with('programme', 'role')->where('user_id', $user->id)->where('status', 'active')
            ->whereHas('programme', fn ($q) => $q->whereIn('status', ['active', 'signed_off']))
            ->orderByDesc('id')->get();
    }

    public function isLead(User $user, Programme $programme): bool
    {
        if ($user->role === UserRole::ADMIN) {
            return true;
        }

        return Member::where('programme_id', $programme->id)->where('user_id', $user->id)->where('status', 'active')->where('is_trainer', true)->exists();
    }

    // ---------------------------------------------------------------- training

    /** Per module: done (passed, or read when it has no questions), score and attempts. */
    public function moduleStates(Member $member): Collection
    {
        if (!$member->role_id) {
            return collect();
        }
        $modules = Module::where('role_id', $member->role_id)->where('is_active', true)->withCount('questions')->orderBy('sort')->get();
        $progress = ModuleProgress::where('member_id', $member->id)->get()->keyBy('module_id');

        return $modules->map(function (Module $m) use ($progress) {
            $p = $progress->get($m->id);
            $done = $m->questions_count > 0 ? (bool) $p?->passed_at : (bool) $p?->read_at;

            return ['module' => $m, 'progress' => $p, 'done' => $done, 'has_quiz' => $m->questions_count > 0];
        });
    }

    /** Checklist items of the member's role with their check (if any). */
    public function checklistStates(Member $member): Collection
    {
        if (!$member->role_id) {
            return collect();
        }
        $items = ChecklistItem::where('role_id', $member->role_id)->where('is_active', true)->orderBy('sort')->get();
        $checks = Check::where('member_id', $member->id)->get()->keyBy('item_id');

        return $items->map(fn (ChecklistItem $i) => ['item' => $i, 'check' => $checks->get($i->id), 'done' => $checks->get($i->id)?->status === 'confirmed']);
    }

    /** @return array{modules_done:int, modules_total:int, checks_done:int, checks_total:int, percent:int, ready:bool} */
    public function memberReadiness(Member $member): array
    {
        $modules = $this->moduleStates($member);
        $checks = $this->checklistStates($member);
        $total = $modules->count() + $checks->count();
        $done = $modules->where('done', true)->count() + $checks->where('done', true)->count();

        return [
            'modules_done' => $modules->where('done', true)->count(), 'modules_total' => $modules->count(),
            'checks_done' => $checks->where('done', true)->count(), 'checks_total' => $checks->count(),
            'percent' => $total ? (int) floor($done * 100 / $total) : 0,
            'ready' => $member->role_id !== null && $total > 0 && $done === $total,
        ];
    }

    public function markRead(Member $member, Module $module): void
    {
        $p = ModuleProgress::firstOrNew(['member_id' => $member->id, 'module_id' => $module->id]);
        if (!$p->read_at) {
            $p->read_at = now();
            $p->save();
        }
    }

    /**
     * Grade a module quiz. $answers maps question id => chosen option index.
     *
     * @return array{score:int, passed:bool, results: array<int, array{correct:bool, answer_index:int, chosen:?int, explanation:?string}>}
     */
    public function gradeQuiz(Member $member, Module $module, array $answers): array
    {
        $questions = $module->questions()->get();
        $results = [];
        $right = 0;
        foreach ($questions as $q) {
            $chosen = isset($answers[$q->id]) && is_numeric($answers[$q->id]) ? (int) $answers[$q->id] : null;
            $correct = $chosen === (int) $q->answer_index;
            $right += $correct ? 1 : 0;
            $results[$q->id] = ['correct' => $correct, 'answer_index' => (int) $q->answer_index, 'chosen' => $chosen, 'explanation' => $q->explanation];
        }
        $score = $questions->count() ? (int) round($right * 100 / $questions->count()) : 100;
        $passed = $score >= $module->pass_mark;

        $p = ModuleProgress::firstOrNew(['member_id' => $member->id, 'module_id' => $module->id]);
        $p->read_at ??= now();
        $p->attempts = (int) $p->attempts + 1;
        $p->last_score = $score;
        $p->best_score = max((int) $p->best_score, $score);
        $p->last_answers = array_map(fn ($r) => $r['chosen'], $results);
        if ($passed && !$p->passed_at) {
            $p->passed_at = now();
        }
        $p->save();

        return ['score' => $score, 'passed' => $passed, 'results' => $results];
    }

    public function submitCheck(Member $member, ChecklistItem $item, ?string $note, ?string $evidencePath): Check
    {
        if ($item->role_id !== $member->role_id) {
            abort(403);
        }
        $check = Check::firstOrNew(['member_id' => $member->id, 'item_id' => $item->id]);
        if ($check->status === 'confirmed') {
            return $check;
        }
        if ($item->requires_evidence && !$evidencePath && !$check->evidence_path) {
            throw ValidationException::withMessages(['evidence' => 'Please add a screenshot or photo as proof for this item.']);
        }
        $check->fill(['status' => 'submitted', 'note' => $note, 'submitted_at' => now(), 'review_note' => null]);
        if ($evidencePath) {
            $check->evidence_path = $evidencePath;
        }
        $check->save();

        foreach ($this->leads($member->programme) as $lead) {
            $this->notify($lead, 'Checklist item to confirm', "{$member->user->name}: {$item->title}", route('readiness.review', $member->programme));
        }

        return $check;
    }

    public function reviewCheck(User $reviewer, Check $check, bool $confirm, ?string $note): void
    {
        $check->update(['status' => $confirm ? 'confirmed' : 'returned', 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => $note]);
        $member = $check->member;
        $this->notify($member->user, $confirm ? 'Checklist item confirmed ✅' : 'Checklist item sent back',
            $check->item->title . ($note ? " — {$note}" : ''), route('readiness.home', ['p' => $member->programme_id]));
    }

    // ---------------------------------------------------------------- closed test

    public function optIn(Member $member, TestApp $app): AppTester
    {
        $t = AppTester::firstOrNew(['app_id' => $app->id, 'member_id' => $member->id]);
        if (!$t->opted_in_on || $t->left_on) {
            // Rejoining restarts the 14-day count, as on Google Play.
            $t->opted_in_on = now()->toDateString();
            $t->left_on = null;
            $t->confirmed_at = null;
        }
        $t->save();

        return $t;
    }

    /**
     * Today's task (by the tester's own day) and missed earlier tasks, per app the member tests.
     *
     * @return Collection<int, array{app: TestApp, tester: AppTester, day: int, today: Collection, missed: Collection, done_ids: array}>
     */
    public function testPlan(Member $member): Collection
    {
        $testers = AppTester::with('app')->where('member_id', $member->id)->whereNull('left_on')->whereNotNull('opted_in_on')
            ->whereHas('app', fn ($q) => $q->where('is_play', true))->get();
        $runs = \App\Models\Readiness\TestRun::where('member_id', $member->id)->get();

        return $testers->map(function (AppTester $t) use ($runs) {
            $day = min($t->day(), max(1, (int) $t->app->tasks()->max('day')));
            $tasks = $t->app->tasks()->get();
            $doneIds = $runs->pluck('task_id')->unique()->all();

            return [
                'app' => $t->app, 'tester' => $t, 'day' => $day,
                'today' => $tasks->where('day', $day)->values(),
                'missed' => $tasks->filter(fn ($k) => $k->day < $day && !in_array($k->id, $doneIds, true))->values(),
                'done_ids' => $doneIds,
            ];
        });
    }

    /** Per app: testers, days in, runs, last activity, and whether the Play requirement is met. */
    public function appStatus(TestApp $app): array
    {
        $testers = AppTester::with('member.user')->where('app_id', $app->id)->get();
        $runs = \App\Models\Readiness\TestRun::whereIn('task_id', $app->tasks()->pluck('id'))->get()->groupBy('member_id');
        $rows = $testers->map(function (AppTester $t) use ($runs) {
            $mine = $runs->get($t->member_id, collect());
            $last = $mine->max('ran_on');

            return [
                'tester' => $t, 'days' => $t->daysIn(), 'runs' => $mine->count(),
                'last' => $last ? Carbon::parse($last) : null,
                'quiet' => $t->daysIn() > 0 && (!$last || Carbon::parse($last)->lt(now()->subDays(2)->startOfDay())),
            ];
        })->sortByDesc('days')->values();
        $active = $rows->filter(fn ($r) => $r['days'] > 0);
        $complete = $active->filter(fn ($r) => $r['tester']->confirmed_at && $r['days'] >= $app->required_days)->count();

        return [
            'rows' => $rows,
            'opted_in' => $active->count(),
            'confirmed' => $active->filter(fn ($r) => $r['tester']->confirmed_at)->count(),
            'complete' => $complete,
            'met' => $complete >= $app->required_testers,
            // Earliest day the requirement can be met if enough confirmed testers stay in.
            'earliest' => $active->filter(fn ($r) => $r['tester']->confirmed_at)->map(fn ($r) => $r['tester']->opted_in_on->copy()->addDays($app->required_days - 1))
                ->sort()->values()->get($app->required_testers - 1),
        ];
    }

    /** An end-to-end suite: each test case with its latest result (pass only counts if the latest run passed). */
    public function suiteStatus(TestApp $suite): array
    {
        $cases = $suite->tasks()->get();
        $latest = \App\Models\Readiness\TestRun::with('member.user')->whereIn('task_id', $cases->pluck('id'))->orderBy('id')->get()->groupBy('task_id')->map->last();
        $rows = $cases->map(fn ($c) => ['case' => $c, 'last' => $latest->get($c->id)]);

        return [
            'rows' => $rows,
            'passed' => $rows->filter(fn ($r) => $r['last']?->result === 'pass')->count(),
            'failed' => $rows->filter(fn ($r) => in_array($r['last']?->result, ['fail', 'blocked'], true))->count(),
            'total' => $cases->count(),
            'met' => $cases->isNotEmpty() && $rows->every(fn ($r) => $r['last']?->result === 'pass'),
        ];
    }

    // ---------------------------------------------------------------- reports

    public function createReport(Programme $programme, User $reporter, array $data): Report
    {
        $report = DB::transaction(function () use ($programme, $reporter, $data) {
            $number = (int) Report::where('programme_id', $programme->id)->lockForUpdate()->max('number') + 1;
            $report = new Report($data);
            $report->programme_id = $programme->id;
            $report->number = $number;
            $report->reported_by = $reporter->id;
            $report->status = 'open';
            $report->due_at = $this->dueAt($programme, $report);
            $report->save();
            ReportUpdate::create(['report_id' => $report->id, 'user_id' => $reporter->id, 'to_status' => 'open', 'body' => null]);

            return $report;
        });

        $label = Report::TYPES[$report->type] . ($report->severity ? ' · ' . Report::SEVERITIES[$report->severity] : '');
        foreach ($this->leads($programme) as $lead) {
            if ($lead->id !== $reporter->id) {
                $this->notify($lead, "New {$label}: {$report->code()}", $report->title, route('readiness.reports.show', [$programme, $report]));
            }
        }

        return $report;
    }

    /** Fix deadline (defects, by severity) or written-report deadline (incidents), in working days. */
    public function dueAt(Programme $programme, Report $report): ?Carbon
    {
        $from = Carbon::parse($report->occurred_at ?? now());
        $days = match ($report->type) {
            'incident' => $programme->setting('sla_days.incident_report'),
            'defect' => $report->severity ? $programme->setting('sla_days.' . $report->severity) : null,
            default => null,
        };

        return $days ? $this->addWorkingDays($from, (int) $days) : null;
    }

    public function addWorkingDays(Carbon $from, int $days): Carbon
    {
        $d = $from->copy();
        while ($days > 0) {
            $d->addDay();
            if (!$d->isWeekend()) {
                $days--;
            }
        }

        return $d->endOfDay();
    }

    /**
     * Change a report's status (and details). Leads can do anything in the type's flow; anyone else
     * can only answer a retest (ready_for_retest -> closed or open) or comment.
     */
    public function updateReport(Report $report, User $user, array $data): void
    {
        $lead = $this->isLead($user, $report->programme);
        $to = $data['status'] ?? $report->status;
        $flow = Report::FLOW[$report->type];
        if (!isset($flow[$to])) {
            throw ValidationException::withMessages(['status' => 'That status is not used for this kind of report.']);
        }
        if (!$lead && $to !== $report->status && !($report->status === 'ready_for_retest' && in_array($to, ['closed', 'open'], true))) {
            abort(403, 'Only a trainer or admin can change this status.');
        }

        $fields = $lead ? array_intersect_key($data, array_flip(['severity', 'priority', 'assigned_to', 'resolution', 'root_cause', 'actions_taken', 'prevention', 'area'])) : [];
        $check = array_merge($report->only(['resolution', 'root_cause', 'actions_taken', 'prevention']), array_filter($fields, fn ($v) => $v !== null && $v !== ''));
        if ($report->type === 'defect' && $to === 'accepted' && blank($check['resolution'] ?? null)) {
            throw ValidationException::withMessages(['resolution' => 'Write the agreed workaround before accepting a defect.']);
        }
        if ($report->type === 'incident' && $to === 'closed' && (blank($check['root_cause'] ?? null) || blank($check['actions_taken'] ?? null) || blank($check['prevention'] ?? null))) {
            throw ValidationException::withMessages(['root_cause' => 'An incident closes with its written report: root cause, actions taken and prevention.']);
        }

        $from = $report->status;
        $report->fill($fields);
        $report->status = $to;
        $report->closed_at = in_array($to, Report::DONE, true) ? ($report->closed_at ?? now()) : null;
        if ($report->isDirty('severity')) {
            $report->due_at = $this->dueAt($report->programme, $report);
        }
        $report->save();

        $body = trim((string) ($data['comment'] ?? ''));
        if ($from !== $to || $body !== '' || $fields) {
            ReportUpdate::create(['report_id' => $report->id, 'user_id' => $user->id, 'from_status' => $from !== $to ? $from : null, 'to_status' => $from !== $to ? $to : null, 'body' => $body ?: null]);
        }

        $url = route('readiness.reports.show', [$report->programme_id, $report]);
        $msg = $from !== $to ? "{$report->code()} is now: {$report->statusLabel()}" : "New comment on {$report->code()}";
        foreach (collect([$report->reporter, $report->assignee])->filter()->unique('id') as $who) {
            if ($who->id !== $user->id) {
                $this->notify($who, $msg, $report->title, $url);
            }
        }
        if ($to === 'ready_for_retest' && $from !== $to && $report->reporter && $report->reporter->id !== $user->id) {
            $this->notify($report->reporter, "Please retest {$report->code()}", 'A fix is ready. Try it again and tell us if it works.', $url);
        }
    }

    // ---------------------------------------------------------------- payments

    public function logPayment(Member $member, array $data): TestPayment
    {
        $p = $member->programme;
        $min = (int) $p->setting('payments.min');
        $max = (int) $p->setting('payments.max');
        $cap = (int) $p->setting('payments.max_per_tester');
        $amount = (int) $data['amount'];
        if ($amount < $min || $amount > $max) {
            throw ValidationException::withMessages(['amount' => "Test payments must be between {$min} and {$max} FCFA."]);
        }
        $spent = (int) TestPayment::where('member_id', $member->id)->sum('amount');
        if ($spent + $amount > $cap) {
            throw ValidationException::withMessages(['amount' => "This would take you over the {$cap} FCFA limit per tester (you have logged {$spent} FCFA). Talk to the test lead first."]);
        }

        return TestPayment::create($data + ['programme_id' => $p->id, 'member_id' => $member->id, 'refund_status' => 'pending']);
    }

    // ---------------------------------------------------------------- readiness / sign-off

    /**
     * The exit criteria with live values. Each: key, label, met, detail, and optional items.
     *
     * @return array{criteria: array<int, array>, met: bool, roles: Collection, apps: Collection, counts: array}
     */
    public function dashboard(Programme $programme): array
    {
        $exit = $programme->setting('exit');
        $members = Member::with('user', 'role')->where('programme_id', $programme->id)->where('status', 'active')->get();
        $criteria = [];

        // 1. Training per role.
        $roles = $programme->roles()->where('is_active', true)->get()->map(function ($role) use ($members) {
            $people = $members->where('role_id', $role->id)->values();
            $states = $people->map(fn ($m) => ['member' => $m] + $this->memberReadiness($m));

            return ['role' => $role, 'people' => $states, 'ready' => $states->where('ready', true)->count(), 'total' => $states->count(),
                'percent' => $states->count() ? (int) floor($states->where('ready', true)->count() * 100 / $states->count()) : 0];
        });
        $min = (int) $exit['min_ready_percent'];
        $short = $roles->filter(fn ($r) => $r['total'] === 0 || $r['percent'] < $min);
        $criteria[] = ['key' => 'training', 'label' => "Every role trained ({$min}% of people ready in each role)", 'met' => $roles->isNotEmpty() && $short->isEmpty(),
            'detail' => $roles->isEmpty() ? 'No roles yet.' : ($short->isEmpty() ? 'All roles ready.' : 'Not yet: ' . $short->map(fn ($r) => $r['role']->name . ($r['total'] ? " ({$r['ready']}/{$r['total']})" : ' (no one assigned)'))->implode(', '))];

        // 2. Launch gates (e.g. backup restore test passed, exit criteria agreed in writing).
        $gates = ChecklistItem::whereIn('role_id', $programme->roles()->pluck('id'))->where('is_active', true)->where('is_gate', true)->orderBy('sort')->get();
        if ($gates->isNotEmpty()) {
            $confirmed = Check::whereIn('item_id', $gates->pluck('id'))->where('status', 'confirmed')->pluck('item_id')->unique();
            $open = $gates->reject(fn ($g) => $confirmed->contains($g->id));
            $criteria[] = ['key' => 'gates', 'label' => 'Launch gates confirmed', 'met' => $open->isEmpty(),
                'detail' => $open->isEmpty() ? $gates->count() . ' of ' . $gates->count() . ' confirmed.' : 'Waiting for: ' . $open->pluck('title')->implode('; ')];
        }

        // 3. Google Play closed tests.
        $apps = $programme->apps()->where('is_play', true)->get()->map(fn ($app) => ['app' => $app] + $this->appStatus($app));
        $suites = $programme->apps()->where('is_play', false)->get()->map(fn ($s) => ['app' => $s] + $this->suiteStatus($s));
        foreach ($suites as $s) {
            $criteria[] = ['key' => 'suite:' . $s['app']->key, 'label' => "{$s['app']->name}: every test case passed (latest run)", 'met' => $s['met'],
                'detail' => "{$s['passed']} of {$s['total']} passed" . ($s['failed'] ? " · {$s['failed']} failing" : '') . ($s['total'] - $s['passed'] - $s['failed'] ? ' · ' . ($s['total'] - $s['passed'] - $s['failed']) . ' not run yet' : '')];
        }
        foreach ($apps as $a) {
            $criteria[] = ['key' => 'play:' . $a['app']->key, 'label' => "{$a['app']->name}: {$a['app']->required_testers}+ testers opted in for {$a['app']->required_days} days", 'met' => $a['met'],
                'detail' => "{$a['complete']} complete · {$a['opted_in']} opted in · {$a['confirmed']} confirmed in Play Console" . ($a['met'] || !$a['earliest'] ? '' : ' · earliest: ' . $a['earliest']->format('D j M'))];
        }

        // 4. Defects and incidents.
        $open = Report::where('programme_id', $programme->id)->whereNotIn('status', Report::DONE)->get();
        $bad = $open->whereIn('type', ['defect', 'incident']);
        $s1 = $bad->where('severity', 's1')->count();
        $s2 = $bad->where('severity', 's2')->count();
        $criteria[] = ['key' => 's1s2', 'label' => "No open S1 or S2 (allowed: S1 {$exit['max_open_s1']}, S2 {$exit['max_open_s2']})", 'met' => $s1 <= $exit['max_open_s1'] && $s2 <= $exit['max_open_s2'],
            'detail' => "Open now: S1 {$s1}, S2 {$s2}."];
        if ($exit['s3_need_workaround']) {
            $s3 = $bad->where('severity', 's3')->count();
            $criteria[] = ['key' => 's3', 'label' => 'Every S3 fixed or accepted with a written workaround', 'met' => $s3 === 0, 'detail' => $s3 ? "{$s3} S3 still open." : 'None open.'];
        }
        if ($exit['must_changes_done']) {
            $must = $open->where('type', 'change')->where('priority', 'must')->count();
            $criteria[] = ['key' => 'must', 'label' => 'Every "must have before launch" change request done or declined', 'met' => $must === 0, 'detail' => $must ? "{$must} still open." : 'None open.'];
        }

        // 5. Test payments settled.
        $pending = TestPayment::where('programme_id', $programme->id)->where('refund_status', 'pending')->get();
        if ($exit['payments_settled']) {
            $criteria[] = ['key' => 'payments', 'label' => 'Every test payment refunded or settled', 'met' => $pending->isEmpty(),
                'detail' => $pending->isEmpty() ? 'All settled.' : $pending->count() . ' pending, ' . number_format($pending->sum('amount')) . ' FCFA.'];
        }

        $all = Report::where('programme_id', $programme->id)->get();

        return [
            'criteria' => $criteria,
            'met' => collect($criteria)->every(fn ($c) => $c['met']),
            'roles' => $roles,
            'apps' => $apps,
            'suites' => $suites,
            'counts' => [
                'members' => $members->count(), 'testers' => $members->where('is_tester', true)->count(),
                'open' => collect(array_keys(Report::TYPES))->mapWithKeys(fn ($t) => [$t => $open->where('type', $t)->count()])->all(),
                'total' => collect(array_keys(Report::TYPES))->mapWithKeys(fn ($t) => [$t => $all->where('type', $t)->count()])->all(),
                'overdue' => $open->filter(fn ($r) => $r->isOverdue())->count(),
                'payments_pending' => $pending->count(),
            ],
        ];
    }

    /**
     * What stakeholders follow: the system map with live signals per part, milestones,
     * headline progress and the latest activity.
     */
    public function overview(Programme $programme): array
    {
        $d = $this->dashboard($programme);
        $open = Report::where('programme_id', $programme->id)->whereNotIn('status', Report::DONE)->get();
        $apps = $d['apps']->concat($d['suites'])->keyBy(fn ($a) => $a['app']->key);
        $components = $programme->components()->get()->map(function ($c) use ($open, $apps) {
            $mine = $open->filter(fn ($r) => $r->component_id === $c->id || (!$r->component_id && $r->area === $c->name));

            return [
                'component' => $c,
                'open' => $mine->whereIn('type', ['defect', 'incident'])->count(),
                's1s2' => $mine->whereIn('type', ['defect', 'incident'])->whereIn('severity', ['s1', 's2'])->count(),
                'changes' => $mine->where('type', 'change')->count(),
                'test' => $c->test_app_key ? $apps->get($c->test_app_key) : null,
            ];
        });
        $milestones = $programme->milestones()->get();
        $people = $d['roles']->flatMap(fn ($r) => $r['people']);

        return [
            'dashboard' => $d,
            'layers' => $components->groupBy(fn ($c) => $c['component']->layer ?: 'System'),
            'components' => $components,
            'milestones' => $milestones,
            'headline' => [
                'criteria_met' => collect($d['criteria'])->where('met', true)->count(), 'criteria_total' => count($d['criteria']),
                'milestones_done' => $milestones->where('status', 'done')->count(), 'milestones_total' => $milestones->count(),
                'trained' => $people->where('ready', true)->count(), 'to_train' => $people->count(),
                's1s2' => $open->whereIn('type', ['defect', 'incident'])->whereIn('severity', ['s1', 's2'])->count(),
                'days_to_launch' => $programme->launch_target_on ? (int) now()->startOfDay()->diffInDays($programme->launch_target_on, false) : null,
            ],
            'latest' => ReportUpdate::with('user', 'report')->whereHas('report', fn ($q) => $q->where('programme_id', $programme->id))->latest('id')->take(12)->get(),
        ];
    }

    /** A frozen copy of the results for a signature. */
    public function snapshot(Programme $programme): array
    {
        $d = $this->dashboard($programme);

        return [
            'taken_at' => now()->toIso8601String(),
            'met' => $d['met'],
            'criteria' => collect($d['criteria'])->map(fn ($c) => ['label' => $c['label'], 'met' => $c['met'], 'detail' => $c['detail']])->all(),
            'roles' => $d['roles']->map(fn ($r) => ['role' => $r['role']->name, 'ready' => $r['ready'], 'total' => $r['total']])->values()->all(),
            'apps' => $d['apps']->map(fn ($a) => ['app' => $a['app']->name, 'complete' => $a['complete'], 'required' => $a['app']->required_testers, 'days' => $a['app']->required_days])->values()->all(),
            'suites' => $d['suites']->map(fn ($s) => ['suite' => $s['app']->name, 'passed' => $s['passed'], 'failed' => $s['failed'], 'total' => $s['total']])->values()->all(),
            'counts' => $d['counts'],
            'open_reports' => Report::where('programme_id', $programme->id)->whereNotIn('status', Report::DONE)->orderBy('type')->orderBy('number')->get()
                ->map(fn ($r) => ['code' => $r->code(), 'title' => $r->title, 'severity' => $r->severity, 'priority' => $r->priority, 'status' => $r->statusLabel()])->all(),
        ];
    }

    /**
     * What the admin still has to set up before people can start without getting lost.
     * Each row: label, ok, detail (what is there now) and hint (what to do).
     */
    public function setupStatus(Programme $programme): array
    {
        $members = Member::with('user')->where('programme_id', $programme->id)->where('status', 'active')->get();
        $roles = $programme->roles()->where('is_active', true)->get();
        $emptyRoles = $roles->filter(fn ($r) => !$members->contains('role_id', $r->id));
        $play = $programme->apps()->where('is_play', true)->get();
        $milestones = $programme->milestones()->get();
        $agreed = $milestones->firstWhere('key', 'exit-criteria-agreed');
        $modules = Module::whereIn('role_id', $roles->pluck('id'))->where('is_active', true)->get(['id', 'body']);
        $withPictures = $modules->filter(fn ($m) => str_contains((string) $m->body, '](asset:'))->count();
        $clientSigners = $members->filter(fn ($m) => $m->is_signatory && $m->user?->role === UserRole::CLIENT)->count();
        $playTesters = $members->filter(fn ($m) => $m->is_tester && $m->play_email)->count();
        $needTesters = (int) $play->max('required_testers');
        $rows = [];
        $add = function (string $label, bool $ok, string $detail, string $hint) use (&$rows) {
            $rows[] = compact('label', 'ok', 'detail', 'hint');
        };

        $add('Programme is active', $programme->status === 'active', Programme::STATUSES[$programme->status] ?? $programme->status, 'Settings tab: set the status to Active so people can open it.');
        $add('Help contact for people who are stuck', trim((string) $programme->setting('help_contact', '')) !== '', $programme->setting('help_contact') ?: 'not set', 'Settings tab: a name and WhatsApp number everyone sees on their start page.');
        if ($agreed) {
            $add('Rules agreed in writing with ' . $programme->client_name, $agreed->status === 'done', Milestone::STATUSES[$agreed->status] ?? $agreed->status, 'Agree the exit criteria, fix deadlines and payment limits (Settings tab), then mark the milestone done on the Overview.');
        }
        $add('Launch date', (bool) $programme->launch_target_on, $programme->launch_target_on?->format('j M Y') ?? 'not set', 'Settings tab: the target date for commercial launch.');
        $undated = $milestones->whereNull('due_on')->count();
        $add('Milestone dates', $milestones->isNotEmpty() && $undated === 0, $milestones->count() - $undated . ' of ' . $milestones->count() . ' have a date', 'Overview page: give each milestone a due date.');
        foreach ($play as $app) {
            $add("Play opt-in link: {$app->name}", (bool) $app->play_test_url, $app->play_test_url ? 'set' : 'missing', 'Play Console, closed testing: copy the "Join on the web" link and paste it in Roles & apps.');
        }
        if ($play->isNotEmpty()) {
            $add('Testers with a Google (Play) email', $playTesters >= $needTesters, "{$playTesters} of at least {$needTesters}", 'Add people with the Tester flag and their Gmail. Add every Gmail to the tester list in Play Console too. Plan a few spare testers.');
        }
        $add('Someone in every role', $emptyRoles->isEmpty(), $emptyRoles->isEmpty() ? 'all ' . $roles->count() . ' roles' : $emptyRoles->count() . ' empty: ' . $emptyRoles->pluck('name')->implode(', '), 'People tab: give each person the role they will do after launch. A role not launching yet is signed off as an exception.');
        $add('At least one trainer', $members->contains('is_trainer', true), $members->where('is_trainer', true)->count() . ' trainer(s)', 'Trainers confirm checklists and triage reports (admins can too).');
        $add("Signatory for {$programme->client_name}", $clientSigners > 0, "{$clientSigners} signatory", "The person who signs the results for {$programme->client_name} (a client account with the Signatory flag).");
        $add('Finance person for test payments', $members->contains('is_finance', true), $members->where('is_finance', true)->count() . ' finance', 'Settles and refunds the small test payments.');
        $add("{$programme->client_name} stakeholder following progress", $members->contains(fn ($m) => $m->is_stakeholder && $m->user?->role === UserRole::CLIENT), $members->where('is_stakeholder', true)->count() . ' stakeholder(s)', 'Managers who follow the overview, dashboard and reports.');
        $add('Lessons with pictures', $modules->isNotEmpty() && $withPictures === $modules->count(), "{$withPictures} of {$modules->count()}", 'Screenshots come with the content file (assets folder); re-import to add them.');

        return ['rows' => $rows, 'done' => collect($rows)->where('ok', true)->count(), 'total' => count($rows)];
    }

    // ---------------------------------------------------------------- helpers

    /** Admins and the programme's trainers. */
    public function leads(Programme $programme): Collection
    {
        $trainers = User::whereIn('id', Member::where('programme_id', $programme->id)->where('status', 'active')->where('is_trainer', true)->pluck('user_id'))->get();

        return User::where('role', UserRole::ADMIN->value)->where('is_active', true)->get()->concat($trainers)->unique('id')->values();
    }

    private function notify(User $user, string $title, string $message, string $url): void
    {
        try {
            app(NotificationService::class)->send($user, 'readiness', $title, \Illuminate\Support\Str::limit($message, 240), [], $url, 'Open');
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
