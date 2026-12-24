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

    /** What the team reads about closed portals, the ones they can do something about first. */
    public const CLOSED = ['waits' => 'Waits for your decision', 'fees' => 'Closed because of a fee', 'unfinished' => 'Never finished applying', 'finished' => 'Finished or left'];

    /**
     * Why the portal of this fellow is closed; null when it is open.
     *
     * @return array{group: string, text: string}|null group: a key of CLOSED
     */
    public static function why(User $fellow): ?array
    {
        if (self::isOpen($fellow)) {
            return null;
        }
        $profile = $fellow->internshipProfile;
        $status = $profile?->status;

        return match (true) {
            $profile && ($status === InternshipProfile::STATUS_COMPLETED || $profile->is_expired) => ['group' => 'finished', 'text' => 'Finished' . ($profile->approved_end_date ? ' on ' . $profile->approved_end_date->format('j F Y') : '') . (self::hasOverdueFees($fellow) ? '. A fee is still open.' : '.')],
            $status === InternshipProfile::STATUS_REJECTED => ['group' => 'finished', 'text' => 'The application was not accepted.'],
            $status === InternshipProfile::STATUS_WITHDRAWN => ['group' => 'finished', 'text' => 'Left the programme.'],
            $status === InternshipProfile::STATUS_PENDING && $fellow->onboarding_completed_at !== null => ['group' => 'waits', 'text' => 'Applied on ' . $fellow->onboarding_completed_at->format('j F Y') . '.'],
            $status === InternshipProfile::STATUS_NEEDS_REVISION => ['group' => 'unfinished', 'text' => 'You asked for a change in the application. It has not come back yet.'],
            !$profile || !$fellow->profile_completed_at => ['group' => 'unfinished', 'text' => 'Created an account on ' . $fellow->created_at->format('j F Y') . ', and stopped before the end of the application.'],
            default => ['group' => 'fees', 'text' => 'A fee is overdue. The portal opens again when it is paid.'],
        };
    }

    /** Overdue past the grace period. Weekly-bar fees only hold curriculum progress, never the whole portal. */
    public static function hasOverdueFees(User $fellow): bool
    {
        return Fee::forFellow($fellow->id)->whereNotIn('status', [Fee::STATUS_PAID, Fee::STATUS_WAIVED])->whereNotNull('final_due_date')
            ->where(fn ($q) => $q->whereNull('billable_type')->orWhere('billable_type', '!=', WeeklyStanding::class))->get()
            ->contains(fn (Fee $f) => $f->final_due_date->copy()->addHours($f->grace_period_hours ?? 48)->isPast() && (float) $f->amount_paid < (float) $f->amount_total);
    }
}
