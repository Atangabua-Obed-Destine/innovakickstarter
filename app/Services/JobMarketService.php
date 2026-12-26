<?php

namespace App\Services;

use App\Enums\CurriculumStatus;
use App\Models\BriefSubmission;
use App\Models\DetectiveAnswer;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowTrack;
use App\Models\InterviewSession;
use App\Models\Notification;
use App\Models\PracticeAttempt;
use App\Models\Presentation;
use App\Models\SkillCertificate;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackOrientation;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Job-market readiness, built on real job adverts (database/data/job-market/{track}.json,
 * researched and cited). For each skill employers ask for, a fellow's proof comes only
 * from reviewed work (completed activities, certificates), never from self-rating.
 * Readiness for a role = how much of what its adverts ask for (weighted by how often
 * they ask) the fellow has proven. Skills the program doesn't teach are listed
 * separately with free resources, so the score never pretends to cover them.
 */
class JobMarketService
{
    public const OFFER_READINESS = 80;
    public const OFFER_STAGES = 4;

    public function data(?Track $track): ?array
    {
        if (!$track) {
            return null;
        }
        $file = database_path("data/job-market/{$track->slug}.json");
        if (!is_file($file)) {
            return null;
        }

        return Cache::remember('job-market:' . $track->slug . ':' . filemtime($file), 3600, fn () => json_decode((string) file_get_contents($file), true));
    }

    public function enrolment(User $fellow, Track $track): ?FellowTrack
    {
        return FellowTrack::where('fellow_id', $fellow->id)->where('track_id', $track->id)->first();
    }

    /** The role the fellow is aiming for (defaults to the first, entry-level role). */
    public function role(User $fellow, Track $track): ?array
    {
        $roles = collect($this->data($track)['roles'] ?? []);
        $chosen = $this->enrolment($fellow, $track)?->career_role;

        return $roles->firstWhere('key', $chosen) ?? $roles->first();
    }

    /** The target role that belongs to a pathway: named in the role's own "pathways" list, or by its key. */
    public function pathwayRole(Track $track, ?string $pathway): ?array
    {
        if (!$pathway) {
            return null;
        }
        $roles = collect($this->data($track)['roles'] ?? []);

        return $roles->first(fn ($r) => in_array($pathway, (array) ($r['pathways'] ?? []), true))
            ?? $roles->first(fn ($r) => str_contains($r['key'], $pathway));
    }

    /** Required activities that teach a market skill (by track skill tags, activity types or title words). */
    protected function activitiesFor(array $map, Collection $activities): Collection
    {
        return $activities->filter(function ($a) use ($map) {
            $skills = (array) $a->skills;
            if (array_intersect($skills, $map['skills'] ?? [])) {
                return true;
            }
            if (in_array($a->type?->value, $map['types'] ?? [], true)) {
                return true;
            }
            foreach ($map['title_contains'] ?? [] as $word) {
                if (stripos($a->title, $word) !== false) {
                    return true;
                }
            }

            return false;
        });
    }

    /**
     * Proof per market skill: share of the activities that teach it that are completed
     * (a skill certificate counts as full proof). Skills the program doesn't teach have no proof,
     * and neither do skills that only another pathway teaches, once the fellow has chosen a pathway.
     *
     * @return array<string, array{proof: float, done: int, total: int, certificate: bool, evidence: string, next: array}>
     */
    public function proof(User $fellow, Track $track): array
    {
        $data = $this->data($track) ?? [];
        $activities = TrackCurriculumActivity::where('track_id', $track->id)->where('is_active', true)->where('is_required', true)
            ->with('milestone:id,sequence_order')->get(['id', 'title', 'type', 'skills', 'milestone_id', 'sequence_order', 'pathways', 'track_id']);
        // Pathway tracks: only the fellow's own chapters count (core, major and minors), so a backend
        // fellow can fully prove "testing" without the frontend and mobile testing lessons.
        $pathways = app(PathwayService::class);
        $routeChosen = false;
        if ($pathways->hasPathways($track)) {
            $routeChosen = $pathways->major($fellow, $track) !== null;
            $mine = $pathways->milestones($fellow, $track)->pluck('id')->flip();
            $activities = $activities->filter(fn ($a) => $mine->has($a->milestone_id) && $pathways->activityApplies($fellow, $a))->values();
        }
        $progress = FellowCurriculumProgress::where('fellow_id', $fellow->id)->whereIn('curriculum_activity_id', $activities->pluck('id'))->get()->keyBy('curriculum_activity_id');
        $completed = $progress->filter(fn ($p) => $p->status === CurriculumStatus::COMPLETED)->keys()->flip();
        $added = $progress->filter(fn ($p) => $p->catch_up && $p->status !== CurriculumStatus::COMPLETED)->keys()->flip(); // optional for this fellow
        $certs = SkillCertificate::where('fellow_id', $fellow->id)->where('track_id', $track->id)->whereNull('revoked_at')->pluck('skill_key')->flip();
        $out = [];

        foreach ($data['skills'] ?? [] as $skill) {
            $map = $skill['curriculum'] ?? null;
            if (!$map) {
                continue;
            }
            if (!empty($map['github'])) {
                $github = $progress->filter(fn ($p) => $p->status === CurriculumStatus::COMPLETED && str_contains((string) ($p->evidence['evidence_url'] ?? ''), 'github.com'))->count();
                $out[$skill['key']] = ['proof' => min(1, $github / 3), 'done' => min(3, $github), 'total' => 3, 'certificate' => false,
                    'evidence' => "{$github} approved " . ($github === 1 ? 'submission' : 'submissions') . ' on GitHub (3 make it proven)', 'next' => []];
                continue;
            }
            $teach = PathwayService::withoutAdded($this->activitiesFor($map, $activities), $added)->sortBy(fn ($a) => [$a->milestone?->sequence_order, $a->sequence_order]);
            $done = $teach->filter(fn ($a) => $completed->has($a->id));
            $hasCert = collect($map['skills'] ?? [])->contains(fn ($k) => $certs->has($k));
            if ($routeChosen && $teach->isEmpty() && !$hasCert) {
                continue; // Taught in another pathway only: shown as "beyond", never held against this fellow.
            }
            $proof = $hasCert ? 1.0 : ($teach->isEmpty() ? 0.0 : $done->count() / $teach->count());
            $out[$skill['key']] = [
                'proof' => round($proof, 3), 'done' => $done->count(), 'total' => $teach->count(), 'certificate' => $hasCert,
                'evidence' => $hasCert ? 'Certificate earned' : "{$done->count()} of {$teach->count()} activities approved",
                'next' => $teach->reject(fn ($a) => $completed->has($a->id))->take(3)->map(fn ($a) => ['id' => $a->id, 'title' => $a->title, 'chapter' => $a->milestone?->sequence_order])->values()->all(),
            ];
        }

        return $out;
    }

    /** Readiness for a role: proven share of what its adverts ask for, among skills the program teaches. */
    public function readiness(User $fellow, Track $track, ?array $role = null, ?array $proof = null): array
    {
        $data = $this->data($track) ?? [];
        $role ??= $this->role($fellow, $track);
        $proof ??= $this->proof($fellow, $track);
        $freqs = $role['skills'] ?? null;
        $taught = [];
        $beyond = [];
        foreach ($data['skills'] ?? [] as $skill) {
            // A role's own frequencies win; a skill its adverts never mention counts 0 for that role.
            $f = (float) (is_array($freqs) ? ($freqs[$skill['key']] ?? 0) : ($skill['frequency'] ?? 0));
            if (($skill['kind'] ?? 'skill') === 'info' || $f <= 0) {
                continue;
            }
            if (isset($proof[$skill['key']])) {
                $taught[] = $skill + ['role_frequency' => $f, 'p' => $proof[$skill['key']]];
            } else {
                $beyond[] = $skill + ['role_frequency' => $f];
            }
        }
        $total = array_sum(array_column($taught, 'role_frequency'));
        $have = array_sum(array_map(fn ($s) => $s['role_frequency'] * $s['p']['proof'], $taught));
        usort($taught, fn ($a, $b) => $b['role_frequency'] <=> $a['role_frequency']);
        usort($beyond, fn ($a, $b) => $b['role_frequency'] <=> $a['role_frequency']);
        $gap = collect($taught)->sortByDesc(fn ($s) => $s['role_frequency'] * (1 - $s['p']['proof']))->first();

        return [
            'role' => $role,
            'percent' => $total > 0 ? (int) round($have / $total * 100) : 0,
            'taught' => $taught,
            'beyond' => $beyond,
            'gap' => $gap && $gap['p']['proof'] < 1 ? $gap : null,
            'proven' => count(array_filter($taught, fn ($s) => $s['p']['proof'] >= 0.999)),
        ];
    }

    /**
     * How well the fellow fits each real advert behind the research: the average proof over the skills that advert asks for.
     * Best fit first, and adverts that name one or two skills last: they say too little. What nobody can measure here (a degree, French) is left out.
     *
     * @return array<int, array{title: string, company: string, place: string, near: string, url: string, role: string, few: bool, percent: int, have: string[], growing: string[], missing: string[], also: string[], next: ?array}>
     */
    public function fits(array $data, array $proof): array
    {
        $skills = collect($data['skills'] ?? [])->keyBy('key');
        $roles = collect($data['roles'] ?? [])->pluck('title', 'key');

        return collect($data['postings'] ?? [])->map(function ($a) use ($skills, $proof, $roles) {
            $asked = collect($a['skills'] ?? [])->map(fn ($k) => $skills->get($k))->filter()->unique('key');
            [$told, $asked] = $asked->partition(fn ($s) => ($s['kind'] ?? 'skill') === 'info');
            $of = fn ($s) => (float) ($proof[$s['key']]['proof'] ?? 0);
            $gap = $asked->filter(fn ($s) => !empty($proof[$s['key']]['next']))->sortBy($of)->first();

            return ['title' => (string) $a['title'], 'company' => (string) $a['company'], 'place' => (string) ($a['location'] ?? $a['market']), 'url' => (string) $a['url'], 'role' => (string) ($a['role'] ?? ''), 'job' => (string) $roles->get($a['role'] ?? ''),
                'near' => preg_match('/camero|yaound|douala|bamenda/iu', ($a['location'] ?? '') . ' ' . $a['company']) ? 'Cameroon' : (string) $a['market'],
                'few' => $asked->count() < 3, 'percent' => $asked->isEmpty() ? 0 : (int) round(100 * $asked->avg($of)),
                'have' => $asked->filter(fn ($s) => $of($s) >= 0.999)->pluck('label')->values()->all(), 'growing' => $asked->filter(fn ($s) => $of($s) > 0 && $of($s) < 0.999)->pluck('label')->values()->all(),
                'missing' => $asked->filter(fn ($s) => $of($s) <= 0)->pluck('label')->values()->all(), 'also' => $told->pluck('label')->values()->all(),
                'next' => $gap ? ['skill' => $gap['label']] + $proof[$gap['key']]['next'][0] : null];
        })->sortBy([['few', 'asc'], ['percent', 'desc'], ['title', 'asc']])->values()->all();
    }

    /** The typical hiring loop, each stage with the fellow's evidence. */
    public function interviewLoop(User $fellow, Track $track, ?int $readiness = null): array
    {
        $data = $this->data($track) ?? [];
        $activityIds = TrackCurriculumActivity::where('track_id', $track->id)->pluck('id');
        $progress = FellowCurriculumProgress::where('fellow_id', $fellow->id)->whereIn('curriculum_activity_id', $activityIds)->with('curriculumActivity:id,title,type,interview_config')->get();
        $done = $progress->filter(fn ($p) => $p->status === CurriculumStatus::COMPLETED);
        // "technical" = every chapter mock interview except purely behavioural ones, so pathways
        // whose mocks are case or design interviews (e.g. GRC) count the same as coding ones.
        // A warm-up has no pass mark, so it proves nothing here.
        $mock = fn (string $type, $rows) => $rows->filter(fn ($p) => $p->curriculumActivity?->type?->value === 'mock_interview' && empty($p->curriculumActivity->interview_config['warm_up'])
            && ($type === 'technical_coding'
                ? (($p->curriculumActivity->interview_config['type'] ?? null) !== 'behavioral')
                : (($p->curriculumActivity->interview_config['type'] ?? null) === $type)));
        $sessions = InterviewSession::where('fellow_id', $fellow->id)->where('status', 'completed')->whereNotNull('score')->where(fn ($q) => $q->where('is_practice', false)->orWhereNull('is_practice'))->get(['type', 'score', 'overall_score', 'is_practice', 'context'])->reject(fn ($s) => $s->isWarmUp());
        $sessionPassed = fn (string $type) => $sessions->filter(fn ($s) => ($type === 'technical_coding'
            ? ($s->type?->value ?? $s->type) !== 'behavioral'
            : ($s->type?->value ?? $s->type) === $type) && (float) $s->score >= 70)->count();
        $practiceSolved = PracticeAttempt::where('fellow_id', $fellow->id)->where('correct', true)->distinct('challenge_id')->count('challenge_id');
        $casesSolved = DetectiveAnswer::where('fellow_id', $fellow->id)->where('correct', true)->distinct('case_id')->count('case_id');
        $projects = $done->filter(fn ($p) => $p->curriculumActivity?->type?->value === 'project')->count();
        $caseStudies = $done->filter(fn ($p) => $p->curriculumActivity?->type?->value === 'case_study')->count();
        $briefs = BriefSubmission::where('fellow_id', $fellow->id)->whereIn('status', ['shortlisted', 'winner'])->count();
        $presentations = Presentation::where('fellow_id', $fellow->id)->get(['status']);
        $profileReady = filled($fellow->headline) && filled($fellow->bio);
        $oriented = TrackOrientation::where('fellow_id', $fellow->id)->where('track_id', $track->id)->whereNotNull('completed_at')->exists();
        $readiness ??= $this->readiness($fellow, $track)['percent'];

        $status = function (bool $passed, bool $practising, string $evidence, string $how) {
            return ['status' => $passed ? 'passed' : ($practising ? 'practising' : 'not_yet'), 'evidence' => $evidence, 'how' => $how];
        };
        $evidence = [
            'screen' => $status($profileReady && $oriented, $oriented || $profileReady,
                ($profileReady ? 'Profile headline and bio written' : 'Headline or story missing on your profile') . ', ' . ($oriented ? 'orientation done' : 'orientation not done'),
                'Write a strong headline and bio on your profile: it is your 30-second pitch.'),
            'online_test' => $status($practiceSolved >= 10, $practiceSolved > 0, "{$practiceSolved} Practice Lab " . Str::plural('challenge', $practiceSolved) . ' solved (10 = ready)', 'Solve Practice Lab challenges: they work like online tests.'),
            'technical' => $status($mock('technical_coding', $done)->count() >= 3 || $sessionPassed('technical_coding') >= 3, $mock('technical_coding', $progress)->isNotEmpty() || $sessionPassed('technical_coding') > 0,
                $mock('technical_coding', $done)->count() . ' technical mock ' . Str::plural('interview', $mock('technical_coding', $done)->count()) . ' passed (3 = ready)', 'Pass the technical mock interview at the end of each chapter.'),
            'take_home' => $status($projects >= 3, $projects > 0, "{$projects} " . Str::plural('project', $projects) . ' approved (3 = ready)', 'Complete chapter projects: they are take-home assignments.'),
            'case' => $status($caseStudies + $casesSolved + $briefs >= 2, $caseStudies + $casesSolved + $briefs > 0,
                implode(', ', array_filter([$caseStudies ? "{$caseStudies} case " . Str::plural('study', $caseStudies) . ' approved' : null, $casesSolved ? "{$casesSolved} Detective " . Str::plural('case', $casesSolved) . ' solved' : null, $briefs ? "{$briefs} employer " . Str::plural('brief', $briefs) . ' shortlisted' : null])) ?: 'No case solved yet (2 = ready)', 'Solve ' . \App\Support\TrackExperience::for($track)->detective()['name'] . ' cases and employer briefs.'),
            'presentation' => $status($presentations->where('status', Presentation::STATUS_APPROVED)->isNotEmpty(), $presentations->isNotEmpty(),
                $presentations->where('status', Presentation::STATUS_APPROVED)->count() . ' ' . Str::plural('presentation', $presentations->where('status', Presentation::STATUS_APPROVED)->count()) . ' approved', 'Present your work at Presentation Day.'),
            'behavioural' => $status($mock('behavioral', $done)->isNotEmpty() || $sessionPassed('behavioral') > 0, $mock('behavioral', $progress)->isNotEmpty(),
                ($behaved = $mock('behavioral', $done)->count() + $sessionPassed('behavioral')) . ' behavioural ' . Str::plural('interview', $behaved) . ' passed', 'Practise behavioural answers with the STAR method in mock interviews.'),
            'final' => $status($readiness >= self::OFFER_READINESS, $readiness >= 50, "Job-ready {$readiness}% ({$this->offerReadinessLabel()} = ready)", 'Close your biggest skill gaps for your target role.'),
        ];

        return array_map(fn ($stage) => $stage + ($evidence[$stage['key']] ?? ['status' => 'info', 'evidence' => '', 'how' => $stage['how_to_prepare'] ?? '']),
            $data['interview_loop']['typical'] ?? []);
    }

    protected function offerReadinessLabel(): string
    {
        return self::OFFER_READINESS . '%';
    }

    /**
     * Unlock the mock offer when the fellow is ready for their target role and has passed
     * most of the hiring loop. Returns true the first time (notification + feed post).
     */
    public function checkOffer(User $fellow, Track $track): bool
    {
        $enrolment = $this->enrolment($fellow, $track);
        if (!$enrolment || $enrolment->offer_unlocked_at || !$this->data($track)) {
            return false;
        }
        $ready = $this->readiness($fellow, $track);
        $passed = collect($this->interviewLoop($fellow, $track, $ready['percent']))->where('status', 'passed')->count();
        if ($ready['percent'] < self::OFFER_READINESS || $passed < self::OFFER_STAGES) {
            return false;
        }
        $enrolment->update(['offer_unlocked_at' => now(), 'offer_role' => $ready['role']['key'] ?? null]);
        Notification::send($fellow, Notification::TYPE_ACHIEVEMENT, '📨 You unlocked a mock job offer!',
            "You are ready for most of what {$ready['role']['title']} adverts ask for, and you passed the key interview stages. Open your mock offer, then apply for real roles.",
            ['action_url' => route('career.offer'), 'action_label' => 'Open my offer']);
        $first = explode(' ', trim($fellow->name))[0];
        app(TrackFeedService::class)->record($fellow, $track->id, 'level_up', "{$first} unlocked a mock {$ready['role']['title']} offer 📨", null, null, "offer:{$track->id}");

        return true;
    }

    /** "Why this matters" for a lesson: the market skill it builds, how often adverts ask for it, a real advert line and a real-world example. */
    public function whyItMatters(Track $track, TrackCurriculumActivity $activity): ?array
    {
        $data = $this->data($track);
        if (!$data) {
            return null;
        }
        // A pathway lesson is measured against that pathway's own adverts; a shared lesson against all of them.
        $tags = (array) ($activity->milestone?->pathways ?? []);
        $role = count($tags) === 1 ? $this->pathwayRole($track, $tags[0]) : null;
        $asked = fn ($s) => (float) ($role ? ($role['skills'][$s['key']] ?? 0) : ($s['frequency'] ?? 0));
        $candidates = collect($data['skills'] ?? [])->filter(function ($s) use ($activity) {
            $map = $s['curriculum'] ?? null;

            return $map && empty($map['github']) && $this->activitiesFor($map, collect([$activity]))->isNotEmpty();
        })->filter(fn ($s) => $asked($s) > 0)->sortByDesc($asked)->values();
        $skill = $candidates->first();
        if (!$skill) {
            return null;
        }
        $pick = fn (array $list) => $list ? $list[abs(crc32((string) $activity->id)) % count($list)] : null;

        return [
            'skill' => ['frequency' => $asked($skill)] + $skill,
            'role' => $role['title'] ?? null,
            'also' => $candidates->slice(1, 2)->pluck('label')->all(),
            'quote' => $pick($skill['quotes'] ?? []),
            'example' => $pick($data['real_world'][$skill['key']] ?? []),
            'postings' => $role ? ($role['postings'] ?? null) : ($data['summary']['postings'] ?? null),
        ];
    }
}
