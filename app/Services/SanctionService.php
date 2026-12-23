<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\FellowSanction;
use App\Models\Notification;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The sanctions ladder. Every step is recorded with its reason and the admin who
 * took it, the fellow is told why, and every step can be lifted (also recorded).
 */
class SanctionService
{
    public function __construct(protected AnnouncementService $announcements, protected AuditService $audit) {}

    public function issue(User $fellow, string $level, string $reason, ?CarbonInterface $endsAt, User $admin): FellowSanction
    {
        if (!isset(FellowSanction::LEVELS[$level])) {
            throw new InvalidArgumentException("Unknown sanction level {$level}");
        }
        $endsAt = in_array($level, [FellowSanction::HOLD, FellowSanction::SUSPENSION], true) ? $endsAt : null;
        $until = $endsAt ? ' until ' . $endsAt->format('j M Y') : '';

        $sanction = DB::transaction(function () use ($fellow, $level, $reason, $endsAt, $admin, $until) {
            $s = FellowSanction::create(['fellow_id' => $fellow->id, 'issued_by' => $admin->id, 'level' => $level, 'reason' => $reason, 'ends_at' => $endsAt]);

            if ($level === FellowSanction::SUSPENSION) {
                $fellow->forceFill(['suspended_at' => now(), 'suspension_reason' => $reason, 'suspended_until' => $endsAt])->save();
            }
            if ($level === FellowSanction::REMOVAL) {
                $fellow->forceFill(['is_active' => false])->save();
            }

            // Warnings and holds pop up on the fellow's next page and must be acknowledged.
            // Suspended or removed fellows are signed out, so they read the reason at sign-in instead.
            if (in_array($level, [FellowSanction::WARNING, FellowSanction::HOLD], true)) {
                [$title, $body] = $level === FellowSanction::WARNING
                    ? ['Formal warning from the team', "You have received a formal warning.\n\nReason: {$reason}\n\nThis is recorded on your file. If it happens again, the next step can be a hold on your progress or a suspension. If you think this is a mistake, reply through 🙋 Ask a person."]
                    : ["Your progress is on hold{$until}", "The team has put your progress on hold{$until}.\n\nReason: {$reason}\n\nYou can still read lessons, review and ask for help, but you cannot start or submit activities, interviews or competitions until the hold ends. Talk to the team through 🙋 Ask a person."];
                $a = $this->announcements->send($admin, 'fellow', (string) $fellow->id, $title, $body, Announcement::KIND_SANCTION);
                $s->update(['announcement_id' => $a->id]);
            }

            $this->audit->log('sanction_' . $level, $admin, $s, $reason, ['fellow_id' => $fellow->id, 'ends_at' => $endsAt?->toDateTimeString()]);

            return $s;
        });

        if (in_array($level, [FellowSanction::SUSPENSION, FellowSanction::REMOVAL], true)) {
            $this->signOut($fellow);
        }

        return $sanction;
    }

    public function lift(FellowSanction $s, User $admin, string $reason): void
    {
        if ($s->lifted_at) {
            return;
        }
        DB::transaction(function () use ($s, $admin, $reason) {
            $s->update(['lifted_at' => now(), 'lifted_by' => $admin->id, 'lift_reason' => $reason]);
            $fellow = $s->fellow;
            if ($s->level === FellowSanction::SUSPENSION && !$this->activeSuspension($fellow)) {
                $fellow->forceFill(['suspended_at' => null, 'suspension_reason' => null, 'suspended_until' => null])->save();
            }
            if ($s->level === FellowSanction::REMOVAL && !FellowSanction::where('fellow_id', $fellow->id)->where('level', FellowSanction::REMOVAL)->whereNull('lifted_at')->exists()) {
                $fellow->forceFill(['is_active' => true])->save();
            }
            if ($s->level !== FellowSanction::WARNING) {
                Notification::send($fellow, Notification::TYPE_SYSTEM_ANNOUNCEMENT, '✅ ' . $s->meta()['label'] . ' lifted',
                    'The team lifted the ' . strtolower($s->meta()['label']) . ' on your account. Welcome back: pick up where you left off.',
                    ['action_url' => route('dashboard'), 'action_label' => 'Continue']);
            }
            $this->audit->log('sanction_lifted', $admin, $s, $reason, ['fellow_id' => $fellow->id, 'level' => $s->level]);
        });
    }

    public function activeHold(User $fellow): ?FellowSanction
    {
        return FellowSanction::where('fellow_id', $fellow->id)->where('level', FellowSanction::HOLD)->inForce()->latest('id')->first();
    }

    public function activeSuspension(User $fellow): ?FellowSanction
    {
        return FellowSanction::where('fellow_id', $fellow->id)->where('level', FellowSanction::SUSPENSION)->inForce()->latest('id')->first();
    }

    /** Is this account blocked from using the platform right now? Returns the message to show, or null. Ends finished suspensions. */
    public function blockedMessage(User $user): ?string
    {
        // Only an explicit "off" blocks: a just-created account has no value until it is reloaded (the column defaults to on).
        if ($user->is_active === false) {
            return 'Your account has been switched off by the team. If you think this is a mistake, contact the I-NNOVA team.';
        }
        if (!$user->suspended_at) {
            return null;
        }
        if ($user->suspended_until && $user->suspended_until->isPast()) {
            $user->forceFill(['suspended_at' => null, 'suspension_reason' => null, 'suspended_until' => null])->save();

            return null;
        }

        return 'Your account is suspended' . ($user->suspended_until ? ' until ' . $user->suspended_until->format('j M Y, H:i') : '')
            . '. Reason: ' . ($user->suspension_reason ?: 'not given') . '. Contact the I-NNOVA team if you need to talk about it.';
    }

    /** End every open session of this user at once (database sessions); the middleware catches remember-me cookies. */
    public function signOut(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
        $user->forceFill(['remember_token' => \Illuminate\Support\Str::random(60)])->save();
    }
}
