<?php

namespace App\Support;

use App\Enums\FellowType;
use App\Models\Fee;
use App\Models\InternshipProfile;
use App\Models\User;
use App\Models\WeeklyStanding;

/** Can this fellow get into the portal at all? Same rules as the profile and internship middleware, without side effects. */
class PortalAccess
{
    public static function isOpen(User $fellow): bool
    {
        if (!$fellow->profile_completed_at || self::hasOverdueFees($fellow)) {
            return false;
        }
        $type = $fellow->fellow_type;
        if (!$type instanceof FellowType || !$type->requiresInternshipDetails()) {
            return true;
        }
        $profile = $fellow->internshipProfile()->first();

        return $profile && in_array($profile->status, [InternshipProfile::STATUS_APPROVED, InternshipProfile::STATUS_ACTIVE], true) && !$profile->is_expired;
    }

    /** Overdue past the grace period. Weekly-bar fees only hold curriculum progress, never the whole portal. */
    public static function hasOverdueFees(User $fellow): bool
    {
        return Fee::forFellow($fellow->id)->whereNotIn('status', [Fee::STATUS_PAID, Fee::STATUS_WAIVED])->whereNotNull('final_due_date')
            ->where(fn ($q) => $q->whereNull('billable_type')->orWhere('billable_type', '!=', WeeklyStanding::class))->get()
            ->contains(fn (Fee $f) => $f->final_due_date->copy()->addHours($f->grace_period_hours ?? 48)->isPast() && (float) $f->amount_paid < (float) $f->amount_total);
    }
}
