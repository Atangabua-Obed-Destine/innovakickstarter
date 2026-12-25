<?php

namespace App\Console\Commands;

use App\Enums\InterviewMode;
use App\Enums\InterviewStatus;
use App\Models\Fee;
use App\Models\FeeInstallment;
use App\Models\FeePayment;
use App\Models\InterviewSession;
use App\Models\Notification;
use App\Models\User;
use App\Models\WeeklyStanding;
use App\Services\WhatsApp\Notices;
use App\Support\PortalAccess;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Things with a date: the interview tomorrow, and a fee that is due in 3 days. In the bell, and on WhatsApp for those who agreed. */
class RemindAhead extends Command
{
    protected $signature = 'notices:ahead {what : interviews or fees}';

    protected $description = 'Remind fellows of the interview tomorrow, or of a fee that is due in 3 days';

    public const DAYS = 3;

    public function handle(Notices $notices): int
    {
        $n = $this->argument('what') === 'fees' ? $this->fees($notices) : $this->interviews($notices);
        $this->info("{$n} reminded.");

        return self::SUCCESS;
    }

    protected function interviews(Notices $notices): int
    {
        // The time of an interview is kept as it was typed, without a zone, so whole days are compared.
        $tomorrow = now('Africa/Douala')->addDay()->toDateString();
        $list = InterviewSession::with('fellow', 'interviewer:id,name')->where('status', InterviewStatus::SCHEDULED)
            ->whereIn('mode', [InterviewMode::HUMAN, InterviewMode::PEER])->whereDate('scheduled_at', $tomorrow)->get();
        $n = 0;
        foreach ($list as $i) {
            $at = $i->scheduled_at;
            $once = "interview:{$i->id}:" . $at->format('YmdHi');
            if (!$this->here($i->fellow) || $this->told($i->fellow, $once)) {
                continue;
            }
            $note = Notification::send($i->fellow, Notification::TYPE_INTERVIEW_REMINDER, 'Your interview is tomorrow at ' . $at->format('H:i'),
                "\"{$i->title}\"" . ($i->interviewer ? " with {$i->interviewer->name}" : '') . '. If you cannot come, tell the team today.',
                ['action_url' => route('interviews.show', $i), 'action_label' => 'See the details', 'priority' => Notification::PRIORITY_HIGH, 'data' => ['once' => $once]]);
            $notices->follow($note, 'interview_tomorrow', [$i->title, $at->format('l j F'), $at->format('H:i')],
                // "Tomorrow" is only true this evening.
                ['subject' => "interview:{$i->id}", 'wait' => 0, 'until' => now('Africa/Douala')->setTime((int) config('whatsapp.quiet_from'), 0)->utc()]);
            $n++;
        }

        return $n;
    }

    protected function fees(Notices $notices): int
    {
        $day = now('Africa/Douala')->addDays(self::DAYS)->toDateString();
        // A penalty is due at once and has its own notice.
        $open = fn ($q) => $q->whereIn('status', [Fee::STATUS_ACTIVE, Fee::STATUS_PARTIALLY_PAID, Fee::STATUS_OVERDUE])
            ->where(fn ($q) => $q->whereNull('billable_type')->orWhere('billable_type', '!=', WeeklyStanding::class));
        $parts = FeeInstallment::with('fee.fellow')->whereDate('due_date', $day)->where('status', '!=', FeeInstallment::STATUS_PAID)->whereHas('fee', $open)->get()
            ->map(fn ($p) => [$p->fee, min($p->balance - $this->checking($p->payments()), $this->behind($p->fee, $day) - $this->checking($p->fee->payments()))]);
        $whole = Fee::with('fellow')->where($open)->whereDate('final_due_date', $day)->whereDoesntHave('installments')->get()->map(fn ($f) => [$f, $f->balance - $this->checking($f->payments())]);

        $n = 0;
        foreach ($parts->concat($whole) as [$fee, $left]) {
            $fellow = $fee->fellow;
            $once = "fee:{$fee->id}:{$day}";
            if ($left <= 0 || !$this->here($fellow) || $this->told($fellow, $once)) {
                continue;
            }
            $money = number_format($left, 0, '.', ' ');
            $date = Carbon::parse($day)->format('l j F');
            $note = Notification::send($fellow, Notification::TYPE_FEE_DUE, "{$money} FCFA are due in " . self::DAYS . ' days',
                "\"{$fee->title}\" is due on {$date}. Have you paid already? Then send your receipt on the page of the fee. If you do not know how to pay, ask the team.",
                ['action_url' => route('fees.show', $fee), 'action_label' => 'See the fee', 'priority' => Notification::PRIORITY_HIGH, 'data' => ['once' => $once]]);
            $notices->follow($note, 'fee_due', [$money, $fee->quiet_title, $date], ['subject' => "fee:{$fee->id}"]);
            $n++;
        }

        return $n;
    }

    /** What should be paid by this day and is not: a payment can count for the whole fee without being written on one of its parts. */
    protected function behind(Fee $fee, string $day): float
    {
        return max(0, (float) $fee->installments()->whereDate('due_date', '<=', $day)->sum('amount_due') - (float) $fee->amount_paid);
    }

    /** A receipt that the team still has to check counts as paid until the team says no. */
    protected function checking(HasMany $payments): float
    {
        return (float) $payments->where('status', FeePayment::STATUS_SUBMITTED)->sum('amount');
    }

    /** Nobody who has finished or left is reminded by a machine. */
    protected function here(?User $fellow): bool
    {
        return $fellow?->is_active && (PortalAccess::why($fellow)['group'] ?? null) !== 'finished';
    }

    /** The same reminder never goes out twice, even when the command runs again. */
    protected function told(User $user, string $once): bool
    {
        return Notification::where('user_id', $user->id)->where('data->once', $once)->exists();
    }
}
