<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * "throttle:10,1" counts each address of the site for itself. Laravel's own counts everything a person
 * does in one number: twenty quiet saves in a lesson, and "ask the mentor" (8 a minute) said no.
 */
class ThrottlePerPage extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();

        return parent::resolveRequestSignature($request) . '|' . sha1($request->method() . '|' . ($route?->getDomain() ?? '') . '|' . ($route?->uri() ?? $request->path()));
    }
}
