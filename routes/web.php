<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AttestationController as AdminAttestationController;
use App\Http\Controllers\Admin\ContentController;
use App\Http\Controllers\Admin\CurriculumController as AdminCurriculumController;
use App\Http\Controllers\Admin\FeeController as AdminFeeController;
use App\Http\Controllers\Fellow\FeeController as FellowFeeController;
use App\Http\Controllers\AttestationVerificationController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Fellow\AttestationController as FellowAttestationController;
use App\Http\Controllers\Fellow\OnboardingController;
use App\Http\Controllers\Fellow\CurriculumController as FellowCurriculumController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InterviewController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RecruiterController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Routes
|--------------------------------------------------------------------------
*/

// Landing page - loads dynamic content from CMS
Route::get('/', [HomeController::class, 'index'])->name('home');

// The fellow portal as an installable app: no session needed for these
Route::withoutMiddleware('web')->controller(\App\Http\Controllers\PwaController::class)->name('pwa.')->group(function () {
    Route::get('/app.webmanifest', 'manifest')->name('manifest');
    Route::get('/sw.js', 'serviceWorker')->name('sw');
    Route::get('/offline', 'offline')->name('offline');
});

// Public Talent Directory
Route::get('/talent', [ProfileController::class, 'directory'])->name('public.talent.directory');

// Public profile viewing (by username)
Route::get('/talent/{user:username}', [ProfileController::class, 'public'])->name('talent.profile');

// Public Profile Show (by ID - for directory links)
Route::get('/profile/{user}', [ProfileController::class, 'publicById'])->name('public.profile.show')->where('user', '(?!edit$)[^/]+'); // /profile/edit is the fellow's own page

// Public Receipt Verification (no auth needed)
Route::get('/certificates/{certificate}', function (\App\Models\SkillCertificate $certificate) {
    $certificate->load(['fellow', 'track']);
    abort_unless($certificate->fellow, 404); // the account was deleted

    return view('public.certificate', ['certificate' => $certificate, 'experience' => \App\Support\TrackExperience::for($certificate->track)]);
})->name('certificates.show');
// Fapshi webhook: no session, no CSRF (exempted in bootstrap/app.php); checked by x-wh-secret.
Route::post('/payments/fapshi/webhook', [\App\Http\Controllers\Payment\FapshiController::class, 'webhook'])->name('payments.fapshi.webhook')->middleware('throttle:120,1');
// WhatsApp: Meta checks the address (GET) and reports deliveries and answers (POST, signed), without a session. /w/... is the button in our messages.
Route::withoutMiddleware('web')->controller(\App\Http\Controllers\WhatsAppController::class)->group(function () {
    Route::get('/webhooks/whatsapp', 'verify')->name('whatsapp.webhook')->middleware('throttle:30,1');
    Route::post('/webhooks/whatsapp', 'receive')->middleware('throttle:600,1');
});
Route::get('/w/{code}', [\App\Http\Controllers\WhatsAppController::class, 'open'])->name('whatsapp.open')->where('code', '[a-z0-9]{1,16}')->middleware('throttle:60,1');
Route::view('/privacy', 'public.privacy')->name('privacy');
Route::get('/receipt/verify/{uuid}', [AdminFeeController::class, 'publicVerify'])->name('receipt.verify');

// Public Internship Attestation Verification (no auth needed; QR code target)
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/attestation/verify', [AttestationVerificationController::class, 'lookup'])->name('attestation.lookup');
    Route::post('/attestation/verify', [AttestationVerificationController::class, 'find'])->name('attestation.find');
    Route::get('/attestation/verify/{uuid}', [AttestationVerificationController::class, 'show'])->name('attestation.verify');
});

/*
|--------------------------------------------------------------------------
| Authentication Routes
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {
    Route::get('register', [RegisteredUserController::class, 'create'])->name('register');
    // These limits are per network: a whole class or office can share one internet address.
    // Guessing one person's password is stopped much earlier, per account, in LoginRequest.
    Route::post('register', [RegisteredUserController::class, 'store'])->middleware('throttle:30,1');
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:60,1');
    Route::get('forgot-password', [PasswordController::class, 'request'])->name('password.request');
    Route::post('forgot-password', [PasswordController::class, 'email'])->name('password.email')->middleware('throttle:6,1');
    Route::get('reset-password/{token}', [PasswordController::class, 'edit'])->name('password.reset');
    Route::post('reset-password', [PasswordController::class, 'update'])->name('password.store')->middleware('throttle:10,1');
});

// What a browser kept at the website's address before the portal had its own (views portal/carry and pwa/carry)
Route::get('/carry', [\App\Http\Controllers\PwaController::class, 'carry'])->name('portal.carry')->withoutMiddleware('web');

// Arriving from another of our addresses with a one-time pass (App\Support\PortalPass)
Route::match(['get', 'post'], '/enter/{token}', [\App\Http\Controllers\Auth\PortalDoorController::class, 'enter'])->name('portal.enter')->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:60,1,portal-enter');

Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});

/*
|--------------------------------------------------------------------------
| Email Verification Routes
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [\App\Http\Controllers\Auth\VerificationController::class, 'notice'])
        ->name('verification.notice');

    Route::get('/email/verify/{id}/{hash}', [\App\Http\Controllers\Auth\VerificationController::class, 'verify'])
        ->middleware(['signed'])
        ->name('verification.verify');

    Route::post('/email/verification-notification', [\App\Http\Controllers\Auth\VerificationController::class, 'send'])
        ->middleware(['throttle:6,1'])
        ->name('verification.send');
});

/*
|--------------------------------------------------------------------------
| Authenticated Routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'verified'])->group(function () {

    /*
    |--------------------------------------------------------------------------
    | Profile Completion
    |--------------------------------------------------------------------------
    */
    Route::get('/complete-profile', [ProfileController::class, 'complete'])->name('profile.complete');
    Route::post('/complete-profile', [ProfileController::class, 'storeComplete'])->name('profile.complete.store');

    /*
    |--------------------------------------------------------------------------
    | Profile Routes
    |--------------------------------------------------------------------------
    */
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::get('/profile/edit', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/toggle-visibility', [ProfileController::class, 'toggleVisibility'])->name('profile.toggle-visibility');
    Route::post('/profile/pin/{progress}', [ProfileController::class, 'pin'])->name('profile.pin');

    // Leave Impersonation
    Route::post('/leave-impersonation', function () {
        if (session()->has('impersonate_original_id') && \App\Support\Portals::on()) {
            return app(\App\Http\Controllers\Auth\PortalDoorController::class)->leave(request()); // the admin is still signed in at their own address
        }
        if (session()->has('impersonate_original_id')) {
            $originalId = session()->pull('impersonate_original_id');
            $admin = \App\Models\User::find($originalId);
            $viewed = auth()->user();

            if ($admin) {
                auth()->login($admin);
                // Back to the fellow's page the admin came from.
                return ($viewed && $viewed->hasRole('fellow')
                    ? redirect()->route('admin.fellows.show', $viewed)
                    : redirect()->route('admin.fellows.index'))->with('success', 'Left impersonation successfully.');
            }
        }
        return redirect()->route('dashboard');
    })->name('leave-impersonation')->withoutMiddleware('verified');

    // Notifications (the bell shows the latest five) and pop-up messages from the team
    Route::get('/notifications', [\App\Http\Controllers\NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/{notification}/open', [\App\Http\Controllers\NotificationController::class, 'open'])->name('notifications.open');
    Route::post('/notifications/read-all', [\App\Http\Controllers\NotificationController::class, 'readAll'])->name('notifications.mark-all-read');
    Route::post('/messages/{recipient}/acknowledge', [\App\Http\Controllers\AnnouncementController::class, 'acknowledge'])->name('announcements.acknowledge')->middleware('throttle:60,1');
    Route::post('/portal/look', [\App\Http\Controllers\Fellow\PortalController::class, 'look'])->name('portal.look')->middleware(['role:fellow', 'throttle:60,1,portal-look']); // dark or light, also while the lessons are closed

    // The activity bubble of a fellow (App\Services\Bubble)
    Route::middleware(['role:fellow', 'profile.complete', 'internship.approved'])->prefix('bubble')->name('bubble.')->controller(\App\Http\Controllers\Fellow\BubbleController::class)->group(function () {
        Route::get('/', 'index')->name('index')->middleware('throttle:60,1,bubble');
        Route::get('/cards', 'cards')->name('cards')->middleware('throttle:30,1,bubble-cards');
        Route::post('/away', 'away')->name('away')->middleware('throttle:60,1,bubble-away');
        Route::post('/seen', 'seen')->name('seen')->middleware('throttle:60,1,bubble-seen');
        Route::post('/answers/{help}/thanks', 'thanks')->name('thanks')->middleware('throttle:20,1,bubble-thanks');
    });

    /*
    |--------------------------------------------------------------------------
    | Fellow Onboarding Routes (outside profile.complete middleware)
    |--------------------------------------------------------------------------
    */
    Route::middleware('role:fellow')->prefix('onboarding')->name('fellow.onboarding')->group(function () {
        Route::get('/', [OnboardingController::class, 'index']);
        Route::post('/fellow-type', [OnboardingController::class, 'saveFellowType'])->name('.save-type');
        Route::post('/internship-details', [OnboardingController::class, 'saveInternshipDetails'])->name('.save-internship');
        Route::post('/profile', [OnboardingController::class, 'saveProfile'])->name('.save-profile');
        Route::post('/goals', [OnboardingController::class, 'saveGoals'])->name('.save-goals');
        Route::post('/complete', [OnboardingController::class, 'complete'])->name('.complete');
    });

    /*
    |--------------------------------------------------------------------------
    | Fellow Internship Attestation (outside internship.approved: a completed
    | intern is locked out of the portal but must still collect the attestation)
    |--------------------------------------------------------------------------
    */
    Route::middleware('role:fellow')->prefix('my-attestation')->name('fellow.attestation.')->group(function () {
        Route::get('/', [FellowAttestationController::class, 'show'])->name('show');
        Route::get('/download', [FellowAttestationController::class, 'download'])->name('download');
    });

    /*
    |--------------------------------------------------------------------------
    | Fellow Routes
    |--------------------------------------------------------------------------
    */
    Route::middleware(['role:fellow', 'profile.complete', 'internship.approved', 'active.track'])->group(function () {
        
        // Dashboard
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/today/next', [DashboardController::class, 'nextTask'])->name('today.next');
        Route::get('/portal/lessons', [\App\Http\Controllers\Fellow\PortalController::class, 'lessons'])->name('portal.lessons')->middleware('throttle:30,1,portal-lessons');
        Route::post('/portal/welcome', [\App\Http\Controllers\Fellow\PortalController::class, 'welcomed'])->name('portal.welcomed')->middleware('throttle:10,1,portal-welcome');
        Route::post('/portal/whatsapp', [\App\Http\Controllers\Fellow\WhatsAppChoiceController::class, 'store'])->name('portal.whatsapp')->middleware('throttle:20,1');
        Route::post('/push/devices', [\App\Http\Controllers\PushController::class, 'store'])->name('push.store');
        Route::post('/push/devices/remove', [\App\Http\Controllers\PushController::class, 'destroy'])->name('push.destroy');
        Route::get('/dashboard/stats', [DashboardController::class, 'stats'])->name('dashboard.stats');
        // Older pages that became part of another one: their links in notifications and bookmarks still work.
        Route::get('/dashboard/score-breakdown', fn () => redirect()->route('growth.index'))->name('dashboard.score-breakdown');
        Route::get('/dashboard/track-comparison', fn () => redirect()->route('tracks.index'))->name('dashboard.track-comparison');

        // Work logged before the curriculum existed: fellows can look back at it. New work goes in a lesson, a talk in Presentations.
        Route::get('/activities', [ActivityController::class, 'index'])->name('activities.index');
        Route::get('/activities/create', fn () => redirect()->route('presentations.create'))->name('activities.create');
        Route::get('/activities/{activity}', [ActivityController::class, 'show'])->name('activities.show');

        // Interviews - Static routes MUST come before resource/parameterized routes
        // Practice: same engine and room, the fellow's own track and chapter; never counts.
        Route::post('/interviews/practice', [InterviewController::class, 'practice'])->name('interviews.practice')->middleware(['throttle:10,1', \App\Http\Middleware\EnsureNoPenaltyHold::class]);
        Route::get('/interviews/practice/start', [InterviewController::class, 'practiceLegacy'])->name('interviews.practice.legacy');

        // The live voice interview (text-to-speech) was retired: interviewers reply in text only.
        Route::match(['get', 'post'], '/interviews/live/{any?}', fn () => redirect()->route('interviews.index')->with('info', 'The live voice interview was replaced by the new interview room: the interviewer writes, you answer out loud.'))
            ->where('any', '.*')->name('interviews.live.retired');

        Route::get('/interviews', [InterviewController::class, 'index'])->name('interviews.index');
        Route::get('/interviews/create', [InterviewController::class, 'create'])->name('interviews.create');
        Route::get('/interviews/{interview}', [InterviewController::class, 'show'])->name('interviews.show');
        Route::post('/interviews/{interview}/start', [InterviewController::class, 'start'])->name('interviews.start')->middleware(\App\Http\Middleware\EnsureNoPenaltyHold::class);
        Route::post('/interviews/{interview}/cancel', [InterviewController::class, 'cancel'])->name('interviews.cancel');
        Route::get('/interviews/{interview}/ai-room', [InterviewController::class, 'aiRoom'])->name('interviews.ai-room');
        Route::match(['get', 'post'], '/interviews/{interview}/live/{any?}', fn ($interview) => redirect()->route('interviews.index')->with('info', 'The live voice interview was replaced by the new interview room.'))
            ->where('any', '.*')->name('interviews.live.retired-room');

        // The interview room (AI): one question at a time from the server.
        Route::get('/interviews/{interview}/room', [\App\Http\Controllers\InterviewRoomController::class, 'room'])->name('interviews.room');
        Route::post('/interviews/{interview}/begin', [\App\Http\Controllers\InterviewRoomController::class, 'begin'])->name('interviews.begin')->middleware(['throttle:10,1', \App\Http\Middleware\EnsureNoPenaltyHold::class]);
        Route::get('/interviews/{interview}/state', [\App\Http\Controllers\InterviewRoomController::class, 'state'])->name('interviews.state')->middleware('throttle:60,1');
        Route::post('/interviews/{interview}/answer', [\App\Http\Controllers\InterviewRoomController::class, 'answer'])->name('interviews.answer')->middleware('throttle:30,1');
        Route::post('/interviews/{interview}/transcribe', [\App\Http\Controllers\InterviewRoomController::class, 'transcribe'])->name('interviews.transcribe')->middleware('throttle:20,1');
        Route::post('/interviews/{interview}/events', [\App\Http\Controllers\InterviewRoomController::class, 'events'])->name('interviews.events')->middleware('throttle:60,1');
        Route::post('/interviews/{interview}/finish', [\App\Http\Controllers\InterviewRoomController::class, 'finish'])->name('interviews.finish')->middleware('throttle:10,1');
        Route::get('/interviews/{interview}/score-status', [\App\Http\Controllers\InterviewRoomController::class, 'scoreStatus'])->name('interviews.score-status')->middleware('throttle:60,1');

        // Weekly Progress
        // The weekly check-in asked for what the portal already knows: the weekly bar shows it.
        Route::get('/weekly-progress', fn () => redirect()->route('standing.show'))->name('weekly-progress.index');
        Route::get('/weekly-progress/submit', fn () => redirect()->route('standing.show'))->name('weekly-progress.submit');

        // Track selection
        // Track selection & switching
        Route::get('/tracks', [\App\Http\Controllers\TrackController::class, 'index'])->name('tracks.index');
        Route::get('/tracks/select', [\App\Http\Controllers\TrackController::class, 'index'])->name('tracks.select');
        Route::post('/tracks/enroll', [\App\Http\Controllers\TrackController::class, 'enroll'])->name('tracks.enroll');
        Route::post('/tracks/switch-primary', [\App\Http\Controllers\TrackController::class, 'switchPrimary'])->name('tracks.switch-primary');
        Route::post('/tracks/switch-active', [\App\Http\Controllers\TrackController::class, 'switchActive'])->name('tracks.switch-active');

        // ==============================================
        // Curriculum System (Structured Track Activities)
        // ==============================================
        Route::prefix('curriculum')->name('curriculum.')->group(function () {
            Route::get('/', [FellowCurriculumController::class, 'index'])->name('index');
            Route::get('/{track}', [FellowCurriculumController::class, 'track'])->name('track')->where('track', '[0-9a-f\-]{36}');

            Route::get('/key-words', [FellowCurriculumController::class, 'keyWords'])->name('key-words');
            Route::get('/pathway', [\App\Http\Controllers\Fellow\PathwayController::class, 'show'])->name('pathway');
            Route::post('/squads/{squad}/repo', [FellowCurriculumController::class, 'squadRepo'])->name('squad.repo')->middleware('throttle:10,1,squad');
            Route::post('/pathway', [\App\Http\Controllers\Fellow\PathwayController::class, 'store'])->name('pathway.store')->middleware('throttle:10,1,pathway');

            // Track orientation ("Chapter 0")
            Route::get('/orientation', [\App\Http\Controllers\Fellow\OrientationController::class, 'show'])->name('orientation');
            Route::post('/orientation/section', [\App\Http\Controllers\Fellow\OrientationController::class, 'section'])->name('orientation.section')->middleware('throttle:60,1,orientation');
            Route::post('/orientation/quiz', [\App\Http\Controllers\Fellow\OrientationController::class, 'quiz'])->name('orientation.quiz')->middleware('throttle:20,1');
            Route::post('/orientation/complete', [\App\Http\Controllers\Fellow\OrientationController::class, 'complete'])->name('orientation.complete')->middleware('throttle:10,1');
            Route::post('/orientation/letter', [\App\Http\Controllers\Fellow\OrientationController::class, 'letter'])->name('orientation.letter')->middleware('throttle:10,1');

            // Interactive lessons
            Route::post('/activities/{activity}/steps', [\App\Http\Controllers\Fellow\LessonController::class, 'step'])->name('activity.steps')->middleware('throttle:120,1,steps');
            Route::post('/activities/{activity}/answers', [\App\Http\Controllers\Fellow\LessonController::class, 'answer'])->name('activity.answer')->middleware('throttle:120,1,answers');
            Route::post('/quick-checks/{card}', [\App\Http\Controllers\Fellow\LessonController::class, 'quickCheck'])->name('quick-check')->middleware('throttle:30,1,quick-check');
            Route::post('/progress/{progress}/precheck', [\App\Http\Controllers\Fellow\LessonController::class, 'precheck'])->name('precheck')->middleware('throttle:5,1,precheck');
            Route::post('/progress/{progress}/video-check', [\App\Http\Controllers\Fellow\LessonController::class, 'videoCheck'])->name('video-check')->middleware('throttle:20,1,video-check');
            Route::post('/progress/{progress}/contract-check', [\App\Http\Controllers\Fellow\LessonController::class, 'contractCheck'])->name('contract-check')->middleware('throttle:6,1,contract-check');
            Route::post('/progress/{progress}/lab-answer', [\App\Http\Controllers\Fellow\LessonController::class, 'labAnswer'])->name('lab-answer')->middleware('throttle:20,1,lab-answer');
            Route::get('/progress/{progress}/contract-check/{token}', [\App\Http\Controllers\Fellow\LessonController::class, 'contractResult'])->name('contract-check.result')->middleware('throttle:60,1,contract-poll')->where('token', '[0-9a-f-]{36}');
            Route::post('/progress/{progress}/unity-check', [\App\Http\Controllers\Fellow\LessonController::class, 'unityCheck'])->name('unity-check')->middleware('throttle:6,1,unity-check');

            // The guided workshop of a lesson
            Route::get('/activities/{activity}/workshop', [\App\Http\Controllers\Fellow\WorkshopController::class, 'show'])->name('activity.workshop');
            Route::post('/activities/{activity}/workshop', [\App\Http\Controllers\Fellow\WorkshopController::class, 'save'])->name('activity.workshop.save')->middleware('throttle:60,1,workshop');

            // Activity interactions
            Route::get('/activities/{activity}', [FellowCurriculumController::class, 'showActivity'])->name('activity.show');
            Route::post('/activities/{activity}/start', [FellowCurriculumController::class, 'startActivity'])->name('activity.start')->middleware(\App\Http\Middleware\EnsureNoPenaltyHold::class);
            Route::post('/activities/{activity}/interview', [FellowCurriculumController::class, 'launchInterview'])->name('activity.interview')->middleware(\App\Http\Middleware\EnsureNoPenaltyHold::class);
            Route::post('/activities/{activity}/explain', [\App\Http\Controllers\Fellow\ExplainBackController::class, 'store'])->name('activity.explain')->middleware('throttle:6,1');
            Route::post('/activities/{activity}/talk/transcribe', [\App\Http\Controllers\Fellow\LessonTalkController::class, 'transcribe'])->name('activity.talk.transcribe')->middleware('throttle:12,1,speak-audio');
            Route::post('/activities/{activity}/talk', [\App\Http\Controllers\Fellow\LessonTalkController::class, 'store'])->name('activity.talk')->middleware('throttle:8,1,speak');
            Route::post('/activities/{activity}/feedback', [\App\Http\Controllers\Fellow\LessonFeedbackController::class, 'store'])->name('activity.feedback')->middleware('throttle:20,1');

            // Files attached to the fellow's own submissions
            Route::get('/submissions/{kind}/{id}/files/{index}', [\App\Http\Controllers\SubmissionFileController::class, 'show'])->name('evidence.file')
                ->where(['kind' => 'progress|update', 'index' => '[0-4]']);

            // Submission
            Route::get('/progress/{progress}/submit', [FellowCurriculumController::class, 'submitForm'])->name('submit.form')->middleware(\App\Http\Middleware\EnsureNoPenaltyHold::class);
            Route::post('/progress/{progress}/submit', [FellowCurriculumController::class, 'submit'])->name('submit')->middleware(\App\Http\Middleware\EnsureNoPenaltyHold::class);

            // Peer review
            Route::get('/peer-review/{progress}', [FellowCurriculumController::class, 'peerReviewForm'])->name('peer-review.form');
            Route::post('/peer-review/{progress}', [FellowCurriculumController::class, 'peerReviewSubmit'])->name('peer-review.submit');

            // Badges
            Route::get('/badges', [FellowCurriculumController::class, 'badges'])->name('badges');
            Route::post('/badges/{badge}/share', [FellowCurriculumController::class, 'shareBadge'])->name('badges.share');
        });

        // Weekly bar, Base Camp, typing, Ask a human
        Route::get('/my-standing', [\App\Http\Controllers\Fellow\StandingController::class, 'show'])->name('standing.show');
        Route::prefix('base-camp')->name('base-camp.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Fellow\BaseCampController::class, 'index'])->name('index');
            Route::get('/check', [\App\Http\Controllers\Fellow\BaseCampController::class, 'check'])->name('check');
            Route::get('/{area}/lessons/{lesson}', [\App\Http\Controllers\Fellow\BaseCampController::class, 'lesson'])->name('lesson');
            Route::get('/{area}/test', [\App\Http\Controllers\Fellow\BaseCampController::class, 'test'])->name('test');
            Route::post('/{area}/{kind}/{lesson?}', [\App\Http\Controllers\Fellow\BaseCampController::class, 'submit'])->name('submit')->middleware('throttle:30,1,base-camp');
        });
        Route::prefix('typing')->name('typing.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Fellow\TypingController::class, 'index'])->name('index');
            Route::get('/arena', [\App\Http\Controllers\Fellow\TypingArenaController::class, 'index'])->name('arena');
            Route::post('/arena/join', [\App\Http\Controllers\Fellow\TypingArenaController::class, 'join'])->name('arena.join')->middleware(['throttle:20,1,arena-join', \App\Http\Middleware\EnsureNoPenaltyHold::class]);
            Route::get('/arena/races/{race}', [\App\Http\Controllers\Fellow\TypingArenaController::class, 'state'])->name('arena.state')->middleware('throttle:200,1,arena-state');
            Route::post('/arena/races/{race}/progress', [\App\Http\Controllers\Fellow\TypingArenaController::class, 'progress'])->name('arena.progress')->middleware(['throttle:240,1,arena-progress', \App\Http\Middleware\EnsureNoPenaltyHold::class]);
            Route::post('/sessions', [\App\Http\Controllers\Fellow\TypingController::class, 'save'])->name('save')->middleware('throttle:30,1,typing-save');
            Route::get('/{mode}/{lesson?}', [\App\Http\Controllers\Fellow\TypingController::class, 'practice'])->name('practice')->where('mode', 'lesson|test|drill');
        });
        // Job Market: what employers ask for, readiness, job advert checks, hiring loop, mock offer
        Route::get('/job-market', [\App\Http\Controllers\Fellow\CareerController::class, 'index'])->name('career.index');
        Route::post('/job-market/role', [\App\Http\Controllers\Fellow\CareerController::class, 'role'])->name('career.role');
        Route::post('/job-market/advert', [\App\Http\Controllers\Fellow\CareerController::class, 'advert'])->name('career.advert')->middleware('throttle:6,1,job-advert');
        Route::get('/job-market/offer', [\App\Http\Controllers\Fellow\CareerController::class, 'offer'])->name('career.offer');
        Route::post('/curriculum/activities/{activity}/stakeholder', [\App\Http\Controllers\Fellow\CareerController::class, 'stakeholder'])->name('curriculum.activity.stakeholder')->middleware('throttle:10,1,stakeholder');
        Route::get('/help', [\App\Http\Controllers\Fellow\HelpRequestController::class, 'index'])->name('help.index');
        Route::post('/help', [\App\Http\Controllers\Fellow\HelpRequestController::class, 'store'])->name('help.store')->middleware('throttle:6,1');

        // Track community feed
        Route::get('/community', [\App\Http\Controllers\Fellow\CommunityController::class, 'index'])->name('community.index');
        Route::post('/community/visibility', [\App\Http\Controllers\Fellow\CommunityController::class, 'visibility'])->name('community.visibility');
        Route::post('/community/{event}/kudos', [\App\Http\Controllers\Fellow\CommunityController::class, 'kudos'])->name('community.kudos')->middleware('throttle:60,1');

        // AI track mentor
        Route::get('/ai-mentor', [\App\Http\Controllers\Fellow\MentorController::class, 'index'])->name('ai-mentor.index');
        Route::get('/ai-mentor/history', [\App\Http\Controllers\Fellow\MentorController::class, 'history'])->name('ai-mentor.history');
        Route::post('/ai-mentor/ask', [\App\Http\Controllers\Fellow\MentorController::class, 'ask'])->name('ai-mentor.ask')->middleware('throttle:8,1');

        // Employer mini-briefs
        Route::get('/briefs', [\App\Http\Controllers\Fellow\BriefController::class, 'index'])->name('briefs.index');
        Route::get('/briefs/{brief}', [\App\Http\Controllers\Fellow\BriefController::class, 'show'])->name('briefs.show');
        Route::post('/briefs/{brief}', [\App\Http\Controllers\Fellow\BriefController::class, 'submit'])->name('briefs.submit')->middleware(['throttle:10,1', \App\Http\Middleware\EnsureNoPenaltyHold::class]);

        // Data Detective weekly cases
        Route::get('/detective', [\App\Http\Controllers\Fellow\DetectiveController::class, 'index'])->name('detective.index');
        Route::get('/detective/{case}', [\App\Http\Controllers\Fellow\DetectiveController::class, 'show'])->name('detective.show');
        Route::post('/detective/{case}/answer', [\App\Http\Controllers\Fellow\DetectiveController::class, 'answer'])->name('detective.answer')->middleware('throttle:30,1');
        Route::post('/detective/{case}/reveal', [\App\Http\Controllers\Fellow\DetectiveController::class, 'reveal'])->name('detective.reveal')->middleware('throttle:10,1');

        // Daily flash review (spaced repetition)
        Route::get('/daily-review', [\App\Http\Controllers\Fellow\FlashReviewController::class, 'index'])->name('flash-review.index');
        Route::post('/daily-review/{card}/answer', [\App\Http\Controllers\Fellow\FlashReviewController::class, 'answer'])->name('flash-review.answer')->middleware('throttle:30,1');

        // My growth: level, what changed, how to step up
        Route::get('/my-growth', [\App\Http\Controllers\Fellow\GrowthController::class, 'index'])->name('growth.index');
        Route::post('/my-growth/goal', [\App\Http\Controllers\Fellow\GrowthController::class, 'goal'])->name('growth.goal')->middleware('throttle:20,1');

        // Speak like a pro: professional language (words, checks, spoken workplace moments, growth)
        Route::prefix('speak')->name('language.')->controller(\App\Http\Controllers\Fellow\LanguageController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/guide', 'guide')->name('guide');
            Route::get('/words', 'words')->name('words');
            Route::get('/practice', 'practice')->name('practice');
            Route::post('/practice/{question}', 'answer')->name('practice.answer')->middleware('throttle:40,1,words');
            Route::get('/check/{chapter}', 'check')->name('check')->whereNumber('chapter');
            Route::post('/checks/{check}', 'submitCheck')->name('check.submit')->middleware('throttle:20,1,checks');
            Route::get('/checks/{check}', 'checkResult')->name('check.result');
            Route::get('/moment/{chapter}', 'moment')->name('moment')->whereNumber('chapter');
            Route::post('/moment/{chapter}/transcribe', 'transcribe')->name('transcribe')->whereNumber('chapter')->middleware('throttle:12,1,speak-audio');
            Route::post('/moment/{chapter}', 'rate')->name('rate')->whereNumber('chapter')->middleware('throttle:8,1,speak');
        });

        // IKS Kickstart Rounds: ranked rounds on any day (download your input, upload output + code before the timer ends)
        Route::prefix('rounds')->name('rounds.')->controller(\App\Http\Controllers\Fellow\KickstartController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/guide', 'guide')->name('guide');
            Route::get('/attempts/{attempt}/input', 'download')->name('download');
            Route::post('/attempts/{attempt}/submit', 'submit')->name('submit')->middleware('throttle:30,1');
            Route::get('/{round}', 'show')->name('show');
            Route::post('/{round}/register', 'register')->name('register')->middleware('throttle:10,1');
            Route::get('/{round}/calendar', 'calendar')->name('calendar');
            Route::get('/{round}/sample/{problem}', 'sample')->name('sample');
            Route::post('/{round}/sets/{set}/start', 'start')->name('start')->middleware('throttle:30,1');
        });

        // Practice Lab (self-checking challenges; XP is separate from Career Capital)
        Route::get('/practice', [\App\Http\Controllers\Fellow\PracticeController::class, 'index'])->name('practice.index');
        Route::get('/practice/{challenge}', [\App\Http\Controllers\Fellow\PracticeController::class, 'show'])->name('practice.show');
        Route::post('/practice/{challenge}/check', [\App\Http\Controllers\Fellow\PracticeController::class, 'check'])->name('practice.check')->middleware('throttle:40,1');
        Route::post('/practice/{challenge}/reveal', [\App\Http\Controllers\Fellow\PracticeController::class, 'reveal'])->name('practice.reveal')->middleware('throttle:20,1');

        // Presentations (demos, workshops, talks) reviewed by the I-NNOVA team
        Route::get('/presentations', [\App\Http\Controllers\Fellow\PresentationController::class, 'index'])->name('presentations.index');
        Route::get('/presentations/create', [\App\Http\Controllers\Fellow\PresentationController::class, 'create'])->name('presentations.create');
        Route::post('/presentations', [\App\Http\Controllers\Fellow\PresentationController::class, 'store'])->name('presentations.store')->middleware(['throttle:10,1', \App\Http\Middleware\EnsureNoPenaltyHold::class]);
        Route::get('/presentations/{presentation}', [\App\Http\Controllers\Fellow\PresentationController::class, 'show'])->name('presentations.show');
        Route::get('/presentations/{presentation}/edit', [\App\Http\Controllers\Fellow\PresentationController::class, 'edit'])->name('presentations.edit');
        Route::put('/presentations/{presentation}', [\App\Http\Controllers\Fellow\PresentationController::class, 'update'])->name('presentations.update');
        Route::get('/presentations/{presentation}/files/{index}', [\App\Http\Controllers\Fellow\PresentationController::class, 'file'])->name('presentations.file')->whereNumber('index');

        // Fellow Fees
        Route::get('/fees', [FellowFeeController::class, 'index'])->name('fees.index');
        Route::get('/fees/{fee}', [FellowFeeController::class, 'show'])->name('fees.show');
        Route::get('/fees/{fee}/upload', [FellowFeeController::class, 'uploadForm'])->name('fees.upload');
        Route::post('/fees/{fee}/upload', [FellowFeeController::class, 'uploadStore'])->name('fees.upload.store');
        Route::get('/fees/payments/{payment}/receipt', [FellowFeeController::class, 'downloadReceipt'])->name('fees.receipt');
        // Online Mobile Money payment (Fapshi)
        Route::post('/fees/{fee}/pay-online', [\App\Http\Controllers\Payment\FapshiController::class, 'initiate'])->name('fees.online.pay')->middleware('throttle:10,1');
        Route::get('/fees/online/return/{transaction}', [\App\Http\Controllers\Payment\FapshiController::class, 'return'])->name('fees.online.return')->middleware('throttle:20,1');

        // Attendance Tracking
        Route::get('/attendance', [\App\Http\Controllers\Fellow\AttendanceController::class, 'index'])->name('attendance.index');
        Route::post('/attendance/clock-in', [\App\Http\Controllers\Fellow\AttendanceController::class, 'clockIn'])->name('attendance.clock-in');
        Route::post('/attendance/clock-out', [\App\Http\Controllers\Fellow\AttendanceController::class, 'clockOut'])->name('attendance.clock-out');

        // Mentorship Pod
        Route::get('/mentorship-pod', [\App\Http\Controllers\Fellow\MentorshipPodController::class, 'show'])->name('mentorship-pod.show');
        Route::patch('/mentorship-pod/branding', [\App\Http\Controllers\Fellow\MentorshipPodController::class, 'updateBranding'])->name('mentorship-pod.branding');
    });

    /*
    |--------------------------------------------------------------------------
    | Recruiter Routes
    |--------------------------------------------------------------------------
    */
    Route::middleware('role:recruiter')->prefix('recruiter')->name('recruiter.')->group(function () {
        
        Route::get('/dashboard', [RecruiterController::class, 'dashboard'])->name('dashboard');
        Route::get('/onboarding', [RecruiterController::class, 'onboarding'])->name('onboarding');
        
        // Routes requiring active subscription
        Route::middleware('subscription.active')->group(function () {
            // Marketplace
            Route::get('/marketplace', [RecruiterController::class, 'marketplace'])->name('marketplace.index');
            Route::get('/talent/{user}', [RecruiterController::class, 'viewProfile'])->name('talent.show');
            Route::post('/talent/{user}/shortlist', [RecruiterController::class, 'addToShortlist'])->name('talent.shortlist');
            Route::delete('/talent/{user}/shortlist', [RecruiterController::class, 'removeFromShortlist'])->name('talent.unshortlist');
            Route::post('/talent/{user}/contact', [RecruiterController::class, 'contact'])->name('talent.contact');
            
            Route::get('/shortlist', [RecruiterController::class, 'shortlist'])->name('shortlist.index');
            Route::get('/briefs', \App\Http\Controllers\RecruiterBriefController::class)->name('briefs.index');
        });
        
        // Subscription (accessible without active subscription so recruiters can subscribe/upgrade)
        Route::get('/subscription', [RecruiterController::class, 'subscriptionIndex'])->name('subscription.index');
        Route::post('/subscription/trial', [RecruiterController::class, 'startTrial'])->name('subscription.trial');
        Route::post('/subscription/subscribe', [RecruiterController::class, 'subscribe'])->name('subscription.subscribe');
        Route::post('/subscription/upgrade', [RecruiterController::class, 'upgrade'])->name('subscription.upgrade');
        Route::post('/subscription/cancel', [RecruiterController::class, 'cancelSubscription'])->name('subscription.cancel');
        Route::post('/subscription/request/cancel', [RecruiterController::class, 'cancelRequest'])->name('subscription.cancel-request');
    });

    /*
    |--------------------------------------------------------------------------
    | Mentor Routes
    |--------------------------------------------------------------------------
    */
    Route::middleware('role:mentor')->prefix('mentor')->name('mentor.')->group(function () {
        Route::get('/dashboard', [\App\Http\Controllers\MentorController::class, 'dashboard'])->name('dashboard');
        
        Route::get('/interviews', [\App\Http\Controllers\MentorController::class, 'interviews'])->name('interviews');
        Route::get('/interviews/{interview}', [\App\Http\Controllers\MentorController::class, 'reviewInterview'])->name('interviews.review');
        Route::post('/interviews/{interview}/complete', [\App\Http\Controllers\MentorController::class, 'completeInterview'])->name('interviews.complete');
        
        Route::get('/availability', [\App\Http\Controllers\MentorController::class, 'availability'])->name('availability');
        Route::post('/availability', [\App\Http\Controllers\MentorController::class, 'updateAvailability'])->name('availability.update');
        
        Route::get('/profile', [\App\Http\Controllers\MentorController::class, 'profile'])->name('profile');
    });

    /*
    |--------------------------------------------------------------------------
    | Client readiness programmes (e.g. the E-Ride launch). Open to members of the
    | programme (client accounts, fellows who test) and to admins.
    |--------------------------------------------------------------------------
    */
    Route::prefix('readiness')->name('readiness.')->controller(\App\Http\Controllers\ReadinessController::class)->group(function () {
        Route::get('/', 'home')->name('home');
        Route::get('/password', 'passwordForm')->name('password');
        Route::post('/password', 'updatePassword')->middleware('throttle:10,1')->name('password.update');
        Route::get('/{programme}/overview', 'overview')->name('overview');
        Route::post('/{programme}/components/{component}', 'updateComponent')->name('components.update');
        Route::post('/{programme}/milestones/{milestone}', 'updateMilestone')->name('milestones.update');
        Route::get('/{programme}/modules/{module}', 'module')->name('module');
        Route::post('/{programme}/modules/{module}/read', 'read')->name('module.read');
        Route::post('/{programme}/modules/{module}/quiz', 'quiz')->middleware('throttle:30,1')->name('module.quiz');
        Route::post('/{programme}/checklist/{item}', 'check')->middleware('throttle:30,1')->name('check');
        Route::get('/{programme}/review', 'review')->name('review');
        Route::post('/{programme}/checks/{check}/review', 'reviewCheck')->name('check.review');
        Route::get('/{programme}/testing', 'testing')->name('testing');
        Route::post('/{programme}/testing/{app}/join', 'join')->name('testing.join');
        Route::post('/{programme}/testing/{app}/leave', 'leave')->name('testing.leave');
        Route::post('/{programme}/testing/tasks/{task}', 'run')->middleware('throttle:30,1')->name('testing.run');
        Route::post('/{programme}/payments', 'payment')->middleware('throttle:20,1')->name('payments.store');
        Route::get('/{programme}/payments', 'payments')->name('payments');
        Route::post('/{programme}/payments/{payment}/refund', 'refund')->name('payments.refund');
        Route::get('/{programme}/reports', 'reports')->name('reports.index');
        Route::get('/{programme}/reports/new', 'createReport')->name('reports.create');
        Route::post('/{programme}/reports', 'storeReport')->middleware('throttle:20,1')->name('reports.store');
        Route::get('/{programme}/reports/{report}', 'showReport')->name('reports.show');
        Route::post('/{programme}/reports/{report}', 'updateReport')->middleware('throttle:30,1')->name('reports.update');
        Route::get('/{programme}/dashboard', 'dashboard')->name('dashboard');
        Route::get('/{programme}/sign-off', 'signoff')->name('signoff');
        Route::post('/{programme}/sign-off', 'sign')->name('sign');
        Route::get('/{programme}/results.pdf', 'results')->name('results');
        Route::get('/{programme}/file/{path}', 'file')->where('path', '.*')->name('file');
        Route::get('/{programme}/asset/{path}', 'asset')->where('path', '.*')->name('asset');
    });

    /*
    |--------------------------------------------------------------------------
    | Admin Routes
    |--------------------------------------------------------------------------
    */
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        
        // Redirect /admin to /admin/dashboard
        Route::get('/', fn () => redirect()->route('admin.dashboard'));
        
        Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');

        // Client readiness programmes (E-Ride launch etc.)
        Route::prefix('readiness')->name('readiness.')->controller(\App\Http\Controllers\Admin\ReadinessAdminController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/{programme}', 'show')->name('show');
            Route::put('/{programme}', 'update')->name('update');
            Route::post('/{programme}/members', 'addMember')->name('members.store');
            Route::post('/{programme}/members/many', 'addMany')->name('members.many');
            Route::put('/{programme}/members/{member}', 'updateMember')->name('members.update');
            Route::post('/{programme}/members/{member}/password', 'resetPassword')->name('members.password');
            Route::post('/{programme}/testers/{tester}/confirm', 'confirmTester')->name('testers.confirm');
            Route::put('/{programme}/apps/{app}', 'updateApp')->name('apps.update');
        });
        
        // User & Role Management
        Route::resource('users', \App\Http\Controllers\Admin\UserController::class)->except(['show']);
        Route::resource('roles', \App\Http\Controllers\Admin\RoleController::class)->only(['index', 'edit', 'update']);
        
        // Activity Queue
        Route::get('/activities', [AdminController::class, 'activityQueue'])->name('activities.queue');
        Route::get('/activities/{activity}/review', [AdminController::class, 'reviewActivity'])->name('activities.review');
        Route::patch('/activities/{activity}', [AdminController::class, 'updateActivityReview'])->name('activities.update');
        Route::post('/activities/{activity}/approve', [AdminController::class, 'approveActivity'])->name('activities.approve');
        Route::post('/activities/{activity}/reject', [AdminController::class, 'rejectActivity'])->name('activities.reject');
        Route::post('/activities/{activity}/revision', [AdminController::class, 'needsRevision'])->name('activities.revision');
        
        // Fellow Management
        Route::get('/fellows', [AdminController::class, 'fellows'])->name('fellows.index');
        Route::get('/fellows/{user}', [AdminController::class, 'showFellow'])->name('fellows.show');
        
        // Impersonate Fellow
        Route::post('/fellows/{user}/impersonate', function (\App\Models\User $user) {
            if ($user->hasRole('admin')) {
                return redirect()->back()->with('error', 'Cannot impersonate an admin.');
            }
            if (\App\Support\Portals::on()) {
                // The portal has its own address and its own sign-in: a one-time pass opens it as this fellow.
                return redirect()->away(\App\Support\PortalPass::issue(\App\Support\Portals::APP,
                    ['kind' => \App\Support\PortalPass::VIEW_AS, 'user' => $user->id, 'by' => auth()->id(), 'session' => session()->getId()], request()));
            }
            session()->put('impersonate_original_id', auth()->id());
            auth()->login($user);
            return redirect()->route('dashboard')->with('success', 'You are now impersonating ' . $user->name);
        })->name('fellows.impersonate');
        
        Route::post('/fellows/{user}/toggle-status', [AdminController::class, 'toggleFellowStatus'])->name('fellows.toggle-status');
        Route::post('/fellows/{user}/password-link', [\App\Http\Controllers\Admin\PasswordLinkController::class, 'store'])->name('fellows.password-link')->middleware('throttle:20,1');

        // Following fellows up: notes and follow-ups, pop-up messages with read receipts, sanctions
        Route::prefix('rounds')->name('rounds.')->controller(\App\Http\Controllers\Admin\KickstartController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/entries/{entry}/verify', 'verify')->name('verify');
            Route::post('/entries/{entry}/unverify', 'unverify')->name('unverify');
            Route::post('/entries/{entry}/disqualify', 'disqualify')->name('disqualify');
            Route::post('/entries/{entry}/reinstate', 'reinstate')->name('reinstate');
            Route::get('/attempts/{attempt}/source', 'source')->name('source');
            Route::get('/attempts/{attempt}', 'attempt')->name('attempt');
            Route::get('/inputs/{input}/{what}', 'inputFile')->name('input')->whereIn('what', ['input', 'answer']);
            Route::post('/{round}/check', 'check')->name('check');
            Route::get('/{round}', 'show')->name('show');
            Route::put('/{round}', 'update')->name('update');
            Route::post('/{round}/publish', 'publish')->name('publish');
            Route::post('/{round}/unpublish', 'unpublish')->name('unpublish');
            Route::post('/{round}/announce', 'announce')->name('announce');
            Route::post('/{round}/finalize', 'finalize')->name('finalize');
        });

        Route::controller(\App\Http\Controllers\Admin\FollowUpController::class)->group(function () {
            Route::get('/follow-up', 'index')->name('follow-up.index');
            Route::post('/follow-up/messages', 'sendMessage')->name('follow-up.send')->middleware('throttle:20,1');
            Route::get('/follow-up/messages/{announcement}', 'message')->name('follow-up.message');
            Route::post('/fellows/{user}/notes', 'storeNote')->name('fellows.notes.store');
            Route::post('/notes/{note}/done', 'doneNote')->name('notes.done');
            Route::delete('/notes/{note}', 'destroyNote')->name('notes.destroy');
            Route::post('/fellows/{user}/sanctions', 'issueSanction')->name('fellows.sanctions.store');
            Route::post('/sanctions/{sanction}/lift', 'liftSanction')->name('sanctions.lift');
        });

        // Internship Profile Review
        Route::get('/internships', [\App\Http\Controllers\Admin\InternshipController::class, 'index'])->name('internships.index');
        Route::get('/internships/{internship}', [\App\Http\Controllers\Admin\InternshipController::class, 'show'])->name('internships.show');
        Route::get('/internships/{internship}/letter/preview', [\App\Http\Controllers\Admin\InternshipController::class, 'previewLetter'])->name('internships.letter.preview');
        Route::get('/internships/{internship}/letter', [\App\Http\Controllers\Admin\InternshipController::class, 'downloadLetter'])->name('internships.letter');
        Route::post('/internships/{internship}/approve', [\App\Http\Controllers\Admin\InternshipController::class, 'approve'])->name('internships.approve');
        Route::post('/internships/{internship}/update-duration', [\App\Http\Controllers\Admin\InternshipController::class, 'updateDuration'])->name('internships.update-duration');
        Route::post('/internships/{internship}/request-changes', [\App\Http\Controllers\Admin\InternshipController::class, 'requestChanges'])->name('internships.request-changes');
        Route::post('/internships/{internship}/reject', [\App\Http\Controllers\Admin\InternshipController::class, 'reject'])->name('internships.reject');

        // Internship Attestations
        Route::get('/attestations', [AdminAttestationController::class, 'index'])->name('attestations.index');
        Route::get('/attestations/settings', [AdminAttestationController::class, 'settings'])->name('attestations.settings');
        Route::post('/attestations/settings', [AdminAttestationController::class, 'updateSettings'])->name('attestations.settings.update');
        Route::get('/attestations/{attestation}', [AdminAttestationController::class, 'show'])->name('attestations.show');
        Route::get('/attestations/{attestation}/preview', [AdminAttestationController::class, 'preview'])->name('attestations.preview');
        Route::get('/attestations/{attestation}/download', [AdminAttestationController::class, 'download'])->name('attestations.download');
        Route::post('/attestations/{attestation}/refresh', [AdminAttestationController::class, 'refresh'])->name('attestations.refresh');
        Route::post('/attestations/{attestation}/issue', [AdminAttestationController::class, 'issue'])->name('attestations.issue');
        Route::post('/attestations/{attestation}/revoke', [AdminAttestationController::class, 'revoke'])->name('attestations.revoke');
        Route::post('/attestations/{attestation}/reissue', [AdminAttestationController::class, 'reissue'])->name('attestations.reissue');

        // Fee Reports
        Route::get('/fees', [AdminFeeController::class, 'index'])->name('fees.index');
        Route::get('/fees/online', [\App\Http\Controllers\Admin\OnlinePaymentController::class, 'index'])->name('fees.online');
        Route::post('/fees/online/{transaction}/check', [\App\Http\Controllers\Admin\OnlinePaymentController::class, 'check'])->name('fees.online.check')->middleware('throttle:20,1');
        Route::get('/fees/create', [AdminFeeController::class, 'create'])->name('fees.create');
        Route::post('/fees', [AdminFeeController::class, 'store'])->name('fees.store');
        Route::get('/fees/{fee}', [AdminFeeController::class, 'show'])->name('fees.show');
        Route::post('/fees/{fee}/payment', [AdminFeeController::class, 'recordPayment'])->name('fees.record-payment');
        Route::post('/fees/{fee}/waive', [AdminFeeController::class, 'waive'])->name('fees.waive');
        Route::post('/fees/{fee}/change-deadline', [AdminFeeController::class, 'changeDeadline'])->name('fees.change-deadline');
        Route::delete('/fees/{fee}', [AdminFeeController::class, 'destroy'])->name('fees.destroy');
        Route::get('/fees/payments/{payment}/receipt', [AdminFeeController::class, 'printReceipt'])->name('fees.receipt');
        Route::get('/fees/fellow/{fellow}/billables', [AdminFeeController::class, 'getFellowBillables'])->name('fees.fellow-billables');

        // Payment Verifications
        Route::get('/payment-verifications', [AdminFeeController::class, 'verifications'])->name('payment-verifications.index');
        Route::get('/payment-verifications/{payment}', [AdminFeeController::class, 'showVerification'])->name('payment-verifications.show');
        Route::post('/payment-verifications/{payment}/approve', [AdminFeeController::class, 'approveVerification'])->name('payment-verifications.approve');
        Route::post('/payment-verifications/{payment}/reject', [AdminFeeController::class, 'rejectVerification'])->name('payment-verifications.reject');
        Route::delete('/payment-verifications/{payment}', [AdminFeeController::class, 'destroyPayment'])->name('payment-verifications.destroy');

        // Attendance Management
        Route::get('/attendance', [\App\Http\Controllers\Admin\AttendanceController::class, 'index'])->name('attendance.index');
        Route::post('/attendance/start', [\App\Http\Controllers\Admin\AttendanceController::class, 'store'])->name('attendance.store');
        Route::get('/attendance/{session}', [\App\Http\Controllers\Admin\AttendanceController::class, 'show'])->name('attendance.show');
        Route::post('/attendance/{session}/close', [\App\Http\Controllers\Admin\AttendanceController::class, 'close'])->name('attendance.close');
        Route::post('/attendance/{session}/records/{record}', [\App\Http\Controllers\Admin\AttendanceController::class, 'updateRecord'])->name('attendance.update-record');
        Route::get('/attendance/{session}/live-data', [\App\Http\Controllers\Admin\AttendanceController::class, 'liveData'])->name('attendance.live-data');

        // Track Enrollment Review
        Route::get('/track-enrollments', [\App\Http\Controllers\Admin\TrackEnrollmentController::class, 'index'])->name('track-enrollments.index');
        Route::get('/track-enrollments/{enrollment}', [\App\Http\Controllers\Admin\TrackEnrollmentController::class, 'show'])->name('track-enrollments.show');
        Route::post('/track-enrollments/{enrollment}/approve', [\App\Http\Controllers\Admin\TrackEnrollmentController::class, 'approve'])->name('track-enrollments.approve');
        Route::post('/track-enrollments/{enrollment}/request-changes', [\App\Http\Controllers\Admin\TrackEnrollmentController::class, 'requestChanges'])->name('track-enrollments.request-changes');
        Route::post('/track-enrollments/{enrollment}/reject', [\App\Http\Controllers\Admin\TrackEnrollmentController::class, 'reject'])->name('track-enrollments.reject');
        
        // Track Management
        Route::get('/tracks', [AdminController::class, 'tracks'])->name('tracks.index');
        Route::get('/tracks/create', [AdminController::class, 'createTrack'])->name('tracks.create');
        Route::post('/tracks', [AdminController::class, 'storeTrack'])->name('tracks.store');
        Route::get('/tracks/{track}/edit', [AdminController::class, 'editTrack'])->name('tracks.edit');
        Route::patch('/tracks/{track}', [AdminController::class, 'updateTrack'])->name('tracks.update');
        Route::delete('/tracks/{track}', [AdminController::class, 'destroyTrack'])->name('tracks.destroy');
        Route::post('/tracks/{track}/toggle', [AdminController::class, 'toggleTrack'])->name('tracks.toggle');
        
        // Recruiter Management
        Route::get('/recruiters', [AdminController::class, 'recruiters'])->name('recruiters.index');
        Route::get('/recruiters/{user}', [AdminController::class, 'showRecruiter'])->name('recruiters.show');
        Route::post('/recruiters/{user}/approve', [AdminController::class, 'approveRecruiter'])->name('recruiters.approve');
        Route::post('/recruiters/{user}/suspend', [AdminController::class, 'suspendRecruiter'])->name('recruiters.suspend');
        Route::post('/recruiters/{user}/activate', [AdminController::class, 'activateRecruiter'])->name('recruiters.activate');

        // Recruiter plan requests awaiting payment confirmation
        Route::get('/subscriptions', [\App\Http\Controllers\Admin\SubscriptionController::class, 'index'])->name('subscriptions.index');
        Route::post('/subscriptions/{subscription}/approve', [\App\Http\Controllers\Admin\SubscriptionController::class, 'approve'])->name('subscriptions.approve');
        Route::post('/subscriptions/{subscription}/reject', [\App\Http\Controllers\Admin\SubscriptionController::class, 'reject'])->name('subscriptions.reject');
        
        // Mentor Management
        Route::get('/mentors', [AdminController::class, 'mentors'])->name('mentors.index');
        Route::get('/mentors/{user}', [AdminController::class, 'showMentor'])->name('mentors.show');
        Route::post('/mentors/{user}/approve', [AdminController::class, 'approveMentor'])->name('mentors.approve');
        Route::post('/mentors/{user}/suspend', [AdminController::class, 'suspendMentor'])->name('mentors.suspend');
        Route::post('/mentors/{user}/activate', [AdminController::class, 'activateMentor'])->name('mentors.activate');
        
        // Interview Management
        Route::get('/interviews', [AdminController::class, 'interviews'])->name('interviews.index');
        Route::get('/interviews/analytics', [AdminController::class, 'interviewAnalytics'])->name('interviews.analytics');
        Route::get('/interviews/export', [AdminController::class, 'exportInterviews'])->name('interviews.export');
        Route::get('/interviews/{interview}', [AdminController::class, 'showInterview'])->name('interviews.show');
        Route::post('/interviews/{interview}/assign-mentor', [AdminController::class, 'assignMentor'])->name('interviews.assign-mentor');
        Route::post('/interviews/{interview}/score', [AdminController::class, 'scoreInterview'])->name('interviews.score');
        Route::post('/interviews/{interview}/rescore', [AdminController::class, 'rescoreInterview'])->name('interviews.rescore');
        Route::post('/interviews/{interview}/cancel', [AdminController::class, 'cancelInterview'])->name('interviews.cancel');
        Route::post('/interviews/{interview}/reschedule', [AdminController::class, 'rescheduleInterview'])->name('interviews.reschedule');
        Route::delete('/interviews/{interview}', [AdminController::class, 'destroyInterview'])->name('interviews.destroy');
        
        // Cohort Management
        Route::get('/cohorts', [AdminController::class, 'cohorts'])->name('cohorts.index');
        Route::get('/cohorts/create', [AdminController::class, 'createCohort'])->name('cohorts.create');
        Route::post('/cohorts', [AdminController::class, 'storeCohort'])->name('cohorts.store');
        Route::get('/cohorts/{cohort}', [AdminController::class, 'showCohort'])->name('cohorts.show');
        Route::get('/cohorts/{cohort}/edit', [AdminController::class, 'editCohort'])->name('cohorts.edit');
        Route::patch('/cohorts/{cohort}', [AdminController::class, 'updateCohort'])->name('cohorts.update');
        Route::delete('/cohorts/{cohort}', [AdminController::class, 'destroyCohort'])->name('cohorts.destroy');
        Route::post('/cohorts/{cohort}/transition', [AdminController::class, 'transitionCohort'])->name('cohorts.transition');
        Route::post('/cohorts/{cohort}/enroll', [AdminController::class, 'enrollFellow'])->name('cohorts.enroll');
        Route::post('/cohorts/{cohort}/enroll-bulk', [AdminController::class, 'bulkEnrollFellows'])->name('cohorts.enroll-bulk');
        Route::post('/cohorts/{cohort}/fellows/{fellow}/remove', [AdminController::class, 'removeFellow'])->name('cohorts.remove-fellow');
        Route::post('/cohorts/{cohort}/fellows/{fellow}/complete', [AdminController::class, 'markFellowCompleted'])->name('cohorts.complete-fellow');
        
        // Program Management (Administrative groupings across all tracks)
        Route::get('/programs', [AdminController::class, 'programs'])->name('programs.index');
        Route::get('/programs/create', [AdminController::class, 'createProgram'])->name('programs.create');
        Route::post('/programs', [AdminController::class, 'storeProgram'])->name('programs.store');
        Route::get('/programs/{program}', [AdminController::class, 'showProgram'])->name('programs.show');
        Route::get('/programs/{program}/edit', [AdminController::class, 'editProgram'])->name('programs.edit');
        Route::patch('/programs/{program}', [AdminController::class, 'updateProgram'])->name('programs.update');
        Route::delete('/programs/{program}', [AdminController::class, 'destroyProgram'])->name('programs.destroy');
        Route::post('/programs/{program}/transition', [AdminController::class, 'transitionProgram'])->name('programs.transition');
        Route::post('/programs/{program}/enroll', [AdminController::class, 'enrollFellowInProgram'])->name('programs.enroll');
        Route::post('/programs/{program}/enroll-bulk', [AdminController::class, 'bulkEnrollFellowsInProgram'])->name('programs.enroll-bulk');
        Route::delete('/programs/{program}/fellows/{fellow}', [AdminController::class, 'removeFellowFromProgram'])->name('programs.remove-fellow');
        Route::post('/programs/{program}/fellows/{fellow}/graduate', [AdminController::class, 'graduateFellowFromProgram'])->name('programs.graduate-fellow');
        Route::post('/programs/{program}/fellows/{fellow}/certificate', [AdminController::class, 'issueCertificateForProgram'])->name('programs.issue-certificate');
        Route::put('/programs/{program}/fellows/{fellow}/outcome', [AdminController::class, 'updateAlumniOutcome'])->name('programs.update-outcome');
        Route::post('/programs/{program}/announce', [AdminController::class, 'sendProgramAnnouncement'])->name('programs.announce');
        Route::get('/programs/{program}/export', [AdminController::class, 'exportProgramFellows'])->name('programs.export');
        
        // ==============================================
        // Curriculum Management
        // ==============================================
        Route::prefix('tracks/{track}/curriculum')->name('curriculum.')->group(function () {
            // Curriculum overview for a track
            Route::get('/', [AdminCurriculumController::class, 'index'])->name('index');
            Route::get('/analytics', [AdminCurriculumController::class, 'analytics'])->name('analytics');

            // Milestone CRUD
            Route::get('/milestones/create', [AdminCurriculumController::class, 'createMilestone'])->name('milestones.create');
            Route::post('/milestones', [AdminCurriculumController::class, 'storeMilestone'])->name('milestones.store');
            Route::get('/milestones/{milestone}/edit', [AdminCurriculumController::class, 'editMilestone'])->name('milestones.edit');
            Route::put('/milestones/{milestone}', [AdminCurriculumController::class, 'updateMilestone'])->name('milestones.update');
            Route::delete('/milestones/{milestone}', [AdminCurriculumController::class, 'destroyMilestone'])->name('milestones.destroy');
            Route::post('/milestones/reorder', [AdminCurriculumController::class, 'reorderMilestones'])->name('milestones.reorder');

            // Activity CRUD within milestones
            Route::get('/milestones/{milestone}/activities/create', [AdminCurriculumController::class, 'createActivity'])->name('activities.create');
            Route::post('/milestones/{milestone}/activities', [AdminCurriculumController::class, 'storeActivity'])->name('activities.store');
            Route::get('/activities/{activity}/edit', [AdminCurriculumController::class, 'editActivity'])->name('activities.edit');
            Route::put('/activities/{activity}', [AdminCurriculumController::class, 'updateActivity'])->name('activities.update');
            Route::delete('/activities/{activity}', [AdminCurriculumController::class, 'destroyActivity'])->name('activities.destroy');
            Route::post('/milestones/{milestone}/activities/reorder', [AdminCurriculumController::class, 'reorderActivities'])->name('activities.reorder');

            // Accountability pairs
            Route::get('/pairs', [AdminCurriculumController::class, 'pairs'])->name('pairs');
            Route::post('/pairs/auto', [AdminCurriculumController::class, 'autoPair'])->name('pairs.auto');
            Route::post('/pairs/rotate', [AdminCurriculumController::class, 'rotatePairs'])->name('pairs.rotate');
        });

        // Curriculum review queue (not track-specific)
        Route::prefix('squads')->name('squads.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\SquadController::class, 'index'])->name('index');
            Route::post('/chapters/{chapter}/form', [\App\Http\Controllers\Admin\SquadController::class, 'form'])->name('form');
            Route::post('/{squad}/members', [\App\Http\Controllers\Admin\SquadController::class, 'assign'])->name('assign');
            Route::delete('/members/{member}', [\App\Http\Controllers\Admin\SquadController::class, 'remove'])->name('remove');
            Route::delete('/{squad}', [\App\Http\Controllers\Admin\SquadController::class, 'destroy'])->name('destroy');
        });

        // The activity bubble of the team (App\Services\Bubble)
        Route::prefix('bubble')->name('bubble.')->controller(\App\Http\Controllers\Admin\BubbleController::class)->group(function () {
            Route::get('/', 'index')->name('index')->middleware('throttle:60,1,bubble');
            Route::post('/away', 'away')->name('away')->middleware('throttle:60,1,bubble-away');
            Route::get('/fellows', 'find')->name('find')->middleware('throttle:90,1,bubble-find');
            Route::get('/fellows/{user}', 'person')->name('person')->middleware('throttle:60,1,bubble-person');
            Route::post('/fellows/{user}/write', 'write')->name('write')->middleware('throttle:20,1,bubble-write');
            Route::post('/questions/{help}', 'reply')->name('reply')->middleware('throttle:20,1,bubble-reply');
            Route::post('/chats/{contact}', 'chat')->name('chat')->middleware('throttle:20,1,bubble-reply');
            Route::post('/follow-ups/{note}', 'follow')->name('follow')->middleware('throttle:30,1,bubble-follow');
        });

        Route::prefix('support')->name('support.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\SupportController::class, 'index'])->name('index');
            Route::post('/standings/{standing}/excuse', [\App\Http\Controllers\Admin\SupportController::class, 'excuse'])->name('excuse');
            Route::post('/fellows/{fellow}/buddy', [\App\Http\Controllers\Admin\SupportController::class, 'buddy'])->name('buddy');
            Route::post('/fellows/{fellow}/nudge', [\App\Http\Controllers\Admin\SupportController::class, 'nudge'])->name('nudge');
            Route::post('/help/{help}/answer', [\App\Http\Controllers\Admin\SupportController::class, 'answer'])->name('help.answer');
        });
        Route::get('/workshops/{key}', [\App\Http\Controllers\Fellow\WorkshopController::class, 'tryOut'])->name('workshops.try')->where('key', '[a-z0-9-]{1,60}');
        Route::get('/curriculum/lesson-feedback', [\App\Http\Controllers\Admin\LessonFeedbackController::class, 'index'])->name('curriculum.lesson-feedback');
        Route::get('/curriculum/reviews', [AdminCurriculumController::class, 'reviewQueue'])->name('curriculum.reviews');
        Route::get('/curriculum/updates/{update}', [AdminCurriculumController::class, 'updateShow'])->name('curriculum.updates.show');
        Route::post('/curriculum/updates/{update}', [AdminCurriculumController::class, 'updateProcess'])->name('curriculum.updates.process');
        Route::get('/curriculum/submissions/{kind}/{id}/files/{index}', [\App\Http\Controllers\SubmissionFileController::class, 'show'])->name('curriculum.evidence.file')
            ->where(['kind' => 'progress|update', 'index' => '[0-4]']);
        Route::get('/curriculum/reviews/{progress}', [AdminCurriculumController::class, 'reviewShow'])->name('curriculum.reviews.show');
        Route::post('/curriculum/reviews/{progress}', [AdminCurriculumController::class, 'reviewProcess'])->name('curriculum.reviews.process');
        Route::post('/curriculum/reviews/{progress}/undo', [AdminCurriculumController::class, 'undoReview'])->name('curriculum.reviews.undo');

        // AI review of submissions
        Route::post('/curriculum/reviews/{progress}/ai-review', [\App\Http\Controllers\Admin\AiReviewController::class, 'run'])->name('curriculum.reviews.ai-run');
        Route::post('/curriculum/reviews/{progress}/ai-review/reveal', [\App\Http\Controllers\Admin\AiReviewController::class, 'reveal'])->name('curriculum.reviews.ai-reveal');
        Route::post('/curriculum/updates/{update}/ai-review', [\App\Http\Controllers\Admin\AiReviewController::class, 'runUpdate'])->name('curriculum.updates.ai-run');
        Route::post('/curriculum/updates/{update}/ai-review/reveal', [\App\Http\Controllers\Admin\AiReviewController::class, 'revealUpdate'])->name('curriculum.updates.ai-reveal');

        // Employer mini-briefs
        Route::get('/briefs', [\App\Http\Controllers\Admin\BriefController::class, 'index'])->name('briefs.index');
        Route::get('/briefs/create', [\App\Http\Controllers\Admin\BriefController::class, 'create'])->name('briefs.create');
        Route::post('/briefs', [\App\Http\Controllers\Admin\BriefController::class, 'store'])->name('briefs.store');
        Route::get('/briefs/{brief}', [\App\Http\Controllers\Admin\BriefController::class, 'show'])->name('briefs.show');
        Route::get('/briefs/{brief}/edit', [\App\Http\Controllers\Admin\BriefController::class, 'edit'])->name('briefs.edit');
        Route::put('/briefs/{brief}', [\App\Http\Controllers\Admin\BriefController::class, 'update'])->name('briefs.update');
        Route::post('/briefs/{brief}/submissions/{submission}/review', [\App\Http\Controllers\Admin\BriefController::class, 'review'])->name('briefs.review');

        // Presentations review
        Route::get('/presentations', [\App\Http\Controllers\Admin\PresentationController::class, 'index'])->name('presentations.index');
        Route::get('/presentations/{presentation}', [\App\Http\Controllers\Admin\PresentationController::class, 'show'])->name('presentations.show');
        Route::post('/presentations/{presentation}/review', [\App\Http\Controllers\Admin\PresentationController::class, 'review'])->name('presentations.review');
        Route::post('/presentations/{presentation}/reopen', [\App\Http\Controllers\Admin\PresentationController::class, 'reopen'])->name('presentations.reopen');
        Route::get('/presentations/{presentation}/files/{index}', [\App\Http\Controllers\Admin\PresentationController::class, 'file'])->name('presentations.file')->whereNumber('index');
        Route::get('/ai-reviews', [\App\Http\Controllers\Admin\AiReviewController::class, 'index'])->name('ai-reviews.index');
        Route::post('/ai-reviews/settings', [\App\Http\Controllers\Admin\AiReviewController::class, 'updateSettings'])->name('ai-reviews.settings');

        // Settings
        Route::get('/settings', [AdminController::class, 'settings'])->name('settings');
        Route::patch('/settings/{group}', [AdminController::class, 'updateSettings'])->name('settings.update');
        Route::post('/settings/initialize', [AdminController::class, 'initializeSettings'])->name('settings.initialize');

        // Integrations: API keys and tokens for OpenAI, GitHub and email
        Route::get('/integrations', [\App\Http\Controllers\Admin\IntegrationController::class, 'index'])->name('integrations.index');
        Route::post('/integrations/{group}', [\App\Http\Controllers\Admin\IntegrationController::class, 'update'])
            ->whereIn('group', ['openai', 'github', 'mail', 'fapshi'])->name('integrations.update');
        Route::post('/integrations/{group}/test', [\App\Http\Controllers\Admin\IntegrationController::class, 'test'])
            ->whereIn('group', ['openai', 'github', 'mail', 'fapshi'])->middleware('throttle:20,1')->name('integrations.test');

        // WhatsApp notices: connecting, texts, what was sent; answering people (App\Services\WhatsApp)
        Route::prefix('whatsapp')->name('whatsapp.')->controller(\App\Http\Controllers\Admin\WhatsAppController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            foreach (['keys', 'check', 'tick', 'register', 'connect', 'word', 'texts', 'switches', 'phone', 'example', 'mode'] as $act) {
                Route::post("/{$act}", $act)->name($act)->middleware('throttle:30,1,whatsapp-setup');
            }
            Route::post('/people/{contact}/answer', 'answer')->name('answer')->middleware('throttle:30,1,whatsapp-answer');
            Route::post('/people/{contact}/done', 'done')->name('done');
            Route::post('/people/{contact}/stop', 'stop')->name('stop');
        });

        // Content Management (CMS)
        Route::get('/content', [ContentController::class, 'index'])->name('content.index');
        Route::patch('/content/section/{section}', [ContentController::class, 'updateSection'])->name('content.section.update');
        Route::post('/content/seed', [ContentController::class, 'seed'])->name('content.seed');
        
        // Testimonials CRUD
        Route::post('/content/testimonials', [ContentController::class, 'storeTestimonial'])->name('content.testimonials.store');
        Route::post('/content/testimonials/{testimonial}/toggle', [ContentController::class, 'toggleTestimonial'])->name('content.testimonials.toggle');
        Route::delete('/content/testimonials/{testimonial}', [ContentController::class, 'destroyTestimonial'])->name('content.testimonials.destroy');
        
        // FAQs CRUD
        Route::post('/content/faqs', [ContentController::class, 'storeFaq'])->name('content.faqs.store');
        Route::post('/content/faqs/{faq}/toggle', [ContentController::class, 'toggleFaq'])->name('content.faqs.toggle');
        Route::delete('/content/faqs/{faq}', [ContentController::class, 'destroyFaq'])->name('content.faqs.destroy');
        
        // Footer Links CRUD
        Route::post('/content/footer-links', [ContentController::class, 'storeFooterLink'])->name('content.footer-links.store');
        Route::delete('/content/footer-links/{footerLink}', [ContentController::class, 'destroyFooterLink'])->name('content.footer-links.destroy');
        
        // Mentorship Pods
        Route::get('/mentorship-pods', [\App\Http\Controllers\Admin\MentorshipPodController::class, 'index'])->name('mentorship-pods.index');
        Route::get('/mentorship-pods/create', [\App\Http\Controllers\Admin\MentorshipPodController::class, 'create'])->name('mentorship-pods.create');
        Route::post('/mentorship-pods', [\App\Http\Controllers\Admin\MentorshipPodController::class, 'store'])->name('mentorship-pods.store');
        Route::get('/mentorship-pods/eligible-fellows', [\App\Http\Controllers\Admin\MentorshipPodController::class, 'eligibleFellows'])->name('mentorship-pods.eligible-fellows');
        Route::get('/mentorship-pods/{pod}', [\App\Http\Controllers\Admin\MentorshipPodController::class, 'show'])->name('mentorship-pods.show');
        Route::post('/mentorship-pods/{pod}/add-member', [\App\Http\Controllers\Admin\MentorshipPodController::class, 'addMember'])->name('mentorship-pods.add-member');
        Route::post('/mentorship-pods/{pod}/change-lead', [\App\Http\Controllers\Admin\MentorshipPodController::class, 'changeLead'])->name('mentorship-pods.change-lead');
        Route::post('/mentorship-pods/{pod}/close', [\App\Http\Controllers\Admin\MentorshipPodController::class, 'close'])->name('mentorship-pods.close');
        Route::delete('/mentorship-pods/{pod}/members/{fellow}', [\App\Http\Controllers\Admin\MentorshipPodController::class, 'removeMember'])->name('mentorship-pods.remove-member');

        // Audit Logs
        Route::get('/audit-logs', [AdminController::class, 'auditLogs'])->name('audit-logs');
    });
});

