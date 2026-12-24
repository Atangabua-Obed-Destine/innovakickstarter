<?php

namespace App\Services\Bubble;

use App\Enums\CurriculumStatus;
use App\Models\AnnouncementRecipient;
use App\Models\FellowCurriculumProgress;
use App\Models\HelpRequest;
use App\Models\InterviewSession;
use App\Models\KickstartRound;
use App\Models\Notification;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackFeedEvent;
use App\Models\User;
use App\Models\WorkshopRun;
use App\Services\MentorService;
use App\Services\PracticeService;
use App\Services\TodayService;
use App\Services\WorkshopService;
use App\Support\Portal;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * What the bubble tells a fellow: what waits for them, their list for today, good news, and one new thing to try.
 * Everything here is true at this moment; nothing is repeated once it is read, done or put away.
 */
class FellowBubble
{
    /** Notifications that are good news. */
    protected const GOOD = [Notification::TYPE_ACTIVITY_APPROVED => 'check', Notification::TYPE_ACHIEVEMENT => 'award', Notification::TYPE_TIER_PROMOTION => 'growth'];

    /** The today list is worked out again after this many seconds, or as soon as the fellow does something. */
    protected const KEEP = 300;

    public function __construct(protected TodayService $today, protected PracticeService $practice, protected MentorService $mentor) {}

    public static function cacheKey(int|string $fellowId): string
    {
        return "bubble-day:{$fellowId}";
    }

    public function build(User $fellow): array
    {
        $track = $fellow->activeTrack()?->track;
        $day = $this->day($fellow, $track);
        $away = Bubble::away($fellow);
        $groups = Bubble::groups([
            'now' => ['Needs you now', [...$this->messages($fellow), ...$this->answers($fellow), ...$this->interviews($fellow), $this->hold($fellow), ...$this->sentBack($fellow, $track), $this->streak($day)]],
            'today' => ['Today', $this->tasks($day)],
            'good' => ['Good news', $this->good($fellow)],
            'new' => ['Something for you', [$this->round($track), $this->workshop($fellow, $track, $away), $this->cheer($fellow, $track, $away)]],
        ], $away);
        $needs = count(collect($groups)->firstWhere('key', 'now')['rows'] ?? []);
        $team = Bubble::here(User::role('admin')->pluck('id'));

        return [
            'on' => true, 'poll' => Bubble::POLL, 'needs' => $needs, 'left' => $day['left'], 'done' => $day['total'] - $day['left'], 'total' => $day['total'], 'groups' => $groups,
            'team' => $team ? 'Somebody from the team is online. Ask them directly.' : null, 'hello' => !$away->has('hello'),
            'mentor' => $track ? $this->mentor->persona($track)['short'] : null,
        ];
    }

    /** Today's list and the practice streak: the slow part, so it is kept for a few minutes. */
    protected function day(User $fellow, ?Track $track): array
    {
        $none = ['tasks' => [], 'total' => 0, 'left' => 0, 'streak' => 0, 'practised' => false];
        if (!$track) {
            return $none;
        }
        $kept = Cache::get(self::cacheKey($fellow->id));
        if (is_array($kept) && $kept['track'] === $track->id && $kept['day'] === now()->toDateString()) {
            return $kept;
        }
        $plan = $this->today->plan($fellow, $track);
        $stats = $this->practice->stats($fellow, $track);
        $day = ['track' => $track->id, 'day' => now()->toDateString(), 'streak' => $stats['streak'], 'practised' => $stats['practiced_today']]
            + ($plan ? ['tasks' => $plan['tasks'], 'total' => $plan['total'], 'left' => $plan['left']] : $none);
        Cache::put(self::cacheKey($fellow->id), $day, self::KEEP);

        return $day;
    }

    /** @return array<int, array> */
    protected function tasks(array $day): array
    {
        return array_map(fn ($t) => Bubble::row('today:' . $t['key'], $t['icon'], $t['title'], $t['done'] ? null : $t['note'], $t['cta'],
            ($t['key'] === 'review' && !$t['done'] ? ['view' => 'cards'] : []) + ['url' => $t['url'], 'done' => $t['done'], 'minutes' => $t['done'] ? null : $t['minutes']]), $day['tasks']);
    }

    /** Messages from the team that were not confirmed yet. On the next page they stand in a window; here they arrive while the fellow is working. */
    protected function messages(User $fellow): array
    {
        return AnnouncementRecipient::with('announcement.sender:id,name')->where('user_id', $fellow->id)->whereNull('acknowledged_at')->whereHas('announcement')->orderBy('id')->limit(3)->get()
            ->map(function ($r) {
                $m = $r->announcement;
                $from = $m->sender?->name ?? 'The I-NNOVA team';

                return Bubble::row("msg:{$r->id}", 'mail', $m->title, $m->body, 'Read', ['view' => 'message', 'hot' => $m->kind !== 'message', 'data' => [
                    'from' => $from, 'when' => $m->created_at->format('j F'), 'body' => $m->body, 'important' => $m->kind !== 'message', 'read' => route('announcements.acknowledge', $r),
                    'open' => $m->action_url ? ['url' => $m->action_url, 'name' => $m->action_label ?: 'Open it'] : null,
                ]]);
            })->all();
    }

    /** Answers of the team that the fellow has not looked at yet. */
    protected function answers(User $fellow): array
    {
        return HelpRequest::with('answerer:id,name', 'activity:id,title')->where('fellow_id', $fellow->id)->where('status', 'answered')->where('answered_at', '>=', now()->subDays(14))->latest('answered_at')->limit(3)->get()
            ->map(fn ($h) => Bubble::row(self::answerKey($h), 'talk', Bubble::first($h->answerer?->name) . ' answered your question', $h->answer, 'Read', ['view' => 'answer', 'data' => [
                'question' => $h->question, 'answer' => $h->answer, 'by' => $h->answerer?->name ?? 'The I-NNOVA team', 'when' => $h->answered_at->format('j F'), 'lesson' => $h->activity?->title,
                'activity' => $h->curriculum_activity_id, 'thanks' => route('bubble.thanks', $h),
            ]]))->all();
    }

    public static function answerKey(HelpRequest $h): string
    {
        return "help:{$h->id}:" . $h->answered_at?->timestamp;
    }

    /** Work that came back with advice. The newest first: that is the one they still remember. */
    protected function sentBack(User $fellow, ?Track $track): array
    {
        if (!$track) {
            return [];
        }

        return FellowCurriculumProgress::with('curriculumActivity:id,title,track_id', 'reviewer:id,name')->where('fellow_id', $fellow->id)->where('status', CurriculumStatus::REJECTED->value)
            ->whereHas('curriculumActivity', fn ($q) => $q->where('track_id', $track->id)->where('is_active', true))->orderByDesc('reviewed_at')->limit(3)->get()
            ->map(fn ($p) => Bubble::row("fix:{$p->id}:" . $p->reviewed_at?->timestamp, 'pencil', 'Make it better: ' . $p->curriculumActivity->title, $p->review_notes ?: 'The reviewer left advice for you.', 'See the advice',
                ['view' => 'fix', 'later' => 'Tomorrow', 'data' => ['title' => $p->curriculumActivity->title, 'notes' => $p->review_notes, 'by' => $p->reviewer?->name, 'when' => Bubble::ago($p->reviewed_at),
                    'open' => route('curriculum.activity.show', $p->curriculumActivity)]]))->all();
    }

    /** An interview with a person, today or tomorrow. */
    protected function interviews(User $fellow): array
    {
        return InterviewSession::with('interviewer:id,name')->where('fellow_id', $fellow->id)->where('status', 'scheduled')->where('mode', 'human')
            ->whereBetween('scheduled_at', [now()->subMinutes(30), now()->addDays(2)])->orderBy('scheduled_at')->limit(1)->get()
            ->map(fn ($i) => Bubble::row("iv:{$i->id}", 'talk', 'Interview ' . ($i->scheduled_at->isToday() ? 'today' : ($i->scheduled_at->isTomorrow() ? 'tomorrow' : 'on ' . $i->scheduled_at->format('l'))) . ' at ' . $i->scheduled_at->format('H:i'),
                $i->interviewer ? 'With ' . $i->interviewer->name . '.' : null, 'Get ready', ['url' => route('interviews.show', $i), 'hot' => true, 'later' => 'Tomorrow']))->all();
    }

    protected function hold(User $fellow): ?array
    {
        $hold = Portal::hold($fellow);

        return $hold ? Bubble::row('hold', 'alert', rtrim($hold['title'], '.'), $hold['text'], $hold['cta'], ['url' => $hold['url'], 'hot' => true]) : null;
    }

    /** In the evening, when a row of practice days would end tonight. */
    protected function streak(array $day): ?array
    {
        if ($day['practised'] || $day['streak'] < 2 || now('Africa/Douala')->hour < 17) {
            return null;
        }
        $cards = collect($day['tasks'])->contains(fn ($t) => $t['key'] === 'review' && !$t['done']);

        return Bubble::row('streak:' . now('Africa/Douala')->toDateString(), 'flame', "Your {$day['streak']} days in a row end tonight", 'One right answer keeps them alive.', $cards ? 'Answer one' : 'Practise',
            ($cards ? ['view' => 'cards'] : []) + ['url' => route($cards ? 'flash-review.index' : 'practice.index'), 'later' => 'Not today']);
    }

    protected function good(User $fellow): array
    {
        return $fellow->unreadNotifications()->whereIn('type', array_keys(self::GOOD))->where('created_at', '>=', now()->subDays(14))->latest()->limit(3)->get()
            ->map(fn ($n) => Bubble::row("note:{$n->id}", self::GOOD[$n->type], Bubble::plain($n->title), Bubble::plain($n->message), 'Open', ['url' => $n->action_url ?: route('notifications.index'), 'later' => 'Nice!', 'cheer' => true]))->all();
    }

    protected function round(?Track $track): ?array
    {
        $round = $track ? KickstartRound::published()->where('track_id', $track->id)->get()->first(fn ($r) => $r->isLive()) : null;

        return $round ? Bubble::row("round:{$round->id}", 'flag', "{$round->title} is open now", 'A round with a ranking. You can still join.', 'Look', ['url' => route('rounds.show', $round), 'later' => 'No, thanks']) : null;
    }

    /** A guided workshop in a lesson the fellow has open or has finished, as long as they have not tried it. */
    protected function workshop(User $fellow, ?Track $track, $away): ?array
    {
        if (!$track) {
            return null;
        }
        $lessons = TrackCurriculumActivity::where('track_id', $track->id)->where('is_active', true)->whereNotNull('workshop')->get(['id', 'title', 'workshop', 'track_id'])->reject(fn ($a) => $away->has("ws:{$a->id}"));
        if ($lessons->isEmpty()) {
            return null;
        }
        $tried = WorkshopRun::where('fellow_id', $fellow->id)->whereIn('curriculum_activity_id', $lessons->pluck('id'))->pluck('curriculum_activity_id')->flip();
        $status = FellowCurriculumProgress::where('fellow_id', $fellow->id)->whereIn('curriculum_activity_id', $lessons->pluck('id'))->get()
            ->reject(fn ($p) => $tried->has($p->curriculum_activity_id) || in_array($p->status, [CurriculumStatus::LOCKED, CurriculumStatus::AVAILABLE], true))->keyBy('curriculum_activity_id');
        // The lesson they are in goes before the ones they have finished.
        $lesson = $lessons->filter(fn ($a) => $status->has($a->id))->sortBy(fn ($a) => $status[$a->id]->status === CurriculumStatus::COMPLETED ? 1 : 0)->first();
        $workshop = $lesson ? WorkshopService::of($lesson) : null;

        return $workshop ? Bubble::row("ws:{$lesson->id}", 'route', "Try a guided workshop: {$workshop['title']}",
            count($workshop['steps']) . ' small steps and a short game. ' . ($status[$lesson->id]->status === CurriculumStatus::COMPLETED ? "A good way to refresh \"{$lesson->title}\"." : "It is part of your lesson \"{$lesson->title}\"."),
            'Try it', ['url' => route('curriculum.activity.workshop', $lesson), 'later' => 'No, thanks']) : null;
    }

    /** What a classmate just managed: one tap says well done. */
    protected function cheer(User $fellow, ?Track $track, $away): ?array
    {
        $event = $track ? TrackFeedEvent::with('fellow:id,name')->where('track_id', $track->id)->where('fellow_id', '!=', $fellow->id)->where('created_at', '>=', now()->subDays(14))
            ->whereHas('fellow', fn ($q) => $q->where('show_in_track_feed', true))->whereDoesntHave('kudos', fn ($q) => $q->where('fellow_id', $fellow->id))->latest()->limit(5)->get()
            ->first(fn ($e) => !$away->has("cheer:{$e->id}")) : null;

        return $event ? Bubble::row("cheer:{$event->id}", 'heart', Bubble::plain($event->title), Str::ucfirst((string) Bubble::ago($event->created_at)) . '. A word from a classmate helps more than you think.', 'Well done!',
            ['view' => 'clap', 'later' => 'Not now', 'data' => ['url' => route('community.kudos', $event), 'name' => Bubble::first($event->fellow?->name, 'your classmate')]]) : null;
    }
}
