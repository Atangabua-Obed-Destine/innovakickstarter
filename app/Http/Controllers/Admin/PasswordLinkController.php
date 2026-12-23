<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

/** A private link with which a fellow chooses a new password. The admin sends it; they never see or set the password. */
class PasswordLinkController extends Controller
{
    public function store(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->hasRole('fellow'), 404);

        $link = route('password.reset', ['token' => Password::broker()->createToken($user), 'email' => $user->email]);

        AuditLog::create([
            'fellow_id' => $user->id,
            'admin_id' => $request->user()->id,
            'action' => 'password_link_created',
            'category' => 'profile',
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'justification' => 'A link to choose a new password was made for this fellow.',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()->route('admin.fellows.show', $user)->with('password_link', $link);
    }
}
