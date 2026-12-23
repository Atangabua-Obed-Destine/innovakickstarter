<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Sign-up for fellows. Schools and companies write to the team instead: an account that can browse
 * fellows' profiles is only opened by the team, never by whoever fills in a form.
 */
class RegisteredUserController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        // Phones write a capital first letter and add a space after a suggestion.
        $request->merge([
            'name' => Str::squish((string) $request->input('name')),
            'email' => Str::lower(trim((string) $request->input('email'))),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:' . User::class],
            'password' => ['required', 'string', Password::defaults()],
            'terms' => ['accepted'],
        ], [
            'name.required' => 'Write your full name.',
            'name.min' => 'Write your full name.',
            'email.required' => 'Write your email address.',
            'email.email' => 'This email address is not complete. Example: name@gmail.com',
            'email.unique' => 'There is already an account with this email. Sign in instead.',
            'password.required' => 'Choose a password.',
            'password.min' => 'Use at least :min characters.',
            'terms.accepted' => 'Tick this box to continue.',
        ]);

        $user = DB::transaction(function () use ($request, $data) {
            $user = User::create([
                'uuid' => (string) Str::uuid(),
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'], // hashed by the model
                'role' => UserRole::FELLOW,
                'is_active' => true,
            ]);
            $user->assignRole(UserRole::FELLOW->value);

            AuditLog::create([
                'fellow_id' => $user->id,
                'admin_id' => $user->id, // Self-registration
                'action' => 'registered',
                'category' => 'profile',
                'auditable_type' => User::class,
                'auditable_id' => $user->id,
                'justification' => 'New fellow account created via self-registration',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return $user;
        });

        event(new Registered($user));

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('fellow.onboarding');
    }
}
