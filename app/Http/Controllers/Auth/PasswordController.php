<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SanctionService;
use App\Support\MailSetup;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * A new password for somebody who forgot theirs, through a private link that works once.
 * The link comes by email when the server can send email; until then the team makes it on the
 * fellow's page (Admin\PasswordLinkController) and sends it by WhatsApp. Nobody else ever knows the password.
 */
class PasswordController extends Controller
{
    public function request(): View
    {
        return view('auth.forgot-password', ['canEmail' => MailSetup::works()]);
    }

    public function email(Request $request): RedirectResponse
    {
        abort_unless(MailSetup::works(), 404);
        $data = $request->validate(['email' => ['required', 'email', 'max:255']], ['email.*' => 'Write the email address you signed up with.']);

        Password::sendResetLink(['email' => Str::lower(trim($data['email']))]);

        // The same answer whether the account exists or not, so nobody can test who has an account here.
        return back()->with('sent', true);
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function update(Request $request, SanctionService $sanctions): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', PasswordRule::defaults()],
        ], [
            'email.*' => 'Write the email address you signed up with.',
            'password.required' => 'Choose a password.',
            'password.min' => 'Use at least :min characters.',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'token'),
            function (User $user, string $password) use ($sanctions) {
                $user->forceFill(['password' => $password])->save();
                $sanctions->signOut($user); // whoever was signed in with the old password is not any more
                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'This link no longer works. It can be used once, within 24 hours, with the email of your account. Ask for a new one.']);
        }

        return redirect()->route('login')->withInput($request->only('email'))->with('status', 'Your new password is saved. Sign in with it.');
    }
}
