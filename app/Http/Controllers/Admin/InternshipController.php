<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\InternshipProfile;
use App\Models\Notification;
use App\Services\AttestationService;
use App\Services\FeeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InternshipController extends Controller
{
    /**
     * List internship profiles with filters.
     */
    public function index(Request $request): View
    {
        // Only show profiles from fellows who actually finished onboarding.
        // Anything else is a draft the fellow is still working on.
        $submittedScope = fn ($q) => $q->whereHas('fellow', fn ($u) => $u->whereNotNull('onboarding_completed_at'));

        $query = InternshipProfile::with(['fellow'])->tap($submittedScope);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        } else {
            // Default view: things that need action
            $query->whereIn('status', [
                InternshipProfile::STATUS_PENDING,
                InternshipProfile::STATUS_NEEDS_REVISION,
            ]);
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('institution_name', 'like', "%{$search}%")
                    ->orWhere('supervisor_name', 'like', "%{$search}%")
                    ->orWhere('supervisor_email', 'like', "%{$search}%")
                    ->orWhereHas('fellow', fn ($u) => $u->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $profiles = $query->orderByDesc('created_at')->paginate(20)->withQueryString();

        $countBase = fn () => InternshipProfile::query()->tap($submittedScope);
        $counts = [
            'pending' => (clone $countBase())->where('status', InternshipProfile::STATUS_PENDING)->count(),
            'approved' => (clone $countBase())->where('status', InternshipProfile::STATUS_APPROVED)->count(),
            'needs_revision' => (clone $countBase())->where('status', InternshipProfile::STATUS_NEEDS_REVISION)->count(),
            'rejected' => (clone $countBase())->where('status', InternshipProfile::STATUS_REJECTED)->count(),
            'drafts' => InternshipProfile::whereHas('fellow', fn ($u) => $u->whereNull('onboarding_completed_at'))->count(),
        ];

        return view('admin.internships.index', [
            'profiles' => $profiles,
            'counts' => $counts,
            'filters' => $request->only(['status', 'type', 'search']),
        ]);
    }

    /**
     * Show a single internship profile.
     */
    public function show(InternshipProfile $internship): View
    {
        $internship->load(['fellow', 'reviewer']);

        return view('admin.internships.show', [
            'profile' => $internship,
            'attestation' => $internship->currentAttestation(),
        ]);
    }

    /**
     * Approve an internship profile.
     */
    public function approve(Request $request, InternshipProfile $internship, FeeService $feeService, AttestationService $attestations): RedirectResponse
    {
        abort_if(in_array($internship->status, [
            InternshipProfile::STATUS_APPROVED,
            InternshipProfile::STATUS_ACTIVE,
            InternshipProfile::STATUS_COMPLETED,
            InternshipProfile::STATUS_WITHDRAWN,
        ]), 403, 'This profile has already been processed.');

        // Approved without a fee: the empty fee lines of the form do not count.
        if (!$request->boolean('assign_fee')) {
            $request->offsetUnset('fees');
        }

        $validated = $request->validate([
            'approved_start_date' => ['required', 'date'],
            'approved_end_date' => ['required', 'date', 'after:approved_start_date'],
            'review_notes' => ['nullable', 'string', 'max:2000'],
            'assign_fee' => ['nullable', 'boolean'],
            'fees' => ['nullable', 'array', 'min:1'],
            'fees.*.title' => ['nullable', 'required_with:fees', 'string', 'max:255'],
            'fees.*.amount' => ['nullable', 'required_with:fees', 'numeric', 'min:1'],
            'fees.*.due_date' => ['nullable', 'required_with:fees', 'date'],
        ], [
            'approved_start_date.required' => 'You must confirm an internship start date.',
            'approved_end_date.required' => 'You must confirm an internship end date.',
            'approved_end_date.after' => 'End date must be after start date.',
            'fees.*.title.required_with' => 'Fee title is required for all fee lines.',
            'fees.*.amount.required_with' => 'Fee amount is required for all fee lines.',
            'fees.*.due_date.required_with' => 'Due date is required for all fee lines.',
        ]);

        $today = now()->startOfDay();
        $start = \Carbon\Carbon::parse($validated['approved_start_date'])->startOfDay();
        $end = \Carbon\Carbon::parse($validated['approved_end_date'])->startOfDay();

        // Choose the right status based on the approved window vs today.
        if ($today->gt($end)) {
            $status = InternshipProfile::STATUS_COMPLETED;
        } elseif ($today->gte($start)) {
            $status = InternshipProfile::STATUS_ACTIVE;
        } else {
            $status = InternshipProfile::STATUS_APPROVED;
        }

        $oldStatus = $internship->status;

        $internship->update([
            'status' => $status,
            'reviewed_at' => now(),
            'reviewed_by' => $request->user()->id,
            'review_notes' => $validated['review_notes'] ?? null,
            'approved_start_date' => $start,
            'approved_end_date' => $end,
            'completed_at' => $status === InternshipProfile::STATUS_COMPLETED ? now() : null,
        ]);

        AuditLog::create([
            'fellow_id' => $internship->user_id,
            'admin_id' => $request->user()->id,
            'action' => 'internship_approved',
            'auditable_type' => InternshipProfile::class,
            'auditable_id' => $internship->uuid,
            'justification' => "Internship approved for {$start->toDateString()} → {$end->toDateString()}"
                . ($validated['review_notes'] ?? null ? ": {$validated['review_notes']}" : ''),
            'old_values' => ['status' => $oldStatus],
            'new_values' => [
                'status' => $status,
                'approved_start_date' => $start->toDateString(),
                'approved_end_date' => $end->toDateString(),
            ],
        ]);

        // Approved after the window already closed: open the attestation draft now.
        if ($status === InternshipProfile::STATUS_COMPLETED) {
            $attestations->ensureDraft($internship);
        }

        $days = (int) $start->diffInDays($end) + 1;
        $msg = match ($status) {
            InternshipProfile::STATUS_ACTIVE => "Your internship at {$internship->institution_name} is approved and now active. You have {$days} days ({$start->format('M j')} → {$end->format('M j, Y')}).",
            InternshipProfile::STATUS_APPROVED => "Your internship at {$internship->institution_name} is approved. It starts on {$start->format('M j, Y')} and runs for {$days} days.",
            default => "Your internship at {$internship->institution_name} was approved but the window has already ended.",
        };

        $note = Notification::create([
            'user_id' => $internship->user_id,
            'type' => 'internship_status',
            'title' => 'Internship approved',
            'message' => $msg,
            'action_url' => route('fellow.onboarding'),
        ]);
        if ($status !== InternshipProfile::STATUS_COMPLETED) {
            app(\App\Services\WhatsApp\Notices::class)->follow($note, 'application_accepted', [], ['subject' => "application:{$internship->id}"]);
        }

        if ($request->boolean('assign_fee') && !empty($validated['fees'])) {
            foreach ($validated['fees'] as $feeData) {
                // If inputs are submitted empty and ignored by nullable, skip them
                if (empty($feeData['title']) || empty($feeData['amount'])) {
                    continue;
                }

                $dueDate = \Carbon\Carbon::parse($feeData['due_date']);
                
                $feeService->assignFee([
                    'fellow_id' => $internship->user_id,
                    'title' => $feeData['title'],
                    'amount_total' => $feeData['amount'],
                    'plan_type' => 'full',
                    'first_due_date' => $dueDate,
                    'final_due_date' => $dueDate,
                    'billable_type' => $internship->getMorphClass(),
                    'billable_id' => $internship->id,
                    'description' => 'Assigned upon internship approval.',
                    'installments_count' => null,
                    'installment_cadence' => null,
                ], $request->user());
            }
        }

        return redirect()->route('admin.internships.show', $internship)
            ->with('success', 'Internship profile approved' . ($request->boolean('assign_fee') ? ' and fee assigned.' : '.'));
    }

    /**
     * Change the approved window of an approved, active or completed internship,
     * for example to extend it. The status follows the new dates, so extending a
     * completed internship reopens it and restores the fellow's access.
     */
    public function updateDuration(Request $request, InternshipProfile $internship, AttestationService $attestations): RedirectResponse
    {
        abort_unless(in_array($internship->status, [
            InternshipProfile::STATUS_APPROVED,
            InternshipProfile::STATUS_ACTIVE,
            InternshipProfile::STATUS_COMPLETED,
        ], true), 403, 'Duration can only be changed for approved, active or completed internships.');

        $validated = $request->validate([
            'approved_start_date' => ['required', 'date'],
            'approved_end_date' => ['required', 'date', 'after:approved_start_date'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ], [
            'approved_end_date.after' => 'End date must be after start date.',
        ]);

        $start = \Carbon\Carbon::parse($validated['approved_start_date'])->startOfDay();
        $end = \Carbon\Carbon::parse($validated['approved_end_date'])->startOfDay();
        $today = now()->startOfDay();

        $status = match (true) {
            $today->gt($end) => InternshipProfile::STATUS_COMPLETED,
            $today->gte($start) => InternshipProfile::STATUS_ACTIVE,
            default => InternshipProfile::STATUS_APPROVED,
        };

        $old = [
            'status' => $internship->status,
            'approved_start_date' => $internship->approved_start_date?->toDateString(),
            'approved_end_date' => $internship->approved_end_date?->toDateString(),
        ];

        $internship->update([
            'approved_start_date' => $start,
            'approved_end_date' => $end,
            'status' => $status,
            'completed_at' => $status === InternshipProfile::STATUS_COMPLETED ? ($internship->completed_at ?? now()) : null,
        ]);

        // A draft attestation describes the old window: drop it while the internship
        // is running again (it is recompiled when it ends), or refresh it if still ended.
        // Issued attestations are never touched; the admin reissues them if needed.
        $draft = $internship->attestations()->draft()->first();
        if ($draft && $status !== InternshipProfile::STATUS_COMPLETED) {
            $draft->delete();
        } elseif ($draft) {
            $attestations->refresh($draft);
        }

        AuditLog::create([
            'fellow_id' => $internship->user_id,
            'admin_id' => $request->user()->id,
            'action' => 'internship_duration_updated',
            'auditable_type' => InternshipProfile::class,
            'auditable_id' => $internship->uuid,
            'justification' => "Internship window changed from {$old['approved_start_date']} → {$old['approved_end_date']} to {$start->toDateString()} → {$end->toDateString()}"
                . (!empty($validated['reason']) ? ": {$validated['reason']}" : ''),
            'old_values' => $old,
            'new_values' => [
                'status' => $status,
                'approved_start_date' => $start->toDateString(),
                'approved_end_date' => $end->toDateString(),
            ],
        ]);

        $reopened = $old['status'] === InternshipProfile::STATUS_COMPLETED && $status !== InternshipProfile::STATUS_COMPLETED;

        Notification::create([
            'user_id' => $internship->user_id,
            'type' => 'internship_status',
            'title' => 'Internship dates updated',
            'message' => "Your internship now runs from {$start->format('M j, Y')} to {$end->format('M j, Y')}."
                . ($reopened ? ' Your platform access has been restored.' : ''),
            'action_url' => route('fellow.onboarding'),
        ]);

        return redirect()->route('admin.internships.show', $internship)
            ->with('success', 'Internship dates updated' . ($status !== $old['status'] ? " (status is now {$status})." : '.'));
    }

    /**
     * Request changes from the fellow.
     */
    public function requestChanges(Request $request, InternshipProfile $internship): RedirectResponse
    {
        abort_if(in_array($internship->status, [
            InternshipProfile::STATUS_APPROVED,
            InternshipProfile::STATUS_ACTIVE,
            InternshipProfile::STATUS_COMPLETED,
            InternshipProfile::STATUS_WITHDRAWN,
        ]), 403, 'This profile has already been processed.');

        $validated = $request->validate([
            'review_notes' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $this->transition(
            $internship,
            InternshipProfile::STATUS_NEEDS_REVISION,
            $request->user()->id,
            $validated['review_notes'],
            'needs_revision',
            "Your internship profile needs revision. Reason: {$validated['review_notes']}"
        );

        return redirect()->route('admin.internships.show', $internship)
            ->with('success', 'Revision requested. The fellow has been notified.');
    }

    /**
     * Reject an internship profile.
     */
    public function reject(Request $request, InternshipProfile $internship): RedirectResponse
    {
        abort_if(in_array($internship->status, [
            InternshipProfile::STATUS_APPROVED,
            InternshipProfile::STATUS_ACTIVE,
            InternshipProfile::STATUS_COMPLETED,
            InternshipProfile::STATUS_WITHDRAWN,
        ]), 403, 'This profile has already been processed.');

        $validated = $request->validate([
            'review_notes' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $this->transition(
            $internship,
            InternshipProfile::STATUS_REJECTED,
            $request->user()->id,
            $validated['review_notes'],
            'rejected',
            "Your internship profile was rejected. Reason: {$validated['review_notes']}"
        );

        return redirect()->route('admin.internships.index')
            ->with('success', 'Internship profile rejected.');
    }

    /**
     * Preview the uploaded internship letter inline.
     */
    public function previewLetter(InternshipProfile $internship): StreamedResponse
    {
        abort_unless($internship->internship_letter_path, 404);

        $disk = Storage::disk('public');
        abort_unless($disk->exists($internship->internship_letter_path), 404);

        return $disk->response($internship->internship_letter_path);
    }

    /**
     * Stream the uploaded internship letter to authenticated admins.
     */
    public function downloadLetter(InternshipProfile $internship): StreamedResponse
    {
        abort_unless($internship->internship_letter_path, 404);

        $disk = Storage::disk('public');
        abort_unless($disk->exists($internship->internship_letter_path), 404);

        $filename = basename($internship->internship_letter_path);

        return $disk->download($internship->internship_letter_path, $filename);
    }

    /**
     * Shared status transition with audit log and fellow notification.
     */
    protected function transition(
        InternshipProfile $internship,
        string $status,
        int $adminId,
        ?string $notes,
        string $action,
        string $notificationMessage,
    ): void {
        $oldStatus = $internship->status;

        $internship->update([
            'status' => $status,
            'reviewed_at' => now(),
            'reviewed_by' => $adminId,
            'review_notes' => $notes,
        ]);

        AuditLog::create([
            'fellow_id' => $internship->user_id,
            'admin_id' => $adminId,
            'action' => "internship_{$action}",
            'auditable_type' => InternshipProfile::class,
            'auditable_id' => $internship->uuid,
            'justification' => "Internship profile {$action}" . ($notes ? ": {$notes}" : ''),
            'old_values' => ['status' => $oldStatus],
            'new_values' => ['status' => $status],
        ]);

        $note = Notification::create([
            'user_id' => $internship->user_id,
            'type' => 'internship_status',
            'title' => 'Internship profile ' . str_replace('_', ' ', $status),
            'message' => $notificationMessage,
            'action_url' => route('fellow.onboarding'),
        ]);
        app(\App\Services\WhatsApp\Notices::class)->follow($note, $status === InternshipProfile::STATUS_NEEDS_REVISION ? 'application_change' : 'application_answer', [], ['subject' => "application:{$internship->id}"]);
    }
}
