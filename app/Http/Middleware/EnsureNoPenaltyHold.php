<?php

namespace App\Http\Middleware;

use App\Services\SanctionService;
use App\Services\StandingService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A fellow on hold can still learn, review and ask for help, but can't start or
 * submit activities, take interviews or join competitions. Two kinds of hold:
 * an unpaid weekly-bar penalty, or a progress hold the team put on the account.
 */
class EnsureNoPenaltyHold
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user || !$user->hasRole('fellow')) {
            return $next($request);
        }

        if (app(StandingService::class)->onHold($user)) {
            $message = 'Your progress is on hold until your weekly-bar penalty is paid (or waived by the team). You can still learn, review and ask for help.';
            $to = route('standing.show');
        } elseif ($hold = app(SanctionService::class)->activeHold($user)) {
            $message = 'The team has put your progress on hold' . ($hold->ends_at ? ' until ' . $hold->ends_at->format('j M Y') : '')
                . '. Reason: ' . $hold->reason . ' You can still learn, review and ask for help.';
            $to = route('dashboard');
        } else {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'error' => $message, 'hold' => true], 423);
        }

        return redirect($to)->with('error', $message);
    }
}
