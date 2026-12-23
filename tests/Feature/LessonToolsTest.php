<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowTrack;
use App\Models\FoundationArea;
use App\Models\FoundationResult;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\TrackOrientation;
use App\Models\User;
use App\Services\CurriculumService;
use App\Services\LessonToolService;
use App\Services\PathwayService;
use App\Services\TypingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Lessons and the other pages of the portal, connected: the way there, the way back, and the result that comes by itself. */
class LessonToolsTest extends TestCase
{
    use RefreshDatabase;

    protected User $fellow;
    protected Track $track;
    protected TrackMilestone $chapter;
    protected TrackCurriculumActivity $lesson;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        foreach (['fellow', 'admin'] as $r) {
            Role::findOrCreate($r);
        }
        $this->track = Track::create(['name' => 'Data Science', 'slug' => 'data-science', 'category' => 'technical', 'description' => 'D.', 'is_active' => true]);
        $this->chapter = TrackMilestone::create(['track_id' => $this->track->id, 'title' => 'Chapter 1', 'description' => 'W.', 'sequence_order' => 1, 'is_active' => true]);
        $this->fellow = User::factory()->create(['profile_completed_at' => now(), 'role' => 'fellow', 'is_active' => true]);
        $this->fellow->assignRole('fellow');
        FellowTrack::create(['fellow_id' => $this->fellow->id, 'track_id' => $this->track->id, 'status' => 'approved', 'is_primary' => true, 'score' => 0, 'tier' => 'rookie', 'started_at' => now()->subWeeks(5)]);
        TrackOrientation::create(['fellow_id' => $this->fellow->id, 'track_id' => $this->track->id, 'completed_at' => now()->subWeeks(5)]);
        foreach (['computer' => 'Computer basics', 'maths' => 'Everyday maths'] as $key => $title) {
            FoundationArea::create(['key' => $key, 'title' => $title, 'icon' => 'x', 'summary' => 'S.', 'why' => 'W.', 'sort' => 1, 'is_active' => true,
                'content' => ['check' => ['questions' => [['key' => 'q1', 'question' => 'Q?', 'options' => ['a', 'b'], 'answer' => 1]]], 'lessons' => [], 'test' => ['questions' => []]]]);
        }
        $this->lesson = $this->lesson(['title' => 'Starting Point', 'evidence_requirements' => ['text'], 'instructions' => "### Key ideas\n- The **My Standing** page (`/my-standing`) shows it. The API answers on (`/login`).\n\n### Steps\n"
            . "1. **Take the 1-minute typing test** on the Typing page (`/typing`).\n2. **Take the Base Camp check** alone.\n3. **Rate yourself** in typing.\n4. **Plan your catch-up.** If a Base Camp area is below the target, name the lessons."]);
    }

    protected function lesson(array $with = []): TrackCurriculumActivity
    {
        return TrackCurriculumActivity::create($with + ['track_id' => $this->track->id, 'milestone_id' => $this->chapter->id, 'title' => 'A lesson', 'description' => 'L.', 'type' => 'reflection', 'career_capital_category' => 'technical',
            'points' => 10, 'is_active' => true, 'is_required' => true, 'sequence_order' => TrackCurriculumActivity::count() + 1]);
    }

    protected function start(CurriculumStatus $s = CurriculumStatus::IN_PROGRESS): FellowCurriculumProgress
    {
        return FellowCurriculumProgress::create(['fellow_id' => $this->fellow->id, 'curriculum_activity_id' => $this->lesson->id, 'status' => $s, 'started_at' => now()]);
    }

    protected function checked(string $area, float $percent): void
    {
        FoundationResult::create(['fellow_id' => $this->fellow->id, 'area' => $area, 'kind' => 'check', 'score' => 1, 'total' => 1, 'percent' => $percent, 'passed' => $percent >= 70]);
    }

    protected function typed(float $wpm = 41): void
    {
        app(TypingService::class)->save($this->fellow, 'test', ['wpm' => $wpm, 'accuracy' => 96, 'chars' => 200, 'seconds' => 60]);
    }

    public function test_a_step_knows_the_page_it_sends_the_fellow_to(): void
    {
        $this->assertSame(['typing-test'], LessonToolService::named('Take the 1-minute typing test on the Typing page (/typing).'));
        $this->assertSame(['base-camp-check'], LessonToolService::named('Take the Base Camp check (/base-camp).'));
        $this->assertSame(['base-camp'], LessonToolService::named('If a Base Camp area is low, name the Base Camp lessons.'));
        $this->assertSame(['advert'], LessonToolService::named('Open Job Market and the tab You vs a job advert.'), 'one button, not two');
        $this->assertSame(['job-market'], LessonToolService::named('Read the Job Market page (/job-market).'));
        $this->assertSame(['practice'], LessonToolService::named('Solve one problem from the Practice Lab (/practice).'));
        foreach (['Rate yourself in typing.', 'Send GET /api/practice and read /help-desk.', 'Open https://example.com/typing', 'Practise the role question.', 'Ask a person to read it.'] as $text) {
            $this->assertSame([], LessonToolService::named($text), $text);
        }
    }

    public function test_the_lesson_opens_the_page_and_the_page_leads_back_to_the_step(): void
    {
        $this->start();
        $there = route('typing.practice', ['mode' => 'test', 'from' => $this->lesson->id, 'step' => 'steps:1']);
        $this->actingAs($this->fellow)->get(route('curriculum.activity.show', $this->lesson))->assertOk()
            ->assertSee($there)->assertSee('Take the typing test')->assertSee('You need no screenshot')->assertSee('Open Base Camp')
            ->assertDontSee('<code>/typing</code>', false)->assertDontSee('<code>/my-standing</code>', false)->assertSee('<code>/login</code>', false);

        $home = route('curriculum.activity.show', $this->lesson) . '#step-steps-1';
        $this->get($there)->assertOk()->assertSee('Back to step 1 of')->assertSee($home, false);
        $this->get(route('typing.index'))->assertOk()->assertSee('Back to step 1 of'); // still on pages that belong to it
        $this->get(route('community.index'))->assertOk()->assertDontSee('Back to step 1 of');
        $this->get(route('curriculum.activity.show', $this->lesson))->assertOk();
        $this->get(route('typing.index'))->assertOk()->assertDontSee('Back to step 1 of'); // the fellow was back in the lesson
    }

    public function test_nobody_is_led_to_a_lesson_that_is_not_theirs(): void
    {
        $other = Track::create(['name' => 'Cloud', 'slug' => 'cloud', 'category' => 'technical', 'description' => 'D.', 'is_active' => true]);
        $this->lesson->forceFill(['track_id' => $other->id])->save();
        foreach ([$this->lesson->id, 'x', ['y']] as $from) {
            $this->actingAs($this->fellow)->get(route('typing.index', ['from' => $from, 'step' => 'steps:1']))->assertOk()->assertDontSee('of your lesson');
        }
    }

    public function test_a_result_ticks_its_step_and_goes_with_the_work(): void
    {
        $p = $this->start();
        $this->actingAs($this->fellow);
        $page = fn () => $this->get(route('curriculum.activity.show', $this->lesson))->assertOk();
        $page();
        $this->assertSame([], (array) $p->fresh()->checked_steps);

        $this->typed(30);
        $this->typed(41);
        $this->checked('maths', 100);
        $page()->assertSee('41 words a minute, 96% right');
        $this->assertSame(['steps:1'], $p->fresh()->checked_steps, 'half a check is not a check');

        $this->checked('computer', 40);
        $page()->assertSee('Below the target: Computer basics (40%)');
        $this->assertSame(['steps:1', 'steps:2'], $p->fresh()->checked_steps);

        $this->get(route('curriculum.submit.form', $p))->assertOk()->assertSee('Already here, nothing to upload')->assertDontSee('Choose files');
        $this->post(route('curriculum.submit', $p), ['evidence_text' => 'What I did: I measured where I start and made a plan.', 'ai_used' => 'no'])->assertSessionHasNoErrors();
        $sent = $p->fresh()->evidence['portal'];
        $this->assertSame(['typing-test', 'base-camp-check'], array_column($sent, 'key'));
        $this->assertStringContainsString('Computer basics 40%', $sent[1]['text']);
        $this->assertStringContainsString('- Typing test: 41 words a minute, 96% right', LessonToolService::lines($sent));

        $this->typed(80); // what was sent stays what it was
        $page()->assertSee('Measured by the portal')->assertSee('41 words a minute');
        $admin = User::factory()->create(['profile_completed_at' => now(), 'role' => 'admin', 'is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin)->get(route('admin.curriculum.reviews.show', $p))->assertOk()->assertSee('Measured by the portal')->assertSee('41 words a minute');
    }

    public function test_a_lesson_that_is_not_started_is_not_ticked(): void
    {
        $p = $this->start(CurriculumStatus::AVAILABLE);
        $this->typed();
        $this->actingAs($this->fellow)->get(route('curriculum.activity.show', $this->lesson))->assertOk();
        $this->assertSame([], (array) $p->fresh()->checked_steps);
    }

    public function test_the_loading_screen_is_there_from_the_first_moment(): void
    {
        $html = $this->actingAs($this->fellow)->get(route('curriculum.index'))->assertOk()->getContent();
        $this->assertStringContainsString('going__over', $html);
        $this->assertLessThan(strpos($html, '<header class="top"'), strpos($html, 'going__over'), 'before everything else on the page');
    }

    public function test_the_curriculum_asks_the_database_once_for_each_chapter_not_for_each_pair(): void
    {
        $this->track->forceFill(['experience' => ['pathways' => [['key' => 'a', 'title' => 'A', 'summary' => 'S.'], ['key' => 'b', 'title' => 'B', 'summary' => 'S.']]]])->save();
        for ($n = 2; $n <= 9; $n++) {
            $m = TrackMilestone::create(['track_id' => $this->track->id, 'title' => "Chapter {$n}", 'description' => 'W.', 'sequence_order' => $n, 'is_active' => true]);
            $a = TrackCurriculumActivity::create(['track_id' => $this->track->id, 'milestone_id' => $m->id, 'title' => "L{$n}", 'description' => 'L.', 'type' => 'research', 'career_capital_category' => 'technical', 'points' => 10, 'is_active' => true, 'is_required' => true, 'sequence_order' => 1]);
            if ($n < 9) {
                FellowCurriculumProgress::create(['fellow_id' => $this->fellow->id, 'curriculum_activity_id' => $a->id, 'status' => CurriculumStatus::COMPLETED]);
            }
        }
        FellowCurriculumProgress::create(['fellow_id' => $this->fellow->id, 'curriculum_activity_id' => $this->lesson->id, 'status' => CurriculumStatus::COMPLETED]);
        $pathways = app(PathwayService::class);
        $all = fn () => TrackMilestone::where('track_id', $this->track->id)->orderBy('sequence_order')->get()->map(fn ($m) => [$m->isUnlockedFor($this->fellow), $m->isCompletedBy($this->fellow)])->all();
        $this->assertSame($all(), $pathways->reading($all));
        $this->assertSame([true, false], $all()[8]);

        // Outside of reading() an answer is always fresh: a lesson can be approved in the middle of a request.
        FellowCurriculumProgress::where('fellow_id', $this->fellow->id)->where('curriculum_activity_id', $this->lesson->id)->update(['status' => CurriculumStatus::REJECTED->value]);
        $this->assertSame([false, false], $all()[8]);

        DB::enableQueryLog();
        $this->actingAs($this->fellow)->get(route('curriculum.index'))->assertOk();
        $tracks = collect(DB::getQueryLog())->filter(fn ($q) => preg_match('/^select \* from .tracks. where .tracks.\..id. = \? limit 1$/', $q['query']))->count();
        $this->assertLessThan(8, $tracks);
        $complete = collect(DB::getQueryLog())->filter(fn ($q) => preg_match('/^select count\(\*\) as aggregate from .fellow_curriculum_progress. where .fellow_id. = \? and .curriculum_activity_id. in \(\?\) and .status. = \?/', $q['query']))->count();
        $this->assertLessThanOrEqual(9, $complete, 'once for each of the nine chapters');
        $this->assertLessThan(200, count(DB::getQueryLog()));
        app(CurriculumService::class)->initializeFellowCurriculum($this->fellow, $this->track);
        $this->assertSame(8, FellowCurriculumProgress::where('fellow_id', $this->fellow->id)->count(), 'nothing twice, and nothing in the last chapter, which is closed');
    }
}
