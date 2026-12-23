<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\Explanation;
use App\Models\FellowActivityDay;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowTrack;
use App\Models\FlashAnswer;
use App\Models\FlashCard;
use App\Models\Language\LanguageSpeech;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\User;
use App\Services\GrowthService;
use App\Services\Language\LanguageService;
use App\Services\Language\LessonTalkService;
use App\Services\TodayService;
use App\Services\UnderstandingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** "Talk it through" inside lessons, how well a lesson is known, and the My growth page. */
class LessonTalkAndGrowthTest extends TestCase
{
    use RefreshDatabase;

    protected User $fellow;
    protected Track $track;
    protected TrackCurriculumActivity $lesson;
    protected TrackCurriculumActivity $next;
    protected FellowCurriculumProgress $progress;
    protected const ANSWER = 'The loop takes one day at a time and adds it to a total. At the end I divide by the number of days that have a figure.';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutMiddleware([\App\Http\Middleware\EnsureProfileCompleted::class, \App\Http\Middleware\EnsureInternshipApproved::class]);
        Http::preventStrayRequests();
        config(['services.ai.provider' => 'groq', 'services.ai.backup' => null, 'services.groq.key' => 'gsk_test', 'services.gemini.key' => null, 'services.openai.key' => null]);
        Role::findOrCreate('fellow');
        $this->fellow = User::factory()->create(['role' => 'fellow', 'name' => 'Ada Fellow']);
        $this->fellow->assignRole('fellow');
        $this->track = Track::create(['name' => 'Data Science', 'slug' => 'data-science', 'category' => 'technical', 'description' => 'D.', 'is_active' => true,
            'experience' => ['company' => 'Nkwen Traders Ltd.', 'role' => 'Data Analyst', 'manager' => ['name' => 'Mrs. Ngum Esther', 'title' => 'Head of Analytics', 'initials' => 'NE'],
                'mentor' => ['name' => 'Mr. Tabe Kingsley', 'title' => 'Senior Data Analyst', 'initials' => 'TK'], 'levels' => ['rookie' => 'Data Rookie'],
                'skills' => [['key' => 'python', 'label' => 'Python'], ['key' => 'sql', 'label' => 'SQL']]]]);
        FellowTrack::create(['fellow_id' => $this->fellow->id, 'track_id' => $this->track->id, 'status' => 'approved', 'is_primary' => true, 'score' => 0, 'tier' => 'rookie', 'started_at' => now()]);
        $m = TrackMilestone::create(['track_id' => $this->track->id, 'title' => 'Python basics', 'description' => 'P.', 'sequence_order' => 1, 'is_active' => true]);
        $make = fn (string $title, int $n, array $skills) => TrackCurriculumActivity::create(['track_id' => $this->track->id, 'milestone_id' => $m->id, 'title' => $title,
            'description' => 'Work through a list with a loop.', 'instructions' => 'Write a loop.', 'type' => 'research', 'career_capital_category' => 'technical', 'points' => 50,
            'is_active' => true, 'is_required' => true, 'sequence_order' => $n, 'skills' => $skills, 'evidence_requirements' => ['url']]);
        $this->lesson = $make('Lists, Tuples & Loops', 1, ['python']);
        $this->next = $make('A lesson nobody wrote a talk for', 2, ['sql']);
        $this->progress = FellowCurriculumProgress::create(['fellow_id' => $this->fellow->id, 'curriculum_activity_id' => $this->lesson->id, 'status' => CurriculumStatus::IN_PROGRESS, 'started_at' => now()->subDay(), 'attempt_number' => 1]);
    }

    /** One or more AI answers, in order. */
    protected function ai(array ...$answers): void
    {
        $seq = Http::sequence();
        foreach ($answers as $a) {
            $seq->push(['choices' => [['message' => ['content' => json_encode($a + ['scores' => ['correct' => 3, 'answer_first' => 2, 'words' => 3, 'listener' => 3, 'numbers' => 0, 'honest_next' => 2],
                'understanding' => 4, 'reply' => 'Good. What about an empty day?', 'got_it' => 'The total grows.', 'still_unclear' => null, 'fixes' => [['part' => 'answer_first', 'advice' => 'Result first.']],
                'better_line' => null, 'terms_used_well' => [], 'terms_misused' => []])]]]]);
        }
        Http::fake(['api.groq.com/*' => $seq]);
    }

    protected function say(array $data = [], ?TrackCurriculumActivity $lesson = null)
    {
        return $this->actingAs($this->fellow)->postJson(route('curriculum.activity.talk', $lesson ?? $this->lesson), $data + ['transcript' => self::ANSWER, 'mode' => 'voice', 'duration_seconds' => 30]);
    }

    public function test_the_lesson_opens_a_talk_with_the_tracks_own_people(): void
    {
        $this->actingAs($this->fellow)->get(route('curriculum.activity.show', $this->lesson))->assertOk()
            ->assertSee('Talk it through with Mr. Tabe Kingsley')->assertSee('How well do you know this lesson?')->assertDontSee('Explain it back');
        // Not started yet: no talk, and nothing can be sent.
        $this->get(route('curriculum.activity.show', $this->next))->assertOk()->assertDontSee('Talk it through');
        $this->say([], $this->next)->assertNotFound();
        // A lesson without a written talk still gets a question about itself.
        $this->assertStringContainsString('A lesson nobody wrote a talk for', app(LessonTalkService::class)->talk($this->next)['says']);
        // Every written talk belongs to a real person of the story and has a question and a tip.
        foreach (json_decode(file_get_contents(database_path('data/talks/data-science.json')), true)['talks'] as $t) {
            $this->assertContains($t['from'], ['manager', 'mentor'], $t['lesson']);
            $this->assertTrue(mb_strlen($t['says']) > 60 && mb_strlen($t['tip']) > 20, $t['lesson']);
        }
    }

    public function test_a_talk_has_one_follow_up_then_closes_and_pays_xp_once(): void
    {
        $this->ai([], ['understanding' => 1, 'reply' => 'Thank you.'], []);
        $first = $this->say()->assertOk()->assertJsonPath('speech.understanding', 4)->assertJsonPath('xp', 10)->assertJsonPath('speech.focus.before', null)->assertJsonPath('understanding.level', 'strong')->json('speech');
        // "numbers" had no room in this question: not rated, instead of rated zero.
        $this->assertNotContains('numbers', array_column($first['scores'], 'key'));
        // The follow-up can only pull the understanding down one step, and pays no second XP.
        $this->say(['reply_to' => $first['id']])->assertOk()->assertJsonPath('speech.understanding', 3)->assertJsonPath('xp', 0)->assertJsonPath('speech.parent', $first['id']);
        $this->say(['reply_to' => $first['id']])->assertUnprocessable();
        $this->assertSame(2, LanguageSpeech::talks()->count());
        $this->assertSame(10, (int) Explanation::sum('xp_awarded'));
        $this->assertArrayHasKey('speak', FellowActivityDay::where('fellow_id', $this->fellow->id)->first()->kinds);
        // Talks never open the chapter project's gate and are not chapter moments.
        $this->assertSame(0, LanguageSpeech::moments()->count());
        $this->assertNull(collect(app(LanguageService::class)->growth($this->fellow, $this->track)['speaking'])->firstWhere('key', 'numbers')['first']);
    }

    public function test_nobody_can_answer_in_another_fellows_talk(): void
    {
        $other = User::factory()->create(['role' => 'fellow']);
        $theirs = LanguageSpeech::create(['fellow_id' => $other->id, 'track_id' => $this->track->id, 'curriculum_activity_id' => $this->lesson->id, 'chapter' => 1, 'moment_key' => 'talk', 'mode' => 'typed', 'transcript' => 'x', 'words' => 1, 'scores' => ['correct' => 3], 'overall' => 3, 'understanding' => 3, 'feedback' => []]);
        $this->say(['reply_to' => $theirs->id])->assertNotFound();
        $this->actingAs($other)->postJson(route('curriculum.activity.talk', $this->lesson), ['transcript' => self::ANSWER, 'mode' => 'typed'])->assertForbidden();
    }

    public function test_words_the_fellow_never_said_are_not_called_misused_and_bad_ai_output_is_not_saved(): void
    {
        $this->ai(['terms_misused' => [['term' => 'None', 'why' => 'They did not say it.'], ['term' => 'loop', 'why' => 'x']]], ['reply' => ''], ['understanding' => 9]);
        $this->assertNotContains('None', array_column($this->say()->assertOk()->json('speech.feedback.misused'), 'term'));
        $this->say()->assertUnprocessable();
        $this->say()->assertUnprocessable();
        $this->assertSame(1, LanguageSpeech::count());
    }

    public function test_every_tracks_own_parts_may_be_left_unrated_and_a_wrong_idea_gets_no_better_sentence(): void
    {
        $parts = ['data-science' => 'numbers', 'software-engineering' => 'evidence', 'cybersecurity' => 'evidence', 'cloud-engineering' => 'evidence'];
        $line = ['you_said' => 'The loop takes one day.', 'stronger' => 'The loop reads one day at a time.'];
        $this->ai(...collect($parts)->values()->flatMap(fn ($part) => array_map(fn ($u) => ['understanding' => $u, 'better_line' => $line,
            'scores' => ['correct' => 2, 'answer_first' => 2, 'words' => 2, 'listener' => 3, $part => 0, 'honest_next' => 0]], [2, 3]))->all());
        foreach (array_keys($parts) as $slug) {
            $this->track->update(['slug' => $slug]);
            $wrong = $this->say()->assertOk()->json('speech');
            $this->assertSame(['correct', 'answer_first', 'words', 'listener'], array_column($wrong['scores'], 'key'), $slug);
            $this->assertNull($wrong['feedback']['better_line']);
            $this->say()->assertOk()->assertJsonPath('speech.feedback.better_line.stronger', $line['stronger']);
        }
    }

    public function test_written_talks_are_complete_short_and_never_repeated(): void
    {
        foreach (['data-science', 'software-engineering', 'cybersecurity', 'cloud-engineering'] as $slug) {
            $talks = collect(json_decode((string) file_get_contents(database_path("data/talks/{$slug}.json")), true)['talks'] ?? []);
            $this->assertGreaterThan(100, $talks->count(), $slug);
            $this->assertSame($talks->count(), $talks->pluck('lesson')->map(fn ($l) => mb_strtolower(trim($l)))->unique()->count(), $slug);
            $this->assertSame($talks->count(), $talks->pluck('says')->unique()->count(), $slug);
            foreach ($talks as $t) {
                $this->assertContains($t['from'], ['manager', 'mentor'], $t['lesson']);
                $this->assertTrue(mb_strlen($t['says']) >= 40 && mb_strlen($t['says']) <= 260, $t['lesson']);
                $this->assertTrue(mb_strlen($t['tip']) >= 20 && mb_strlen($t['tip']) <= 180, $t['lesson']);
            }
        }
    }

    public function test_a_better_sentence_never_claims_a_check_the_fellow_did_not_mention(): void
    {
        $line = ['you_said' => 'I divide by the number of days.', 'stronger' => 'I checked the days and then divided the total.'];
        $this->ai(['better_line' => $line], ['better_line' => $line]);
        $this->say()->assertOk()->assertJsonPath('speech.feedback.better_line', null);
        $this->say(['transcript' => self::ANSWER . ' I checked it by hand.'])->assertOk()->assertJsonPath('speech.feedback.better_line.stronger', $line['stronger']);
    }

    public function test_the_coach_remembers_the_weakest_part(): void
    {
        $talks = app(LessonTalkService::class);
        $this->assertSame(['answer_first', null], [$talks->focus($this->fellow, $this->track)['key'], $talks->focus($this->fellow, $this->track)['was']]);
        $this->ai(['scores' => ['correct' => 1, 'answer_first' => 3, 'words' => 3, 'listener' => 2, 'numbers' => 0, 'honest_next' => 3]], ['scores' => ['correct' => 3, 'answer_first' => 3, 'words' => 3, 'listener' => 4, 'numbers' => 3, 'honest_next' => 3]]);
        $this->say();
        $this->assertSame('listener', $talks->focus($this->fellow, $this->track)['key']);
        $this->say()->assertJsonPath('speech.focus.before', 2)->assertJsonPath('speech.focus.now', 4);
    }

    public function test_how_well_a_lesson_is_known_follows_the_latest_try(): void
    {
        $service = app(UnderstandingService::class);
        $cards = collect([1, 2])->map(fn ($n) => FlashCard::create(['track_id' => $this->track->id, 'curriculum_activity_id' => $this->lesson->id, 'key' => "k{$n}", 'chapter' => 1, 'question' => 'Q?', 'options' => ['a', 'b'], 'answer_index' => 0, 'is_active' => true]));
        $answer = fn ($card, bool $ok) => FlashAnswer::create(['fellow_id' => $this->fellow->id, 'card_id' => $card->id, 'correct' => $ok, 'xp_awarded' => 0, 'source' => 'lesson', 'answered_on' => now()->toDateString()]);
        $level = fn () => $service->forLesson($this->fellow, $this->lesson, $this->progress->fresh())['level'];
        $this->assertSame('new', $level());
        $cards->each(fn ($c) => $answer($c, false));
        $this->assertSame('shaky', $level());
        $this->assertSame([$this->lesson->id => 'shaky'], $service->marks($this->fellow, $this->track));
        $cards->each(fn ($c) => $answer($c, true));
        $this->assertSame('building', $level());
        $this->ai(['understanding' => 5]);
        $this->say();
        $this->assertSame('strong', $level());
        $this->get(route('curriculum.index'))->assertOk()->assertSee('You know it well');
    }

    public function test_the_growth_page_is_honest_with_a_new_fellow_and_fills_in_with_work(): void
    {
        $this->actingAs($this->fellow)->get(route('growth.index'))->assertOk()->assertSee('You have not talked with your team yet')->assertSee('finishing your whole road takes you to', false)->assertSee('It is too early to tell')
            ->assertSee('you have 0')->assertSee('Your first approved lesson starts your first skill');
        $this->progress->forceFill(['status' => CurriculumStatus::COMPLETED, 'submitted_at' => now(), 'completed_at' => now(), 'reviewed_at' => now(), 'score_awarded' => 90, 'points_awarded' => 45])->save();
        $g = app(GrowthService::class)->page($this->fellow, $this->track);
        $this->assertSame([1, 2, 50], [$g['path']['done'], $g['path']['total'], $g['path']['current']['percent']]);
        $this->assertSame([90, 0], [$g['skills'][0]['percent'], $g['skills'][0]['before']]);
        $this->assertStringContainsString('90 out of 100', $g['line']);
        $this->get(route('curriculum.activity.show', $this->lesson))->assertOk()->assertSee('What this work added to your skills');
        // The lesson waits for a talk: it is a step up and a task for today.
        $this->assertStringContainsString('Lists, Tuples & Loops', collect($g['steps'])->firstWhere('icon', 'mic')['title']);
        \App\Models\TrackOrientation::create(['fellow_id' => $this->fellow->id, 'track_id' => $this->track->id, 'completed_at' => now()]);
        $this->app->forgetInstance(TodayService::class); // kept for one request only
        $this->assertNotNull(collect(app(TodayService::class)->plan($this->fellow, $this->track)['tasks'])->firstWhere('key', 'talk'));
        $this->assertNotNull(app(LanguageService::class)->content($this->track));
    }

    public function test_a_track_without_a_team_story_keeps_the_written_box_and_still_has_growth(): void
    {
        $this->track->update(['experience' => null]);
        $this->actingAs($this->fellow)->get(route('curriculum.activity.show', $this->lesson))->assertOk()->assertSee('Explain it back')->assertDontSee('Talk it through');
        $this->get(route('growth.index'))->assertOk()->assertSee('How to step up');
    }
}
