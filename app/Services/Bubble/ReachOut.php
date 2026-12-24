<?php

namespace App\Services\Bubble;

use App\Enums\CurriculumStatus;
use App\Models\Announcement;
use App\Models\FellowActivityDay;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowNote;
use App\Models\FellowTrack;
use App\Models\SupportNudge;
use App\Models\User;
use App\Services\AnnouncementService;
use App\Services\StandingService;
use App\Services\SupportService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Who the team should write to today, and the words to begin with. Looking at every fellow takes seconds, so
 * support:watch does it a few times a day and the bubble only reads the result. A message goes out when an admin
 * presses send, never by itself.
 */
class ReachOut
{
    protected const KEPT = 'bubble-reach';

    /** The sign that the team wrote to a fellow (SupportNudge, next to the automatic ones). */
    public const WROTE = 'team_wrote';

    /** After a message, the fellow is left in peace for this many days. */
    public const PEACE = 7;

    public function __construct(protected SupportService $support, protected StandingService $standing, protected AnnouncementService $announcements) {}

    /** Look at everybody in the programme and keep who needs a word, the most promising first. Returns how many. */
    public function watch(): int
    {
        $rows = [];
        foreach (User::role('fellow')->whereIn('id', FellowTrack::where('is_primary', true)->select('fellow_id'))->get() as $fellow) {
            $track = $this->standing->track($fellow);
            if (!$this->standing->eligible($fellow, $track, $this->standing->weekStart())) {
                continue;
            }
            $signals = collect($this->support->signals($fellow, $track))->whereNotIn('key', ['base_camp'])->values()->all();
            if ($signals) {
                $rows[] = ['id' => $fellow->id, 'rank' => self::rank($signals), 'why' => array_column(array_slice($signals, 0, 2), 'detail')];
            }
        }
        usort($rows, fn ($a, $b) => $b['rank'] <=> $a['rank']);
        Cache::put(self::KEPT, ['rows' => array_slice($rows, 0, 40), 'total' => count($rows)], now()->addDays(2));

        return count($rows);
    }

    /**
     * Where one message does the most: somebody who works but is stuck, then somebody who left lately and still
     * remembers what they did, then those who have been away for long, then those who never began.
     */
    public static function rank(array $signals): int
    {
        $quiet = collect($signals)->firstWhere('key', 'inactive');
        if (!$quiet) {
            return 200 + 5 * array_sum(array_column($signals, 'weight'));
        }
        $days = $quiet['days'] ?? null;

        return $days === null ? 10 : ($days <= 30 ? 150 - $days : max(20, 80 - intdiv($days, 5)));
    }

    /**
     * The next fellows to write to, without those the team wrote to lately.
     *
     * @return array{rows: Collection<int, array{fellow: User, track: ?string, why: string[]}>, total: int}
     */
    public function next(Collection $away, int $count = 3): array
    {
        $kept = Cache::get(self::KEPT, ['rows' => [], 'total' => 0]);
        $ids = array_column($kept['rows'], 'id');
        $written = SupportNudge::where('signal', self::WROTE)->whereIn('fellow_id', $ids)->where('created_at', '>=', now()->subDays(self::PEACE))->pluck('fellow_id')
            ->merge(Announcement::where('audience', 'fellow')->whereIn('audience_id', array_map('strval', $ids))->where('created_at', '>=', now()->subDays(self::PEACE))->pluck('audience_id'))
            ->map(fn ($id) => (int) $id)->flip();
        // Somebody who did something since the last look is not quiet any more.
        $since = FellowActivityDay::whereIn('fellow_id', $ids)->whereDate('day', '>=', now()->toDateString())->pluck('fellow_id')->flip();
        $rows = collect($kept['rows'])->reject(fn ($r) => $written->has($r['id']) || $since->has($r['id']) || $away->has("reach:{$r['id']}"))->take($count);
        $people = User::with('primaryTrack.track:id,name')->whereIn('id', $rows->pluck('id'))->get()->keyBy('id');

        return ['total' => $kept['total'], 'rows' => $rows->filter(fn ($r) => $people->has($r['id']))
            ->map(fn ($r) => ['fellow' => $people[$r['id']], 'track' => $people[$r['id']]->primaryTrack?->track?->name, 'why' => $r['why']])->values()];
    }

    /** Words to begin with, about what is really going on. The admin reads and changes them before sending. */
    public function draft(User $fellow, User $admin, array $signals): string
    {
        $hello = 'Hello ' . Bubble::first($fellow->name, 'there') . ', this is ' . Bubble::first($admin->name, 'the team') . ' from I-NNOVA. ';
        $signal = $signals[0] ?? ['key' => ''];
        $lesson = $signal['lesson'] ?? FellowCurriculumProgress::with('curriculumActivity:id,title')->where('fellow_id', $fellow->id)->where('status', CurriculumStatus::IN_PROGRESS->value)->latest('updated_at')->first()?->curriculumActivity?->title;
        $about = $lesson ? "\"{$lesson}\"" : null;
        $days = $signal['days'] ?? null;

        return $hello . match ($signal['key']) {
            'inactive' => $days === null
                ? 'Your place is ready, and you have not started yet. Can you open your first lesson today? 20 minutes are enough. If you need help to begin, write to me.'
                : "We have not seen you for {$days} days, and we miss you. " . ($about ? "You were in the lesson {$about}. Can you do 20 minutes of it today?" : 'Can you do 20 minutes today?') . ' If something is in the way, tell me what it is.',
            'stuck' => 'You have been in the lesson ' . ($about ?? 'you opened') . ' for some days. Which step is hard? Tell me what you tried and what you see, and we solve it together.',
            'rejected' => 'Some of your work came back with advice' . ($about ? ", for example {$about}" : '') . '. Read the advice, change your work and send it again. If the advice is not clear, ask me.',
            'overdue' => 'Some of your deadlines have passed. That is no reason to stop: late work still counts. Send what you have this week, and tell me if you need a plan.',
            'low_checks' => 'I see that you are working, and that some questions are still hard. That is normal. Read the lesson once more, then explain it in your own words. Shall we go through it together?',
            'stuck_presses' => 'You asked good questions this week. Is there one that is still open? Tell me, and we look at it together.',
            'weekly_bar' => 'Last week was not enough for your weekly bar. What made it hard? Tell me, and we plan this week together.',
            default => 'How is it going? Tell me what you are working on, and if something is in the way.',
        };
    }

    /**
     * Send the words, and remember that the team wrote.
     *
     * @param string $how 'portal': a window on their next page, the bell, the bubble and their phone; 'whatsapp': the admin
     *                    writes in WhatsApp, and only the note is kept here
     */
    public function write(User $admin, User $fellow, string $text, string $how = 'portal', bool $remind = false): bool
    {
        if ($how === 'portal') {
            $sent = $this->announcements->send($admin, 'fellow', (string) $fellow->id, 'A message from ' . Bubble::first($admin->name), $text);
            if ($sent->recipients_count === 0) {
                $sent->delete();

                return false; // the account is switched off
            }
        }
        SupportNudge::create(['fellow_id' => $fellow->id, 'signal' => self::WROTE]);
        FellowNote::create(['fellow_id' => $fellow->id, 'author_id' => $admin->id, 'body' => ($how === 'whatsapp' ? 'Opened WhatsApp to write: ' : 'Wrote in the portal: ') . $text,
            'follow_up_on' => $remind ? now('Africa/Douala')->addDays(3)->toDateString() : null]);

        return true;
    }

    /**
     * Fellows who did something again after the team wrote to them.
     *
     * @return Collection<int, array{key: string, fellow: User, wrote: \Carbon\CarbonInterface, active: \Carbon\CarbonInterface}>
     */
    public function back(): Collection
    {
        $wrote = SupportNudge::where('signal', self::WROTE)->where('created_at', '>=', now()->subDays(14))->orderByDesc('id')->get()->unique('fellow_id');
        $days = FellowActivityDay::whereIn('fellow_id', $wrote->pluck('fellow_id'))->where('updated_at', '>=', now()->subDays(14))->orderByDesc('day')->get()->groupBy('fellow_id');
        $people = User::whereIn('id', $wrote->pluck('fellow_id'))->get(['id', 'name'])->keyBy('id');

        return $wrote->map(function ($w) use ($days, $people) {
            $day = $days->get($w->fellow_id)?->first(fn ($d) => $d->updated_at->gt($w->created_at));

            return $day && $people->has($w->fellow_id) ? ['key' => "back:{$w->id}", 'fellow' => $people[$w->fellow_id], 'wrote' => $w->created_at, 'active' => $day->updated_at] : null;
        })->filter()->values();
    }
}
