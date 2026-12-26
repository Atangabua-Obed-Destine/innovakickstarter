<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\InterviewStatus;
use App\Models\FellowCurriculumProgress;
use App\Models\InternshipProfile;
use App\Models\InterviewSession;
use App\Models\Notification;
use App\Services\AttestationRecordBuilder;
use App\Services\CareerCapitalCalculator;
use App\Services\CurriculumService;
use App\Services\Interview\FellowInterviewContext;
use App\Services\Interview\InterviewPlanner;
use App\Services\Interview\InterviewScorer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The first interview of a track is a warm-up: every honest try counts. Questions keep the lesson's promise, and a failed scoring is tried again. */
class InterviewWarmUpTest extends TestCase
{
    use InterviewFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInterviews();
        $this->importBlueprint();
    }

    /** A finished interview with this many of the two questions answered, scored at this level (1 = weakest). */
    protected function take(InterviewSession $interview, int $answers, int $level): InterviewSession
    {
        $this->actingAs($this->fellow)->postJson(route('interviews.begin', $interview), ['consent' => 1])->assertOk();
        $this->ai['score'] = $this->scored($level);
        for ($i = 0; $i < 6 && $interview->fresh()->status === InterviewStatus::IN_PROGRESS; $i++) {
            $turn = $this->getJson(route('interviews.state', $interview))->json();
            if (empty($turn['prompt'])) {
                break;
            }
            $item = $turn['prompt']['n'];
            if ($item > $answers) {
                break;
            }
            $text = "Answer {$item}: I count the rows of every branch and I check the total.";
            $this->postJson(route('interviews.answer', $interview), ['turn' => $turn['turn'], 'answer' => $text, 'code' => $turn['prompt']['answer_mode'] === 'voice' ? null : 'SELECT branch FROM sales;'])->assertOk();
        }
        if ($interview->fresh()->status === InterviewStatus::IN_PROGRESS) {
            $this->postJson(route('interviews.finish', $interview))->assertOk();
        }

        return $interview->fresh();
    }

    protected function scored(int $level): array
    {
        return [
            'dimensions' => array_map(fn ($k) => ['key' => $k, 'level' => $level, 'evidence' => [], 'comment' => 'A comment.'], ['sql_skill', 'reasoning', 'communication', 'ownership']),
            'summary' => 'You tried every question.', 'strengths' => ['You stayed calm.'], 'improvements' => ['Say why.'],
            'questions' => [], 'next_steps' => [],
        ];
    }

    public function test_a_warm_up_counts_with_a_low_score_and_leaves_no_score_behind(): void
    {
        [$activity, $progress, $interview] = $this->startInterview(['warm_up' => true, 'min_score' => 70]);
        $this->assertTrue($interview->isWarmUp());
        $this->actingAs($this->fellow)->get(route('curriculum.activity.show', $activity))->assertOk()
            ->assertSee('A warm-up, without a pass mark')->assertSee('Every honest try counts')->assertDontSee('out of 100 to pass');
        $this->milestone->update(['story' => ['chapter' => 'Chapter 1: First day']]);
        $this->get(route('interviews.index'))->assertOk()->assertSee('This one counts for Chapter 1.');
        $this->get(route('interviews.room', $interview))->assertOk()->assertSee('Your warm-up interview')->assertSee('there is no pass mark')->assertDontSee('The pass mark is');

        $interview = $this->take($interview, 2, 1);
        $this->assertLessThan(60, (float) $interview->score);
        $this->assertTrue($interview->scorecard['passed']);
        $this->assertTrue($interview->scorecard['warm_up']);

        $progress->refresh();
        $this->assertSame(CurriculumStatus::SUBMITTED, $progress->status);
        $this->assertStringContainsString('2 of 2 questions answered', $progress->evidence['evidence_text']);
        $this->assertNull($progress->score_awarded);
        $this->get(route('interviews.show', $interview))->assertOk()->assertSee('Your warm-up is done')->assertDontSee('points were missing')->assertDontSee('An employer would say');
        $this->get(route('interviews.index'))->assertOk()->assertSee('Your warm-up, it counts')->assertSee('A person looks at it now');
        $this->get(route('curriculum.activity.show', $activity))->assertOk()->assertSee('Your interview is with a reviewer')->assertSee('It counts')->assertDontSee('What you submitted')->assertDontSee('Submitted automatically');
        $this->assertDatabaseHas('notifications', ['user_id' => $this->fellow->id, 'title' => 'Your warm-up interview is scored']);

        // The reviewer sees the rule, and approving gives all points and still no score.
        $this->actingAs($this->admin)->get(route('admin.interviews.show', $interview))->assertOk()->assertSee('any honest try counts')->assertSee('It counts');
        app(CurriculumService::class)->reviewSubmission($this->admin, $progress->id, 'approve', ['feedback' => 'Good start.']);
        $progress->refresh();
        $this->assertSame(CurriculumStatus::COMPLETED, $progress->status);
        $this->assertNull($progress->score_awarded);
        $this->assertSame(10, $progress->points_awarded);
        $this->actingAs($this->fellow)->get(route('curriculum.activity.show', $activity))->assertOk()->assertSee('Approved');

        // A low warm-up pulls nothing down.
        $this->assertSame(0.0, app(CareerCapitalCalculator::class)->mockInterviewScore($this->fellow, $this->track));
        $this->assertSame(1, FellowCurriculumProgress::whereNull('score_awarded')->count());
        $this->assertNull(FellowCurriculumProgress::where('fellow_id', $this->fellow->id)->where('status', 'completed')->avg('score_awarded'));
    }

    public function test_a_warm_up_with_too_few_answers_does_not_count_and_can_be_taken_again_at_once(): void
    {
        [$activity, $progress, $interview] = $this->startInterview(['warm_up' => true]);
        $interview = $this->take($interview, 0, 4);
        $this->assertFalse($interview->reached());
        $this->assertSame(CurriculumStatus::IN_PROGRESS, $progress->fresh()->status);
        $standing = app(CurriculumService::class)->interviewStanding($this->fellow, $activity);
        $this->assertFalse($standing['passed']);
        $this->assertNull($standing['retake_at']);
        $this->get(route('interviews.show', $interview))->assertOk()->assertSee('Too few answers to count')->assertSee('0 of 2 questions');
        $this->get(route('curriculum.activity.show', $activity))->assertOk()->assertSee('Take it again');

        $again = app(CurriculumService::class)->launchInterviewAttempt($this->fellow, $activity->id);
        $this->take($again, 1, 1); // half of the questions is enough
        $this->assertSame(CurriculumStatus::SUBMITTED, $progress->fresh()->status);
    }

    public function test_a_normal_interview_still_needs_its_pass_mark_and_a_practice_one_is_never_a_warm_up(): void
    {
        [, $progress, $interview] = $this->startInterview();
        $this->assertFalse($interview->isWarmUp());
        $interview = $this->take($interview, 2, 1);
        $this->assertFalse($interview->reached());
        $this->assertSame(CurriculumStatus::IN_PROGRESS, $progress->fresh()->status);
        $this->get(route('interviews.show', $interview))->assertOk()->assertSee('points were missing');

        $this->assertFalse((new InterviewSession)->forceFill(['is_practice' => true, 'context' => ['warm_up' => true]])->isWarmUp());
    }

    public function test_the_questions_keep_to_the_topics_the_lesson_announced(): void
    {
        $context = app(FellowInterviewContext::class);
        $this->assertSame(['GROUP BY', 'WHERE vs HAVING'], $context->announced($this->mockActivity()));
        $this->assertSame(['Why you chose data', 'How you keep a promise to a client'], $context->announced($this->activity(['type' => 'mock_interview',
            'description' => "Talk with a hiring manager.\n\n**Focus areas:**\n1. Why you chose data\n2. How you keep a promise\n   to a client\n"])));
        $this->assertSame([], $context->announced($this->lesson));
        $this->assertSame([], $context->announced(null));

        // Of the bank questions of this chapter, the ones about the announced topics come first.
        $bp = $this->blueprint();
        $about = ['chapter' => ['milestone_title' => 'SQL Basics', 'difficulty' => 'beginner'], 'pathway' => null];
        $first = fn (array $topics) => app(InterviewPlanner::class)->candidates($bp, $about + ['announced' => $topics], [])[0]['id'];
        $this->assertSame('ds-com-2', $first(['A query with a wrong result']));
        $this->assertSame('ds-com-1', $first(['Talking to a shop manager']));

        // The AI is told about them too.
        [, , $interview] = $this->startInterview();
        $this->assertSame(['GROUP BY', 'WHERE vs HAVING'], $interview->context['announced']);
        $sent = collect($this->aiCalls)->map(fn ($c) => json_encode($c))->implode(' ');
        $this->assertStringContainsString('topics_to_prepare', $sent);
        $this->assertStringContainsString('WHERE vs HAVING', $sent);
    }

    public function test_a_failed_scoring_is_tried_again_by_itself_and_then_the_team_is_told(): void
    {
        [$activity, $progress, $interview] = $this->startInterview();
        $this->actingAs($this->fellow)->postJson(route('interviews.begin', $interview), ['consent' => 1])->assertOk();
        $this->postJson(route('interviews.answer', $interview), ['turn' => 1, 'code' => 'SELECT branch, COUNT(*) FROM sales GROUP BY branch;'])->assertOk();
        $this->ai['score'] = null;
        $this->postJson(route('interviews.finish', $interview))->assertOk();
        $this->assertSame('later', $interview->fresh()->waitsForScore());
        $told = fn () => Notification::where('user_id', $this->fellow->id)->where('title', 'like', 'Your interview is saved%')->count();
        $this->assertSame(1, $told());

        // Not before its time.
        $this->travel(5)->minutes();
        $this->artisan('interviews:expire')->assertSuccessful();
        $this->assertSame(1, $interview->fresh()->scorecard['tries']);

        foreach (InterviewScorer::TRY_AGAIN_AFTER as $i => $wait) {
            $this->assertSame(0, Notification::where('user_id', $this->admin->id)->where('title', 'An interview needs a score from you')->count());
            $this->travel($wait + 1)->minutes();
            $this->artisan('interviews:expire', ['--dry-run' => true])->expectsOutputToContain('Would score 1 again')->assertSuccessful();
            $this->artisan('interviews:expire')->expectsOutputToContain('Scoring 1 again')->assertSuccessful();
            $this->assertSame($i + 2, $interview->fresh()->scorecard['tries']);
        }
        $this->assertSame(1, $told());
        $this->assertSame('person', $interview->fresh()->waitsForScore());
        $this->assertSame(1, Notification::where('user_id', $this->admin->id)->where('title', 'An interview needs a score from you')->count());
        $this->get(route('curriculum.activity.show', $activity))->assertOk()->assertSee('A person on the team gives the score');
        $this->travel(2)->hours();
        $this->artisan('interviews:expire')->expectsOutputToContain('Closed 0 interview(s).')->assertSuccessful();
        $this->assertSame(5, $interview->fresh()->scorecard['tries']);
    }

    public function test_a_second_try_that_works_scores_the_interview_and_one_that_got_lost_is_picked_up(): void
    {
        [, $progress, $interview] = $this->startInterview();
        $this->actingAs($this->fellow)->postJson(route('interviews.begin', $interview), ['consent' => 1])->assertOk();
        $this->postJson(route('interviews.answer', $interview), ['turn' => 1, 'code' => 'SELECT branch, COUNT(*) FROM sales GROUP BY branch;'])->assertOk();
        $this->ai['score'] = null;
        $this->postJson(route('interviews.finish', $interview))->assertOk();

        $this->ai['score'] = $this->scored(4);
        $this->travel(11)->minutes();
        $this->artisan('interviews:expire')->assertSuccessful();
        $interview->refresh();
        $this->assertSame('done', $interview->scoring_status);
        $this->assertGreaterThan(60, (float) $interview->score);
        $this->assertSame(CurriculumStatus::SUBMITTED, $progress->fresh()->status);

        // Queued, but no worker took it.
        $interview->forceFill(['score' => null, 'scoring_status' => 'queued', 'scorecard' => null, 'completed_at' => now()])->save();
        $this->artisan('interviews:expire')->assertSuccessful();
        $this->assertSame('queued', $interview->fresh()->scoring_status);
        $this->travel(16)->minutes();
        $this->artisan('interviews:expire')->assertSuccessful();
        $this->assertSame('done', $interview->fresh()->scoring_status);
    }

    public function test_the_attestation_leaves_a_warm_up_out_of_scores(): void
    {
        [, $progress, $interview] = $this->startInterview(['warm_up' => true]);
        $this->take($interview, 2, 1);
        app(CurriculumService::class)->reviewSubmission($this->admin, $progress->id, 'approve', ['feedback' => 'Good.']);
        $record = app(AttestationRecordBuilder::class)->build(InternshipProfile::create(['user_id' => $this->fellow->id, 'type' => 'academic', 'institution_name' => 'University of Bamenda',
            'supervisor_name' => 'Dr Nkeng', 'supervisor_contact' => '677000000', 'letter_path' => 'letters/test.pdf', 'requested_start_date' => now()->subMonth(), 'requested_end_date' => now()->addMonth(),
            'status' => InternshipProfile::STATUS_ACTIVE, 'approved_start_date' => now()->subMonth(), 'approved_end_date' => now()->addDay()]));
        $this->assertSame(0, $record['interviews']['count']);
        $this->assertNull($record['tracks'][0]['curriculum']['average_score']);
        $this->assertNull($record['tracks'][0]['curriculum']['milestones'][0]['activities'][0]['score']);
    }

    public function test_saving_the_lesson_in_the_admin_keeps_the_topics_and_the_warm_up(): void
    {
        $activity = $this->mockActivity(['warm_up' => true, 'mode' => 'ai']);
        $form = ['title' => 'Mock Interview: a new title', 'description' => 'Talk.', 'type' => 'mock_interview', 'career_capital_category' => 'interview', 'points' => 10, 'sequence_order' => 9,
            'difficulty_level' => 'beginner', 'deadline_days' => 3, 'grace_period_days' => 1, 'late_penalty_percent' => 15, 'is_required' => 1, 'required_evidence' => ['interview_session'],
            'interview_config' => ['type' => 'behavioral', 'mode' => 'ai', 'min_score' => 65, 'count' => 1, 'difficulty' => 'beginner', 'warm_up' => 1]];
        $save = fn (array $data) => $this->actingAs($this->admin)->put(route('admin.curriculum.activities.update', [$this->track, $activity]), $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($this->admin)->get(route('admin.curriculum.activities.edit', [$this->track, $activity]))->assertOk()->assertSee('Warm-up: no pass mark');

        $save($form);
        $config = $activity->fresh()->interview_config;
        $this->assertSame(['GROUP BY', 'WHERE vs HAVING'], $config['topics']);
        $this->assertTrue($config['warm_up']);
        $this->assertEquals(65, $config['min_score']);

        unset($form['interview_config']['warm_up']);
        $save($form);
        $this->assertArrayNotHasKey('warm_up', $activity->fresh()->interview_config);
    }

    public function test_many_small_requests_never_stop_the_interview_from_ending(): void
    {
        [, , $interview] = $this->startInterview();
        $this->actingAs($this->fellow)->postJson(route('interviews.begin', $interview), ['consent' => 1])->assertOk();
        for ($i = 0; $i < 25; $i++) {
            $this->postJson(route('interviews.events', $interview), ['events' => []])->assertOk();
        }
        $this->ai['score'] = $this->scored(2);
        $this->postJson(route('interviews.finish', $interview))->assertOk(); // 10 a minute, counted for itself
        for ($i = 0; $i < 9; $i++) {
            $this->postJson(route('interviews.finish', $interview));
        }
        $this->postJson(route('interviews.finish', $interview))->assertStatus(429);
    }

    /** An interview from before the rule: two questions, both answered. */
    protected function older(\App\Models\TrackCurriculumActivity $activity, FellowCurriculumProgress $progress, float $score, array $more = []): InterviewSession
    {
        return $this->scoredSession($activity, $progress, $score, $more + ['plan' => ['items' => [['n' => 1, 'question' => 'First?'], ['n' => 2, 'question' => 'Second?']]], 'context' => ['pass_mark' => 60],
            'responses' => [['item' => 1, 'question' => 'First?', 'answer' => 'One.'], ['item' => 2, 'question' => 'Second?', 'answer' => 'Two.']], 'scorecard' => ['overall' => $score, 'pass_mark' => 60, 'passed' => false, 'dimensions' => []]]);
    }

    public function test_a_lesson_that_becomes_a_warm_up_sends_older_tries_to_a_reviewer(): void
    {
        [$activity, $progress, $first] = $this->startInterview();
        $first->delete();
        $old = $this->older($activity, $progress, 45);
        $this->assertFalse(app(CurriculumService::class)->interviewStanding($this->fellow, $activity)['passed']);
        // Somebody else is in the middle of theirs, a third one was approved long ago.
        $other = \App\Models\User::factory()->create(['role' => 'fellow']);
        $theirs = FellowCurriculumProgress::create(['fellow_id' => $other->id, 'curriculum_activity_id' => $activity->id, 'status' => CurriculumStatus::IN_PROGRESS]);
        $open = InterviewSession::create(['fellow_id' => $other->id, 'track_id' => $this->track->id, 'type' => 'behavioral', 'mode' => 'ai', 'status' => 'in_progress', 'context' => ['warm_up' => false, 'pass_mark' => 60],
            'plan' => ['items' => [['n' => 1]]], 'engine_version' => '2', 'title' => 'Open', 'curriculum_activity_id' => $activity->id, 'curriculum_progress_id' => $theirs->id]);
        $third = \App\Models\User::factory()->create(['role' => 'fellow']);
        $done = FellowCurriculumProgress::create(['fellow_id' => $third->id, 'curriculum_activity_id' => $activity->id, 'status' => CurriculumStatus::COMPLETED, 'score_awarded' => 85]);
        $good = $this->older($activity, $done, 85, ['fellow_id' => $third->id]);

        $this->assertSame(1, app(CurriculumService::class)->interviewRulesChanged(tap($activity)->update(['interview_config' => ['warm_up' => true] + $activity->interview_config])));

        $progress->refresh();
        $this->assertSame(CurriculumStatus::SUBMITTED, $progress->status);
        $this->assertNull($progress->score_awarded);
        $this->assertStringContainsString('2 of 2 questions answered', $progress->evidence['evidence_text']);
        $this->assertTrue($old->refresh()->isWarmUp());
        $this->assertTrue($old->scorecard['passed']);
        $this->assertSame(0.0, app(CareerCapitalCalculator::class)->mockInterviewScore($this->fellow, $this->track));
        $this->assertTrue($open->refresh()->isWarmUp());
        $this->assertSame(CurriculumStatus::IN_PROGRESS, $theirs->fresh()->status);
        $this->assertFalse($good->refresh()->isWarmUp()); // earned under the old rule: it stays a result
        $this->assertSame(85, $done->fresh()->score_awarded);
        $this->actingAs($this->fellow)->get(route('interviews.show', $old))->assertOk()->assertSee('Your warm-up is done')->assertDontSee('points were missing');
    }

    public function test_asking_for_a_new_try_hands_in_one_that_counts_already(): void
    {
        [$activity, $progress, $first] = $this->startInterview(['warm_up' => true]);
        $first->delete();
        $this->older($activity, $progress, 30);
        $this->actingAs($this->fellow)->post(route('curriculum.activity.interview', $activity))->assertRedirect()->assertSessionHas('error');
        $this->assertSame(CurriculumStatus::SUBMITTED, $progress->fresh()->status);
    }

    public function test_a_warm_up_with_a_person_follows_the_same_rule(): void
    {
        [$activity, $progress, $interview] = $this->startInterview(['warm_up' => true, 'mode' => 'human']);
        $this->assertTrue($interview->isWarmUp());
        $service = app(\App\Services\InterviewService::class);
        $service->scheduleHuman($interview, $this->mentor, now()->addDay(), null);
        $interview = $service->completeHuman($interview->fresh(), $this->mentor, ['technical_score' => 3, 'communication_score' => 3, 'problem_solving_score' => 3, 'overall_score' => 3, 'feedback' => 'A first step.']);
        $this->assertTrue($interview->scorecard['passed']);
        $this->assertSame(CurriculumStatus::SUBMITTED, $progress->fresh()->status);
        $this->assertNull($progress->fresh()->score_awarded);
        $this->assertDatabaseHas('notifications', ['user_id' => $this->fellow->id, 'title' => 'Your warm-up interview is scored']);
        $this->actingAs($this->admin)->get(route('admin.interviews.analytics', ['date_to' => now()->addDay()->format('Y-m-d')]))->assertOk()
            ->assertViewHas('overallStats', fn ($s) => $s['completed'] === 1 && $s['avg_score'] === null)->assertViewHas('byType', fn ($t) => $t[0]['count'] === 1 && $t[0]['avg_score'] === null);
    }

    public function test_a_score_from_a_person_stays_when_the_automatic_one_comes_late(): void
    {
        foreach ([true, false] as $works) {
            [, $progress, $interview] = $this->startInterview();
            $interview->forceFill(['status' => 'completed', 'completed_at' => now(), 'scoring_status' => 'queued', 'responses' => [['item' => 1, 'question' => 'Q', 'answer' => 'A.', 'code' => null, 'skipped' => false, 'answer_mode' => 'voice', 'explanation_mode' => 'voice', 'run_output' => null]]])->save();
            $this->mock(\App\Services\Interview\AiJson::class, fn ($m) => $m->shouldReceive('ask')->andReturnUsing(function (string $system) use ($interview, $works) {
                if (!str_contains($system, 'You score a mock job interview')) {
                    throw new \RuntimeException('Only the scoring answers here.');
                }
                // While the AI reads, somebody on the team gives the score.
                InterviewSession::find($interview->id)->forceFill(['score' => 72, 'scoring_status' => 'manual', 'feedback' => 'Read by a person.'])->save();

                return $works ? $this->scored(1) : throw new \RuntimeException('down');
            }));
            app()->forgetInstance(InterviewScorer::class);
            \App\Jobs\ScoreInterview::dispatchSync($interview->id);
            $interview->refresh();
            $this->assertEquals(72, (float) $interview->score);
            $this->assertSame('manual', $interview->scoring_status);
            $this->assertSame('Read by a person.', $interview->feedback);
            $this->assertSame(0, Notification::where('user_id', $this->fellow->id)->where('title', 'like', 'Your interview is saved%')->count());
            FellowCurriculumProgress::query()->forceDelete();
            InterviewSession::query()->forceDelete();
        }
    }

    public function test_a_left_over_job_uses_up_no_try_and_practice_never_calls_the_team(): void
    {
        [, , $interview] = $this->startInterview();
        $interview->forceFill(['status' => 'completed', 'completed_at' => now(), 'scoring_status' => 'queued', 'responses' => [['item' => 1, 'question' => 'Q', 'answer' => 'A.', 'code' => null, 'skipped' => false, 'answer_mode' => 'voice', 'explanation_mode' => 'voice', 'run_output' => null]]])->save();
        $this->ai['score'] = null;
        \App\Jobs\ScoreInterview::dispatchSync($interview->id);
        \App\Jobs\ScoreInterview::dispatchSync($interview->id);
        $this->assertSame(1, $interview->fresh()->scorecard['tries']);

        $interview->forceFill(['is_practice' => true])->save();
        foreach (InterviewScorer::TRY_AGAIN_AFTER as $wait) {
            $this->travel($wait + 1)->minutes();
            $this->artisan('interviews:expire')->assertSuccessful();
        }
        $this->assertSame(5, $interview->fresh()->scorecard['tries']);
        $this->assertNull($interview->fresh()->waitsForScore());
        $this->assertSame(0, Notification::where('title', 'An interview needs a score from you')->count());
    }

    public function test_a_warm_up_that_was_sent_back_shows_the_words_of_the_reviewer(): void
    {
        [$activity, $progress, $interview] = $this->startInterview(['warm_up' => true]);
        $this->take($interview, 2, 2);
        $this->travel(1)->hours();
        app(CurriculumService::class)->reviewSubmission($this->admin, $progress->id, 'reject', ['feedback' => 'The sound broke off. Please take it once more.']);
        $this->actingAs($this->fellow)->get(route('curriculum.activity.show', $activity))->assertOk()
            ->assertSee('Your reviewer asks you to take it again')->assertSee('The sound broke off.')->assertSee('Your reviewer asks for a new one')
            ->assertDontSee('Your best score')->assertDontSee('too few questions')->assertDontSee('It counts</small>', false)->assertSee('Take it again');
        // Its own page and the list of interviews say the same.
        $this->get(route('interviews.show', $interview))->assertOk()->assertSee('Your reviewer asks for a new one')->assertDontSee('Your warm-up is done')->assertDontSee('data-cheer', false);
        $this->get(route('interviews.index'))->assertOk()->assertSee('Your reviewer asks for a new one')->assertDontSee('Your warm-up, it counts');

        $this->travel(1)->hours();
        $again = app(CurriculumService::class)->launchInterviewAttempt($this->fellow, $activity->id);
        $again = $this->take($again, 2, 2);
        $this->assertSame(CurriculumStatus::SUBMITTED, $progress->fresh()->status);
        $this->get(route('interviews.show', $again))->assertOk()->assertSee('Your warm-up is done');
    }

    public function test_opening_the_lesson_hands_in_an_interview_that_counts_but_was_never_sent(): void
    {
        [$activity, $progress, $first] = $this->startInterview();
        $first->delete();
        $old = $this->older($activity, $progress, 65);
        $this->assertSame(CurriculumStatus::IN_PROGRESS, $progress->fresh()->status); // the pass mark is 60, and no reviewer knows
        $this->actingAs($this->fellow)->get(route('curriculum.activity.show', $activity))->assertOk()->assertSee('Your interview is with a reviewer');
        $progress->refresh();
        $this->assertSame(CurriculumStatus::SUBMITTED, $progress->status);
        $this->assertSame($old->id, $progress->linked_interview_id);
        $sent = $progress->submitted_at;
        $this->travel(1)->hours();
        $this->get(route('curriculum.activity.show', $activity))->assertOk(); // and only once
        $this->assertEquals($sent, $progress->fresh()->submitted_at);
    }

    public function test_a_lower_pass_mark_reads_the_same_on_every_page(): void
    {
        [$activity, $progress, $first] = $this->startInterview(['min_score' => 70]);
        $first->delete();
        $old = $this->older($activity, $progress, 65, ['context' => ['pass_mark' => 70], 'scorecard' => ['overall' => 65, 'pass_mark' => 70, 'passed' => false, 'dimensions' => []]]);
        $activity->update(['interview_config' => ['min_score' => 60] + $activity->interview_config]);
        $this->assertSame(1, app(CurriculumService::class)->interviewRulesChanged($activity));
        $this->assertSame([60, true, false], [$old->refresh()->scorecard['pass_mark'], $old->scorecard['passed'], $old->isWarmUp()]);
        $this->actingAs($this->fellow)->get(route('interviews.show', $old))->assertOk()->assertSee('The pass mark is 60')->assertDontSee('points were missing');
        $this->actingAs($this->admin)->get(route('admin.interviews.show', $old))->assertOk()->assertDontSee('Not passed');
    }

    public function test_when_the_warm_up_tick_is_removed_open_interviews_follow_the_pass_mark_again(): void
    {
        [$activity, $progress, $interview] = $this->startInterview(['warm_up' => true]);
        $this->assertTrue($interview->isWarmUp());
        $activity->update(['interview_config' => ['warm_up' => false, 'min_score' => 75] + $activity->interview_config]);
        $this->assertSame(0, app(CurriculumService::class)->interviewRulesChanged($activity));
        $interview->refresh();
        $this->assertFalse($interview->isWarmUp());
        $this->assertSame(75, $interview->context['pass_mark']);
        $this->assertNotEmpty($interview->context['announced']); // the rest of what the interview knows stays
        $interview = $this->take($interview, 2, 1);
        $this->assertFalse($interview->scorecard['passed']);
        $this->assertSame(CurriculumStatus::IN_PROGRESS, $progress->fresh()->status);
        $this->get(route('interviews.show', $interview))->assertOk()->assertSee('The pass mark is 75')->assertDontSee('It counts');
    }

    public function test_an_old_interview_whose_scoring_failed_gets_its_tries_too(): void
    {
        [, , $interview] = $this->startInterview();
        $interview->forceFill(['status' => 'completed', 'completed_at' => now()->subDays(20), 'scoring_status' => 'failed', 'scorecard' => ['failed_at' => now()->subDays(20)->toIso8601String()],
            'responses' => [['item' => 1, 'question' => 'Q', 'answer' => 'A.', 'code' => null, 'skipped' => false, 'answer_mode' => 'voice', 'explanation_mode' => 'voice', 'run_output' => null]]])->save();
        $this->ai['score'] = $this->scored(3);
        $this->artisan('interviews:expire')->expectsOutputToContain('Scoring 1 again')->assertSuccessful();
        $this->assertSame('done', $interview->fresh()->scoring_status);

        // A queued one of long ago is left alone.
        $interview->forceFill(['score' => null, 'scoring_status' => 'queued', 'scorecard' => null])->save();
        $this->travel(1)->hours();
        $this->artisan('interviews:expire')->assertSuccessful();
        $this->assertSame('queued', $interview->fresh()->scoring_status);
    }

    public function test_a_lesson_added_later_is_an_offer_and_holds_nothing_back(): void
    {
        $second = \App\Models\TrackMilestone::create(['track_id' => $this->track->id, 'title' => 'Python', 'description' => 'Lists.', 'sequence_order' => 2]);
        $next = $this->activity(['milestone_id' => $second->id, 'title' => 'Lists and loops', 'skills' => ['python']]);
        $warm = $this->mockActivity(['warm_up' => true]);
        $row = fn ($user, $a, $status, $more = []) => FellowCurriculumProgress::create($more + ['fellow_id' => $user->id, 'curriculum_activity_id' => $a->id, 'status' => $status, 'completed_at' => $status === CurriculumStatus::COMPLETED ? now() : null]);
        $row($this->fellow, $this->lesson, CurriculumStatus::COMPLETED, ['points_awarded' => 20]);
        $row($this->fellow, $warm, CurriculumStatus::AVAILABLE, ['catch_up' => true]);
        $open = $row($this->fellow, $next, CurriculumStatus::AVAILABLE);
        $pages = app(\App\Services\CurriculumPageService::class);

        // The next lesson of their own chapter comes first, and they stay where they are.
        $this->assertSame('Lists and loops', $pages->stepFor($this->fellow, $this->track)['title']);
        $this->actingAs($this->fellow)->get(route('curriculum.index'))->assertOk()->assertViewHas('nextStep', fn ($s) => $s['title'] === 'Lists and loops');
        // With nothing else open it is offered, as what it is.
        $open->update(['status' => CurriculumStatus::SUBMITTED]);
        $step = $pages->stepFor($this->fellow, $this->track);
        $this->assertSame([$warm->title, 'Added later, optional for you.'], [$step['title'], $step['note']]);
        $this->get(route('curriculum.index'))->assertOk()->assertViewHas('road', fn ($r) => json_encode($r) !== '');
        // The same for one that was begun long ago: their own work comes first, and no old deadline scares them.
        $mark = FellowCurriculumProgress::where('fellow_id', $this->fellow->id)->where('curriculum_activity_id', $warm->id)->first();
        $mark->update(['status' => CurriculumStatus::IN_PROGRESS, 'deadline_at' => now()->subDays(20)]);
        $step = $pages->stepFor($this->fellow, $this->track);
        $this->assertSame(['continue', $warm->title, 'Added later, optional for you.', null, false], [$step['kind'], $step['title'], $step['note'], $step['deadline'], $step['urgent']]);
        $open->update(['status' => CurriculumStatus::IN_PROGRESS, 'deadline_at' => now()->addDay()]);
        $this->assertSame('Lists and loops', $pages->stepFor($this->fellow, $this->track)['title']);
        // And somebody who has done everything has finished.
        $open->update(['status' => CurriculumStatus::COMPLETED, 'completed_at' => now()]);
        $this->assertSame('done', $pages->stepFor($this->fellow, $this->track)['kind']);

        // It does not hold a skill or a certificate back.
        $sql = fn () => collect(app(\App\Services\SkillMapService::class)->forFellow($this->fellow, $this->track))->firstWhere('key', 'sql');
        if ($sql()) {
            $this->assertSame([1, 1], [$sql()['completed'], $sql()['total']]);
            $this->assertNull(app(\App\Services\SkillMapService::class)->details($this->fellow, $this->track)['sql']['next']);
        }

        // For somebody new the lesson is required, and they see the classmate where the classmate really is.
        $new = \App\Models\User::factory()->create(['role' => 'fellow']);
        \App\Models\FellowTrack::create(['fellow_id' => $new->id, 'track_id' => $this->track->id, 'status' => 'approved', 'is_primary' => true]);
        $this->fellow->forceFill(['show_in_track_feed' => true])->save();
        $open->update(['status' => CurriculumStatus::IN_PROGRESS, 'completed_at' => null]);
        $mates = $pages->classmates($new, $this->track, app(CurriculumService::class)->fellowRoute($new, $this->track)['milestones']);
        $this->assertSame([$second->id], array_keys($mates['chapters']));
        // The other way round: for the older fellow it is optional, but the new one is still in Chapter 1 because of it.
        $new->forceFill(['show_in_track_feed' => true])->save();
        $row($new, $this->lesson, CurriculumStatus::COMPLETED);
        $mates = $pages->classmates($this->fellow, $this->track, app(CurriculumService::class)->fellowRoute($this->fellow, $this->track)['milestones']);
        $this->assertSame([$this->milestone->id], array_keys($mates['chapters']));
    }

    public function test_a_lesson_added_later_never_moves_a_fellow_back(): void
    {
        $lesson = fn ($m, $n, $more = []) => $this->activity($more + ['milestone_id' => $m->id, 'title' => "Lesson {$n}", 'sequence_order' => $n]);
        $second = \App\Models\TrackMilestone::create(['track_id' => $this->track->id, 'title' => 'Python', 'description' => 'Lists.', 'sequence_order' => 2]);
        $lesson($second, 1);
        FellowCurriculumProgress::create(['fellow_id' => $this->fellow->id, 'curriculum_activity_id' => $this->lesson->id, 'status' => CurriculumStatus::COMPLETED, 'completed_at' => now()]);
        $look = fn () => [
            app(\App\Services\FlashReviewService::class)->currentChapter($this->fellow, $this->track),
            app(\App\Services\HomeService::class)->chapter($this->fellow, $this->track)['now']['number'],
            app(\App\Services\CurriculumPageService::class)->currentChapterIndex(app(CurriculumService::class)->fellowRoute($this->fellow, $this->track)['milestones'], collect([$this->lesson->id => 1])),
            app(CareerCapitalCalculator::class)->curriculumFloor($this->fellow, $this->track),
            app(\App\Services\GrowthService::class)->commitmentPace($this->fellow, $this->track, null)['left'],
            app(\App\Services\PathwayService::class)->requiredActivityIds($this->fellow, $this->track)->count(),
        ];
        $before = $look();
        $this->assertSame([2, 2, 1], array_slice($before, 0, 3));

        $warm = $this->mockActivity(['warm_up' => true]);
        $this->assertSame([1, 1, 0], array_slice($look(), 0, 3)); // without the mark they would be back in Chapter 1
        FellowCurriculumProgress::create(['fellow_id' => $this->fellow->id, 'curriculum_activity_id' => $warm->id, 'status' => CurriculumStatus::AVAILABLE, 'catch_up' => true]);
        $this->assertSame($before, $look());
        $this->assertTrue((bool) $warm->fresh()->is_required);
        $this->actingAs($this->fellow)->get(route('curriculum.activity.show', $warm))->assertOk()->assertSee('Added later, optional for you');
        $this->get(route('curriculum.index'))->assertOk()->assertSee('Added later, optional for you');
    }

    public function test_the_speaking_time_and_typed_words_are_counted_honestly(): void
    {
        [, , $interview] = $this->startInterview();
        $this->actingAs($this->fellow)->postJson(route('interviews.begin', $interview), ['consent' => 1])->assertOk();
        $state = $this->getJson(route('interviews.state', $interview))->json();
        $starter = $state['prompt']['starter'] ?? null;
        if (trim((string) $starter) !== '') { // the code that was there from the start is no answer
            $this->postJson(route('interviews.answer', $interview), ['turn' => 1, 'code' => $starter])->assertStatus(422);
        }
        // Long code that was there already, and one spoken sentence: nothing appeared at once.
        $plan = $interview->fresh()->plan;
        $plan['current']['starter'] = "-- The shop's rows\n" . str_repeat("SELECT branch FROM sales;\n", 20);
        $interview->fresh()->forceFill(['plan' => $plan])->save();
        $this->postJson(route('interviews.answer', $interview), ['turn' => 1, 'answer' => 'I would count them per branch.', 'code' => $plan['current']['starter'], 'stats' => ['keystrokes' => 0]])->assertOk();
        $this->assertFalse(collect($interview->fresh()->responses)->last()['burst']);
        $say = fn (array $more) => $this->postJson(route('interviews.answer', $interview), $more + ['turn' => $interview->fresh()->current_turn, 'explanation_mode' => 'voice'])->assertOk();
        $hear = fn () => $this->post(route('interviews.transcribe', $interview), ['audio' => \Illuminate\Http\UploadedFile::fake()->create('answer.webm', 40, 'audio/webm'), 'turn' => $interview->fresh()->current_turn], ['Accept' => 'application/json'])->assertOk();
        $last = fn () => collect($interview->fresh()->responses)->last();

        // The same clip twice (its answer got lost on the way): counted once.
        $this->ai['turns'] = array_fill(0, 3, ['action' => 'follow_up', 'follow_up' => 'And then?', 'quality' => 'ok', 'acknowledgement' => 'Thank you.', 'notes' => [], 'provisional' => []]);
        $hear(); $hear();
        $this->travel(30)->seconds();
        $say(['answer' => 'I would group the rows by branch and count them.', 'transcription_source' => 'groq', 'voice_seconds' => 6]);
        $this->assertEquals(6.0, $last()['voice_seconds']);

        // A part written down by the browser: not "heavily edited", and its own seconds count.
        $hear();
        $this->travel(60)->seconds();
        $say(['answer' => trim(str_repeat('word ', 100)), 'transcription_source' => 'browser', 'voice_seconds' => 50]);
        $this->assertEquals(50.0, $last()['voice_seconds']);
        $this->assertFalse($last()['voice_heavily_edited']);
        $this->assertFalse($last()['burst']);
    }
}
