<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            \Illuminate\Support\Facades\Route::middleware([\Illuminate\Routing\Middleware\SubstituteBindings::class])
                ->group(base_path('routes/course-api.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => \App\Http\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
            'profile.complete' => \App\Http\Middleware\EnsureProfileCompleted::class,
            'subscription.active' => \App\Http\Middleware\EnsureActiveSubscription::class,
            'active.track' => \App\Http\Middleware\ResolveActiveTrack::class,
            'internship.approved' => \App\Http\Middleware\EnsureInternshipApproved::class,
            'throttle' => \App\Http\Middleware\ThrottlePerPage::class, // each address counts for itself
        ]);
        // Fapshi posts its webhook without a session; it is checked by its secret instead.
        $middleware->validateCsrfTokens(except: ['payments/fapshi/webhook']);
        // Somebody already signed in who opens the login or sign-up page goes to their own home.
        $middleware->redirectUsersTo(fn ($request) => \App\Support\PortalHome::url($request->user()));
        // Sign out switched-off and suspended accounts at once, not only at their next sign-in.
        // A notice counts as read when the page it is about was opened.
        // Requests from behind the page do not write the session: they would swallow the sentence after a form.
        // Before all of them: a page asked for at the wrong one of our addresses (config/portals.php) moves to its own.
        $middleware->web(prepend: [\App\Http\Middleware\PortalHosts::class], append: [\App\Http\Middleware\EnsureAccountUsable::class, \App\Http\Middleware\NoticesSeen::class],
            replace: [\Illuminate\Session\Middleware\StartSession::class => \App\Http\Middleware\StartSession::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A sign-in page left open for hours, or too many tries at once: go back to the form with a sentence, not an error page.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, \Illuminate\Http\Request $request) {
            if (!in_array($e->getStatusCode(), [419, 429], true) || !$request->isMethod('POST') || $request->expectsJson()) {
                return null;
            }
            if ($e->getStatusCode() === 419 && $request->is('logout', 'leave-impersonation') && \App\Support\Portals::on()
                && $request->header('Sec-Fetch-Site', $request->header('Origin') === $request->getSchemeAndHttpHost() ? 'same-origin' : 'other') === 'same-origin') {
                // Somebody who presses "Sign out" has to be out, also from a page that was open for hours. Only on our own page:
                // a shop below innovakickstarter.com can send this form too.
                $viewing = $request->is('leave-impersonation') || $request->session()->has('impersonate_original_id');
                if (!$viewing && $request->user()) {
                    \App\Support\PortalMove::left($request->user());
                }
                $viewing ? auth()->guard('web')->logoutCurrentDevice() : auth()->guard('web')->logout();
                $request->session()->invalidate();

                return $viewing ? redirect()->route('admin.fellows.index') : redirect()->route('login')->with('status', 'You are signed out.');
            }
            if ($e->getStatusCode() === 419 && $request->is('logout')) {
                return redirect()->route('home');
            }
            if (!$request->is('login', 'register', 'forgot-password', 'reset-password')) {
                // A lesson left open over night: back to it with everything that was written still in the form.
                return $request->user() ? back()->withInput($request->except('_token', 'password', 'current_password', 'password_confirmation'))->with('warning', $e->getStatusCode() === 419
                    ? 'This page was open for a long time, so it was loaded again. What you wrote is still here: press the button once more. Files have to be added again.'
                    : 'That was a lot in a short time. Wait a minute, then try again.') : null;
            }

            return back()->withInput($request->except('password', '_token'))->withErrors(['email' => $e->getStatusCode() === 419
                ? 'This page was open for a long time, so it was refreshed. Please try again.'
                : 'Too many tries from this network. Wait a minute, then try again.']);
        });
    })->create();
