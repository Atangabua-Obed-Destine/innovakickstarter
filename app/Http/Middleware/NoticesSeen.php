<?php

namespace App\Http\Middleware;

use App\Models\Notification;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Somebody who opens the page a notice is about has seen the news: the notice is read, wherever they came from.
 * Only for pages that show the news itself (the review, the answer, the interview, the fee). WhatsApp then stays quiet.
 */
class NoticesSeen
{
    public const PAGES = ['curriculum.activity.show', 'activities.show', 'presentations.show', 'interviews.show', 'fees.show', 'briefs.show',
        'help.index', 'fellow.onboarding', 'fellow.attestation.show', 'mentor.interviews.review'];

    /** These say something the page behind them does not say. */
    public const WORDS = [Notification::TYPE_SYSTEM_ANNOUNCEMENT, Notification::TYPE_WEEKLY_REMINDER, Notification::TYPE_ACTIVITY_REVIEW_REVERTED];

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    /** After the page has gone out, so nobody waits for it. */
    public function terminate(Request $request, Response $response): void
    {
        if (!$request->isMethod('GET') || $response->getStatusCode() !== 200 || !in_array($request->route()?->getName(), self::PAGES, true)) {
            return;
        }
        try {
            $user = $request->user();
            if (!$user || $request->expectsJson() || ($request->hasSession() && $request->session()->has('impersonate_original_id'))) {
                return;
            }
            $path = '/' . ltrim($request->path(), '/');
            Notification::where('user_id', $user->id)->where('is_read', false)->whereNotIn('type', self::WORDS)
                ->whereIn('action_url', array_unique([$request->url(), url($path), rtrim((string) config('app.url'), '/') . $path, ...\App\Support\Portals::spellings($path)]))
                ->update(['is_read' => true, 'read_at' => now()]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
