<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\FellowActivityDay;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowPrompt;
use App\Models\FellowTrack;
use App\Models\PracticeChallenge;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\TrackOrientation;
use App\Models\User;
use App\Models\WeeklyStanding;
use App\Services\AnnouncementService;
use App\Services\FellowActivityService;
use App\Services\StandingService;
use App\Services\TodayService;
use App\Support\PageGuides;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The Today list, the once-a-day window, the page guides and the weekly outlook. */
class TodayAndGuidesTest extends TestCase
{
    use RefreshDatabase;

    protected User $fellow;
    protected Track $track;
    protected TrackCurriculumActivity $lesson;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([\App\Http\Middleware\EnsureProfileCompleted::class, \App\Http\Middleware\EnsureInternshipApproved::class]);
        Http::preventStrayRequests();
        $this->travelTo(Carbon::parse('2026-12-16 09:00:00')); // a Wednesday
        Role::findOrCreate('fellow');
        Role::findOrCreate('admin');
        $this->fellow = User::factory()->create(['profile_completed_at' => now(), 'role' => 'fellow', 'name' => 'Ada Lovelace']);
        $this->fellow->assignRole('fellow');
        $this->track = Track::create(['name' => 'Data Science', 'slug' => 'data-science', 'category' => 'technical', 'description' => 'D.', 'is_active' => true]);
        FellowTrack::create(['fellow_id' => $this->fellow->id, 'track_id' => $this->track->id, 'status' => 'approved', 'is_primary' => true, 'score' => 0, 'tier' => 'rookie', 'started_at' => now()->subWeeks(5)]);
        $m = TrackMilestone::create(['track_id' => $this->track->id, 'title' => 'Welcome', 'description' => 'W.', 'sequence_order' => 1]);
        $this->lesson = TrackCurriculumActivity::create(['track_id' => $this->track->id, 'milestone_id' => $m->id, 'title' => 'First lesson', 'description' => 'L.', 'type' => 'research',
            'career_capital_category' => 'technical', 'points' => 10, 'is_active' => true, 'is_required' => true, 'sequence_order' => 1]);
        foreach ([['hard-one', 3, 1], ['easy-one', 1, 2], ['easy-two', 1, 3]] as [$slug, $level, $sort]) {
            PracticeChallenge::create(['track_id' => $this->track->id, 'slug' => $slug, 'title' => ucfirst($slug), 'skill' => 'sql', 'kind' => 'quiz', 'difficulty' => $level,
                'xp' => 10, 'prompt' => 'Q?', 'options' => ['a', 'b'], 'answer_index' => 0, 'sort' => $sort, 'is_active' => true]);
        }
    }

    protected function oriented(CurriculumStatus $status = CurriculumStatus::IN_PROGRESS): void
    {
        TrackOrientation::create(['fellow_id' => $this->fellow->id, 'track_id' => $this->track->id, 'completed_at' => now()->subWeeks(5)]);
        FellowCurriculumProgress::create(['fellow_id' => $this->fellow->id, 'curriculum_activity_id' => $this->lesson->id, 'status' => $status]);
    }

    protected function plan(): ?array
    {
        $this->app->forgetScopedInstances();

        return app(TodayService::class)->plan($this->fellow, $this->track);
    }

    public function test_a_new_fellow_only_sees_the_orientation(): void
    {
        $plan = $this->plan();
        $this->assertSame(['learn'], array_column($plan['tasks'], 'key'));
        $this->assertSame(route('curriculum.orientation'), $plan['next']['url']);
        $this->assertNull($plan['week'], 'The weekly bar is not counting before orientation.');
    }

    public function test_tasks_tick_themselves_from_real_actions(): void
    {
        $this->oriented();
        $plan = $this->plan();
        $this->assertSame(['learn', 'practice'], array_column($plan['tasks'], 'key'));
        $this->assertStringContainsString('First lesson', $plan['tasks'][0]['title']);
        $this->assertStringContainsString('Easy', $plan['tasks'][1]['title'], 'A beginner never gets a hard challenge.');
        $this->assertSame([0, 2], [$plan['done'], $plan['left']]);
        $this->actingAs($this->fellow)->get(route('today.next'))->assertRedirect($plan['tasks'][0]['url']);

        app(FellowActivityService::class)->record($this->fellow, 'practice');
        $plan = $this->plan();
        $this->assertSame([false, true], array_column($plan['tasks'], 'done'));

        app(FellowActivityService::class)->record($this->fellow, 'step');
        $this->assertSame(0, $this->plan()['left']);
        $this->assertSame(0, app(TodayService::class)->left($this->fellow, $this->track), 'The menu badge follows at once.');
        $this->get(route('today.next'))->assertRedirect(route('dashboard') . '#today');

        $this->travel(1)->days();
        $this->assertSame(2, $this->plan()['left'], 'A new day starts a new list.');
    }

    public function test_on_hold_nothing_that_needs_starting_is_offered(): void
    {
        $this->oriented(CurriculumStatus::AVAILABLE);
        $this->mock(StandingService::class, function ($m) {
            $m->shouldReceive('onHold')->andReturn(true);
            $m->shouldReceive('outlook')->andReturn(null);
        });
        $plan = $this->plan();
        $this->assertSame('penalty', $plan['hold']);
        $this->assertSame(['practice'], array_column($plan['tasks'], 'key'));
    }

    public function test_the_weekly_outlook_says_what_is_left_and_what_a_miss_costs(): void
    {
        $this->oriented();
        $out = fn () => app(StandingService::class)->outlook($this->fellow);

        // Wednesday, nothing yet: five days left, three needed.
        $o = $out();
        $this->assertSame(['ok', 5, 'a warning'], [$o['state'], $o['days_left'], $o['stake']]);
        $this->assertSame(['3 more active days', '3 more practice days', '1 more step in your curriculum'], $o['left']);

        // Friday: exactly three days left for three days of practice.
        $this->travelTo(Carbon::parse('2026-12-18 09:00:00'));
        $this->assertSame('tight', $out()['state']);

        // Saturday: it can't be met any more. The week before was missed too, so it costs the fee.
        $this->travelTo(Carbon::parse('2026-12-19 09:00:00'));
        WeeklyStanding::create(['fellow_id' => $this->fellow->id, 'track_id' => $this->track->id, 'week_start' => '2026-12-07', 'active_days' => 0, 'practice_days' => 0,
            'progress_actions' => 0, 'progress_waived' => false, 'met' => false, 'consecutive_misses' => 1, 'action' => 'warning']);
        $o = $out();
        $this->assertSame('3 more active days, 3 more practice days and 1 more step in your curriculum', $o['text']);
        $this->assertSame('missed', $o['state']);
        $this->assertStringContainsString('500 FCFA', $o['stake']);

        // A day already counted today can't be counted twice.
        FellowActivityDay::create(['fellow_id' => $this->fellow->id, 'day' => '2026-12-14', 'kinds' => ['review' => 1, 'step' => 1]]);
        $this->assertSame('tight', $out()['state']);
        FellowActivityDay::create(['fellow_id' => $this->fellow->id, 'day' => '2026-12-19', 'kinds' => ['step' => 1]]);
        $this->assertSame(['tight', ['1 more active day', '2 more practice days']], [$out()['state'], $out()['left']]);

        // Met.
        FellowActivityDay::where('day', 'like', '2026-12-19%')->delete();
        foreach (['15', '16'] as $d) {
            FellowActivityDay::create(['fellow_id' => $this->fellow->id, 'day' => "2026-12-{$d}", 'kinds' => ['review' => 1]]);
        }
        $this->assertSame(['met', []], [$out()['state'], $out()['left']]);
    }

    public function test_one_window_per_page_guide_first_then_the_daily_window_once_a_day(): void
    {
        $this->oriented();
        $this->actingAs($this->fellow);
        $guideOpen = 'x-data="{ open: true }" x-show="open" x-cloak';
        $daily = 'id="today-window-title"';

        // First visit: the guide, and no daily window (the list is right behind it).
        $this->get(route('dashboard'))->assertOk()->assertSee('id="today"', false)->assertSee($guideOpen, false)->assertDontSee($daily, false);
        $this->get(route('dashboard'))->assertDontSee($guideOpen, false)->assertDontSee($daily, false)->assertSee('How your dashboard works');

        // Next day: the daily window, once.
        $this->travel(1)->days();
        $this->get(route('dashboard'))->assertSee($daily, false)->assertSee('Good morning, Ada');
        $this->get(route('dashboard'))->assertDontSee($daily, false);

        // The day after, they already did something: no window.
        $this->travel(1)->days();
        app(FellowActivityService::class)->record($this->fellow, 'step');
        $this->app->forgetScopedInstances();
        $this->get(route('dashboard'))->assertDontSee($daily, false);
    }

    public function test_a_team_message_comes_first_and_lessons_are_never_interrupted_by_the_daily_window(): void
    {
        $this->oriented();
        $this->actingAs($this->fellow);
        FellowPrompt::create(['fellow_id' => $this->fellow->id, 'key' => 'guide:curriculum.activity.show', 'seen_at' => now()]);
        $this->get(route('curriculum.activity.show', $this->lesson))->assertOk()->assertDontSee('id="today-window-title"', false);

        app(AnnouncementService::class)->send(null, 'fellow', (string) $this->fellow->id, 'Hello', 'Read this.');
        $this->get(route('dashboard'))->assertSee('id="team-message-title"', false)->assertDontSee('x-data="{ open: true }" x-show="open" x-cloak', false);
        $this->assertFalse(FellowPrompt::where('key', 'guide:dashboard')->exists(), 'The guide waits for the next page.');
    }

    public function test_an_admin_viewing_the_account_uses_up_nothing(): void
    {
        $this->oriented();
        $this->actingAs($this->fellow)->withSession(['impersonate_original_id' => 99])->get(route('dashboard'))->assertOk();
        $this->assertSame(0, FellowPrompt::count());
    }

    public function test_the_dashboard_says_what_a_notification_is_about(): void
    {
        \App\Models\Notification::send($this->fellow, 'system', 'Your work was reviewed', 'Read the feedback and send it again.', ['action_url' => url('/curriculum'), 'action_label' => 'See feedback']);
        $html = $this->actingAs($this->fellow)->get(route('dashboard'))->assertOk()->getContent();
        $card = substr($html, strpos($html, '<!-- Notifications -->') ?: 0);
        $this->assertStringContainsString('Your work was reviewed', $card);
        $this->assertStringContainsString('See feedback', $card);
        $this->assertStringNotContainsString('Log Activity', $html);
        foreach (['app.webmanifest', 'install-card', 'Install the app'] as $part) {
            $this->assertStringContainsString($part, $html, 'A fellow can install the portal as an app.');
        }
    }

    public function test_the_activities_page_lists_what_the_fellow_logged(): void
    {
        $this->actingAs($this->fellow);
        $this->get(route('activities.index'))->assertOk()->assertSee('Open my Curriculum')->assertDontSee('cohort admin');
        foreach (['pending', 'approved', 'rejected', 'needs_revision'] as $status) {
            \App\Models\Activity::create(['fellow_id' => $this->fellow->id, 'track_id' => $this->track->id, 'type' => 'project', 'title' => "My {$status} work", 'description' => 'D.',
                'status' => $status, 'completed_at' => now()]);
        }
        $this->get(route('activities.index'))->assertOk()->assertSee('My pending work')->assertSee('My approved work')->assertSee('Pending Review');
        $this->get(route('activities.index', ['status' => 'approved']))->assertSee('My approved work')->assertDontSee('My pending work');
    }

    public function test_every_guide_belongs_to_a_real_page_and_has_no_gaps(): void
    {
        foreach (PageGuides::routes() as $route) {
            $this->assertTrue(Route::has($route), $route);
            $guide = PageGuides::for($route);
            $this->assertLessThanOrEqual(4, count($guide['steps']), $route);
            foreach ($guide['steps'] as $step) {
                $this->assertDoesNotMatchRegularExpression('/[{}]/', $step['title'] . $step['text'], $route);
            }
        }
        $this->assertSame('Practice Lab', PageGuides::pageName('practice.show'));
        $this->assertNull(PageGuides::for('practice.show'));
    }
}
