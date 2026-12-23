<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowTrack;
use App\Models\Language\LanguageCheck;
use App\Models\Language\LanguageQuestion;
use App\Models\Language\LanguageSpeech;
use App\Models\Language\LanguageWord;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\User;
use App\Services\Language\LanguageService;
use App\Services\SkillMapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** "Speak like a pro": word practice, chapter key-word checks, spoken moments, the chapter-project gate and growth. */
class ProfessionalLanguageTest extends TestCase
{
    use RefreshDatabase;

    protected User $fellow;
    protected Track $track;
    protected TrackCurriculumActivity $project;
    protected FellowCurriculumProgress $progress;
    /** Chapter 1 words from the real Data Science glossary. */
    protected const WORDS = ['dataset', 'row', 'column', 'CSV', 'raw data', 'data cleaning', 'missing value', 'data type', 'duplicate', 'bias', 'SQL', 'dashboard'];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutMiddleware([\App\Http\Middleware\EnsureProfileCompleted::class, \App\Http\Middleware\EnsureInternshipApproved::class]);
        Http::preventStrayRequests();
        config(['services.ai.provider' => 'groq', 'services.ai.backup' => 'gemini', 'services.groq.key' => 'gsk_test', 'services.gemini.key' => 'AQ.test', 'services.openai.key' => null]);
        Role::findOrCreate('fellow');
        $this->fellow = User::factory()->create(['role' => 'fellow', 'name' => 'Ada Fellow']);
        $this->fellow->assignRole('fellow');
        $this->track = Track::create(['name' => 'Data Science', 'slug' => 'data-science', 'category' => 'technical', 'description' => 'D.', 'is_active' => true]);
        FellowTrack::create(['fellow_id' => $this->fellow->id, 'track_id' => $this->track->id, 'status' => 'approved', 'is_primary' => true, 'score' => 0, 'tier' => 'rookie', 'started_at' => now()]);
        $m = TrackMilestone::create(['track_id' => $this->track->id, 'title' => 'Welcome to Data Science', 'description' => 'W.', 'sequence_order' => 1, 'is_active' => true]);
        $this->project = TrackCurriculumActivity::create(['track_id' => $this->track->id, 'milestone_id' => $m->id, 'title' => 'Meet the Dataset',
            'description' => 'Explore the raw data.', 'instructions' => 'Open the dataset.', 'type' => 'project', 'career_capital_category' => 'technical', 'points' => 50,
            'is_active' => true, 'sequence_order' => 1, 'requires_video' => true, 'evidence_requirements' => ['url'],
            'evaluation_rubric' => [['criterion' => 'Analysis', 'weight' => 85, 'description' => 'A.'], ['criterion' => 'Communication', 'weight' => 15, 'description' => 'C.']]]);
        $this->progress = FellowCurriculumProgress::create(['fellow_id' => $this->fellow->id, 'curriculum_activity_id' => $this->project->id,
            'status' => CurriculumStatus::IN_PROGRESS, 'started_at' => now()->subDay(), 'attempt_number' => 1]);

        foreach (self::WORDS as $i => $word) {
            LanguageQuestion::create(['track_id' => $this->track->id, 'key' => 'ds-c1-' . $i, 'chapter' => 1, 'term_key' => Str::slug($word),
                'type' => LanguageQuestion::TYPES[$i % 5], 'question' => "Which is right about **{$word}**?", 'options' => ['Right', 'Wrong A', 'Wrong B', 'Wrong C'],
                'answer_index' => 0, 'explanation' => 'Because.']);
        }
    }

    protected function groq(array $json): void
    {
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => json_encode($json)]]]])]);
    }

    protected function speak(): void
    {
        $this->groq(['scores' => ['correct' => 3, 'answer_first' => 2, 'words' => 3, 'listener' => 3, 'numbers' => 2, 'honest_next' => 3],
            'summary' => 'A clear update.', 'strengths' => ['You named the dataset.'], 'fixes' => [['part' => 'numbers', 'advice' => 'Say how many rows.']],
            'better_line' => ['you_said' => 'I looked at stuff.', 'stronger' => 'I explored the 500-row sales dataset.'],
            'terms_used_well' => ['dataset', 'raw data', 'pandas'], 'terms_misused' => []]);
        $this->actingAs($this->fellow)->postJson(route('language.rate', 1), [
            'transcript' => 'Yesterday I opened the raw data and explored the dataset in my notebook. Today I will clean it. Nothing is blocking me.',
            'mode' => 'voice', 'duration_seconds' => 40,
        ])->assertOk()->assertJsonPath('speech.overall', 2.67);
    }

    public function test_pages_open_and_later_chapters_stay_closed(): void
    {
        $this->actingAs($this->fellow);
        $this->get(route('language.index'))->assertOk()->assertSee('Your ladder of workplace skills')->assertSee('Your first stand-up');
        $this->get(route('language.words'))->assertOk()->assertSee('How a professional says it', false);
        $this->get(route('language.guide'))->assertOk()->assertSee('Say the point first');
        $this->get(route('language.practice'))->assertOk();
        $this->get(route('language.moment', 1))->assertOk()->assertSee('Your first stand-up')->assertSee('Words to use well');
        $this->get(route('language.check', 1))->assertOk()->assertSee('Chapter 1 key-word check');
        $this->get(route('language.check', 2))->assertRedirect(route('language.index'));
        $this->get(route('curriculum.key-words'))->assertRedirect(route('language.words'));
        // The answers never reach the page.
        $this->assertSame(1, LanguageCheck::count());
        $this->get(route('language.check', 1))->assertDontSee('"answer_index"', false);
    }

    public function test_the_chapter_project_waits_for_the_check_and_the_spoken_moment(): void
    {
        $this->actingAs($this->fellow);
        $this->get(route('curriculum.submit.form', $this->progress))->assertRedirect(route('curriculum.activity.show', $this->project))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'key-word check') && str_contains($m, 'spoken moment'));
        $this->post(route('curriculum.submit', $this->progress), ['ai_used' => 'no'])->assertRedirect(route('curriculum.activity.show', $this->project));
        $this->get(route('curriculum.activity.show', $this->project))->assertOk()->assertSee('Key-word check passed')->assertSee('Spoken moment recorded');

        // A failed check (7 of 10) does not open the gate; the explanations are shown.
        $this->get(route('language.check', 1));
        $check = LanguageCheck::first();
        $answers = collect($check->question_ids)->mapWithKeys(fn ($id, $i) => [$id => $i < 7 ? 0 : 2])->all();
        $this->post(route('language.check.submit', $check), ['answers' => $answers])->assertRedirect(route('language.check.result', $check));
        $this->assertFalse($check->fresh()->passed);
        $this->assertSame(7, $check->fresh()->score);
        $this->get(route('language.check.result', $check))->assertOk()->assertSee('Not yet')->assertSee('Because.');

        // The retake is a new check that prefers questions not seen yet.
        $this->get(route('language.check', 1));
        $retake = LanguageCheck::latest('id')->first();
        $this->assertNotSame($check->id, $retake->id);
        $this->assertGreaterThanOrEqual(2, count(array_diff($retake->question_ids, $check->question_ids)));
        $this->post(route('language.check.submit', $retake), ['answers' => collect($retake->question_ids)->mapWithKeys(fn ($id) => [$id => 0])->all()]);
        $this->assertTrue($retake->fresh()->passed);
        $this->get(route('curriculum.submit.form', $this->progress))->assertRedirect()->assertSessionHas('error', fn ($m) => !str_contains($m, 'key-word check') && str_contains($m, 'spoken moment'));

        $this->speak();
        $this->get(route('curriculum.submit.form', $this->progress))->assertOk();
    }

    public function test_speaking_is_rated_and_used_words_count_toward_owning_them(): void
    {
        $this->speak();
        $speech = LanguageSpeech::first();
        $this->assertSame('voice', $speech->mode);
        $this->assertSame(33, $speech->wpm); // 22 words in 40 seconds
        // Only glossary words they have met AND really said are credited ("pandas" is chapter 4 and was not said).
        $this->assertEqualsCanonicalizing(['dataset', 'raw data'], $speech->terms_used);
        $this->assertSame(1, LanguageWord::where('term_key', 'dataset')->value('used_count'));
        Http::assertSent(fn ($r) => str_contains($r->body(), 'Your first stand-up') && str_contains($r->body(), 'KNOWN WORDS'));

        // Right once in practice + used well in speech = owned.
        $q = LanguageQuestion::where('term_key', 'dataset')->first();
        $this->actingAs($this->fellow)->postJson(route('language.practice.answer', $q), ['option' => 0])
            ->assertOk()->assertJsonPath('correct', true)->assertJsonPath('became_owned', true);

        $growth = app(LanguageService::class)->growth($this->fellow, $this->track);
        $this->assertSame(1, $growth['owned']);
        $this->assertSame(1, $growth['speeches']);
        $this->assertSame(2, $growth['speaking'][1]['first']);
    }

    public function test_a_word_is_owned_after_two_right_days_and_lost_on_a_wrong_answer(): void
    {
        $this->actingAs($this->fellow);
        $q = LanguageQuestion::where('term_key', 'row')->first();
        $this->postJson(route('language.practice.answer', $q), ['option' => 0])->assertJsonPath('became_owned', false)->assertJsonPath('state', 'learning');
        $this->postJson(route('language.practice.answer', $q), ['option' => 0])->assertJsonPath('became_owned', false);

        $this->travel(1)->days();
        $this->postJson(route('language.practice.answer', $q), ['option' => 0])->assertJsonPath('became_owned', true)->assertJsonPath('state', 'owned');
        $word = LanguageWord::where('term_key', 'row')->first();
        $this->assertSame(2, $word->right_days);
        $this->assertSame(3, $word->box);

        $this->postJson(route('language.practice.answer', $q), ['option' => 1])->assertJsonPath('correct', false)->assertJsonPath('state', 'learning');
        $this->assertSame(1, $word->fresh()->box);
        $this->assertNull($word->fresh()->owned_at);
    }

    public function test_daily_words_are_five_and_go_deeper_as_a_word_grows(): void
    {
        $service = app(LanguageService::class);
        $this->assertCount(5, $service->dailyWords($this->fellow, $this->track));
        foreach ($service->dailyWords($this->fellow, $this->track) as $item) {
            $service->answerPractice($this->fellow, $item['question'], 0);
        }
        $this->assertCount(0, $service->dailyWords($this->fellow, $this->track));
        // A word in box 2 is asked a "use it" or "choose it" question when one exists.
        LanguageQuestion::create(['track_id' => $this->track->id, 'key' => 'ds-c1-x', 'chapter' => 1, 'term_key' => 'dataset', 'type' => 'context',
            'question' => 'Use it.', 'options' => ['a', 'b', 'c', 'd'], 'answer_index' => 0]);
        $this->assertSame('context', $service->questionFor($this->track, 'dataset', 2)->type);
    }

    public function test_reviewer_communication_scores_feed_the_skill_map(): void
    {
        $this->progress->update(['status' => CurriculumStatus::COMPLETED, 'rubric_scores' => [80, 72], 'points_awarded' => 45, 'completed_at' => now()]);
        $reviewed = app(LanguageService::class)->reviewedCommunication($this->fellow, $this->track);
        $this->assertSame(72, $reviewed['average']);
        $line = collect(app(SkillMapService::class)->forFellow($this->fellow, $this->track))->firstWhere('key', 'communication');
        $this->assertNotNull($line);
        $this->assertSame(72, $line['percent']);
    }

    public function test_reviewers_see_the_communication_standard_and_the_spoken_practice(): void
    {
        $this->speak();
        Role::findOrCreate('admin');
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->assignRole('admin');
        $this->progress->update(['status' => CurriculumStatus::SUBMITTED, 'submitted_at' => now(), 'evidence_url' => 'https://example.com/work']);
        $this->actingAs($admin)->get(route('admin.curriculum.reviews.show', $this->progress))->assertOk()
            ->assertSee('Scoring "Communication" (15%)', false)->assertSee('Point first')->assertSee('Spoken moment:')->assertSee('Read the latest transcript');
    }

    public function test_the_importer_refuses_unknown_words_and_loads_good_files(): void
    {
        $file = storage_path('framework/testing-language.json');
        $q = ['key' => 'ds-c1-900', 'chapter' => 1, 'term' => 'not a real word', 'type' => 'meaning', 'question' => 'Q?', 'options' => ['a', 'b', 'c', 'd'], 'answer_index' => 1, 'explanation' => 'E.'];
        file_put_contents($file, json_encode(['track' => 'data-science', 'questions' => [$q]]));
        $this->artisan('language:import', ['file' => $file])->assertFailed();

        $q['term'] = 'dataset';
        file_put_contents($file, json_encode(['track' => 'data-science', 'questions' => [$q]]));
        $this->artisan('language:import', ['file' => $file])->assertSuccessful();
        @unlink($file);
        $this->assertSame(1, LanguageQuestion::where('is_active', true)->count());
        $this->assertSame(1, LanguageQuestion::where('key', 'ds-c1-900')->value('answer_index'));
    }

    /** Pathway tracks: each pathway chapter has its own words, check and moment; fellows see their own chapter numbers. */
    public function test_pathway_chapters_follow_the_fellows_own_route(): void
    {
        $se = Track::create(['name' => 'Software Engineering', 'slug' => 'software-engineering', 'category' => 'technical', 'description' => 'S.', 'is_active' => true,
            'experience' => ['pathways' => [['key' => 'backend', 'title' => 'Backend'], ['key' => 'frontend', 'title' => 'Frontend'], ['key' => 'fullstack', 'title' => 'Full-stack']]]]);
        $dev = User::factory()->create(['role' => 'fellow']);
        $dev->assignRole('fellow');
        FellowTrack::create(['fellow_id' => $dev->id, 'track_id' => $se->id, 'status' => 'approved', 'is_primary' => true, 'score' => 0, 'tier' => 'rookie', 'started_at' => now(), 'pathway' => 'frontend']);
        $chapter = function (int $seq, ?array $pathways) use ($se) {
            $m = TrackMilestone::create(['track_id' => $se->id, 'title' => "Chapter seq {$seq}", 'description' => 'C.', 'sequence_order' => $seq, 'is_active' => true, 'pathways' => $pathways]);
            $a = TrackCurriculumActivity::create(['track_id' => $se->id, 'milestone_id' => $m->id, 'title' => "Project {$seq}", 'description' => 'P.', 'instructions' => 'Build it.',
                'type' => 'project', 'career_capital_category' => 'technical', 'points' => 50, 'is_active' => true, 'is_required' => true, 'sequence_order' => 1, 'requires_video' => true,
                'evidence_requirements' => ['url'], 'evaluation_rubric' => [['criterion' => 'Work', 'weight' => 85, 'description' => 'W.'], ['criterion' => 'Communication', 'weight' => 15, 'description' => 'C.']]]);

            return [$m, $a];
        };
        [, $core] = $chapter(1, null);
        $chapter(7, ['backend', 'fullstack']);
        [, $react] = $chapter(10, ['frontend', 'fullstack']);
        $chapter(17, null);
        // A minor from another pathway (taken after the core): on the route, reachable, never blocking.
        [$mobile] = $chapter(13, ['mobile']);
        FellowTrack::where('fellow_id', $dev->id)->update(['minors' => [(string) $mobile->id]]);
        FellowCurriculumProgress::create(['fellow_id' => $dev->id, 'curriculum_activity_id' => $core->id, 'status' => CurriculumStatus::COMPLETED, 'started_at' => now()->subDays(3), 'completed_at' => now()->subDay(), 'attempt_number' => 1]);
        // Real Software Engineering words: unit 10 is React (Frontend), unit 7 is Laravel (Backend).
        foreach (['component', 'prop', 'JSX', 'useState', 'useEffect', 'hook', 're-render', 'component tree', 'key prop', 'controlled input', 'framework', 'npm'] as $i => $word) {
            LanguageQuestion::create(['track_id' => $se->id, 'key' => 'se-u10-' . $i, 'chapter' => 10, 'term_key' => Str::slug($word), 'type' => LanguageQuestion::TYPES[$i % 5],
                'question' => "About **{$word}**?", 'options' => ['Right', 'Wrong A', 'Wrong B', 'Wrong C'], 'answer_index' => 0, 'explanation' => 'Because.']);
        }
        LanguageQuestion::create(['track_id' => $se->id, 'key' => 'se-u07-0', 'chapter' => 7, 'term_key' => 'composer', 'type' => 'meaning',
            'question' => 'About Composer?', 'options' => ['Right', 'Wrong A', 'Wrong B', 'Wrong C'], 'answer_index' => 0, 'explanation' => 'Because.']);

        $language = app(LanguageService::class);
        $route = $language->route($dev, $se);
        $this->assertSame([1, 10, 13, 17], $route->keys()->all(), 'Backend-only chapters are not on a Frontend route; the minor is');
        $this->assertTrue($language->reachable($dev, $se, 13), 'a minor opens once the core is complete');
        $this->assertSame(2, $route[10]['label'], 'the React chapter comes straight after the core for this fellow');
        $this->assertTrue($language->reachable($dev, $se, 10));
        $this->assertFalse($language->reachable($dev, $se, 7));
        $this->assertFalse($language->reachable($dev, $se, 17));

        // A lesson shows words from the shared chapters and its own pathway, even when two pathways share a chapter number.
        $react->update(['instructions' => 'Install Composer, then write a component with useState and JSX.']);
        $words = collect(app(\App\Services\GlossaryService::class)->forActivity($react->fresh()))->keyBy('term');
        $this->assertTrue($words['useState']['new']);
        $this->assertFalse($words->has('Composer'), 'Composer belongs to the Backend chapter with the same number');

        // Daily words come from the fellow's own pathway only.
        $daily = $language->dailyWords($dev, $se)->pluck('term.term');
        $this->assertCount(5, $daily);
        $this->assertNotContains('Composer', $daily->all());

        $this->actingAs($dev);
        $this->get(route('language.check', 10))->assertOk()->assertSee('Chapter 2 key-word check');
        $this->get(route('language.check', 7))->assertRedirect(route('language.index'));
        $this->get(route('language.moment', 10))->assertOk()->assertSee('Explain how you split the shop into components')->assertSee('Chapter 2');
        $this->get(route('language.words'))->assertOk()->assertSee('useState')->assertDontSee('Composer');
        $this->get(route('language.index'))->assertOk()->assertSee('Explain how you split the shop into components')->assertDontSee('Hand your API over to the frontend team');

        // The React project's gate asks for unit 10's check and moment, labelled with the fellow's chapter number.
        $gate = $language->gate($dev, $react);
        $this->assertSame(10, $gate['chapter']);
        $this->assertSame(2, $gate['label']);
        $this->assertFalse($gate['ok']);
        $this->assertSame('component_design', $gate['moment']['key']);
    }
}
