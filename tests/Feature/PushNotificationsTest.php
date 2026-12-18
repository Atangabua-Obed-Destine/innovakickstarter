<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\Announcement;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowTrack;
use App\Models\PushSubscription;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\TrackOrientation;
use App\Models\User;
use App\Services\AnnouncementService;
use App\Services\PushService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Phone notifications: turning them on, the evening reminder and team messages. Nothing leaves the test. */
class PushNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected User $fellow;
    protected Track $track;
    /** @var array<int, array{payload: array, to: string[]}> */
    public static array $sent = [];
    /** Endpoints the fake push service says are gone. */
    public static array $gone = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([\App\Http\Middleware\EnsureProfileCompleted::class, \App\Http\Middleware\EnsureInternshipApproved::class]);
        $this->travelTo(Carbon::parse('2026-12-16 18:00:00'));
        config(['pwa.enabled' => true, 'pwa.push.public_key' => 'BPublicKeyForTests', 'pwa.push.private_key' => 'private']);
        self::$sent = [];
        self::$gone = [];
        $this->app->bind(PushService::class, fn () => new class extends PushService {
            protected function deliver(Collection $subs, string $payload): array
            {
                PushNotificationsTest::$sent[] = ['payload' => json_decode($payload, true), 'to' => $subs->pluck('endpoint')->all()];

                return $subs->mapWithKeys(fn ($s) => [$s->endpoint_hash => in_array($s->endpoint, PushNotificationsTest::$gone, true) ? 'gone' : 'sent'])->all();
            }
        });

        Role::findOrCreate('fellow');
        Role::findOrCreate('admin');
        $this->fellow = User::factory()->create(['profile_completed_at' => now(), 'role' => 'fellow', 'name' => 'Ada Lovelace']);
        $this->fellow->assignRole('fellow');
        $this->track = Track::create(['name' => 'Data Science', 'slug' => 'data-science', 'category' => 'technical', 'description' => 'D.', 'is_active' => true]);
        FellowTrack::create(['fellow_id' => $this->fellow->id, 'track_id' => $this->track->id, 'status' => 'approved', 'is_primary' => true, 'score' => 0, 'tier' => 'rookie', 'started_at' => now()->subWeeks(5)]);
        $m = TrackMilestone::create(['track_id' => $this->track->id, 'title' => 'Welcome', 'description' => 'W.', 'sequence_order' => 1]);
        $lesson = TrackCurriculumActivity::create(['track_id' => $this->track->id, 'milestone_id' => $m->id, 'title' => 'First lesson', 'description' => 'L.', 'type' => 'research',
            'career_capital_category' => 'technical', 'points' => 10, 'is_active' => true, 'is_required' => true, 'sequence_order' => 1]);
        TrackOrientation::create(['fellow_id' => $this->fellow->id, 'track_id' => $this->track->id, 'completed_at' => now()->subWeeks(5)]);
        FellowCurriculumProgress::create(['fellow_id' => $this->fellow->id, 'curriculum_activity_id' => $lesson->id, 'status' => CurriculumStatus::IN_PROGRESS]);
    }

    protected function device(string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc'): array
    {
        return ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'BKey', 'auth' => 'secret']];
    }

    public function test_a_fellow_turns_reminders_on_and_off_for_one_device(): void
    {
        $this->actingAs($this->fellow)->postJson(route('push.store'), $this->device())->assertOk();
        $this->postJson(route('push.store'), $this->device())->assertOk();
        $this->assertSame(1, PushSubscription::where('user_id', $this->fellow->id)->count(), 'The same device is stored once.');
        $this->postJson(route('push.store'), $this->device('http://evil.example/x'))->assertUnprocessable();

        $this->postJson(route('push.destroy'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc'])->assertOk();
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_an_admin_viewing_a_fellow_never_subscribes_their_own_device(): void
    {
        $this->actingAs($this->fellow)->withSession(['impersonate_original_id' => 1])->postJson(route('push.store'), $this->device())->assertStatus(409);
        $this->get(route('dashboard'))->assertOk()->assertDontSee('id="push-card"', false);
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_without_keys_everything_stays_off(): void
    {
        config(['pwa.push.public_key' => null]);
        $this->actingAs($this->fellow)->postJson(route('push.store'), $this->device())->assertStatus(409);
        $this->get(route('dashboard'))->assertDontSee('id="push-card"', false);
        $this->artisan('today:remind')->expectsOutputToContain('off')->assertSuccessful();
    }

    public function test_the_dashboard_offers_it_and_the_app_shows_and_opens_notifications(): void
    {
        $this->actingAs($this->fellow)->get(route('dashboard'))->assertOk()->assertSee('id="push-card"', false)->assertSee('Turn on reminders');
        $this->get(route('pwa.sw'))->assertOk()->assertSee("addEventListener('push'", false)->assertSee("addEventListener('notificationclick'", false);
    }

    public function test_the_evening_reminder_says_what_is_left_once_a_day(): void
    {
        $this->actingAs($this->fellow)->postJson(route('push.store'), $this->device())->assertOk();
        $other = User::factory()->create(['role' => 'fellow']);
        $other->assignRole('fellow'); // no device: never reminded

        $this->artisan('today:remind')->assertSuccessful();
        $this->assertCount(1, self::$sent);
        $this->assertSame("1 thing left on today's list", self::$sent[0]['payload']['title']);
        $this->assertStringContainsString('About 20 minutes.', self::$sent[0]['payload']['body']);
        $this->assertStringEndsWith('/dashboard#today', self::$sent[0]['payload']['url']);

        $this->artisan('today:remind')->assertSuccessful();
        $this->assertCount(1, self::$sent, 'At most one reminder a day.');

        // Nothing left: no reminder.
        $this->travel(1)->days();
        app(\App\Services\FellowActivityService::class)->record($this->fellow, 'step');
        $this->app->forgetScopedInstances();
        $this->artisan('today:remind')->assertSuccessful();
        $this->assertCount(1, self::$sent);
    }

    public function test_the_reminder_warns_about_the_streak_and_a_tight_week(): void
    {
        $cmd = new \App\Console\Commands\RemindToday();
        $plan = ['left' => 2, 'minutes' => 12, 'week' => ['state' => 'tight', 'text' => '1 more practice day']];
        [$title, $body] = $cmd->message($plan, ['practiced_today' => false, 'streak' => 4]);
        $this->assertSame("2 things left on today's list", $title);
        $this->assertSame('About 12 minutes. Your 4-day practice streak ends tonight. Weekly bar: you still need 1 more practice day.', $body);
        $this->assertNull($cmd->message(['left' => 0] + $plan, ['practiced_today' => false, 'streak' => 4]));
    }

    public function test_team_messages_reach_the_phone_and_a_gone_device_is_forgotten(): void
    {
        $this->actingAs($this->fellow)->postJson(route('push.store'), $this->device())->assertOk();
        $this->postJson(route('push.store'), $this->device('https://web.push.apple.com/old'))->assertOk();
        self::$gone = ['https://web.push.apple.com/old'];

        app(AnnouncementService::class)->send(null, 'all', null, 'New pathways', 'Read this.');
        $this->assertSame('New pathways', self::$sent[0]['payload']['body']);
        $this->assertCount(2, self::$sent[0]['to']);
        $this->assertSame(1, PushSubscription::count(), 'The device the push service no longer knows is removed.');

        app(AnnouncementService::class)->send(null, 'all', null, 'Second warning: missed bar', 'Details.', Announcement::KIND_WARNING);
        $this->assertSame('You have a message from the team. Open the app to read it.', self::$sent[1]['payload']['body'], 'A warning never shows on a lock screen.');
    }
}
