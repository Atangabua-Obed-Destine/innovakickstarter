<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\User;

/** The first page of the portal for each kind of account. Only fellows have /dashboard. */
class PortalHome
{
    public static function url(User $user): string
    {
        if (Portals::here() === Portals::APP && $user->isAdmin() && Portals::seat($user) === Portals::APP) {
            return route('dashboard'); // an admin who is also a fellow, at the fellows' address
        }

        return route(match ($user->role) {
            UserRole::ADMIN => 'admin.dashboard',
            UserRole::MENTOR => 'mentor.dashboard',
            UserRole::RECRUITER => 'recruiter.dashboard',
            UserRole::CLIENT => 'readiness.home',
            default => 'dashboard',
        });
    }
}
