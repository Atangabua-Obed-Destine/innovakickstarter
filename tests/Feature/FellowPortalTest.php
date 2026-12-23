<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\EmployerBrief;
use App\Models\Fee;
use App\Models\FellowActivityDay;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowTrack;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackFeedEvent;
use App\Models\TrackFeedKudo;
use App\Models\TrackMilestone;
use App\Models\TrackOrientation;
use App\Models\User;
use App\Services\AnnouncementService;
use App\Services\CoachService;
use App\Services\HomeService;
use App\Services\JobMarketService;
use App\Services\LessonDeskService;
use App\Services\PortfolioService;
use App\Services\ProfileService;
use App\Services\TrackFeedService;
use App\Support\LessonShape;
use App\Support\Portal;
use App\Support\SendForm;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The fellow portal: its frame, what it knows about the fellow, and how each track's work is shown and sent. */
class FellowPortalTest extends TestCase
{
    use RefreshDatabase;

    protected User $fellow;
    protected Track $track;
    protected TrackMilestone $chapter;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo(Carbon::parse('2026-12-16 09:00:00')); // a Wednesday
        foreach (['fellow', 'admin'] as $r) {
            Role::findOrCreate($r);
        }
        $this->track = $this->track('Data Science', 'data-science');
        $this->chapter = $this->chapterIn($this->track, 'Chapter 1: First week');
        $this->fellow = $this->person('Ada Lovelace', $this->track);
    }

    protected function track(string $name, string $slug): Track
    {
        return Track::create(['name' => $name, 'slug' => $slug, 'category' => 'technical', 'description' => 'D.', 'is_active' => true]);
    }

    protected function chapterIn(Track $track, string $title, int $n = 1): TrackMilestone
    {
        return TrackMilestone::create(['track_id' => $track->id, 'title' => $title, 'description' => 'W.', 'sequence_order' => $n, 'is_active' => true]);
    }

    protected function person(string $name, Track $track, bool $started = true): User
    {
        $u = User::factory()->create(['profile_completed_at' => now(), 'role' => 'fellow', 'name' => $name, 'is_active' => true]);
        $u->assignRole('fellow');
        FellowTrack::create(['fellow_id' => $u->id, 'track_id' => $track->id, 'status' => 'approved', 'is_primary' => true, 'score' => 0, 'tier' => 'rookie', 'started_at' => now()->subWeeks(5)]);
        if ($started) {
            TrackOrientation::create(['fellow_id' => $u->id, 'track_id' => $track->id, 'completed_at' => now()->subWeeks(5)]);
        }

        return $u;
    }

    protected function lesson(array $with = [], ?TrackMilestone $in = null): TrackCurriculumActivity
    {
        $in ??= $this->chapter;

        return TrackCurriculumActivity::create($with + ['track_id' => $in->track_id, 'milestone_id' => $in->id, 'title' => 'A lesson', 'description' => 'L.', 'type' => 'research', 'career_capital_category' => 'technical',
            'points' => 10, 'is_active' => true, 'is_required' => true, 'sequence_order' => TrackCurriculumActivity::where('milestone_id', $in->id)->count() + 1]);
    }

    protected function progress(TrackCurriculumActivity $a, CurriculumStatus $s, array $with = [], ?User $who = null): FellowCurriculumProgress
    {
        return FellowCurriculumProgress::create($with + ['fellow_id' => ($who ?? $this->fellow)->id, 'curriculum_activity_id' => $a->id, 'status' => $s]);
    }

    protected function insights(): array
    {
        $this->app->forgetScopedInstances();
        $this->app->forgetInstance(CoachService::class);

        return collect(app(CoachService::class)->insights($this->fellow->fresh(), $this->track))->keyBy('key')->all();
    }

    // ---- the frame -------------------------------------------------------------------------------------------------

    public function test_dark_is_first_and_the_choice_of_the_fellow_stays(): void
    {
        $this->actingAs($this->fellow)->get(route('dashboard'))->assertOk()->assertSee('data-look="dark"', false);
        $this->postJson(route('portal.look'), ['look' => 'light'])->assertOk();
        $this->assertSame('light', $this->fellow->fresh()->look);
        $this->actingAs($this->fellow->fresh())->get(route('dashboard'))->assertSee('data-look="light"', false);
        $this->postJson(route('portal.look'), ['look' => 'pink'])->assertUnprocessable();
        $this->assertSame(Portal::DEFAULT_LOOK, Portal::look(null));
    }

    public function test_no_page_sends_the_names_of_fellows_or_asks_for_scripts_from_other_servers(): void
    {
        foreach (['dashboard', 'curriculum.index', 'community.index', 'profile.show', 'growth.index', 'fees.index', 'notifications.index'] as $page) {
            $html = $this->actingAs($this->fellow)->get(route($page))->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/ui-avatars\.com|cdn\.jsdelivr|unpkg\.com|cdnjs\./', $html, $page);
        }
        foreach (['alpine-3.17.6.min.js', 'confetti-1.6.0.min.js', 'html5-qrcode-2.3.8.min.js'] as $file) {
            $this->assertFileExists(public_path("vendor/{$file}"));
        }
    }

    public function test_every_kind_of_page_shows_that_something_is_loading(): void
    {
        foreach ([route('login'), url('/')] as $page) {
            $this->get($page)->assertOk()->assertSee('id="going"', false);
        }
        $this->actingAs($this->fellow)->get(route('curriculum.index'))->assertOk()->assertSee('id="going"', false);
        $admin = User::factory()->create(['profile_completed_at' => now(), 'role' => 'admin', 'is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin)->get(route('admin.tracks.index'))->assertOk()->assertSee('id="going"', false);
    }

    /** It once stood inside the folded box of key words, where nobody could see it. */
    public function test_the_window_of_a_key_word_belongs_to_the_page(): void
    {
        $this->assertStringContainsString('document.body.append(pop)', file_get_contents(resource_path('views/partials/lesson/key-words.blade.php')));
    }

    public function test_the_quick_search_knows_the_lessons_and_which_are_open(): void
    {
        $open = $this->lesson(['title' => 'Clean the sales table']);
        $later = $this->lesson(['title' => 'Join two tables']);
        $this->progress($open, CurriculumStatus::IN_PROGRESS);
        $list = collect($this->actingAs($this->fellow)->getJson(route('portal.lessons'))->assertOk()->json())->keyBy('t');
        $this->assertSame(route('curriculum.activity.show', $open), $list['Clean the sales table']['u']);
        $this->assertStringContainsString("#milestone-{$later->milestone_id}", $list['Join two tables']['u']);
        $this->assertSame('lock', $list['Join two tables']['i']);
    }

    public function test_money_has_no_decimals_and_every_notification_has_a_picture(): void
    {
        $this->assertSame('25,000 FCFA', Portal::money('25000.00'));
        $this->assertSame('0 FCFA', Portal::money(null));
        $this->assertSame('check', Portal::noteIcon('check-circle'));
        $this->assertSame('mic', Portal::noteIcon('mic'));
        $this->assertSame('bell', Portal::noteIcon('something-new'));
    }

    public function test_older_pages_lead_to_the_page_that_took_their_place(): void
    {
        $this->actingAs($this->fellow);
        foreach (['weekly-progress.index' => 'standing.show', 'weekly-progress.submit' => 'standing.show', 'dashboard.score-breakdown' => 'growth.index', 'dashboard.track-comparison' => 'tracks.index', 'activities.create' => 'presentations.create'] as $old => $new) {
            $this->get(route($old))->assertRedirect(route($new));
        }
        $this->assertFalse(Route::has('activities.complete'), 'Nobody approves their own work.');
        $this->get(route('activities.index'))->assertOk();
        $this->get(route('tracks.select'))->assertOk();
    }

    public function test_a_wrong_link_gets_a_friendly_page(): void
    {
        $this->get('/nothing-here')->assertNotFound()->assertSee('Nothing is here')->assertSee('Your work is safe');
        $this->withExceptionHandling()->actingAs($this->fellow)->get('/admin/dashboard')->assertForbidden()->assertSee('This page is not open to you')->assertDontSee('right roles');
    }

    public function test_a_page_left_open_too_long_keeps_what_was_written(): void
    {
        Route::middleware('web')->post('/test-late', fn () => throw new \Illuminate\Session\TokenMismatchException());
        $this->actingAs($this->fellow)->from(route('help.index'))->post('/test-late', ['body' => 'My long question', 'password' => 'secret'])
            ->assertRedirect(route('help.index'))->assertSessionHas('warning')->assertSessionHasInput('body', 'My long question');
        $this->assertNull(session()->getOldInput('password'));
    }

    // ---- what the portal knows -------------------------------------------------------------------------------------

    public function test_work_that_came_back_names_the_part_that_lost_the_points(): void
    {
        $a = $this->lesson(['title' => 'Sales report', 'evaluation_rubric' => [['criterion' => 'Correct numbers', 'weight' => 60], ['criterion' => 'Clear charts', 'weight' => 40]]]);
        $this->progress($a, CurriculumStatus::REJECTED, ['rubric_scores' => [92, 41], 'reviewed_at' => now()->subDay()]);
        $i = $this->insights();
        $this->assertSame('Fix one part first: Clear charts', $i['sent_back']['title']);
        $this->assertStringContainsString('41 out of 100', $i['sent_back']['why']);
        $this->assertSame('sent_back', array_key_first($i), 'It comes before everything else.');
        $this->actingAs($this->fellow)->get(route('dashboard'))->assertOk()->assertSee('Clear charts');
    }

    public function test_a_paused_lesson_opens_at_the_exact_step(): void
    {
        $a = $this->lesson(['title' => 'Count the rows', 'instructions' => "## Steps\n\n1. Open the file.\n2. Count the rows.\n3. Write the number down.\n"]);
        $keys = array_column(collect(\App\Support\LessonSteps::parse($a->instructions))->firstWhere('kind', 'steps')['items'], 'key');
        $p = $this->progress($a, CurriculumStatus::IN_PROGRESS, ['checked_steps' => [$keys[0]]]);
        $this->travel(3)->days();
        $i = $this->insights()['paused'];
        $this->assertSame('Continue at step 2 of 3', $i['title']);
        $this->assertStringContainsString('3 days ago', $i['why']);
        $this->assertStringContainsString('Count the rows', $i['why']);
        $this->assertStringEndsWith('#step-' . str_replace(':', '-', $keys[1]), $i['url']);

        $p->update(['checked_steps' => $keys]);
        $this->assertSame('Only sending it is left', $this->insights()['paused']['title']);
    }

    public function test_a_deadline_is_only_a_warning_when_it_is_closer_than_the_fellows_own_pace(): void
    {
        foreach (range(1, 3) as $n) {
            $this->progress($this->lesson(['title' => "Old {$n}"]), CurriculumStatus::COMPLETED, ['started_at' => now()->subDays(30), 'submitted_at' => now()->subDays(26), 'completed_at' => now()->subDays(20)]);
        }
        $p = $this->progress($this->lesson(['title' => 'New one']), CurriculumStatus::IN_PROGRESS, ['deadline_at' => now()->addDays(9)]);
        $this->assertArrayNotHasKey('deadline', $this->insights());
        $p->update(['deadline_at' => now()->addDays(3)]);
        $this->assertStringContainsString('about 4 days', $this->insights()['deadline']['why']);
    }

    public function test_a_new_fellow_hears_nothing_but_their_first_day(): void
    {
        $new = $this->person('Neba New', $this->track, false);
        $this->assertSame([], app(CoachService::class)->insights($new, $this->track));
        $this->actingAs($new)->get(route('dashboard'))->assertOk()->assertSee('Neba');
    }

    public function test_the_first_next_goes_straight_to_the_first_lesson(): void
    {
        $lesson = $this->lesson(['title' => 'Say hello']);
        $new = $this->person('Grace Hopper', $this->track, false);
        TrackOrientation::updateOrCreate(['fellow_id' => $new->id, 'track_id' => $this->track->id], ['sections_done' => [], 'quiz_passed_at' => now(), 'completed_at' => now()]);
        $this->actingAs($new)->get(route('dashboard'))->assertOk()->assertSee('Open your first lesson');
        $this->actingAs($new)->get(route('today.next'))->assertRedirect(route('curriculum.activity.show', $lesson));
    }

    public function test_a_welcome_back_says_that_nothing_is_lost(): void
    {
        FellowActivityDay::create(['fellow_id' => $this->fellow->id, 'day' => now()->subDays(8)->toDateString(), 'kinds' => ['step' => 1]]);
        $m = app(CoachService::class)->moment($this->fellow, $this->track);
        $this->assertStringContainsString('away for 8 days', $m['text']);
        $this->assertStringContainsString('Nothing is lost', $m['text']);
        $this->assertSame(4, CoachService::longest(collect(['2026-12-10', '2026-12-09', '2026-12-05', '2026-12-04', '2026-12-03', '2026-12-02'])));
    }

    public function test_the_home_page_shows_the_week_and_the_last_months(): void
    {
        foreach ([0, 1, 9] as $ago) {
            FellowActivityDay::create(['fellow_id' => $this->fellow->id, 'day' => now()->subDays($ago)->toDateString(), 'kinds' => ['practice' => 2, 'step' => 3]]);
        }
        $home = app(HomeService::class);
        $week = $home->week($this->fellow);
        $this->assertSame([false, true, true, false], array_column(array_slice($week, 0, 4), 'did'));
        $this->assertTrue($week[2]['now']);
        $days = $home->days($this->fellow);
        $this->assertSame([HomeService::WEEKS, 3], [count($days['weeks']), $days['active']]);
        $today = $days['weeks'][HomeService::WEEKS - 1]['days'][2];
        $this->assertSame(3, $today['level']);
        $this->assertStringContainsString('practice, lesson steps', $today['tip']);
        $this->assertNull($days['weeks'][HomeService::WEEKS - 1]['days'][3], 'A day that is still to come has no square.');
        $this->assertSame('Every approved lesson moves this.', $home->level($this->fellow, $this->track)['how']);
    }

    // ---- each track works in its own way ----------------------------------------------------------------------------

    public function test_every_track_names_its_own_kind_of_lesson_and_asks_for_the_right_things(): void
    {
        $chapter = fn (string $name, string $slug) => $this->chapterIn($this->track($name, $slug), 'Chapter 1');
        [$se, $cy, $cl] = [$chapter('Software Engineering', 'software-engineering'), $chapter('Cybersecurity', 'cybersecurity'), $chapter('Cloud Engineering', 'cloud-engineering')];
        $kind = fn (TrackCurriculumActivity $a) => LessonShape::kind($a->fresh())['kind'];

        $code = $this->lesson(['evidence_requirements' => ['github_commit', 'url'], 'instructions' => "## Steps\n\n1. Write the page.\n\n## GitHub\n\n1. Push it.\n"], $se);
        $this->assertSame('code', $kind($code));
        $form = SendForm::for($code->fresh());
        $this->assertSame(['commit', 'page'], [$form['link']['want'], $form['live']['want']], 'The code and the live page are two links.');
        $this->assertContains('Save to GitHub', array_column(LessonShape::way($code->fresh(), null), 'name'));

        $colab = $this->lesson(['evidence_requirements' => ['url'], 'resources' => [['title' => 'Notebook', 'type' => 'link', 'content' => 'https://colab.research.google.com/github/x/y/blob/main/a.ipynb']]]);
        $this->assertSame('notebook', $kind($colab));
        $this->assertSame('notebook', SendForm::for($colab->fresh())['link']['want']);
        $this->assertSame('in a notebook in Google Colab', LessonShape::where($colab->fresh()));

        $terminal = $this->lesson(['lab' => ['type' => 'terminal'], 'lab_checks' => ['checks' => [['key' => 'a', 'label' => 'Which user?', 'prompt' => 'Which user?']]], 'evidence_requirements' => ['text']], $cy);
        $this->assertSame('terminal', $kind($terminal));
        $this->assertContains('Find the answers', array_column(LessonShape::way($terminal->fresh(), null), 'name'));

        $iam = $this->lesson(['lab' => ['type' => 'iam'], 'evidence_requirements' => ['text']], $cl);
        $this->assertSame('iam', $kind($iam));

        $post = $this->lesson(['evidence_requirements' => ['social_post'], 'instructions' => 'Write a post.']);
        $this->assertSame('post', $kind($post));
        $this->assertSame('post', SendForm::for($post->fresh())['link']['want'], 'A post is sent as a link: the old page had no field for it.');
        $this->assertTrue(LessonShape::phoneIsEnough($post->fresh()));
        $this->assertSame('A phone is enough', LessonShape::needs($post->fresh()));
    }

    public function test_the_lesson_page_says_where_the_work_stands(): void
    {
        $a = $this->lesson(['title' => 'Clean the table', 'instructions' => "## Steps\n\n1. Open the file.\n2. Remove the empty rows.\n", 'evidence_requirements' => ['url', 'text']]);
        $this->assertSame(['locked', 'open'], [LessonDeskService::state(null, false), LessonDeskService::state(null, true)]);
        $p = $this->progress($a, CurriculumStatus::IN_PROGRESS);
        $this->actingAs($this->fellow)->get(route('curriculum.activity.show', $a))->assertOk()->assertSee('In progress')->assertSee('Remove the empty rows');
        $this->get(route('curriculum.submit.form', $p))->assertOk()->assertSee('Clean the table');

        $p->update(['status' => CurriculumStatus::REJECTED, 'reviewed_at' => now(), 'review_notes' => 'Two empty rows are left.']);
        $this->get(route('curriculum.activity.show', $a))->assertOk()->assertSee('Came back with advice')->assertSee('Two empty rows are left.');
        $way = collect(LessonShape::way($a->fresh(), $p->fresh()))->keyBy('key');
        $this->assertSame(['Fix and send again', 'now', 'back'], [$way['send']['name'], $way['send']['state'], $way['review']['state']]);
    }

    public function test_a_classmate_who_reviews_the_work_can_open_its_files(): void
    {
        Storage::fake('public');
        config(['filesystems.default' => 'public']);
        Storage::disk('public')->put('evidence/report.pdf', 'pdf');
        $p = $this->progress($this->lesson(), CurriculumStatus::PEER_REVIEW, ['evidence' => ['evidence_files' => ['evidence/report.pdf']]]);
        [$reviewer, $other] = [$this->person('Ben Ten', $this->track), $this->person('Cy Young', $this->track)];
        $p->peerReviews()->create(['reviewer_id' => $reviewer->id, 'status' => 'pending']);
        $url = route('curriculum.evidence.file', ['progress', $p->id, 0]);
        $this->actingAs($reviewer)->get($url)->assertOk();
        $this->actingAs($other)->get($url)->assertForbidden();
    }

    // ---- people, tracks, fees ---------------------------------------------------------------------------------------

    public function test_the_community_page_counts_applauds_and_shows_who_is_near(): void
    {
        $ben = $this->person('Ben Ten', $this->track);
        $feed = app(TrackFeedService::class);
        $built = $feed->record($ben, $this->track->id, 'project', 'Ben T. completed Mini Project: Sales Calculator');
        $feed->record($ben, $this->track->id, 'brand_post', 'Ben T. published a Brand post: My first week', null, 'https://www.linkedin.com/posts/x');
        $mine = $feed->record($this->fellow, $this->track->id, 'chapter', 'Ada L. completed Chapter 1');
        TrackFeedKudo::create(['event_id' => $mine->id, 'fellow_id' => $ben->id]);

        $this->assertSame(['did' => 'built', 'what' => 'Sales Calculator'], $built->said());
        $this->assertSame(['work' => 1, 'posts' => 1, 'steps' => 1], $feed->counts($this->track, $this->fellow));
        $this->assertSame([1, 'Ben'], [$feed->received($this->fellow, $this->track)['total'], $feed->received($this->fellow, $this->track)['last'][0]['name']]);
        $this->actingAs($this->fellow)->get(route('community.index'))->assertOk()->assertSee('Sales Calculator')->assertSee('My first week')->assertSee('Applause for you');
        $this->get(route('community.index', ['show' => 'posts']))->assertOk()->assertSee('My first week')->assertDontSee('Sales Calculator');

        $ben->update(['show_in_track_feed' => false]);
        $this->assertSame(['steps' => 1], $feed->counts($this->track, $this->fellow), 'Who hides from the feed is not counted either.');
    }

    public function test_a_locked_fellow_can_still_write_to_the_team(): void
    {
        $fee = Fee::create(['reference' => 'T-1', 'fellow_id' => $this->fellow->id, 'title' => 'Internship fee', 'amount_total' => 1000, 'amount_paid' => 0, 'currency' => 'XAF', 'plan_type' => 'one_time',
            'first_due_date' => now()->subDays(9), 'final_due_date' => now()->subDays(9), 'grace_period_hours' => 48, 'status' => 'active', 'assigned_by' => $this->fellow->id, 'assigned_at' => now()]);
        $this->actingAs($this->fellow)->get(route('dashboard'))->assertRedirect(route('fees.index'));
        $this->get(route('curriculum.index'))->assertRedirect(route('fees.index'));
        $this->get(route('fees.index'))->assertOk()->assertSee('Your lessons are closed for now');
        $this->get(route('help.index'))->assertOk();
        $this->get(route('notifications.index'))->assertOk();
        $this->postJson(route('portal.look'), ['look' => 'light'])->assertOk();
        $fee->update(['status' => Fee::STATUS_WAIVED]);
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_a_hold_is_said_before_the_fellow_starts_something(): void
    {
        $open = $this->lesson(['title' => 'Read the prices']);
        $sent = $this->lesson(['title' => 'Clean the prices']);
        $this->progress($open, CurriculumStatus::AVAILABLE);
        $back = $this->progress($sent, CurriculumStatus::REJECTED, ['review_notes' => 'Look at the units again.', 'started_at' => now()->subDay()]);
        $pages = [route('curriculum.index'), route('curriculum.activity.show', $open), route('curriculum.activity.show', $sent), route('presentations.index'), route('interviews.index'), route('typing.arena')];
        foreach ($pages as $page) {
            $this->actingAs($this->fellow)->get($page)->assertOk()->assertDontSee('progress is on hold');
        }

        Fee::create(['reference' => 'P-1', 'fellow_id' => $this->fellow->id, 'title' => 'Weekly bar', 'amount_total' => 500, 'amount_paid' => 0, 'currency' => 'XAF', 'plan_type' => 'one_time', 'billable_type' => \App\Models\WeeklyStanding::class, 'billable_id' => (string) \Illuminate\Support\Str::uuid(),
            'first_due_date' => now()->addWeek(), 'final_due_date' => now()->addWeek(), 'grace_period_hours' => 48, 'status' => 'active', 'assigned_by' => $this->fellow->id, 'assigned_at' => now()]);
        foreach ($pages as $page) {
            $this->actingAs($this->fellow)->get($page)->assertOk()->assertSee('Your progress is on hold.')->assertSee(route('standing.show'));
        }
        $this->get(route('curriculum.activity.show', $open))->assertDontSee(route('curriculum.activity.start', $open));
        $this->get(route('curriculum.activity.show', $sent))->assertDontSee(route('curriculum.submit.form', $back));
        $this->get(route('presentations.create'))->assertRedirect(route('presentations.index'));
    }

    public function test_a_track_request_that_was_sent_back_can_be_answered(): void
    {
        $other = $this->track('Cybersecurity', 'cybersecurity');
        $this->lesson([], $this->chapterIn($other, 'Chapter 1'));
        $asked = FellowTrack::create(['fellow_id' => $this->fellow->id, 'track_id' => $other->id, 'status' => FellowTrack::STATUS_NEEDS_REVISION, 'is_primary' => false, 'score' => 0, 'tier' => 'rookie', 'reviewed_at' => now()]);
        $this->actingAs($this->fellow)->from(route('tracks.index'))->post(route('tracks.enroll'), ['track_id' => $other->id])->assertSessionHasErrors('motivation');
        $this->post(route('tracks.enroll'), ['track_id' => $other->id, 'motivation' => 'I want to protect the shops I build data for.'])->assertRedirect(route('tracks.index'));
        $this->assertSame(FellowTrack::STATUS_PENDING, $asked->fresh()->status);
    }

    public function test_an_answer_to_an_employer_may_leave_out_https(): void
    {
        $brief = EmployerBrief::create(['title' => 'Count our stock', 'company_name' => 'Nkwen Traders', 'summary' => 'S.', 'deliverable' => 'D.', 'status' => 'open', 'deadline_on' => now()->addWeek()->toDateString()]);
        $this->actingAs($this->fellow)->post(route('briefs.submit', $brief), ['url' => 'github.com/ada/stock', 'notes' => str_repeat('I counted every shelf twice. ', 5)])->assertSessionHasNoErrors();
        $this->assertSame('https://github.com/ada/stock', $brief->submissions()->value('url'));
    }

    public function test_a_message_from_the_team_comes_before_every_other_window(): void
    {
        app(AnnouncementService::class)->send(null, 'fellow', (string) $this->fellow->id, 'Please read this', "First line.\n\nSecond line.");
        $this->actingAs($this->fellow)->get(route('dashboard'))->assertOk()->assertSee('Please read this')->assertSee("I've read this", false)->assertDontSee('id="today-window"', false);
        $id = \App\Models\AnnouncementRecipient::where('user_id', $this->fellow->id)->value('id');
        $this->post(route('announcements.acknowledge', $id))->assertRedirect();
        $this->get(route('dashboard'))->assertDontSee("I've read this", false);
    }

    // ---- profile and career -----------------------------------------------------------------------------------------

    public function test_the_fellow_changes_their_page_with_a_photo_and_puts_projects_first(): void
    {
        Storage::fake('public');
        $this->actingAs($this->fellow)->get(route('profile.edit'))->assertOk()->assertSee('Change my profile');
        $this->patch(route('profile.update'), ['name' => 'Ada Lovelace', 'headline' => 'Data analyst in training', 'github_url' => 'github.com/ada', 'skills' => 'Python, SQL, Python', 'availability' => '1_month', 'avatar' => UploadedFile::fake()->image('me.jpg', 400, 400)])
            ->assertSessionHasNoErrors()->assertRedirect(route('profile.show'));
        $me = $this->fellow->fresh();
        $this->assertSame(['https://github.com/ada', ['Python', 'SQL'], '1_month'], [$me->github_url, app(ProfileService::class)->can($me), $me->availability]);
        Storage::disk('public')->assertExists($me->avatar_url);
        $this->patch(route('profile.update'), ['github_url' => 'gitlab.com/ada'])->assertSessionHasErrors('github_url');

        $done = $this->progress($this->lesson(['title' => 'Project: Sales Calculator', 'type' => 'project']), CurriculumStatus::COMPLETED, ['completed_at' => now()]);
        $open = $this->progress($this->lesson(['title' => 'Project: Later', 'type' => 'project']), CurriculumStatus::IN_PROGRESS);
        $this->postJson(route('profile.pin', $done))->assertOk()->assertJson(['pinned' => true]);
        $this->postJson(route('profile.pin', $done))->assertOk()->assertJson(['pinned' => false]);
        $this->postJson(route('profile.pin', $open))->assertNotFound();
        $this->actingAs($this->person('Ben Ten', $this->track))->postJson(route('profile.pin', $done))->assertNotFound();
        $this->assertSame(['Python', 'SQL'], app(ProfileService::class)->can($me->fresh()), 'Putting a project first leaves the skills alone.');
    }

    public function test_a_page_for_employers_is_only_open_when_the_fellow_opens_it(): void
    {
        $this->fellow->update(['is_public' => false]);
        $this->get(route('public.profile.show', $this->fellow))->assertNotFound();
        $this->fellow->update(['is_public' => true, 'headline' => 'Data analyst in training']);
        $this->get(route('public.profile.show', $this->fellow))->assertOk()->assertSee('Data analyst in training')->assertDontSee($this->fellow->email);
        $this->assertTrue(PortfolioService::isProject('Mini Project: Sales Calculator'));
        $this->assertFalse(PortfolioService::isProject('Project management basics'));
        $this->assertSame('Sales Calculator', ProfileService::plain('Mini Project: Sales Calculator'));
    }

    public function test_adverts_are_sorted_by_what_the_fellow_can_prove(): void
    {
        $data = ['skills' => [['key' => 'sql', 'label' => 'SQL'], ['key' => 'py', 'label' => 'Python'], ['key' => 'bi', 'label' => 'Power BI'], ['key' => 'degree', 'label' => 'A degree', 'kind' => 'info']], 'roles' => [['key' => 'da', 'title' => 'Data analyst']],
            'postings' => [['title' => 'One word', 'company' => 'A', 'market' => 'Remote', 'url' => 'https://a.test', 'role' => 'da', 'skills' => ['sql']],
                ['title' => 'Low', 'company' => 'B', 'market' => 'Remote', 'url' => 'https://b.test', 'role' => 'da', 'skills' => ['py', 'bi', 'sql', 'degree']],
                ['title' => 'High', 'company' => 'C', 'location' => 'Douala', 'market' => 'Africa', 'url' => 'https://c.test', 'role' => 'da', 'skills' => ['sql', 'sql', 'py', 'bi']]]];
        $data['postings'][1]['skills'] = ['bi', 'py', 'degree', 'none'];
        $fits = app(JobMarketService::class)->fits($data, ['sql' => ['proof' => 1.0], 'py' => ['proof' => 0.5]]);
        $this->assertSame('High', $fits[0]['title']);
        $this->assertSame([50, 'Cameroon', ['SQL'], ['Python'], ['Power BI']], [$fits[0]['percent'], $fits[0]['near'], $fits[0]['have'], $fits[0]['growing'], $fits[0]['missing']]);
        $this->assertSame(['A degree'], collect($fits)->firstWhere('title', 'Low')['also'], 'What nobody can measure here is told, not counted.');
        $this->assertTrue($fits[1]['few'] && $fits[2]['few'], 'Adverts that say too little come last.');
    }

    public function test_the_goal_month_can_be_moved(): void
    {
        TrackOrientation::where('fellow_id', $this->fellow->id)->first()->update(['commitment' => ['goal_month' => '2027-02']]);
        $this->actingAs($this->fellow)->post(route('growth.goal'), ['goal_month' => '2027-04'])->assertRedirect(route('growth.index'));
        $this->assertSame('2027-04', TrackOrientation::where('fellow_id', $this->fellow->id)->first()->commitment['goal_month']);
        $this->post(route('growth.goal'), ['goal_month' => '2026-01'])->assertSessionHasErrors('goal_month');
    }
}
