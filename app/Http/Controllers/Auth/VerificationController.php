<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\MailSetup;
use App\Support\PortalHome;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Email Verification Controller
 *
 * Handles email verification notice, verification, and resending.
 */
class VerificationController extends Controller
{
    /**
     * Display the email verification notice.
     */
    public function notice(Request $request): View|RedirectResponse
    {
        if (!MailSetup::confirmsAddresses()) {
            return redirect()->intended(PortalHome::url($request->user()));
        }

        return view('auth.verify-email');
    }

    /**
     * Mark the authenticated user's email as verified.
     */
    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();

        return redirect()->intended(PortalHome::url($request->user()))
            ->with('success', 'Your email address is confirmed.');
    }

    /**
     * Resend the email verification notification.
     */
    public function send(Request $request): RedirectResponse
    {
        $request->user()->sendEmailVerificationNotification();

        return back()->with('status', 'We sent you a new link. Look in your spam folder too.');
    }
}
