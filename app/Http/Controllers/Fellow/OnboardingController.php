<?php

namespace App\Http\Controllers\Fellow;

use App\Enums\FellowType;
use App\Http\Controllers\Controller;
use App\Models\AdminSetting;
use App\Models\InternshipProfile;
use App\Models\WhatsAppContact;
use App\Services\WhatsApp\Notices;
use App\Support\WhatsApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Enum;
use Illuminate\View\View;

/**
 * A fellow's application, right after sign-up: how they join, their internship, how to reach them and
 * their goals. The last step (track and profile) is ProfileController::complete.
 * Once it is sent, the same address shows where the application stands.
 */
class OnboardingController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $profile = $user->internshipProfile;
        $canEdit = !$profile || $profile->isOpenForChanges();
        $editing = $canEdit && $request->boolean('edit');

        if ($user->onboarding_completed_at && $profile && !$editing) {
            // The last step is on its own page; a decision from the team is shown even before it is done.
            return !$user->profile_completed_at && $canEdit && $profile->status !== InternshipProfile::STATUS_NEEDS_REVISION
                ? redirect()->route('profile.complete')
                : view('fellow.application', [
                    'user' => $user,
                    'profile' => $profile,
                    'canEdit' => $canEdit,
                    'track' => $user->primaryTrack?->track,
                    'orgEmail' => (string) AdminSetting::get('attestation_org_email', 'contact@i-nnovacmr.com'),
                ]);
        }

        return view('fellow.onboarding', [
            'user' => $user,
            'internshipProfile' => $profile,
            'editing' => $editing,
            'step' => match (true) {
                !$user->fellow_type => 'type',
                !$profile || $editing || $profile->status === InternshipProfile::STATUS_NEEDS_REVISION => 'details',
                !$user->phone => 'contact',
                default => 'goals',
            },
            'academicLevels' => InternshipProfile::ACADEMIC_LEVELS,
            'predefinedDurations' => InternshipProfile::PREDEFINED_DURATIONS,
        ]);
    }

    protected function decided(Request $request): ?JsonResponse
    {
        $profile = $request->user()->internshipProfile;

        return $profile && !$profile->isOpenForChanges()
            ? response()->json(['success' => false, 'message' => 'Your application has already been decided, so these details are locked. Write to the I-NNOVA team if something is wrong.'], 422)
            : null;
    }

    /**
     * How they join (first step).
     */
    public function saveFellowType(Request $request): JsonResponse
    {
        if ($locked = $this->decided($request)) {
            return $locked;
        }

        $validated = $request->validate([
            'fellow_type' => ['required', new Enum(FellowType::class)],
        ], ['fellow_type.*' => 'Choose how you are joining us.']);

        $user = $request->user();
        $user->update(['fellow_type' => $validated['fellow_type']]);

        return response()->json([
            'success' => true,
            'message' => 'Fellow type saved.',
            'fellow_type' => $validated['fellow_type'],
            'requires_internship_details' => FellowType::from($validated['fellow_type'])->requiresInternshipDetails(),
        ]);
    }

    /**
     * The internship (second step).
     */
    public function saveInternshipDetails(Request $request): JsonResponse
    {
        $user = $request->user();
        $fellowType = $user->fellow_type;

        if (!$fellowType) {
            return response()->json([
                'success' => false,
                'message' => 'Please select a fellow type first.',
            ], 422);
        }

        if ($locked = $this->decided($request)) {
            return $locked;
        }

        // Somebody who joins on their own has no school or supervisor: both questions are optional for them.
        $own = $fellowType === FellowType::INDEPENDENT;
        $needed = $own ? 'nullable' : 'required';
        $rules = [
            'institution_name' => "{$needed}|string|max:255",
            'department' => 'nullable|string|max:255',
            'supervisor_name' => "{$needed}|string|max:255",
            'supervisor_email' => 'nullable|email|max:255',
            'supervisor_phone' => 'nullable|string|max:50',
            'duration_type' => 'required|in:predefined,custom',
            'notes' => 'nullable|string|max:1000',
        ];

        // Academic-specific fields
        if ($fellowType->requiresAcademicFields()) {
            $rules['academic_level'] = 'required|string|in:' . implode(',', array_keys(InternshipProfile::ACADEMIC_LEVELS));
            $rules['student_id'] = 'nullable|string|max:100';
        }

        // Duration fields
        $rules['predefined_duration_months'] = 'required_if:duration_type,predefined|nullable|integer|in:' . implode(',', InternshipProfile::PREDEFINED_DURATIONS);
        $rules['start_date'] = 'required_if:duration_type,custom|nullable|date|after_or_equal:today';
        $rules['end_date'] = 'required_if:duration_type,custom|nullable|date|after:start_date';

        // Internship letter upload
        $rules['internship_letter'] = 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:5120'; // 5MB max

        $place = $fellowType === FellowType::CORPORATE ? 'your company' : 'your school';
        $validated = $request->validate($rules, [
            'institution_name.required' => "Write the name of {$place}.",
            'supervisor_name.required' => 'Write the name of the person who follows your internship.',
            'supervisor_email.email' => 'This email address is not complete.',
            'academic_level.*' => 'Choose your level.',
            'duration_type.*' => 'Choose how long your internship lasts.',
            'predefined_duration_months.*' => 'Choose how long your internship lasts.',
            'start_date.required_if' => 'Choose the first day.',
            'start_date.after_or_equal' => 'The first day can not be in the past.',
            'start_date.date' => 'Choose the first day.',
            'end_date.required_if' => 'Choose the last day.',
            'end_date.after' => 'The last day must come after the first day.',
            'end_date.date' => 'Choose the last day.',
            'internship_letter.mimes' => 'The letter must be a PDF, a Word file or a photo (JPG or PNG).',
            'internship_letter.max' => 'This file is bigger than 5 MB. Take a smaller photo or a PDF.',
            'internship_letter.uploaded' => 'This file did not arrive. It may be bigger than 5 MB: try a smaller one.',
        ]);

        // Handle file upload
        $letterPath = null;
        if ($request->hasFile('internship_letter')) {
            $letterPath = $request->file('internship_letter')
                ->store('internship-letters/' . $user->uuid, 'public');
        }

        // Create or update internship profile
        $profileData = [
            'type' => $fellowType->value,
            // Both names appear on the attestation, so they are never left blank.
            'institution_name' => ($validated['institution_name'] ?? null) ?: 'Personal project',
            'department' => $validated['department'] ?? null,
            'supervisor_name' => ($validated['supervisor_name'] ?? null) ?: 'I-NNOVA CMR team',
            'supervisor_email' => $validated['supervisor_email'] ?? null,
            'supervisor_phone' => $validated['supervisor_phone'] ?? null,
            'duration_type' => $validated['duration_type'],
            'predefined_duration_months' => $validated['predefined_duration_months'] ?? null,
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'status' => InternshipProfile::STATUS_PENDING,
        ];

        // Academic-specific fields
        if ($fellowType->requiresAcademicFields()) {
            $profileData['academic_level'] = $validated['academic_level'];
            $profileData['student_id'] = $validated['student_id'] ?? null;
        }

        // Add letter path if uploaded
        if ($letterPath) {
            $profileData['internship_letter_path'] = $letterPath;
        }

        $profile = InternshipProfile::updateOrCreate(
            ['user_id' => $user->id],
            $profileData
        );

        return response()->json([
            'success' => true,
            'message' => 'Internship details saved.',
            'profile_id' => $profile->uuid,
        ]);
    }

    /**
     * Name and phone number (third step).
     */
    public function saveProfile(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|min:2|max:255',
            // The team calls or writes on WhatsApp to plan the interview.
            'phone' => ['required', 'string', 'max:20', 'regex:/^[+\d][\d\s().-]{7,}$/',
                fn ($a, $v, $fail) => Notices::offered() && $request->boolean('whatsapp') && !WhatsApp::digits($v) ? $fail('For WhatsApp we need a mobile number, for example 6 77 12 34 56.') : null],
        ], [
            'name.*' => 'Write your full name.',
            'phone.required' => 'Write a phone number, so we can reach you for your interview.',
            'phone.*' => 'Write the full number, for example 6 77 12 34 56 or +237 677 123 456.',
        ]);

        $request->user()->update($validated);
        $this->whatsapp($request);

        return response()->json([
            'success' => true,
            'message' => 'Basic info saved.',
        ]);
    }

    /** The tick below the phone number: news about the application on WhatsApp. Without the tick nothing changes for somebody who never said yes. */
    protected function whatsapp(Request $request): void
    {
        if (!Notices::offered() || $request->session()->has('impersonate_original_id')) {
            return;
        }
        $user = $request->user();
        $contact = WhatsAppContact::where('user_id', $user->id)->first();
        if ($request->boolean('whatsapp')) {
            app(Notices::class)->agree($user, 'application');
        } elseif ($contact?->agrees()) {
            app(Notices::class)->stop($contact);
        }
    }

    /**
     * Goals (fourth step).
     */
    public function saveGoals(Request $request): JsonResponse
    {
        $allowedGoals = [
            'first_internship', 'first_job', 'career_switch', 'promotion',
            'freelance', 'startup', 'portfolio', 'network',
        ];
        $allowedTimelines = ['3_months', '6_months', '12_months', 'exploring'];

        $validated = $request->validate([
            'exploring' => 'sometimes|boolean',
            'goals' => 'required_without:exploring|array',
            'goals.*' => 'string|in:' . implode(',', $allowedGoals),
            'primary_goal' => 'nullable|string|in:' . implode(',', $allowedGoals),
            'goal_timeline' => 'nullable|string|in:' . implode(',', $allowedTimelines),
            'goal_success_vision' => 'nullable|string|max:250',
        ], ['goals.*' => 'Choose at least one goal, or say you are still exploring.']);

        $exploring = (bool) ($validated['exploring'] ?? false);
        $goals = $validated['goals'] ?? [];
        $primary = $validated['primary_goal'] ?? null;

        if ($exploring) {
            $goals = [];
            $primary = null;
        }

        // primary_goal must be one of the selected goals; otherwise reset it.
        if ($primary && !in_array($primary, $goals, true)) {
            $primary = $goals[0] ?? null;
        }

        $user = $request->user();
        $user->update([
            'skills' => array_merge($user->skills ?? [], [
                'goals' => $goals,
                'primary_goal' => $primary,
                'goal_timeline' => $validated['goal_timeline'] ?? ($exploring ? 'exploring' : null),
                'goal_success_vision' => $validated['goal_success_vision'] ?? null,
            ]),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Goals saved.',
        ]);
    }

    /**
     * The first four steps are done; the last one is the profile page.
     */
    public function complete(Request $request): JsonResponse
    {
        $user = $request->user();

        $user->update([
            'onboarding_completed_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'redirect' => route($user->profile_completed_at ? 'dashboard' : 'profile.complete'),
        ]);
    }
}
