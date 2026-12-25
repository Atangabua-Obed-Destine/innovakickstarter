<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Session\Middleware\StartSession as Base;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * A request from behind the page (the bubble, saving while you type) that changes nothing in the session does not write it.
 * Otherwise it can finish between a form and the next page, and put back the session as it was before: then the sentence
 * "saved" or "this is wrong" is lost.
 */
class StartSession extends Base
{
    protected const BEFORE = '_session_before';

    protected function startSession(Request $request, $session)
    {
        return tap(parent::startSession($request, $session), fn ($s) => $request->attributes->set(self::BEFORE, $this->state($s)));
    }

    protected function saveSession($request)
    {
        $session = $this->manager->driver();
        if ($request->expectsJson() && $session->getHandler() instanceof DatabaseSessionHandler
            && $request->attributes->get(self::BEFORE) === $this->state($session) && $request->user()) {
            // They are still here: the session does not run out while a page is open.
            DB::connection(config('session.connection'))->table(config('session.table'))->where('id', $session->getId())->update(['last_activity' => now()->getTimestamp()]);

            return;
        }
        parent::saveSession($request);
    }

    /** What is in the session, without the address of the last page: a request from behind the page is not a page. */
    protected function state($session): string
    {
        return $session->getId() . serialize(Arr::except($session->all(), ['_previous']));
    }
}
