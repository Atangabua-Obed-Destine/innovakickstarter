<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\Announcement;
use App\Models\AnnouncementRecipient;
use App\Models\BubbleMark;
use App\Models\Fee;
use App\Models\FellowActivityDay;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowNote;
use App\Models\FellowTrack;
use App\Models\FlashCard;
use App\Models\HelpRequest;
use App\Models\Notification;
use App\Models\SupportNudge;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackFeedEvent;
use App\Models\TrackMilestone;
use App\Models\TrackOrientation;
use App\Models\User;
use App\Services\AnnouncementService;
use App\Services\Bubble\AdminBubble;
use App\Services\Bubble\Bubble;
use App\Services\Bubble\ReachOut;
use App\Services\FellowActivityService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The activity bubble: what it tells fellows and the team, and what can be done inside it. */
class BubbleTest extends TestCase
{
    use RefreshDatabase;

    protected User $fellow;
    protected User $admin;
    protected Track $track;
    protected TrackCurriculumActivity $lesson;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo(Carbon::parse('2026-12-16 09:00:00')); // a Wednesday
        foreach (['fellow', 'admin', 'recruiter'] as $r) {
            Role::findOrCreate($r);
        }
        $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Team Admin', 'profile_completed_at' => now()]);
        $this->admin->assignRole('admin');
        $this->track = Track::create(['name' => 'Data Science', 'slug' => 'data-science', 'category' => 'technical', 'description' => 'D.', 'is_active' => true]);
        $chapter = TrackMilestone::create(['track_id' => $this->track->id, 'title' => 'Chapter 1: First week', 'description' => 'W.', 'sequence_order' => 1, 'is_active' => true]);
        $this->lesson = TrackCurriculumActivity::create(['track_id' => $this->track->id, 'milestone_id' => $chapter->id, 'title' => 'Counting sales', 'description' => 'L.', 'type' => 'research',
            'career_capital_category' => 'technical', 'points' => 10, 'is_active' => true, 'is_required' => true, 'sequence_order' => 1]);
        $this->fellow = $this->person('Ada Lovelace');
    }

    protected function person(string $name): User
    {
        $u = User::factory()->create(['profile_completed_at' => now(), 'role' => 'fellow', 'name' => $name, 'is_active' => true, 'show_in_track_feed' => true]);
        $u->assignRole('fellow');
        FellowTrack::create(['fellow_id' => $u->id, 'track_id' => $this->track->id, 'status' => 'approved', 'is_primary' => true, 'score' => 0, 'tier' => 'rookie', 'started_at' => now()->subWeeks(5)]);
        TrackOrientation::create(['fellow_id' => $u->id, 'track_id' => $this->track->id, 'completed_at' => now()->subWeeks(5)]);

        return $u;
    }

    protected function question(User $who, array $with = []): HelpRequest
    {
        return HelpRequest::create($with + ['fellow_id' => $who->id, 'track_id' => $this->track->id, 'curriculum_activity_id' => $this->lesson->id, 'question' => 'My numbers do not add up', 'status' => 'open']);
    }

    protected function answered(User $who): HelpRequest
    {
        return $this->question($who, ['status' => 'answered', 'answer' => 'Sort them first.', 'answered_by' => $this->admin->id, 'answered_at' => now()]);
    }

    /** The bubble of somebody, as their page gets it. */
    protected function bubble(User $who): array
    {
        $this->app->forgetScopedInstances(); // a new page asks again

        return $this->actingAs($who->fresh())->getJson(route($who->hasRole('admin') ? 'admin.bubble.index' : 'bubble.index'))->assertOk()->json();
    }

    /** @return array<string, array> the rows by key, of one group or of all */
    protected function rows(User $who, ?string $group = null): array
    {
        return collect($this->bubble($who)['groups'])->when($group, fn ($g) => $g->where('key', $group))->flatMap(fn ($g) => $g['rows'])->keyBy('key')->all();
    }

    // ---- fellows ---------------------------------------------------------------------------------------------------

    public function test_a_fellow_sees_what_needs_them_and_nothing_of_anybody_else(): void
    {
        $other = $this->person('Grace Hopper');
        app(AnnouncementService::class)->send($this->admin, 'fellow', (string) $this->fellow->id, 'For Ada', 'Well written.');
        app(AnnouncementService::class)->send($this->admin, 'fellow', (string) $other->id, 'For Grace', 'A private word.');
        $mine = $this->answered($this->fellow);
        $this->answered($other);
        FellowCurriculumProgress::create(['fellow_id' => $this->fellow->id, 'curriculum_activity_id' => $this->lesson->id, 'status' => CurriculumStatus::REJECTED, 'review_notes' => 'Name the source.', 'reviewer_id' => $this->admin->id, 'reviewed_at' => now()]);
        FellowNote::create(['fellow_id' => $this->fellow->id, 'author_id' => $this->admin->id, 'body' => 'Only for the team']);

        $all = $this->bubble($this->fellow);
        $now = collect($all['groups'])->firstWhere('key', 'now')['rows'];
        $this->assertSame(['message', 'answer', 'fix'], array_column($now, 'view'));
        $this->assertSame('For Ada', $now[0]['title']);
        $this->assertSame("help:{$mine->id}:" . now()->timestamp, $now[1]['key']);
        $this->assertSame('Name the source.', $now[2]['data']['notes']);
        $this->assertSame(3, $all['needs']);
        $this->assertStringNotContainsString('private word', json_encode($all));
        $this->assertStringNotContainsString('Only for the team', json_encode($all));
    }

    public function test_reading_a_message_in_the_bubble_is_the_same_as_reading_it_on_the_page(): void
    {
        app(AnnouncementService::class)->send($this->admin, 'fellow', (string) $this->fellow->id, 'For Ada', 'Well written.');
        $row = array_values($this->rows($this->fellow, 'now'))[0];
        $this->postJson($row['data']['read'])->assertOk()->assertJson(['ok' => true]);
        $this->assertNotNull(AnnouncementRecipient::sole()->acknowledged_at);
        $this->assertSame([], $this->rows($this->fellow, 'now'));
        $this->get(route('dashboard'))->assertOk()->assertDontSee('id="team-message"', false);
    }

    public function test_thanks_go_to_the_person_who_answered_and_only_once(): void
    {
        $help = $this->answered($this->fellow);
        $this->actingAs($this->person('Grace Hopper'))->postJson(route('bubble.thanks', $help))->assertForbidden();
        $this->actingAs($this->fellow)->postJson(route('bubble.thanks', $help))->assertOk();
        $this->postJson(route('bubble.thanks', $help))->assertOk();
        $this->assertSame(1, Notification::where('user_id', $this->admin->id)->where('title', 'like', '%thank%')->count());
        $this->assertSame([], $this->rows($this->fellow, 'now'));
        $this->assertSame('Ada says thank you', array_values($this->rows($this->admin, 'good'))[0]['title']);
        // The same question answered again is something new to read.
        $this->travel(5)->minutes();
        $help->update(['answer' => 'Or use a sum.', 'answered_at' => now()]);
        $this->assertCount(1, $this->rows($this->fellow, 'now'));
    }

    public function test_an_answer_that_was_read_on_the_questions_page_does_not_come_back(): void
    {
        $this->answered($this->fellow);
        $this->assertCount(1, $this->rows($this->fellow, 'now'));
        $this->get(route('help.index'))->assertOk();
        $this->assertSame([], $this->rows($this->fellow, 'now'));
    }

    public function test_later_means_tomorrow_morning_and_no_thanks_means_never(): void
    {
        $p = FellowCurriculumProgress::create(['fellow_id' => $this->fellow->id, 'curriculum_activity_id' => $this->lesson->id, 'status' => CurriculumStatus::REJECTED, 'review_notes' => 'Name the source.', 'reviewed_at' => now()]);
        $key = "fix:{$p->id}:" . now()->timestamp;
        $this->assertArrayHasKey($key, $this->rows($this->fellow));
        $this->postJson(route('bubble.away'), ['key' => $key, 'tomorrow' => true])->assertOk();
        $this->assertArrayNotHasKey($key, $this->rows($this->fellow));
        $this->travelTo(Carbon::parse('2026-12-17 04:59:00')); // 5:59 in Cameroon
        $this->assertArrayNotHasKey($key, $this->rows($this->fellow));
        $this->travelTo(Carbon::parse('2026-12-17 05:01:00'));
        $this->assertArrayHasKey($key, $this->rows($this->fellow));
        $this->postJson(route('bubble.away'), ['key' => $key])->assertOk();
        $this->travel(30)->days();
        $this->assertArrayNotHasKey($key, $this->rows($this->fellow));
        $this->postJson(route('bubble.away'), ['key' => 'a b<script>'])->assertUnprocessable();
    }

    public function test_good_news_is_read_when_it_was_enjoyed(): void
    {
        $note = Notification::send($this->fellow, Notification::TYPE_ACTIVITY_APPROVED, '🎉 Work approved', 'You earned 10 points.', []);
        Notification::send($this->fellow, Notification::TYPE_NEW_MESSAGE, 'Something else', 'x', []);
        $rows = $this->rows($this->fellow, 'good');
        $this->assertSame(["note:{$note->id}"], array_keys($rows));
        $this->assertSame('Work approved', $rows["note:{$note->id}"]['title']);
        $this->postJson(route('bubble.away'), ['key' => "note:{$note->id}"])->assertOk();
        $this->assertNotNull($note->fresh()->read_at);
        $this->assertSame([], $this->rows($this->fellow, 'good'));
        // Nobody can read the news of somebody else.
        $theirs = Notification::send($this->person('Grace Hopper'), Notification::TYPE_ACTIVITY_APPROVED, 'Hers', 'x', []);
        $this->actingAs($this->fellow)->postJson(route('bubble.away'), ['key' => "note:{$theirs->id}"])->assertOk();
        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_the_daily_review_can_be_answered_inside(): void
    {
        $card = FlashCard::create(['track_id' => $this->track->id, 'key' => 'c1-a', 'chapter' => 1, 'question' => 'What is `SUM`?', 'options' => ['a', 'b'], 'answer_index' => 1, 'explanation' => 'It adds.']);
        $this->assertSame('cards', $this->rows($this->fellow, 'today')['today:review']['view']);
        $cards = $this->getJson(route('bubble.cards'))->assertOk()->json('cards');
        $this->assertCount(1, $cards);
        $this->assertStringContainsString('<code>SUM</code>', $cards[0]['question']);
        $this->assertArrayNotHasKey('answer_index', $cards[0]);
        $this->postJson($cards[0]['url'], ['option' => 1])->assertOk()->assertJson(['correct' => true, 'answer_index' => 1]);
        // The list knows it at once, although it is kept for some minutes otherwise.
        $this->assertTrue($this->rows($this->fellow, 'today')['today:review']['done']);
        $this->getJson(route('bubble.cards'))->assertOk()->assertJson(['cards' => []]);
    }

    public function test_work_that_came_back_is_not_ticked_before_it_is_sent_again(): void
    {
        FellowCurriculumProgress::create(['fellow_id' => $this->fellow->id, 'curriculum_activity_id' => $this->lesson->id, 'status' => CurriculumStatus::REJECTED, 'review_notes' => 'Name the source.', 'reviewed_at' => now()]);
        $learn = $this->rows($this->fellow, 'today')['today:learn'];
        $this->assertSame(['Fix and send again: Counting sales', false], [$learn['title'], $learn['done']]);
        app(FellowActivityService::class)->record($this->fellow, 'step');
        $learn = $this->rows($this->fellow, 'today')['today:learn'];
        $this->assertSame(['Work on your lessons', true], [$learn['title'], $learn['done']]);
        $this->assertCount(1, $this->rows($this->fellow, 'now'));
    }

    public function test_a_row_of_practice_days_is_saved_in_the_evening_only(): void
    {
        foreach (['2026-12-13', '2026-12-14', '2026-12-15'] as $d) {
            FellowActivityDay::create(['fellow_id' => $this->fellow->id, 'day' => $d, 'kinds' => ['review' => 1]]);
        }
        $has = fn () => collect($this->rows($this->fellow, 'now'))->contains(fn ($r) => str_starts_with($r['key'], 'streak:'));
        $before = $has();
        $this->travelTo(Carbon::parse('2026-12-16 17:30:00'));
        $this->assertFalse($before);
        $streak = app(\App\Services\PracticeService::class)->stats($this->fellow, $this->track)['streak'];
        $this->assertSame($streak >= 2, $has());
    }

    public function test_one_tap_cheers_a_classmate_and_hidden_people_stay_hidden(): void
    {
        $mate = $this->person('Grace Hopper');
        $event = TrackFeedEvent::create(['fellow_id' => $mate->id, 'track_id' => $this->track->id, 'type' => 'milestone', 'title' => 'Grace finished Chapter 1', 'description' => 'x', 'event_key' => 'e1']);
        $row = $this->rows($this->fellow, 'new')["cheer:{$event->id}"];
        $this->postJson($row['data']['url'])->assertOk()->assertJson(['given' => true]);
        $this->assertArrayNotHasKey("cheer:{$event->id}", $this->rows($this->fellow, 'new'));
        $event->kudos()->delete();
        $mate->update(['show_in_track_feed' => false]);
        $this->assertArrayNotHasKey("cheer:{$event->id}", $this->rows($this->fellow, 'new'));
    }

    public function test_an_admin_who_looks_at_an_account_ticks_nothing(): void
    {
        $help = $this->answered($this->fellow);
        $note = Notification::send($this->fellow, Notification::TYPE_ACTIVITY_APPROVED, 'Work approved', 'x', []);
        $as = $this->actingAs($this->fellow)->withSession(['impersonate_original_id' => $this->admin->id]);
        $as->postJson(route('bubble.away'), ['key' => "note:{$note->id}"])->assertOk();
        $as->postJson(route('bubble.thanks', $help))->assertOk();
        $as->get(route('help.index'))->assertOk();
        $this->assertSame(0, BubbleMark::count());
        $this->assertNull($note->fresh()->read_at);
        $this->assertSame(0, Notification::where('user_id', $this->admin->id)->count());
    }

    // ---- where it is -------------------------------------------------------------------------------------------------

    public function test_the_bubble_is_on_the_pages_of_fellows_and_admins_with_one_mentor_window(): void
    {
        FellowCurriculumProgress::create(['fellow_id' => $this->fellow->id, 'curriculum_activity_id' => $this->lesson->id, 'status' => CurriculumStatus::IN_PROGRESS, 'started_at' => now()]);
        foreach ([route('dashboard') => null, route('curriculum.activity.show', $this->lesson) => $this->lesson->id, route('help.index') => null] as $page => $about) {
            $html = $this->actingAs($this->fellow->fresh())->get($page)->assertOk()->getContent();
            $this->assertStringContainsString('data-side="fellow"', $html, $page);
            $this->assertSame(1, substr_count($html, 'x-data="mentorChat('), $page);
            $this->assertSame(1, substr_count($html, 'function mentorChat('), $page);
            preg_match('/id="kb-conf">(.*?)<\/script>/s', $html, $m);
            $this->assertSame($about, json_decode($m[1], true)['activity'], $page);
        }
        $html = $this->actingAs($this->admin->fresh())->get(route('admin.support.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-side="admin"', $html);
        $this->assertStringContainsString('id="i-help"', $html);
        $this->actingAs($this->fellow->fresh())->getJson(route('admin.bubble.index'))->assertForbidden();
    }

    public function test_no_bubble_in_tests_and_races_or_when_the_portal_is_closed(): void
    {
        $names = collect(Route::getRoutes())->map(fn ($r) => (string) $r->getName())->filter();
        foreach (Bubble::QUIET as $pattern) {
            $this->assertTrue($names->contains(fn ($n) => \Illuminate\Support\Str::is($pattern, $n)), "No page is called {$pattern}.");
        }
        $this->actingAs($this->fellow)->get(route('typing.practice', 'test'))->assertOk()->assertDontSee('id="kb"', false);

        Fee::create(['reference' => 'T-1', 'fellow_id' => $this->fellow->id, 'title' => 'Internship fee', 'amount_total' => 1000, 'amount_paid' => 0, 'currency' => 'XAF', 'plan_type' => 'one_time',
            'first_due_date' => now()->subDays(20), 'final_due_date' => now()->subDays(20), 'grace_period_hours' => 48, 'status' => 'active', 'assigned_by' => $this->admin->id, 'assigned_at' => now()]);
        $this->actingAs($this->fellow->fresh())->get(route('help.index'))->assertOk()->assertDontSee('id="kb"', false);

        $recruiter = User::factory()->create(['role' => 'recruiter']);
        $recruiter->assignRole('recruiter');
        $this->assertNull(Bubble::side($recruiter, request()));
        $this->assertNull(Bubble::side(null, request()));
    }

    // ---- the team ----------------------------------------------------------------------------------------------------

    public function test_the_team_sees_what_waits_with_the_oldest_first(): void
    {
        $grace = $this->person('Grace Hopper');
        $this->travel(-5)->days();
        $old = $this->question($grace);
        $this->travelTo(Carbon::parse('2026-12-16 09:00:00'));
        $new = $this->question($this->fellow);
        $note = FellowNote::create(['fellow_id' => $this->fellow->id, 'author_id' => $this->admin->id, 'body' => 'Ask about the laptop', 'follow_up_on' => today()]);
        FellowNote::create(['fellow_id' => $this->fellow->id, 'author_id' => $this->admin->id, 'body' => 'Not yet', 'follow_up_on' => today()->addDay()]);
        FellowCurriculumProgress::create(['fellow_id' => $this->fellow->id, 'curriculum_activity_id' => $this->lesson->id, 'status' => CurriculumStatus::UNDER_REVIEW, 'submitted_at' => now()->subDay()]);

        $rows = $this->rows($this->admin, 'now');
        $this->assertSame(["ask:{$old->id}", "ask:{$new->id}", "follow:{$note->id}", 'pile:work:1'], array_keys($rows));
        $this->assertTrue($rows["ask:{$old->id}"]['hot']);
        $this->assertFalse($rows["ask:{$new->id}"]['hot']);
        $this->assertSame('5 days ago', $rows["ask:{$old->id}"]['since']);
        $this->assertSame('1 piece of work to read', $rows['pile:work:1']['title']);
    }

    public function test_a_pile_that_was_put_away_comes_back_only_when_it_grows(): void
    {
        $send = fn (User $u) => FellowCurriculumProgress::create(['fellow_id' => $u->id, 'curriculum_activity_id' => $this->lesson->id, 'status' => CurriculumStatus::UNDER_REVIEW, 'submitted_at' => now()]);
        $first = $send($this->fellow);
        $send($this->person('Grace Hopper'));
        $this->actingAs($this->admin)->postJson(route('admin.bubble.away'), ['key' => 'pile:work:2', 'tomorrow' => true])->assertOk();
        $this->assertSame([], $this->rows($this->admin, 'now'));
        $first->update(['status' => CurriculumStatus::COMPLETED]);
        $this->assertSame([], $this->rows($this->admin, 'now'));
        $send($this->person('Mary Jackson'));
        $send($this->person('Dorothy Vaughan'));
        $this->assertSame(['pile:work:3'], array_keys($this->rows($this->admin, 'now')));
    }

    public function test_an_answer_reaches_the_fellow_and_a_second_admin_cannot_write_over_it(): void
    {
        $help = $this->question($this->fellow);
        $this->actingAs($this->fellow)->postJson(route('admin.bubble.reply', $help), ['text' => 'I answer myself'])->assertForbidden();
        $this->actingAs($this->admin)->postJson(route('admin.bubble.reply', $help), ['text' => 'ok'])->assertUnprocessable();
        $this->postJson(route('admin.bubble.reply', $help), ['text' => 'Sort them first, then add.'])->assertOk()->assertJson(['said' => 'Sent to Ada.']);
        $this->postJson(route('admin.bubble.reply', $help), ['text' => 'Something different'])->assertStatus(409)->assertJson(['error' => 'Team Admin has answered this question already.']);
        $this->assertSame('Sort them first, then add.', $help->fresh()->answer);
        $row = array_values($this->rows($this->fellow, 'now'))[0];
        $this->assertSame(['answer', 'Sort them first, then add.'], [$row['view'], $row['data']['answer']]);
        $this->assertSame(1, Notification::where('user_id', $this->fellow->id)->count());
    }

    public function test_writing_to_a_fellow_keeps_a_note_and_leaves_them_in_peace_for_a_week(): void
    {
        FellowCurriculumProgress::create(['fellow_id' => $this->fellow->id, 'curriculum_activity_id' => $this->lesson->id, 'status' => CurriculumStatus::IN_PROGRESS, 'started_at' => now()->subDays(12)]);
        FellowActivityDay::create(['fellow_id' => $this->fellow->id, 'day' => now()->subDays(12)->toDateString(), 'kinds' => ['step' => 1]]);
        $this->artisan('support:watch')->assertSuccessful();
        $this->assertArrayHasKey("reach:{$this->fellow->id}", $this->rows($this->admin, 'reach'));

        $p = $this->getJson(route('admin.bubble.person', $this->fellow))->assertOk()->json();
        $this->assertStringStartsWith('Hello Ada, this is Team from I-NNOVA.', $p['draft']);
        $this->assertStringContainsString('Counting sales', $p['draft']);
        $this->assertNotEmpty($p['why']);

        $this->postJson($p['send'], ['text' => 'Hello Ada, how is it going?', 'how' => 'portal', 'remind' => true])->assertOk()->assertJson(['said' => 'Sent to Ada. I remind you in 3 days.']);
        $this->assertSame('Hello Ada, how is it going?', Announcement::sole()->body);
        $this->assertSame('2026-12-19', FellowNote::sole()->follow_up_on->toDateString());
        $this->assertSame([], $this->rows($this->admin, 'reach'));
        $this->assertSame('message', array_values($this->rows($this->fellow, 'now'))[0]['view']);

        // Ada works again: the team hears it once.
        $this->travel(1)->days();
        app(FellowActivityService::class)->record($this->fellow, 'step');
        $back = array_values($this->rows($this->admin, 'good'));
        $this->assertSame('Ada is back', $back[0]['title']);
        $this->postJson(route('admin.bubble.away'), ['key' => $back[0]['key']])->assertOk();
        $this->assertSame([], $this->rows($this->admin, 'good'));
    }

    public function test_whatsapp_keeps_only_the_note_and_a_closed_account_gets_nothing(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.bubble.write', $this->fellow), ['text' => 'Hello Ada, are you well?', 'how' => 'whatsapp'])->assertOk();
        $this->assertSame([0, 1, 1], [Announcement::count(), FellowNote::count(), SupportNudge::where('signal', ReachOut::WROTE)->count()]);
        $this->assertNull(FellowNote::sole()->follow_up_on);
        $this->fellow->update(['is_active' => false]);
        $this->postJson(route('admin.bubble.write', $this->fellow), ['text' => 'Hello Ada, are you well?', 'how' => 'portal'])->assertUnprocessable();
        $this->assertSame([0, 1], [Announcement::count(), FellowNote::count()]);
        $this->postJson(route('admin.bubble.write', $this->admin), ['text' => 'Hello, this is not a fellow', 'how' => 'portal'])->assertNotFound();
    }

    public function test_a_follow_up_is_done_or_comes_back_in_three_days(): void
    {
        $note = FellowNote::create(['fellow_id' => $this->fellow->id, 'author_id' => $this->admin->id, 'body' => 'Ask about the laptop', 'follow_up_on' => today()]);
        $this->actingAs($this->admin)->postJson(route('admin.bubble.follow', $note), ['what' => 'later'])->assertOk();
        $this->assertSame('2026-12-19', $note->fresh()->follow_up_on->toDateString());
        $this->assertSame([], $this->rows($this->admin, 'now'));
        $this->travelTo(Carbon::parse('2026-12-19 09:00:00'));
        $this->assertCount(1, $this->rows($this->admin, 'now'));
        $this->postJson(route('admin.bubble.follow', $note), ['what' => 'done', 'text' => 'The laptop works.'])->assertOk();
        $this->assertNotNull($note->fresh()->follow_up_done_at);
        $this->assertSame('Follow-up done: The laptop works.', FellowNote::latest('id')->first()->body);
        $this->assertSame([], $this->rows($this->admin, 'now'));
    }

    public function test_the_team_finds_a_fellow_by_a_part_of_the_name(): void
    {
        $this->person('Grace Hopper');
        $find = fn (string $q) => array_column($this->actingAs($this->admin)->getJson(route('admin.bubble.find', ['q' => $q]))->assertOk()->json('people'), 'name');
        $this->assertSame(['Grace Hopper'], $find('hopp'));
        $this->assertSame(['Ada Lovelace'], $find('ada'));
        $this->assertSame([], $find('a'));
        $this->assertSame([], $find('%%'));
        $this->assertSame([], $find('Team Admin'));
    }

    public function test_who_is_stuck_goes_before_who_left_and_who_never_began(): void
    {
        $sign = fn (string $key, ?int $days = null, int $weight = 3) => ['key' => $key, 'days' => $days, 'weight' => $weight];
        $stuck = ReachOut::rank([$sign('stuck')]);
        $week = ReachOut::rank([$sign('inactive', 8), $sign('overdue')]);
        $long = ReachOut::rank([$sign('inactive', 90)]);
        $never = ReachOut::rank([$sign('inactive')]);
        $this->assertTrue($stuck > $week && $week > $long && $long > $never);
        $this->assertSame('AL', AdminBubble::initials('Ada Lovelace'));
        $this->assertSame('A', AdminBubble::initials('Ada'));
    }

    public function test_here_means_the_fellow_themselves_a_moment_ago(): void
    {
        config(['session.driver' => 'database']);
        $row = fn (User $u, int $ago, array $data = []) => DB::table('sessions')->insert(['id' => uniqid('', true), 'user_id' => $u->id, 'payload' => base64_encode(serialize($data)), 'last_activity' => now()->timestamp - $ago]);
        $grace = $this->person('Grace Hopper');
        $mary = $this->person('Mary Jackson');
        $row($this->fellow, 20);
        $row($grace, 600);
        $row($mary, 20, ['impersonate_original_id' => $this->admin->id]);
        $this->assertSame([$this->fellow->id], Bubble::here([$this->fellow->id, $grace->id, $mary->id]));
        config(['session.driver' => 'array']);
        $this->assertSame([], Bubble::here([$this->fellow->id]));
    }

    public function test_words_about_time_and_titles(): void
    {
        $this->assertSame(['today', 'yesterday', '59 days ago', '2 months ago'], [Bubble::ago(now()), Bubble::ago(now()->subDay()), Bubble::ago(now()->subDays(59)), Bubble::ago(now()->subDays(60))]);
        $this->assertNull(Bubble::ago(null));
        $this->assertSame('Work approved', Bubble::plain('🎉 Work approved'));
        $this->assertSame('3 pieces of work', Bubble::plain('3 pieces of work'));
    }
}
