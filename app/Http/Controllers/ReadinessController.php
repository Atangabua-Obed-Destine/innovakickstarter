<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Readiness\AppTester;
use App\Models\Readiness\Check;
use App\Models\Readiness\ChecklistItem;
use App\Models\Readiness\Member;
use App\Models\Readiness\Module;
use App\Models\Readiness\Programme;
use App\Models\Readiness\Report;
use App\Models\Readiness\Signoff;
use App\Models\Readiness\TestApp;
use App\Models\Readiness\TestPayment;
use App\Models\Readiness\TestRun;
use App\Models\Readiness\TestTask;
use App\Services\Readiness\ReadinessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The member side of a client readiness programme: training (lessons, questions, checklist),
 * the Google Play closed test (daily tasks, payments log), reports (defects, change requests,
 * incidents), and for trainers, signatories and admins: the review queue, dashboard and sign-off.
 */
class ReadinessController extends Controller
{
    public function __construct(private ReadinessService $service) {}

    public function home(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $memberships = $this->service->membershipsFor($user);
        if ($memberships->isEmpty()) {
            if ($user->role === UserRole::ADMIN) {
                return redirect()->route('admin.readiness.index');
            }

            return view('readiness.none');
        }
        $member = $memberships->firstWhere('programme_id', (int) $request->query('p')) ?? $memberships->first();
        $programme = $member->programme;
        if (!$member->role_id && !$member->is_tester) {
            return redirect()->route('readiness.overview', $programme);
        }

        return view('readiness.home', [
            'programme' => $programme, 'member' => $member, 'memberships' => $memberships,
            'modules' => $this->service->moduleStates($member),
            'checklist' => $this->service->checklistStates($member),
            'readiness' => $this->service->memberReadiness($member),
            'plan' => $this->service->testPlan($member),
            'myReports' => Report::where('programme_id', $programme->id)->where('reported_by', $user->id)->latest()->take(5)->get(),
            'isLead' => $this->service->isLead($user, $programme),
            'toReview' => $this->service->isLead($user, $programme) ? Check::where('status', 'submitted')->whereIn('member_id', $programme->members()->pluck('id'))->count() : 0,
        ]);
    }

    // ------------------------------------------------------------ account

    public function passwordForm(): View
    {
        return view('readiness.password');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => 'required|current_password',
            'password' => ['required', 'confirmed', \Illuminate\Validation\Rules\Password::min(8)->letters()->numbers()],
        ]);
        $request->user()->update(['password' => \Illuminate\Support\Facades\Hash::make($data['password'])]);

        return redirect()->route('readiness.home')->with('success', 'Your password is changed.');
    }

    // ------------------------------------------------------------ overview (stakeholders)

    /** The client's whole system, its status, the road to launch and headline progress. Open to every member. */
    public function overview(Request $request, Programme $programme): View
    {
        $member = $this->member($request, $programme);
        $lead = $this->service->isLead($request->user(), $programme);
        abort_unless($member || $lead, 403);

        return view('readiness.overview', [
            'programme' => $programme, 'member' => $member, 'isLead' => $lead,
            'o' => $this->service->overview($programme),
        ]);
    }

    public function updateComponent(Request $request, Programme $programme, \App\Models\Readiness\Component $component): RedirectResponse
    {
        $this->requireLead($request, $programme);
        abort_unless($component->programme_id === $programme->id, 404);
        $component->update($request->validate(['status' => ['required', Rule::in(array_keys(\App\Models\Readiness\Component::STATUSES))], 'status_note' => 'nullable|string|max:1000']));

        return back()->with('success', "{$component->name} updated.");
    }

    public function updateMilestone(Request $request, Programme $programme, \App\Models\Readiness\Milestone $milestone): RedirectResponse
    {
        $this->requireLead($request, $programme);
        abort_unless($milestone->programme_id === $programme->id, 404);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(\App\Models\Readiness\Milestone::STATUSES))], 'due_on' => 'nullable|date', 'note' => 'nullable|string|max:1000']);
        $data['done_on'] = $data['status'] === 'done' ? ($milestone->done_on ?? now()->toDateString()) : null;
        $milestone->update($data);

        return back()->with('success', "{$milestone->title} updated.");
    }

    // ------------------------------------------------------------ training

    public function module(Request $request, Programme $programme, Module $module): View
    {
        $member = $this->member($request, $programme);
        $this->assertModule($programme, $module, $member);
        $progress = $member ? \App\Models\Readiness\ModuleProgress::where('member_id', $member->id)->where('module_id', $module->id)->first() : null;
        $role = $module->role;

        return view('readiness.module', [
            'programme' => $programme, 'member' => $member, 'module' => $module, 'role' => $role,
            'questions' => $module->questions()->get(),
            'progress' => $progress,
            'results' => session('quiz_results'),
            'body' => $this->renderMarkdown($programme, (string) $module->body),
            'checklist' => $member ? $this->service->checklistStates($member)->filter(fn ($c) => $c['item']->module_id === $module->id)->values() : collect(),
            'siblings' => $role->modules()->get(['id', 'title', 'sort']),
        ]);
    }

    public function read(Request $request, Programme $programme, Module $module): RedirectResponse
    {
        $member = $this->requireMember($request, $programme);
        $this->assertModule($programme, $module, $member);
        $this->service->markRead($member, $module);

        return back()->with('success', 'Marked as read.');
    }

    public function quiz(Request $request, Programme $programme, Module $module): RedirectResponse
    {
        $member = $this->requireMember($request, $programme);
        $this->assertModule($programme, $module, $member);
        $data = $request->validate(['answers' => 'required|array', 'answers.*' => 'integer|min:0|max:9']);
        $result = $this->service->gradeQuiz($member, $module, $data['answers']);

        return redirect()->route('readiness.module', [$programme, $module])->with('quiz_results', $result)
            ->with($result['passed'] ? 'success' : 'error', $result['passed'] ? "Passed with {$result['score']}%." : "{$result['score']}%. You need {$module->pass_mark}% — read the explanations and try again.");
    }

    public function check(Request $request, Programme $programme, ChecklistItem $item): RedirectResponse
    {
        $member = $this->requireMember($request, $programme);
        $data = $request->validate(['note' => 'nullable|string|max:2000', 'evidence' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:5120']);
        $path = $request->hasFile('evidence') ? $this->store($programme, $request->file('evidence'), 'checklist') : null;
        $this->service->submitCheck($member, $item, $data['note'] ?? null, $path);

        return back()->with('success', 'Sent to your trainer to confirm.');
    }

    public function review(Request $request, Programme $programme): View
    {
        $this->requireLead($request, $programme);
        $checks = Check::with('member.user', 'member.role', 'item')->whereIn('member_id', $programme->members()->pluck('id'))
            ->orderByRaw("case status when 'submitted' then 0 when 'returned' then 1 else 2 end")->orderByDesc('submitted_at')->limit(300)->get();

        return view('readiness.review', ['programme' => $programme, 'checks' => $checks]);
    }

    public function reviewCheck(Request $request, Programme $programme, Check $check): RedirectResponse
    {
        $this->requireLead($request, $programme);
        abort_unless($check->member->programme_id === $programme->id, 404);
        $data = $request->validate(['decision' => 'required|in:confirm,return', 'review_note' => 'nullable|string|max:1000|required_if:decision,return']);
        $this->service->reviewCheck($request->user(), $check, $data['decision'] === 'confirm', $data['review_note'] ?? null);

        return back()->with('success', $data['decision'] === 'confirm' ? 'Confirmed.' : 'Sent back with your note.');
    }

    // ------------------------------------------------------------ closed test

    public function testing(Request $request, Programme $programme): View
    {
        $member = $this->member($request, $programme);
        $lead = $this->service->isLead($request->user(), $programme);
        abort_unless($member || $lead, 403);

        return view('readiness.testing', [
            'programme' => $programme, 'member' => $member, 'isLead' => $lead,
            'apps' => $programme->apps()->where('is_play', true)->get(),
            'suites' => $programme->apps()->where('is_play', false)->get()->map(fn ($s) => ['suite' => $s] + $this->service->suiteStatus($s)),
            'canRunSuites' => $member && ($member->is_tester || $member->is_trainer || $member->role_id),
            'testers' => $member ? AppTester::where('member_id', $member->id)->get()->keyBy('app_id') : collect(),
            'plan' => $member ? $this->service->testPlan($member) : collect(),
            'myRuns' => $member ? TestRun::with('task')->where('member_id', $member->id)->latest()->take(30)->get() : collect(),
            'payments' => $member ? TestPayment::with('app')->where('member_id', $member->id)->latest('paid_on')->get() : collect(),
            'limits' => $programme->setting('payments'),
            'status' => $lead ? $programme->apps()->where('is_play', true)->get()->mapWithKeys(fn ($a) => [$a->id => $this->service->appStatus($a)]) : collect(),
        ]);
    }

    public function join(Request $request, Programme $programme, TestApp $app): RedirectResponse
    {
        $member = $this->requireMember($request, $programme);
        abort_unless($app->programme_id === $programme->id && $member->is_tester, 403);
        $data = $request->validate(['play_email' => 'required|email|max:255']);
        $member->update(['play_email' => $data['play_email']]);
        $this->service->optIn($member, $app);

        return back()->with('success', "You're in the {$app->name} test. Day 1 starts today. Keep the app installed for the whole test.");
    }

    public function leave(Request $request, Programme $programme, TestApp $app): RedirectResponse
    {
        $member = $this->requireMember($request, $programme);
        AppTester::where('app_id', $app->id)->where('member_id', $member->id)->update(['left_on' => now()->toDateString()]);

        return back()->with('success', "You left the {$app->name} test.");
    }

    public function run(Request $request, Programme $programme, TestTask $task): RedirectResponse
    {
        $member = $this->requireMember($request, $programme);
        abort_unless($task->app->programme_id === $programme->id, 404);
        if ($task->app->is_play) {
            abort_unless(AppTester::where('app_id', $task->app_id)->where('member_id', $member->id)->whereNull('left_on')->exists(), 403, 'Join this app\'s test first.');
        } else {
            abort_unless($member->is_tester || $member->is_trainer || $member->role_id, 403);
        }

        if ($task->kind === 'survey') {
            $data = $request->validate(['overall' => 'required|string|max:3000', 'problems' => 'required|string|max:3000', 'liked' => 'nullable|string|max:3000', 'rating' => 'required|integer|min:1|max:5']);
            TestRun::create(['task_id' => $task->id, 'member_id' => $member->id, 'result' => 'done', 'answers' => $data, 'ran_on' => now()->toDateString()]);

            return back()->with('success', 'Thank you! Your end-of-test survey is saved.');
        }

        $data = $request->validate([
            'result' => 'required|in:pass,fail,blocked', 'device' => 'nullable|string|max:120', 'network' => ['nullable', Rule::in(array_keys(TestRun::NETWORKS))],
            'note' => 'nullable|string|max:3000|required_unless:result,pass', 'evidence' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf,mp4|max:15360',
        ]);
        $run = TestRun::create([
            'task_id' => $task->id, 'member_id' => $member->id, 'result' => $data['result'], 'device' => $data['device'] ?? null,
            'network' => $data['network'] ?? null, 'note' => $data['note'] ?? null, 'ran_on' => now()->toDateString(),
            'evidence_path' => $request->hasFile('evidence') ? $this->store($programme, $request->file('evidence'), 'runs') : null,
        ]);

        if ($data['result'] !== 'pass') {
            return redirect()->route('readiness.reports.create', [$programme, 'type' => 'defect', 'run' => $run->id, 'severity' => $task->severity])
                ->with('success', 'Saved. Now describe the problem so it can be fixed.');
        }

        return back()->with('success', 'Saved. Thank you!' . ($task->involves_payment ? ' Remember to log your payment below.' : ''));
    }

    public function payment(Request $request, Programme $programme): RedirectResponse
    {
        $member = $this->requireMember($request, $programme);
        $data = $request->validate([
            'app_id' => ['nullable', Rule::exists('readiness_test_apps', 'id')->where('programme_id', $programme->id)],
            'trip_ref' => 'required|string|max:80', 'provider_ref' => 'required|string|max:120', 'amount' => 'required|integer|min:1',
            'fee' => 'nullable|integer|min:0|max:100000', 'payer_phone' => 'required|string|max:30', 'paid_on' => 'required|date|before_or_equal:today', 'note' => 'nullable|string|max:1000',
        ]);
        $this->service->logPayment($member, $data);

        return back()->with('success', 'Payment logged. It will be refunded by hand at the end of the test.');
    }

    public function refund(Request $request, Programme $programme, TestPayment $payment): RedirectResponse
    {
        $member = $this->member($request, $programme);
        abort_unless($payment->programme_id === $programme->id, 404);
        abort_unless($request->user()->role === UserRole::ADMIN || $member?->is_finance, 403);
        $data = $request->validate(['refund_status' => 'required|in:pending,refunded,not_needed', 'refund_ref' => 'nullable|string|max:120|required_if:refund_status,refunded']);
        $payment->update($data + ['refunded_by' => $data['refund_status'] === 'pending' ? null : $request->user()->id, 'refunded_at' => $data['refund_status'] === 'pending' ? null : now()]);

        return back()->with('success', 'Payment updated.');
    }

    public function payments(Request $request, Programme $programme): View
    {
        $member = $this->member($request, $programme);
        abort_unless($request->user()->role === UserRole::ADMIN || $member?->is_finance || $member?->is_trainer, 403);
        $payments = TestPayment::with('member.user', 'app', 'refunder')->where('programme_id', $programme->id)->orderBy('refund_status')->orderBy('paid_on')->get();

        return view('readiness.payments', ['programme' => $programme, 'payments' => $payments, 'canSettle' => $request->user()->role === UserRole::ADMIN || $member?->is_finance]);
    }

    // ------------------------------------------------------------ reports

    public function reports(Request $request, Programme $programme): View
    {
        $member = $this->member($request, $programme);
        $lead = $this->service->isLead($request->user(), $programme);
        abort_unless($member || $lead, 403);
        $filters = $request->validate(['type' => ['nullable', Rule::in(array_keys(Report::TYPES))], 'component' => 'nullable|integer', 'state' => 'nullable|in:open,done,all,mine', 'severity' => 'nullable|in:s1,s2,s3,s4']);
        $state = $filters['state'] ?? 'open';
        $reports = Report::with('reporter', 'assignee')->where('programme_id', $programme->id)
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($filters['severity'] ?? null, fn ($q, $s) => $q->where('severity', $s))
            ->when($filters['component'] ?? null, fn ($q, $c) => $q->where('component_id', $c))
            ->when($state === 'open', fn ($q) => $q->whereNotIn('status', Report::DONE))
            ->when($state === 'done', fn ($q) => $q->whereIn('status', Report::DONE))
            ->when($state === 'mine', fn ($q) => $q->where(fn ($w) => $w->where('reported_by', $request->user()->id)->orWhere('assigned_to', $request->user()->id)))
            ->orderByRaw("case severity when 's1' then 0 when 's2' then 1 when 's3' then 2 when 's4' then 3 else 4 end")->orderByDesc('id')->paginate(40)->withQueryString();

        return view('readiness.reports.index', ['programme' => $programme, 'reports' => $reports, 'filters' => $filters + ['state' => $state], 'isLead' => $lead]);
    }

    public function createReport(Request $request, Programme $programme): View
    {
        $member = $this->member($request, $programme);
        abort_unless($member || $this->service->isLead($request->user(), $programme), 403);
        $run = $request->query('run') && $member ? TestRun::with('task.app')->where('member_id', $member->id)->find($request->query('run')) : null;

        return view('readiness.reports.create', [
            'programme' => $programme, 'type' => array_key_exists((string) $request->query('type'), Report::TYPES) ? $request->query('type') : 'defect',
            'run' => $run, 'areas' => $this->areas($programme), 'components' => $programme->components()->get(),
            'componentId' => (int) $request->query('component') ?: null,
            'severity' => array_key_exists((string) $request->query('severity'), Report::SEVERITIES) ? $request->query('severity') : null,
        ]);
    }

    public function storeReport(Request $request, Programme $programme): RedirectResponse
    {
        $member = $this->member($request, $programme);
        abort_unless($member || $this->service->isLead($request->user(), $programme), 403);
        $type = $request->input('type');
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Report::TYPES))],
            'title' => 'required|string|max:200',
            'component_id' => ['nullable', Rule::exists('readiness_components', 'id')->where('programme_id', $programme->id)],
            'area' => ['required_without:component_id', 'nullable', 'string', 'max:80'],
            'severity' => [Rule::requiredIf(in_array($type, ['defect', 'incident'], true)), 'nullable', Rule::in(array_keys(Report::SEVERITIES))],
            'priority' => [Rule::requiredIf($type === 'change'), 'nullable', Rule::in(array_keys(Report::PRIORITIES))],
            'description' => 'required|string|max:5000',
            'steps' => 'nullable|string|max:5000', 'expected' => 'nullable|string|max:3000', 'actual' => 'nullable|string|max:3000',
            'app_version' => 'nullable|string|max:40', 'device' => 'nullable|string|max:120', 'network' => ['nullable', Rule::in(array_keys(Report::NETWORKS))],
            'trip_ref' => 'nullable|string|max:80', 'provider_ref' => 'nullable|string|max:120',
            'occurred_at' => [Rule::requiredIf($type === 'incident'), 'nullable', 'date', 'before_or_equal:now'],
            'impact' => [Rule::requiredIf($type === 'incident'), 'nullable', 'string', 'max:3000'],
            'run_id' => 'nullable|integer',
            'evidence' => 'nullable|array|max:5', 'evidence.*' => 'file|mimes:jpg,jpeg,png,webp,pdf,mp4|max:15360',
        ]);
        $run = !empty($data['run_id']) && $member ? TestRun::where('member_id', $member->id)->find($data['run_id']) : null;
        $files = collect($request->file('evidence', []))->map(fn ($f) => $this->store($programme, $f, 'reports'))->values()->all();
        if ($run?->evidence_path) {
            $files[] = $run->evidence_path;
        }
        $fields = collect($data)->except(['run_id', 'evidence'])->all();
        if (!empty($fields['component_id'])) {
            $fields['area'] = \App\Models\Readiness\Component::find($fields['component_id'])->name;
        }
        if ($type !== 'change') {
            $fields['priority'] = null;
        }
        if (!in_array($type, ['defect', 'incident'], true)) {
            $fields['severity'] = null;
        }
        $report = $this->service->createReport($programme, $request->user(), $fields + ['evidence' => $files ?: null, 'test_task_id' => $run?->task_id]);
        $run?->update(['report_id' => $report->id]);

        return redirect()->route('readiness.reports.show', [$programme, $report])->with('success', "Reported as {$report->code()}. Thank you — you'll be told when it changes.");
    }

    public function showReport(Request $request, Programme $programme, Report $report): View
    {
        abort_unless($report->programme_id === $programme->id, 404);
        $member = $this->member($request, $programme);
        $lead = $this->service->isLead($request->user(), $programme);
        abort_unless($member || $lead, 403);
        $assignable = $lead ? \App\Models\User::whereIn('id', $this->service->leads($programme)->pluck('id'))->orderBy('name')->get(['id', 'name']) : collect();

        return view('readiness.reports.show', [
            'programme' => $programme, 'report' => $report->load('reporter', 'assignee', 'task.app', 'updates.user'),
            'isLead' => $lead, 'assignable' => $assignable, 'areas' => $this->areas($programme),
        ]);
    }

    public function updateReport(Request $request, Programme $programme, Report $report): RedirectResponse
    {
        abort_unless($report->programme_id === $programme->id, 404);
        abort_unless($this->member($request, $programme) || $this->service->isLead($request->user(), $programme), 403);
        $data = $request->validate([
            'status' => 'nullable|string|max:30', 'comment' => 'nullable|string|max:5000',
            'severity' => ['nullable', Rule::in(array_keys(Report::SEVERITIES))], 'priority' => ['nullable', Rule::in(array_keys(Report::PRIORITIES))],
            'assigned_to' => 'nullable|integer|exists:users,id', 'area' => 'nullable|string|max:80',
            'resolution' => 'nullable|string|max:5000', 'root_cause' => 'nullable|string|max:5000', 'actions_taken' => 'nullable|string|max:5000', 'prevention' => 'nullable|string|max:5000',
        ]);
        $this->service->updateReport($report, $request->user(), $data);

        return back()->with('success', 'Updated.');
    }

    // ------------------------------------------------------------ dashboard & sign-off

    public function dashboard(Request $request, Programme $programme): View
    {
        $this->requireOverview($request, $programme);

        return view('readiness.dashboard', ['programme' => $programme, 'd' => $this->service->dashboard($programme),
            'signoffs' => $programme->signoffs()->get()->keyBy('party'), 'isLead' => $this->service->isLead($request->user(), $programme)]);
    }

    public function signoff(Request $request, Programme $programme): View
    {
        $member = $this->requireOverview($request, $programme);

        return view('readiness.signoff', [
            'programme' => $programme, 'd' => $this->service->dashboard($programme), 'signoffs' => $programme->signoffs()->get()->keyBy('party'),
            'party' => $this->partyFor($request, $member),
        ]);
    }

    public function sign(Request $request, Programme $programme): RedirectResponse
    {
        $member = $this->requireOverview($request, $programme);
        $party = $this->partyFor($request, $member);
        abort_unless($party, 403, 'Only a named signatory can sign.');
        abort_if(Signoff::where('programme_id', $programme->id)->where('party', $party)->exists(), 422, 'Already signed for this party.');
        $d = $this->service->dashboard($programme);
        $data = $request->validate([
            'signer_name' => 'required|string|max:120', 'signer_title' => 'required|string|max:120', 'organisation' => 'required|string|max:160',
            'exceptions' => [$d['met'] ? 'nullable' : 'required', 'string', 'max:5000'], 'agree' => 'accepted',
        ]);
        Signoff::create([
            'programme_id' => $programme->id, 'party' => $party, 'user_id' => $request->user()->id,
            'signer_name' => $data['signer_name'], 'signer_title' => $data['signer_title'], 'organisation' => $data['organisation'],
            'statement' => "I confirm that I have reviewed the results of the {$programme->name} and that, " . ($d['met'] ? 'all agreed exit criteria being met' : 'with the exceptions written below') . ", commercial operations may start.",
            'exceptions' => $data['exceptions'] ?? null, 'snapshot' => $this->service->snapshot($programme), 'ip' => $request->ip(), 'signed_at' => now(),
        ]);
        if ($programme->signoffs()->count() >= 2) {
            $programme->update(['status' => 'signed_off']);
        }

        return redirect()->route('readiness.signoff', $programme)->with('success', 'Signed. Thank you.');
    }

    public function results(Request $request, Programme $programme)
    {
        $this->requireOverview($request, $programme);
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('readiness.results-pdf', [
            'programme' => $programme, 'snapshot' => $this->service->snapshot($programme), 'signoffs' => $programme->signoffs()->get()->keyBy('party'),
            'reports' => Report::with('reporter')->where('programme_id', $programme->id)->orderBy('type')->orderBy('number')->get(),
        ])->setPaper('a4');

        return $pdf->download(Str::slug($programme->name) . '-results-' . now()->format('Y-m-d') . '.pdf');
    }

    // ------------------------------------------------------------ files

    public function file(Request $request, Programme $programme, string $path)
    {
        abort_unless($this->member($request, $programme) || $this->service->isLead($request->user(), $programme), 403);
        abort_unless(str_starts_with($path, "readiness/{$programme->id}/") && !str_contains($path, '..') && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Lesson pictures imported with the content (readiness-assets/{slug}/...). */
    public function asset(Request $request, Programme $programme, string $path)
    {
        abort_unless($this->member($request, $programme) || $this->service->isLead($request->user(), $programme), 403);
        $full = "readiness-assets/{$programme->slug}/{$path}";
        abort_if(str_contains($path, '..') || !preg_match('/\.(png|jpe?g|webp|gif)$/i', $path) || !Storage::disk('local')->exists($full), 404);

        return Storage::disk('local')->response($full, null, ['Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    // ------------------------------------------------------------ helpers

    private function member(Request $request, Programme $programme): ?Member
    {
        return Member::with('programme', 'role', 'user')->where('programme_id', $programme->id)->where('user_id', $request->user()->id)->where('status', 'active')->first();
    }

    private function requireMember(Request $request, Programme $programme): Member
    {
        $member = $this->member($request, $programme);
        abort_unless($member && in_array($programme->status, ['active', 'signed_off'], true), 403, 'You are not part of this programme.');

        return $member;
    }

    private function requireLead(Request $request, Programme $programme): void
    {
        abort_unless($this->service->isLead($request->user(), $programme), 403);
    }

    /** Readiness dashboard, results and sign-off: admins, trainers, signatories and stakeholders. */
    private function requireOverview(Request $request, Programme $programme): ?Member
    {
        $member = $this->member($request, $programme);
        abort_unless($this->service->isLead($request->user(), $programme) || $member?->is_signatory || $member?->is_stakeholder, 403);

        return $member;
    }

    /** Signatories of the client sign for the client; I-NNOVA signatories (members flagged, or admins) sign for the provider. */
    private function partyFor(Request $request, ?Member $member): ?string
    {
        if ($member?->is_signatory) {
            return $request->user()->role === UserRole::CLIENT ? 'client' : 'provider';
        }

        return $request->user()->role === UserRole::ADMIN ? 'provider' : null;
    }

    private function assertModule(Programme $programme, Module $module, ?Member $member): void
    {
        abort_unless($module->role->programme_id === $programme->id && $module->is_active, 404);
        abort_unless(($member && $member->role_id === $module->role_id) || $this->service->isLead(request()->user(), $programme), 403);
    }

    private function store(Programme $programme, \Illuminate\Http\UploadedFile $file, string $folder): string
    {
        return $file->storeAs("readiness/{$programme->id}/{$folder}", Str::uuid7() . '.' . strtolower($file->guessExtension() ?: $file->getClientOriginalExtension()), 'local');
    }

    /** What a report can be about: the programme's apps and portals. */
    private function areas(Programme $programme): array
    {
        $areas = (array) $programme->setting('areas', []);

        return $areas ?: array_merge($programme->apps()->pluck('name')->all(), ['Admin panel', 'Partner portal', 'Other']);
    }

    /** Lesson markdown: raw HTML escaped; pictures written as ![text](asset:folder/name.png). */
    private function renderMarkdown(Programme $programme, string $md): \Illuminate\Support\HtmlString
    {
        $md = preg_replace_callback('/\]\(asset:([A-Za-z0-9_\-\/.]+)\)/', fn ($m) => '](' . route('readiness.asset', [$programme, $m[1]]) . ')', $md);

        return new \Illuminate\Support\HtmlString(Str::markdown($md, ['html_input' => 'escape', 'allow_unsafe_links' => false]));
    }
}
