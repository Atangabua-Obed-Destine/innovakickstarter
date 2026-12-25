<?php

namespace App\Http\Controllers;

use App\Enums\CurriculumStatus;
use App\Http\Requests\UpdateProfileRequest;
use App\Models\FellowCurriculumProgress;
use App\Models\Track;
use App\Models\User;
use App\Models\WhatsAppContact;
use App\Services\ProfileService;
use App\Services\WhatsApp\Meta;
use App\Services\WhatsApp\Notices;
use App\Support\PortalHome;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * The page about a person: their own view, the editor, the page employers see, and the last step of the application.
 */
class ProfileController extends Controller
{
    /**
     * Display the public talent directory.
     */
    public function directory(): View
    {
        return view('public.talent.directory');
    }

    /** My page: for a fellow it is the page employers see, with what is still missing. */
    public function show(Request $request, ProfileService $profiles): View
    {
        $user = $request->user();

        return $user->hasRole('fellow') ? view('profile.show', $profiles->page($user, true)) : view('profile.staff', ['user' => $user]);
    }

    public function edit(Request $request, ProfileService $profiles): View
    {
        $user = $request->user();
        $chat = Meta::mode() === 'off' ? null : WhatsAppContact::where('user_id', $user->id)->first();
        if (!$user->hasRole('fellow')) {
            return view('profile.staff', ['user' => $user, 'edit' => true, 'chat' => $chat, 'offered' => $user->isAdmin() && Meta::mode() !== 'off']);
        }

        return view('profile.edit', ['user' => $user, 'chat' => $chat, 'offered' => Notices::offered(), 'can' => $profiles->can($user), 'proved' => $profiles->proved($user), 'headlines' => $profiles->headlines($user), 'starters' => $profiles->starters($user)]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = Arr::except($request->validated(), ['avatar', 'no_photo', 'whatsapp', 'whatsapp_evening']);

        if ($request->hasFile('avatar') || $request->boolean('no_photo')) {
            $old = $user->avatar_url;
            $data['avatar_url'] = $request->hasFile('avatar') ? $request->file('avatar')->store('avatars/' . $user->uuid, 'public') : null;
            if ($old && !str_contains($old, '//')) {
                Storage::disk('public')->delete($old);
            }
        }
        if (array_key_exists('skills', $data)) {
            $data['skills'] = array_merge($user->skills ?? [], ['skills' => $data['skills'] ?? []]);
        }
        if (array_key_exists('username', $data) && !$data['username']) {
            unset($data['username']); // the page keeps its address
        }
        $user->update($data);
        $this->whatsapp($request, $user);

        if ($user->profile_completed_at === null && $this->isProfileComplete($user->fresh())) {
            $user->update(['profile_completed_at' => now()]);
        }

        return redirect()->route('profile.show')->with('success', 'Your profile is saved.');
    }

    /** Notices on WhatsApp: only the person themselves can say yes. A new number is a new number there too. */
    protected function whatsapp(Request $request, User $user): void
    {
        if ($request->has('whatsapp') && !$request->session()->has('impersonate_original_id')) {
            $notices = app(Notices::class);
            if ($request->boolean('whatsapp')) {
                $notices->agree($user, 'profile', $request->has('whatsapp_evening') ? $request->boolean('whatsapp_evening') : null);
            } elseif ($contact = WhatsAppContact::where('user_id', $user->id)->first()) {
                $notices->stop($contact);
            }
        }
        if (Meta::mode() !== 'off' && $user->wasChanged('phone') && WhatsAppContact::where('user_id', $user->id)->exists()) {
            WhatsAppContact::of($user);
        }
    }

    /** Show a project first on my page, or put it back. */
    public function pin(Request $request, FellowCurriculumProgress $progress, ProfileService $profiles): JsonResponse
    {
        abort_unless($progress->fellow_id === $request->user()->id && $progress->status === CurriculumStatus::COMPLETED, 404);

        return response()->json(['pinned' => $profiles->pin($request->user(), $progress->id)]);
    }

    /**
     * Display the profile completion form (for new users).
     */
    public function complete(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($this->profileStepIsOver($user)) {
            return redirect(PortalHome::url($user));
        }

        // Get available tracks for fellows
        $tracks = $user->hasRole('fellow') 
            ? Track::openForEnrollment()->orderBy('order')->get()
            : collect();

        return view('profile.complete', [
            'user' => $user,
            'tracks' => $tracks,
        ]);
    }

    /**
     * Until the team has decided, an applicant may come back to change their track. After that the
     * track belongs to a running internship: it changes only through the team (track enrolments).
     */
    protected function profileStepIsOver(User $user): bool
    {
        return $user->profile_completed_at && !($user->hasRole('fellow') && $user->internshipProfile?->isOpenForChanges());
    }

    /**
     * Store completed profile.
     */
    public function storeComplete(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($this->profileStepIsOver($user)) {
            return redirect(PortalHome::url($user))->with('warning', 'Your track is set. Write to the I-NNOVA team to change it.');
        }

        // People copy "linkedin.com/in/name" without https://
        foreach (['linkedin_url', 'github_url'] as $field) {
            $url = trim((string) $request->input($field));
            $request->merge([$field => $url !== '' && !preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) ? 'https://' . $url : ($url ?: null)]);
        }

        // Validate based on role
        $rules = [
            'bio' => ['required', 'string', 'min:50', 'max:2000'],
            'location' => ['required', 'string', 'max:255'],
            'github_url' => ['nullable', 'url:http,https', 'max:255', 'regex:#^https?://(www\.)?github\.com/.+#i'],
            'availability' => ['nullable', 'string', 'in:immediate,2_weeks,1_month,3_months'],
        ];

        if ($user->hasRole('fellow')) {
            $rules = array_merge($rules, [
                'headline' => ['required', 'string', 'max:150'],
                // Not everybody has a LinkedIn page when they apply: it can be added later in My profile.
                'linkedin_url' => ['nullable', 'url:http,https', 'max:255', 'regex:#^https?://([a-z]{2,3}\.)?linkedin\.com/.+#i'],
                'skills' => ['required', 'array', 'min:3', 'max:20'],
                'skills.*' => ['string', 'max:60'],
                // Only tracks with lessons, or the one the fellow is already on.
                'track_id' => ['required', \Illuminate\Validation\Rule::in(
                    Track::openForEnrollment()->pluck('id')
                        ->merge($user->fellowTracks()->pluck('track_id'))
                        ->map(fn ($id) => (string) $id)->unique()->values()->all()
                )],
            ]);
        }

        if ($user->hasRole('recruiter')) {
            $rules = array_merge($rules, [
                'company_name' => ['required', 'string', 'max:255'],
                'company_description' => ['required', 'string', 'min:50', 'max:2000'],
            ]);
        }

        $validated = $request->validate($rules, [
            'track_id.*' => 'Choose your track.',
            'headline.*' => 'Write one line about you, for example "Computer science student in Bamenda".',
            'bio.required' => 'Tell us a little about yourself.',
            'bio.min' => 'Tell us a little more: at least :min characters.',
            'location.*' => 'Write your town and country.',
            'skills.*' => 'Choose or write at least 3 things you can already do.',
            'linkedin_url.*' => 'This is not a LinkedIn address. Example: linkedin.com/in/your-name',
            'github_url.*' => 'This is not a GitHub address. Example: github.com/your-name',
        ]);

        // Update user profile
        $updateData = [
            'bio' => $validated['bio'],
            'location' => $validated['location'],
            'headline' => $validated['headline'] ?? null,
            'linkedin_url' => $validated['linkedin_url'] ?? null,
            'github_url' => $validated['github_url'] ?? null,
            'availability' => $validated['availability'] ?? 'immediate',
            'open_to_opportunities' => $request->boolean('open_to_opportunities'),
            'profile_completed_at' => now(),
        ];

        // The box says "show my profile to employers", so it decides exactly that.
        if ($user->hasRole('fellow')) {
            $updateData['is_public'] = $request->boolean('open_to_opportunities');
        }

        if ($user->hasRole('fellow') && isset($validated['skills'])) {
            $updateData['skills'] = array_merge($user->skills ?? [], [
                'skills' => $validated['skills']
            ]);
        }

        $user->update($updateData);

        // Enroll fellow in selected track
        if ($user->hasRole('fellow') && isset($validated['track_id'])) {
            $primaryTrack = $user->fellowTracks()->where('is_primary', true)->first() 
                ?? $user->fellowTracks()->first();

            if ($primaryTrack) {
                // Update their existing track to the newly selected one
                $primaryTrack->update([
                    'track_id' => $validated['track_id'],
                    'is_primary' => true,
                    'effort_allocation' => 100,
                ]);
            } else {
                // Create their first track
                \App\Models\FellowTrack::create([
                    'fellow_id' => $user->id,
                    'track_id' => $validated['track_id'],
                    'is_primary' => true,
                    'effort_allocation' => 100,
                    'started_at' => now(),
                ]);
            }
        }

        // Log completion using Laravel Log (not AuditLog which requires more fields)
        \Illuminate\Support\Facades\Log::info('Profile completed', [
            'user_id' => $user->id,
            'email' => $user->email,
        ]);

        // Redirect to appropriate dashboard
        return match (true) {
            $user->hasRole('admin') => redirect()->route('admin.dashboard'),
            $user->hasRole('recruiter') => redirect()->route('recruiter.dashboard'),
            $user->hasRole('mentor') => redirect()->route('mentor.dashboard'),
            default => redirect()->route('dashboard'),
        };
    }

    /** The page of a fellow for employers, under their own address. */
    public function public(User $user, ProfileService $profiles): View
    {
        // The last step of the application asks whether employers may open it: before that it is closed, and also when the account is switched off.
        abort_unless($user->isOpenToEmployers() || ($user->id === auth()->id() && $user->hasRole('fellow')), 404);

        return view('profile.public', $profiles->page($user, false));
    }

    /** The same page, for the links in the directory and on certificates. */
    public function publicById(User $user, ProfileService $profiles): View
    {
        return $this->public($user, $profiles);
    }

    /** Employers can find and open the page, or not. */
    public function toggleVisibility(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $user->update(['is_public' => $request->has('on') ? $request->boolean('on') : !$user->is_public]);

        return $request->expectsJson() ? response()->json(['public' => $user->is_public])
            : redirect()->route('profile.show')->with('success', $user->is_public ? 'Employers can see your page now.' : 'Only you can see your page now.');
    }

    /**
     * Check if profile has all required fields.
     */
    protected function isProfileComplete(User $user): bool
    {
        // Basic requirements for all users
        $basicComplete = !empty($user->bio) && !empty($user->location);

        if ($user->hasRole('fellow')) {
            return $basicComplete 
                && !empty($user->headline)
                && !empty($user->linkedin_url)
                && !empty($user->skills)
                && $user->fellowTracks()->exists();
        }

        if ($user->hasRole('recruiter')) {
            return $basicComplete 
                && !empty($user->company_name)
                && !empty($user->company_description);
        }

        return $basicComplete;
    }
}
