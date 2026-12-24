<?php

namespace App\Services\Bubble;

use App\Models\BubbleMark;
use App\Models\User;
use App\Support\Portal;
use App\Support\PortalAccess;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The activity bubble: one round button on every page that holds what needs this person now.
 * Fellows get FellowBubble, the team gets AdminBubble. This class knows where the bubble may be,
 * what somebody has put away, and who is here at the moment.
 */
class Bubble
{
    public const FELLOW = 'fellow';
    public const ADMIN = 'admin';

    /** Pages where nothing may disturb, and nothing may help: tests, interviews, races, rounds, and the first steps. */
    public const QUIET = ['interviews.room', 'typing.arena*', 'typing.practice', 'base-camp.check', 'base-camp.test', 'language.check', 'rounds.show',
        'fellow.onboarding*', 'profile.complete*', 'readiness.*'];

    /** Somebody is "here" when a page of theirs talked to the server this many seconds ago. The bubble asks more often than that. */
    public const HERE = 150;

    /** Seconds between two questions for news. */
    public const POLL = 45;

    /** Which bubble this page shows, if any. */
    public static function side(?User $user, Request $request): ?string
    {
        if (!$user || $request->routeIs(...self::QUIET)) {
            return null;
        }
        if (Portal::frames($user, $request)) {
            return PortalAccess::isOpen($user) ? self::FELLOW : null;
        }

        return $user->hasRole('admin') ? self::ADMIN : null;
    }

    /** What this person has put away and still wants away. @return Collection<string, true> */
    public static function away(User $user): Collection
    {
        return BubbleMark::where('user_id', $user->id)->where(fn ($q) => $q->whereNull('until')->orWhere('until', '>', now()))->pluck('key')->mapWithKeys(fn ($k) => [$k => true]);
    }

    /** Put things away: for good, or until a moment. @param string|string[] $keys */
    public static function putAway(User $user, string|array $keys, ?CarbonInterface $until = null): void
    {
        $rows = array_map(fn ($k) => ['user_id' => $user->id, 'key' => mb_substr($k, 0, 80), 'until' => $until, 'created_at' => now(), 'updated_at' => now()], array_values((array) $keys));
        if ($rows) {
            BubbleMark::upsert($rows, ['user_id', 'key'], ['until', 'updated_at']);
        }
    }

    /** "Tomorrow" means tomorrow morning in Cameroon. */
    public static function tomorrow(): CarbonInterface
    {
        return now('Africa/Douala')->addDay()->setTime(6, 0)->utc();
    }

    /**
     * Who of these people has the site open now. An admin who looks at a fellow's account does not count as that fellow.
     *
     * @param iterable<int> $ids
     * @return array<int, int> user ids
     */
    public static function here(iterable $ids): array
    {
        if (config('session.driver') !== 'database') {
            return [];
        }

        return DB::table(config('session.table', 'sessions'))->whereIn('user_id', collect($ids)->all())->where('last_activity', '>=', now()->timestamp - self::HERE)->get(['user_id', 'payload'])
            ->reject(fn ($s) => str_contains((string) base64_decode((string) $s->payload), 'impersonate_original_id'))->pluck('user_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** Titles of notifications start with an emoji; in the bubble the icon says it. */
    public static function plain(?string $text): string
    {
        return trim(preg_replace('/^[\p{Extended_Pictographic}\x{FE0F}\x{200D}\x{1F3FB}-\x{1F3FF}\s]+/u', '', (string) $text) ?? (string) $text);
    }

    public static function first(?string $name, string $else = 'The team'): string
    {
        return explode(' ', trim((string) $name))[0] ?: $else;
    }

    /** "today", "yesterday", "3 days ago", "4 months ago": when something happened, in whole days. */
    public static function ago(?CarbonInterface $at): ?string
    {
        if (!$at) {
            return null;
        }
        $days = (int) $at->copy()->startOfDay()->diffInDays(now()->startOfDay());

        return match (true) {
            $days <= 0 => 'today', $days === 1 => 'yesterday', $days < 60 => "{$days} days ago", default => intdiv($days, 30) . ' months ago',
        };
    }

    /**
     * One row of the bubble.
     *
     * @param array{view?: string, data?: array, url?: string, later?: string, hot?: bool, done?: bool} $more
     *        view: opens inside the bubble with data; url: opens the page; later: what the "not now" button is called
     */
    public static function row(string $key, string $icon, string $title, ?string $text, string $cta, array $more = []): array
    {
        return ['key' => $key, 'icon' => $icon, 'title' => Str::limit($title, 120), 'text' => $text !== null ? Str::limit(trim(preg_replace('/\s+/u', ' ', $text)), 170) : null, 'cta' => $cta] + $more;
    }

    /**
     * The rows that are not put away, in their groups; empty groups are left out.
     *
     * @param array<string, array{0: string, 1: array}> $groups key => [name, rows]
     */
    public static function groups(array $groups, Collection $away): array
    {
        $out = [];
        foreach ($groups as $key => [$name, $rows]) {
            $rows = array_values(array_filter($rows, fn ($r) => $r && !$away->has($r['key'])));
            if ($rows) {
                $out[] = ['key' => $key, 'name' => $name, 'rows' => $rows];
            }
        }

        return $out;
    }
}
