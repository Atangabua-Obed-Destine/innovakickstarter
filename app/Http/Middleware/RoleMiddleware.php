<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Role Middleware
 * 
 * Restricts route access based on user roles.
 * Can accept multiple roles separated by pipe (|).
 * 
 * @author IKS Engineering Team
 * @version 1.0
 */
class RoleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (!$user) {
            return redirect()->route('login');
        }

        // Check if user has any of the required roles
        foreach ($roles as $role) {
            if ($user->hasRole($role)) {
                return $next($request);
            }
        }

        // Client programme members only use their readiness programme: send them there instead of an error.
        if ($user->hasRole('client') && $request->isMethod('GET')) {
            return redirect()->route('readiness.home');
        }

        // "/dashboard" is where the installed app and old links open. It is the fellows' page: send everyone else to their own.
        if ($request->routeIs('dashboard')) {
            $home = \App\Support\PortalHome::url($user);
            if ($home !== route('dashboard')) {
                return redirect()->to($home);
            }
        }

        // User doesn't have required role
        abort(403, 'You do not have permission to access this resource.');
    }
}
