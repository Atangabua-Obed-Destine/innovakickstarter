<?php

namespace Tests\Feature;

use App\Models\AdminSetting;
use App\Models\Fee;
use App\Models\FellowTrack;
use App\Models\InternshipProfile;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\User;
use App\Services\AnnouncementService;
use App\Support\WhatsApp;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** From "Apply now" to an open portal: sign-up, the application steps, the decision, signing in and a forgotten password. */
class FrontDoorTest extends TestCase
{
    use RefreshDatabase;

    protected Track $ds;
    protected Track $se;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'fellow', 'mentor', 'recruiter', 'client'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $this->ds = $this->track('data-science', 'Data Science');
        $this->se = $this->track('software-engineering', 'Software Engineering');
        Storage::fake('public');
    }

    protected function track(string $slug, string $name): Track
    {
        $track = Track::create(['name' => $name, 'slug' => $slug, 'category' => 'technical', 'description' => $name, 'is_active' => true]);
        $m = TrackMilestone::create(['track_id' => $track->id, 'title' => 'Chapter 1', 'description' => 'C.', 'sequence_order' => 1]);
        TrackCurriculumActivity::create(['track_id' => $track->id, 'milestone_id' => $m->id, 'title' => 'Lesson 1', 'description' => 'L.',
            'instructions' => 'Do it.', 'type' => 'research', 'career_capital_category' => 'technical', 'points' => 10, 'is_active' => true, 'sequence_order' => 1]);

        return $track;
    }

    protected function person(string $role, array $more = []): User
    {
        $user = User::factory()->create($more + ['role' => $role, 'password' => 'Pass-word-123', 'profile_completed_at' => now()]);
        $user->assignRole($role);

        return $user;
    }

    /** An applicant whose five steps are done. */
    protected function applicant(string $status = InternshipProfile::STATUS_PENDING, array $profile = [], array $user = []): User
    {
        $fellow = $this->person('fellow', $user + ['fellow_type' => 'academic', 'phone' => '677123456', 'onboarding_completed_at' => now()]);
        InternshipProfile::create($profile + ['user_id' => $fellow->id, 'type' => 'academic', 'institution_name' => 'University of Bamenda', 'supervisor_name' => 'Dr Nkeng',
            'academic_level' => 'hnd', 'duration_type' => 'predefined', 'predefined_duration_months' => 3, 'status' => $status]);
        FellowTrack::create(['fellow_id' => $fellow->id, 'track_id' => $this->ds->id, 'is_primary' => true, 'effort_allocation' => 100, 'started_at' => now()]);

        return $fellow->fresh();
    }

    protected function form(array $change = []): array
    {
        return array_merge(['name' => 'Amina Fon', 'email' => 'amina@example.test', 'password' => 'Pass-word-123', 'terms' => '1'], $change);
    }

    protected function aboutMe(array $change = []): array
    {
        return array_merge(['track_id' => $this->ds->id, 'headline' => 'HND student in Bamenda', 'location' => 'Bamenda, Cameroon', 'availability' => 'immediate',
            'bio' => 'I study computer science and I want to build tools that help small shops.', 'skills' => ['Excel', 'Teamwork', 'Baking']], $change);
    }

    // ─── Making an account ───────────────────────────────────────

    public function test_a_capital_letter_or_a_space_in_the_email_is_no_problem(): void
    {
        $this->post('/register', $this->form(['name' => '  Amina   Fon ', 'email' => ' Amina@Example.TEST ']))->assertRedirect(route('fellow.onboarding'));

        $user = User::where('email', 'amina@example.test')->firstOrFail();
        $this->assertSame('Amina Fon', $user->name);
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->hasRole('fellow'));
        $this->assertTrue(Hash::check('Pass-word-123', $user->password));
        $this->assertDatabaseHas('audit_logs', ['fellow_id' => $user->id, 'action' => 'registered']);
    }

    public function test_a_sign_up_never_makes_a_recruiter_or_an_admin(): void
    {
        foreach (['recruiter', 'admin', 'mentor'] as $i => $role) {
            $this->post('/register', $this->form(['email' => "x{$i}@example.test", 'role' => $role]))->assertRedirect(route('fellow.onboarding'));
            $user = User::where('email', "x{$i}@example.test")->firstOrFail();
            $this->assertSame('fellow', $user->role->value);
            $this->assertSame(['fellow'], $user->getRoleNames()->all());
            auth()->logout();
        }
    }

    public function test_sign_up_mistakes_are_explained_in_plain_words(): void
    {
        $this->person('fellow', ['email' => 'amina@example.test']);

        $this->from('/register')->post('/register', $this->form(['email' => 'AMINA@example.test']))->assertRedirect('/register')
            ->assertSessionHasErrors(['email' => 'There is already an account with this email. Sign in instead.']);
        $this->post('/register', $this->form(['name' => '', 'email' => 'amina', 'password' => 'short', 'terms' => null]))->assertSessionHasErrors([
            'name' => 'Write your full name.',
            'email' => 'This email address is not complete. Example: name@gmail.com',
            'password' => 'Use at least 8 characters.',
            'terms' => 'Tick this box to continue.',
        ]);
        $this->assertGuest();
        $this->assertSame(1, User::count());
    }

    public function test_confirming_the_email_is_only_asked_when_the_email_can_arrive(): void
    {
        AdminSetting::set('email_verification_required', true);
        $user = $this->person('fellow', ['email_verified_at' => null, 'profile_completed_at' => null]);

        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('fellow.onboarding'));

        config(['mail.default' => 'smtp', 'mail.from.address' => 'hello@innovakickstarter.test']);
        $this->get('/dashboard')->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertOk()->assertSee($user->email);
    }

    // ─── The application ─────────────────────────────────────────

    public function test_the_whole_application_from_sign_up_to_an_open_portal(): void
    {
        $this->post('/register', $this->form());
        $user = User::where('email', 'amina@example.test')->firstOrFail();

        $this->get('/dashboard')->assertRedirect(route('fellow.onboarding'));
        $this->get('/onboarding')->assertOk()->assertSee('How are you joining us?');
        $this->postJson(route('fellow.onboarding.save-type'), ['fellow_type' => 'academic'])->assertOk();
        $this->postJson(route('fellow.onboarding.save-internship'), [])->assertStatus(422)->assertJsonValidationErrors([
            'institution_name' => 'Write the name of your school.', 'academic_level' => 'Choose your level.', 'duration_type' => 'Choose how long your internship lasts.']);
        $this->post(route('fellow.onboarding.save-internship'), ['institution_name' => 'University of Bamenda', 'supervisor_name' => 'Dr Nkeng', 'academic_level' => 'hnd',
            'duration_type' => 'predefined', 'predefined_duration_months' => 3, 'internship_letter' => UploadedFile::fake()->create('letter.pdf', 200, 'application/pdf')], ['Accept' => 'application/json'])->assertOk();
        $this->postJson(route('fellow.onboarding.save-profile'), ['name' => 'Amina Fon', 'phone' => '12'])->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->postJson(route('fellow.onboarding.save-profile'), ['name' => 'Amina Fon'])->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->postJson(route('fellow.onboarding.save-profile'), ['name' => 'Amina Fon', 'phone' => '677 12 34 56'])->assertOk();
        $this->postJson(route('fellow.onboarding.save-goals'), [])->assertStatus(422)->assertJsonValidationErrors('goals');
        $this->postJson(route('fellow.onboarding.save-goals'), ['goals' => ['first_internship'], 'primary_goal' => 'first_internship'])->assertOk();
        $this->postJson(route('fellow.onboarding.complete'))->assertOk()->assertJson(['redirect' => route('profile.complete')]);

        $this->actingAs($user->fresh())->get('/onboarding')->assertRedirect(route('profile.complete'));
        $this->get('/complete-profile')->assertOk()->assertSee('Choose your track');
        $this->post('/complete-profile', $this->aboutMe())->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));
        $this->actingAs($user->fresh())->get('/dashboard')->assertRedirect(route('fellow.onboarding'));
        $this->get('/onboarding')->assertOk()->assertSee("We've got your application")->assertSee('677 12 34 56')->assertSee('Data Science');

        $profile = $user->fresh()->internshipProfile;
        $this->assertNotNull($profile->internship_letter_path);
        Storage::disk('public')->assertExists($profile->internship_letter_path);

        $this->actingAs($this->person('admin'))->post(route('admin.internships.approve', $profile), [
            'approved_start_date' => now()->toDateString(), 'approved_end_date' => now()->addMonths(3)->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->actingAs($user->fresh())->get('/onboarding')->assertOk()->assertSee("You're in!")->assertSee('Open my portal');
        $this->get('/dashboard')->assertOk();
    }

    public function test_somebody_joining_on_their_own_needs_no_school_or_mentor(): void
    {
        $user = $this->person('fellow', ['profile_completed_at' => null, 'fellow_type' => 'independent']);

        $this->actingAs($user)->postJson(route('fellow.onboarding.save-internship'), ['duration_type' => 'predefined', 'predefined_duration_months' => 6])->assertOk();

        // Both names are printed on the attestation, so they are never blank.
        $this->assertDatabaseHas('internship_profiles', ['user_id' => $user->id, 'institution_name' => 'Personal project', 'supervisor_name' => 'I-NNOVA CMR team']);
    }

    public function test_wrong_dates_and_files_are_explained(): void
    {
        $user = $this->person('fellow', ['profile_completed_at' => null, 'fellow_type' => 'corporate']);
        $base = ['institution_name' => 'Bamenda Foods', 'supervisor_name' => 'Dr Nkeng', 'duration_type' => 'custom'];

        $this->actingAs($user)->postJson(route('fellow.onboarding.save-internship'), $base + ['start_date' => now()->addDays(20)->toDateString(), 'end_date' => now()->addDays(5)->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors(['end_date' => 'The last day must come after the first day.']);
        $this->post(route('fellow.onboarding.save-internship'), $base + ['start_date' => now()->addDay()->toDateString(), 'end_date' => now()->addDays(50)->toDateString(),
            'internship_letter' => UploadedFile::fake()->create('program.exe', 10)], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors(['internship_letter' => 'The letter must be a PDF, a Word file or a photo (JPG or PNG).']);
    }

    public function test_linkedin_is_optional_and_wrong_addresses_are_refused(): void
    {
        $user = $this->applicant(user: ['profile_completed_at' => null]);
        $this->actingAs($user);

        $this->post('/complete-profile', $this->aboutMe(['linkedin_url' => 'facebook.com/amina', 'github_url' => 'javascript:alert(1)//github.com/a']))
            ->assertSessionHasErrors(['linkedin_url', 'github_url']);
        $this->post('/complete-profile', $this->aboutMe(['skills' => ['Excel'], 'bio' => 'Short', 'track_id' => null]))->assertSessionHasErrors(['skills', 'bio', 'track_id']);
        $this->assertNull($user->fresh()->profile_completed_at);

        $this->post('/complete-profile', $this->aboutMe())->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->linkedin_url);

        $this->post('/complete-profile', $this->aboutMe(['linkedin_url' => 'cm.linkedin.com/in/amina', 'github_url' => 'github.com/amina', 'open_to_opportunities' => '1']))->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertSame(['https://cm.linkedin.com/in/amina', 'https://github.com/amina', true], [$user->linkedin_url, $user->github_url, (bool) $user->is_public]);
    }

    public function test_the_employers_box_decides_who_sees_the_profile(): void
    {
        $user = $this->applicant(user: ['is_public' => true]);

        $this->actingAs($user)->post('/complete-profile', $this->aboutMe())->assertSessionHasNoErrors();
        $this->assertFalse((bool) $user->fresh()->is_public);

        // Coming back to change the track does not tick the box again.
        $this->actingAs($user->fresh())->get('/complete-profile')->assertOk();
        $this->assertMatchesRegularExpression('/name="open_to_opportunities" value="1"\s*>/', $this->get('/complete-profile')->getContent());
    }

    public function test_an_applicant_can_change_their_track_until_the_team_decides(): void
    {
        $user = $this->applicant();

        $this->actingAs($user)->get('/onboarding')->assertOk()->assertSee(route('profile.complete'), false);
        $this->get('/complete-profile')->assertOk()->assertSee('Your track');
        $this->post('/complete-profile', $this->aboutMe(['track_id' => $this->se->id]))->assertSessionHasNoErrors();
        $this->assertSame([$this->se->id], FellowTrack::where('fellow_id', $user->id)->pluck('track_id')->all());

        $user->internshipProfile->update(['status' => InternshipProfile::STATUS_ACTIVE, 'approved_start_date' => now()->subDay(), 'approved_end_date' => now()->addMonth()]);
        $this->actingAs($user->fresh())->get('/complete-profile')->assertRedirect(route('dashboard'));
        $this->post('/complete-profile', $this->aboutMe(['track_id' => $this->ds->id]))->assertRedirect(route('dashboard'));
        $this->assertSame([$this->se->id], FellowTrack::where('fellow_id', $user->id)->pluck('track_id')->all());
    }

    public function test_a_decided_application_can_not_be_reset_by_sending_the_details_again(): void
    {
        foreach ([InternshipProfile::STATUS_ACTIVE, InternshipProfile::STATUS_COMPLETED, InternshipProfile::STATUS_REJECTED] as $status) {
            $user = $this->applicant($status, ['approved_start_date' => now()->subMonth(), 'approved_end_date' => now()->addMonth()]);

            $this->actingAs($user)->postJson(route('fellow.onboarding.save-internship'), ['institution_name' => 'Other', 'supervisor_name' => 'Me', 'academic_level' => 'hnd',
                'duration_type' => 'predefined', 'predefined_duration_months' => 12])->assertStatus(422)->assertJsonPath('success', false);
            $this->postJson(route('fellow.onboarding.save-type'), ['fellow_type' => 'independent'])->assertStatus(422);

            $profile = $user->internshipProfile->fresh();
            $this->assertSame([$status, 'University of Bamenda'], [$profile->status, $profile->institution_name]);
        }
    }

    public function test_the_status_page_says_what_happens_next(): void
    {
        $dates = ['approved_start_date' => now()->subMonths(4), 'approved_end_date' => now()->subMonth()];
        foreach ([
            [InternshipProfile::STATUS_NEEDS_REVISION, ['review_notes' => 'Please upload your letter.'], ['One thing to change', 'Please upload your letter.', 'Change my details']],
            [InternshipProfile::STATUS_REJECTED, ['review_notes' => 'We have no place this term.'], ["We can't take this application", 'We have no place this term.', 'Write to the team']],
            [InternshipProfile::STATUS_COMPLETED, $dates, ['Your internship is complete', 'View my attestation', 'My fees']],
        ] as [$status, $more, $texts]) {
            $page = $this->actingAs($this->applicant($status, $more))->get('/onboarding')->assertOk();
            foreach ($texts as $text) {
                $page->assertSee($text);
            }
        }
    }

    public function test_a_message_of_the_team_reaches_an_applicant_who_is_waiting(): void
    {
        $user = $this->applicant();
        app(AnnouncementService::class)->send($this->person('admin'), 'fellow', (string) $user->id, 'Bring your letter', 'On Monday, please.');

        $this->actingAs($user)->get('/onboarding')->assertOk()->assertSee('Bring your letter')->assertSee('On Monday, please.');
        $row = DB::table('announcement_recipients')->where('user_id', $user->id)->first();
        $this->assertNotNull($row->seen_at);

        $this->post(route('announcements.acknowledge', $row->id))->assertRedirect();
        $this->get('/onboarding')->assertDontSee('Bring your letter');
    }

    // ─── The team's side ─────────────────────────────────────────

    public function test_an_application_can_be_approved_with_or_without_a_fee(): void
    {
        $admin = $this->person('admin');
        $window = ['approved_start_date' => now()->toDateString(), 'approved_end_date' => now()->addMonths(3)->toDateString()];

        // The form always carries one empty fee line.
        $free = $this->applicant();
        $this->actingAs($admin)->post(route('admin.internships.approve', $free->internshipProfile), $window + ['fees' => [['title' => '', 'amount' => '', 'due_date' => now()->toDateString()]]])->assertSessionHasNoErrors();
        $this->assertSame(InternshipProfile::STATUS_ACTIVE, $free->internshipProfile->fresh()->status);
        $this->assertSame(0, Fee::where('fellow_id', $free->id)->count());

        $paying = $this->applicant();
        $this->post(route('admin.internships.approve', $paying->internshipProfile), $window + ['assign_fee' => '1', 'fees' => [['title' => '', 'amount' => '', 'due_date' => '']]])->assertSessionHasErrors('fees.0.title');
        $this->post(route('admin.internships.approve', $paying->internshipProfile), $window + ['assign_fee' => '1', 'fees' => [['title' => 'Internship fee', 'amount' => '20000', 'due_date' => now()->addWeek()->toDateString()]]])->assertSessionHasNoErrors();
        $this->assertSame(1, Fee::where('fellow_id', $paying->id)->count());
    }

    public function test_the_team_makes_a_private_link_and_the_fellow_chooses_a_new_password(): void
    {
        $fellow = $this->applicant(user: ['email' => 'amina@example.test', 'remember_token' => 'old-token']);
        $admin = $this->person('admin');

        $page = $this->actingAs($admin)->followingRedirects()->post(route('admin.fellows.password-link', $fellow))->assertOk()->assertSee('Send this link to')->assertSee('wa.me/237677123456', false);
        $this->assertSame(1, preg_match('#/reset-password/([a-f0-9]{64})#', $page->getContent(), $m));
        $this->assertDatabaseHas('audit_logs', ['fellow_id' => $fellow->id, 'admin_id' => $admin->id, 'action' => 'password_link_created']);
        $this->get(route('admin.fellows.show', $fellow))->assertOk()->assertDontSee('Send this link to'); // shown once
        auth()->logout();

        $this->get("/reset-password/{$m[1]}?email=amina@example.test")->assertOk()->assertSee('amina@example.test');
        $send = fn (string $password, string $email = 'amina@example.test') => $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class)
            ->post('/reset-password', ['token' => $m[1], 'email' => $email, 'password' => $password]);
        $this->followRedirects = false;
        $send('short')->assertSessionHasErrors(['password' => 'Use at least 8 characters.']);
        $send('Brand-new-pass', 'someone@else.test')->assertSessionHasErrors('email');
        $send('Brand-new-pass', 'Amina@Example.test')->assertSessionHasNoErrors()->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('Brand-new-pass', $fellow->fresh()->password));
        $this->assertNotSame('old-token', $fellow->fresh()->remember_token); // other phones are signed out
        $send('Another-pass')->assertSessionHasErrors('email'); // works once
        $this->assertTrue(Hash::check('Brand-new-pass', $fellow->fresh()->password));
    }

    public function test_a_password_link_dies_after_a_day_and_is_only_for_fellows_by_admins(): void
    {
        $fellow = $this->applicant();
        $admin = $this->person('admin');
        $other = $this->person('admin');

        $this->actingAs($fellow)->post(route('admin.fellows.password-link', $fellow))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.fellows.password-link', $other))->assertNotFound();
        $this->assertSame(0, DB::table('password_reset_tokens')->count());

        $token = Password::broker()->createToken($fellow);
        auth()->logout();
        $this->travel(25)->hours();
        $this->post('/reset-password', ['token' => $token, 'email' => $fellow->email, 'password' => 'Brand-new-pass'])->assertSessionHasErrors('email');
    }

    public function test_the_link_goes_by_email_once_the_server_can_send_emails(): void
    {
        Notification::fake();
        $fellow = $this->applicant();

        $this->post('/forgot-password', ['email' => $fellow->email])->assertNotFound();

        config(['mail.default' => 'smtp', 'mail.from.address' => 'hello@innovakickstarter.test']);
        $this->get('/forgot-password')->assertOk()->assertSee('name="email"', false);
        $this->post('/forgot-password', ['email' => strtoupper($fellow->email)])->assertSessionHas('sent');
        Notification::assertSentTo($fellow, ResetPassword::class);

        // Nobody can find out who has an account here.
        $this->post('/forgot-password', ['email' => 'nobody@example.test'])->assertSessionHas('sent')->assertSessionHasNoErrors();
        Notification::assertCount(1);
    }

    public function test_whatsapp_numbers_written_the_local_way_get_their_country_code(): void
    {
        $this->assertSame('https://wa.me/237677123456', WhatsApp::link('677 12 34 56'));
        $this->assertSame('https://wa.me/237677123456', WhatsApp::link('+237 677-123-456'));
        $this->assertSame('https://wa.me/33612345678?text=Hi%20you', WhatsApp::link('0033 6 12 34 56 78', 'Hi you'));
        $this->assertNull(WhatsApp::link('12'));
        $this->assertNull(WhatsApp::link(null));
    }

    // ─── Signing in ──────────────────────────────────────────────

    public function test_signing_in_forgives_capitals_and_explains_mistakes(): void
    {
        $fellow = $this->applicant(user: ['email' => 'amina@example.test']);

        $this->from('/login')->post('/login', ['email' => 'amina@example.test', 'password' => 'wrong'])->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'This email and password do not match. Check both and try again.']);
        $this->post('/login', ['email' => ' Amina@Example.TEST', 'password' => 'Pass-word-123'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($fellow);
    }

    public function test_guessing_one_password_is_stopped_but_a_whole_class_can_sign_in(): void
    {
        foreach (range(1, 12) as $i) { // one network, twelve people
            $person = $this->applicant();
            $this->post('/login', ['email' => $person->email, 'password' => 'Pass-word-123'])->assertSessionHasNoErrors();
            $this->assertAuthenticatedAs($person);
            auth()->logout();
        }

        foreach (range(1, 5) as $i) {
            $this->post('/login', ['email' => $person->email, 'password' => 'guess-' . $i]);
        }
        $this->post('/login', ['email' => $person->email, 'password' => 'Pass-word-123'])->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many tries', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_an_old_page_or_too_many_tries_goes_back_to_the_form(): void
    {
        foreach ([[419, 'open for a long time'], [429, 'Too many tries']] as [$status, $text]) {
            Route::post('/login', fn () => abort($status))->middleware('web');
            $this->from('/login')->post('/login', ['email' => 'amina@example.test', 'password' => 'secret-word'])->assertRedirect('/login')->assertSessionHasErrors('email');
            $this->assertStringContainsString($text, session('errors')->first('email'));
            $this->assertSame('amina@example.test', session()->getOldInput('email'));
            $this->assertNull(session()->getOldInput('password'));
        }
    }

    public function test_everyone_lands_on_their_own_home(): void
    {
        foreach (['admin' => 'admin.dashboard', 'mentor' => 'mentor.dashboard', 'recruiter' => 'recruiter.dashboard', 'client' => 'readiness.home'] as $role => $home) {
            $this->actingAs($this->person($role));
            foreach (['/dashboard', '/login', '/register'] as $page) {
                $this->get($page)->assertRedirect(route($home));
            }
        }
        $this->actingAs($this->applicant(InternshipProfile::STATUS_ACTIVE, ['approved_start_date' => now()->subDay(), 'approved_end_date' => now()->addMonth()]));
        $this->get('/login')->assertRedirect(route('dashboard'));
        $this->get('/admin/dashboard')->assertForbidden();
    }

    public function test_a_switched_off_account_is_told_so(): void
    {
        AdminSetting::set('attestation_org_email', 'help@example.test');
        $user = $this->applicant(user: ['is_active' => false]);

        $this->post('/login', ['email' => $user->email, 'password' => 'Pass-word-123'])->assertSessionHasErrors('email');
        $this->assertStringContainsString('switched off', session('errors')->first('email'));
        $this->assertGuest();
    }

    // ─── The fellow's own pages ──────────────────────────────────

    public function test_a_fellow_can_open_and_save_their_profile(): void
    {
        \Spatie\Permission\Models\Permission::findOrCreate('edit-own-profile', 'web');
        Role::findByName('fellow')->givePermissionTo('edit-own-profile');
        $user = $this->applicant(InternshipProfile::STATUS_ACTIVE, ['approved_start_date' => now()->subDay(), 'approved_end_date' => now()->addMonth()], ['is_public' => true]);

        $this->actingAs($user)->get('/profile/edit')->assertOk()->assertSee('Save Changes');
        $this->patch('/profile', ['name' => 'Amina B. Fon', 'phone' => '699000000', 'is_public' => '0'])->assertSessionHasNoErrors()->assertRedirect(route('profile.show'));
        $this->assertSame(['Amina B. Fon', '699000000', false], [$user->fresh()->name, $user->fresh()->phone, (bool) $user->fresh()->is_public]);

        // The public page of somebody still has its own address.
        $user->update(['is_public' => true]);
        auth()->logout();
        $this->get(route('public.profile.show', $user))->assertOk();
    }

    public function test_earned_badges_are_shown_with_their_names(): void
    {
        $user = $this->applicant(InternshipProfile::STATUS_ACTIVE, ['approved_start_date' => now()->subDay(), 'approved_end_date' => now()->addMonth()]);
        \App\Models\FellowBadge::create(['fellow_id' => $user->id, 'badge_type' => 'milestone', 'badge_name' => 'Completed: Chapter 1', 'badge_description' => 'All lessons done.', 'earned_at' => now(), 'track_id' => $this->ds->id]);

        $this->actingAs($user)->get(route('curriculum.badges'))->assertOk()->assertSee('Completed: Chapter 1')->assertSee('All lessons done.');
    }
}
