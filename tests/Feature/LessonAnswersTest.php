<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\CurriculumSubmissionUpdate;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowTrack;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\TrackOrientation;
use App\Models\User;
use App\Services\AiReview\EvidenceCollector;
use App\Services\CoachService;
use App\Services\MentorService;
use App\Support\LessonAnswers;
use App\Support\LessonSteps;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Questions that are answered inside a lesson: the box, the tick, what is sent and what the reviewer reads. */
class LessonAnswersTest extends TestCase
{
    use RefreshDatabase;

    protected User $fellow;
    protected Track $track;
    protected TrackCurriculumActivity $lesson;

    protected const TEXT = "### Goal\nStart.\n\n### Key ideas\n1. Measure first.\n2. Then change.\n\n### Steps\n1. **Take a look.**\n2. **Check your laptop.** Write down the RAM. {answer}\n\n"
        . "### Part 1: Rate yourself (1 to 5) {rating}\nTap a number.\n\n1. Typing\n2. Git\n\n### Part 2: Quick questions (no AI, no search) {answers}\n1. What is 10% of 6,600?\n2. What does `.js` mean?\n\n"
        . "### Self-check\n- [ ] It is honest.\n\n### What to submit {answers}\n- Nothing to upload.";

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Queue::fake();
        foreach (['fellow', 'admin'] as $r) {
            Role::findOrCreate($r);
        }
        $this->track = Track::create(['name' => 'Data Science', 'slug' => 'data-science', 'category' => 'technical', 'description' => 'D.', 'is_active' => true]);
        $chapter = TrackMilestone::create(['track_id' => $this->track->id, 'title' => 'Chapter 1', 'description' => 'W.', 'sequence_order' => 1, 'is_active' => true]);
        $this->fellow = User::factory()->create(['profile_completed_at' => now(), 'role' => 'fellow', 'is_active' => true]);
        $this->fellow->assignRole('fellow');
        FellowTrack::create(['fellow_id' => $this->fellow->id, 'track_id' => $this->track->id, 'status' => 'approved', 'is_primary' => true, 'score' => 0, 'tier' => 'rookie', 'started_at' => now()->subWeeks(5)]);
        TrackOrientation::create(['fellow_id' => $this->fellow->id, 'track_id' => $this->track->id, 'completed_at' => now()->subWeeks(5)]);
        $this->lesson = TrackCurriculumActivity::create(['track_id' => $this->track->id, 'milestone_id' => $chapter->id, 'title' => 'Starting Point', 'description' => 'L.', 'type' => 'reflection', 'career_capital_category' => 'technical',
            'points' => 10, 'is_active' => true, 'is_required' => true, 'sequence_order' => 1, 'evidence_requirements' => ['text'], 'instructions' => self::TEXT]);
    }

    protected function start(CurriculumStatus $s = CurriculumStatus::IN_PROGRESS, array $with = []): FellowCurriculumProgress
    {
        return FellowCurriculumProgress::create($with + ['fellow_id' => $this->fellow->id, 'curriculum_activity_id' => $this->lesson->id, 'status' => $s, 'started_at' => now()]);
    }

    protected function answer(string $key, ?string $text, ?int $rate = null)
    {
        return $this->actingAs($this->fellow)->postJson(route('curriculum.activity.answer', $this->lesson), ['key' => $key, 'text' => $text, 'rate' => $rate]);
    }

    public function test_the_lesson_text_says_which_points_are_questions_and_every_step_has_a_clear_name(): void
    {
        $s = collect(LessonSteps::parse(self::TEXT))->keyBy('key');
        $this->assertSame('text', $s['key-ideas']['kind']); // a list to read, before the steps, is nothing to tick
        $this->assertSame(['step 1', 'step 2'], array_column($s['steps']['items'], 'name'));
        $this->assertSame([null, 'answer'], array_column($s['steps']['items'], 'asks'));
        $this->assertSame(['Part 1, skill 1', 'Part 1, skill 2'], array_column($s['part-1-rate-yourself-1-to-5']['items'], 'name'));
        $this->assertSame(['rating', 'rating'], array_column($s['part-1-rate-yourself-1-to-5']['items'], 'asks'));
        $this->assertSame('Part 2, question 2', $s['part-2-quick-questions-no-ai-no-search']['items'][1]['name']);
        $this->assertTrue($s['part-2-quick-questions-no-ai-no-search']['alone']);
        $shown = $s->flatMap(fn ($x) => [$x['title'], (string) $x['intro'], (string) $x['outro'], ...array_column($x['items'], 'plain')])->implode(' ');
        $this->assertStringNotContainsString('{', $shown);
        $this->assertStringNotContainsString('{answers}', LessonSteps::bare(self::TEXT));
        $this->assertTrue(LessonAnswers::areAll($this->lesson));
        // Code that looks like a mark stays code, and an old lesson keeps its keys and numbers.
        $this->assertStringContainsString('{answer}', (string) LessonSteps::parse("### Steps\n1. Write `<p>{answer}</p>`")[0]['items'][0]['html']);
        $this->assertNull(LessonSteps::parse("### Steps\n1. Write `{answer}`")[0]['items'][0]['asks']);
        $old = LessonSteps::parse("### Steps\n1. A\n2. B\n\n### Save your work to GitHub\n1. C\n2. D");
        $this->assertSame(['step 1', 'step 2', 'Save your work to GitHub, step 1', 'Save your work to GitHub, step 2'], collect($old)->flatMap(fn ($x) => array_column($x['items'], 'name'))->all());
        $this->assertSame(['steps:1', 'steps:2', 'save-your-work-to-github:1', 'save-your-work-to-github:2'], LessonSteps::keys($old));
    }

    public function test_an_answer_is_kept_and_ticks_its_question(): void
    {
        $p = $this->start();
        $r1 = 'part-1-rate-yourself-1-to-5:1';
        $this->answer($r1, null, 3)->assertOk()->assertJson(['done' => false]); // the number alone is not enough
        $this->answer($r1, "  I type with two fingers.\r\n", 3)->assertOk()->assertJson(['done' => true]);
        $this->answer('steps:2', 'HP, 8 GB')->assertOk()->assertJson(['done' => true, 'checked' => [$r1, 'steps:2']]);
        $p->refresh();
        $this->assertSame(['I type with two fingers.', 3], [$p->answers[$r1]['text'], $p->answers[$r1]['rate']]);
        $this->assertEqualsCanonicalizing([$r1, 'steps:2'], $p->checked_steps);
        $this->answer('steps:2', '  ')->assertOk()->assertJson(['done' => false]); // emptied again
        $p->refresh();
        $this->assertArrayNotHasKey('steps:2', $p->answers);
        $this->assertSame([$r1], $p->checked_steps);
        $this->assertSame([1, 5], LessonAnswers::count($this->lesson, $p->answers));

        $this->answer('steps:1', 'x')->assertStatus(422); // no question
        $this->answer('nothing:9', 'x')->assertStatus(422);
        $this->answer($r1, 'x', 6)->assertStatus(422);
        $this->answer($r1, str_repeat('a', LessonAnswers::MAX + 1), 3)->assertStatus(422);
        // A question is not ticked by hand, a step is.
        $this->postJson(route('curriculum.activity.steps', $this->lesson), ['key' => 'steps:2', 'done' => true])->assertStatus(422);
        $this->postJson(route('curriculum.activity.steps', $this->lesson), ['key' => 'steps:1', 'done' => true])->assertOk();

        $p->update(['status' => CurriculumStatus::SUBMITTED]);
        $this->answer($r1, 'Changed while it is read', 5)->assertStatus(409);
        $p->update(['status' => CurriculumStatus::LOCKED]);
        $this->answer($r1, 'x', 5)->assertStatus(403);
        $this->assertSame('I type with two fingers.', $p->fresh()->answers[$r1]['text']);
        $other = User::factory()->create(['role' => 'fellow', 'is_active' => true]);
        $this->actingAs($other)->postJson(route('curriculum.activity.answer', $this->lesson), ['key' => $r1, 'text' => 'x'])->assertStatus(403);
    }

    public function test_the_lesson_shows_the_boxes_and_says_where_to_go_on(): void
    {
        $p = $this->start(with: ['checked_steps' => ['steps:1', 'steps:2', 'part-1-rate-yourself-1-to-5:1', 'part-1-rate-yourself-1-to-5:2', 'part-2-quick-questions-no-ai-no-search:1']]);
        $page = $this->actingAs($this->fellow)->get(route('curriculum.activity.show', $this->lesson))->assertOk()
            ->assertSee('Your answer to Part 2, question 2')->assertSee('I don\'t know yet', false)->assertSee('5: I could teach it', false)->assertDontSee('{answers}')->assertDontSee('{rating}')->assertDontSee('@include');
        $this->assertSame(5, substr_count($page->getContent(), 'aria-label="Your answer to '));
        $at = CoachService::place($p->setRelation('curriculumActivity', $this->lesson));
        $this->assertSame(['Part 2, question 2', 'Part 2, question 2', 6, 6], [$at['name'], $at['at'], $at['n'], $at['total']]);
        $prompt = new \ReflectionMethod(MentorService::class, 'systemPrompt');
        $this->assertStringContainsString('answered alone, without AI', $prompt->invoke(app(MentorService::class), $this->fellow, $this->track, 'activity', $this->lesson->id));
    }

    public function test_the_answers_go_with_the_work_and_only_the_own_words_are_compared(): void
    {
        $p = $this->start(with: ['answers' => ['part-1-rate-yourself-1-to-5:2' => ['text' => 'I pushed one repository.', 'rate' => 2], 'steps:2' => ['text' => 'HP, 8 GB']]]);
        $this->actingAs($this->fellow)->get(route('curriculum.submit.form', $p))->assertOk()->assertSee('Your answers')->assertSee('Part 2: Quick questions')->assertSee('Add something in your own words')->assertDontSee('Four parts make it easy');
        // What was typed on the send page a second ago comes with the form; keys that are no question are left out.
        $this->post(route('curriculum.submit', $p), ['ai_used' => 'no', 'evidence_text' => 'One more thing.', 'answers' => json_encode(['part-2-quick-questions-no-ai-no-search:1' => ['text' => '660 FCFA'], 'steps:1' => ['text' => 'no']])])->assertRedirect();
        $p->refresh();
        $this->assertSame(CurriculumStatus::SUBMITTED, $p->status);
        $this->assertSame('660 FCFA', $p->answers['part-2-quick-questions-no-ai-no-search:1']['text']);
        $sent = $p->evidence;
        $this->assertSame('One more thing.', $sent['own_text']);
        $this->assertSame(['Steps', 'Part 1: Rate yourself (1 to 5)', 'Part 2: Quick questions (no AI, no search)'], array_column($sent['answers'], 'title'));
        $this->assertSame(['n' => 2, 'q' => 'Check your laptop', 'text' => 'HP, 8 GB'], $sent['answers'][0]['items'][0]);
        $this->assertStringContainsString("PART 1: RATE YOURSELF (1 TO 5)\n1. Typing\n(no answer)\n2. Git\n2 of 5. I pushed one repository.", $sent['evidence_text']);
        $this->assertStringEndsWith('One more thing.', $sent['evidence_text']);

        $package = app(EvidenceCollector::class)->collect($p->fresh());
        $this->assertStringNotContainsString('What is 10%', $package['submission']['own_words']);
        $this->assertStringContainsString('660 FCFA', $package['submission']['own_words']);
        $this->assertStringNotContainsString('{answers}', $package['activity']['instructions']);

        $this->get(route('curriculum.activity.show', $this->lesson))->assertOk()->assertSee('What does .js mean?')->assertSee('No answer')->assertSee('Added in their own words');
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'profile_completed_at' => now()]);
        $admin->assignRole('admin');
        $this->actingAs($admin)->get(route('admin.curriculum.reviews.show', $p))->assertOk()->assertSee('I pushed one repository.')->assertSee('Check your laptop')->assertSee('One more thing.');
    }

    public function test_work_sent_before_the_boxes_keeps_its_text_and_approved_work_can_be_improved(): void
    {
        $p = $this->start(CurriculumStatus::COMPLETED, ['evidence' => ['evidence_text' => 'Part 1: my old ratings.'], 'score_awarded' => 80, 'points_awarded' => 8, 'completed_at' => now()]);
        $this->actingAs($this->fellow)->get(route('curriculum.submit.form', $p))->assertOk()->assertSee('What you sent before is still below')->assertSee('my old ratings');
        $this->answer('steps:2', 'HP, 8 GB')->assertOk();
        $this->post(route('curriculum.submit', $p), ['ai_used' => 'no', 'evidence_text' => 'Part 1: my old ratings.'])->assertRedirect();
        $u = CurriculumSubmissionUpdate::firstOrFail();
        $this->assertSame(['HP, 8 GB', 'Part 1: my old ratings.'], [$u->evidence['answers'][0]['items'][0]['text'], $u->evidence['own_text']]);
        $this->assertArrayNotHasKey('answers', $p->fresh()->evidence);
    }
}
