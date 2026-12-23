<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowTrack;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\TrackOrientation;
use App\Models\User;
use App\Services\CurriculumService;
use App\Services\PathwayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PathwayTest extends TestCase
{
    use RefreshDatabase;

    protected Track $track;
    /** @var array<string, TrackMilestone> */
    protected array $m = [];
    /** @var array<string, TrackCurriculumActivity> */
    protected array $a = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([\App\Http\Middleware\EnsureProfileCompleted::class, \App\Http\Middleware\EnsureInternshipApproved::class]);
        Role::findOrCreate('fellow');
        $this->track = Track::create(['name' => 'Software Test', 'slug' => 'software-test', 'category' => 'technical', 'description' => 'D.', 'is_active' => true, 'experience' => [
            'pathways' => [
                ['key' => 'frontend', 'title' => 'Frontend', 'icon' => '🎨', 'stack' => 'React + TypeScript', 'alternatives' => ['Vue'], 'summary' => 'Interfaces.'],
                ['key' => 'backend', 'title' => 'Backend', 'icon' => '🛠️', 'stack' => 'PHP + Laravel', 'alternatives' => ['Node/Express', 'Django'], 'summary' => 'APIs.', 'demand' => 'In 19% of African adverts.'],
                ['key' => 'fullstack', 'title' => 'Full-stack', 'icon' => '🧩', 'stack' => 'React + Laravel', 'summary' => 'Both.'],
            ],
            'pathway_quiz' => [['question' => 'What do you enjoy?', 'options' => [['text' => 'Design', 'pathway' => 'frontend'], ['text' => 'Data', 'pathway' => 'backend']]]],
        ]]);
        $make = function (string $code, int $order, ?array $pathways) {
            $this->m[$code] = TrackMilestone::create(['track_id' => $this->track->id, 'title' => "Chapter {$code}", 'description' => 'D.', 'sequence_order' => $order, 'is_active' => true, 'pathways' => $pathways]);
            $this->a[$code] = TrackCurriculumActivity::create(['track_id' => $this->track->id, 'milestone_id' => $this->m[$code]->id, 'title' => "Lesson {$code}", 'description' => 'Do it.',
                'type' => 'research', 'career_capital_category' => 'technical', 'points' => 10, 'is_active' => true, 'is_required' => true, 'sequence_order' => $order]);
        };
        $make('core', 1, null);
        $make('back', 2, ['backend', 'fullstack']);
        $make('front', 3, ['frontend', 'fullstack']);
        $make('fs', 4, ['fullstack']);
        $make('team', 5, null);
        $this->a['teamBack'] = TrackCurriculumActivity::create(['track_id' => $this->track->id, 'milestone_id' => $this->m['team']->id, 'title' => 'Backend build', 'description' => 'Role work.',
            'type' => 'project', 'career_capital_category' => 'technical', 'points' => 10, 'is_active' => true, 'is_required' => true, 'sequence_order' => 6, 'pathways' => ['backend', 'fullstack']]);
    }

    private function fellow(?string $pathway = null, array $minors = []): User
    {
        $u = User::factory()->create(['role' => 'fellow']);
        $u->assignRole('fellow');
        FellowTrack::create(['fellow_id' => $u->id, 'track_id' => $this->track->id, 'status' => 'approved', 'is_primary' => true, 'score' => 0, 'tier' => 'rookie', 'started_at' => now(),
            'pathway' => $pathway, 'minors' => array_map(fn ($c) => $this->m[$c]->id, $minors)]);
        TrackOrientation::create(['fellow_id' => $u->id, 'track_id' => $this->track->id, 'completed_at' => now()]);

        return $u;
    }

    private function complete(User $u, string $code): void
    {
        FellowCurriculumProgress::updateOrCreate(['fellow_id' => $u->id, 'curriculum_activity_id' => $this->a[$code]->id], ['status' => CurriculumStatus::COMPLETED, 'completed_at' => now()]);
        app()->forgetScopedInstances();
    }

    private function unlocked(User $u): array
    {
        app()->forgetScopedInstances();

        return collect($this->m)->filter(fn ($m) => $m->fresh()->isUnlockedFor($u))->keys()->all();
    }

    public function test_daily_cards_follow_the_fellows_own_route(): void
    {
        foreach (['core' => 1, 'back' => 2, 'front' => 3, 'fs' => 4, 'team' => 5] as $code => $chapter) {
            \App\Models\FlashCard::create(['track_id' => $this->track->id, 'key' => "card-{$code}", 'chapter' => $chapter, 'question' => "Q {$code}?",
                'options' => ['A', 'B'], 'answer_index' => 0, 'explanation' => 'E.', 'is_active' => true]);
        }
        $flash = app(\App\Services\FlashReviewService::class);

        // A frontend fellow past the core is on the frontend chapter, never stuck on the backend one.
        $u = $this->fellow('frontend');
        $this->complete($u, 'core');
        $this->assertSame(3, $flash->currentChapter($u, $this->track));
        $keys = $flash->todaysCards($u, $this->track)->pluck('key')->sort()->values()->all();
        $this->assertSame(['card-core', 'card-front'], $keys, 'Only cards from the shared chapter and their own pathway.');

        // A backend minor adds that chapter's cards; full-stack-only chapters never appear.
        $v = $this->fellow('frontend', ['back']);
        $this->complete($v, 'core');
        $this->complete($v, 'front');
        $this->assertSame(['card-back', 'card-core', 'card-front'], $flash->todaysCards($v, $this->track)->pluck('key')->sort()->values()->all());
    }

    public function test_job_market_follows_the_fellows_own_pathway(): void
    {
        foreach (['core' => 'basics', 'back' => 'server', 'front' => 'screens', 'fs' => 'screens', 'team' => 'basics'] as $code => $skill) {
            $this->a[$code]->update(['skills' => [$skill]]);
        }
        $file = database_path('data/job-market/software-test.json');
        $skill = fn ($key, $label, $f) => ['key' => $key, 'label' => $label, 'frequency' => $f, 'curriculum' => ['skills' => [$key]], 'quotes' => []];
        file_put_contents($file, json_encode(['track' => 'software-test', 'researched_on' => '2026-12-16', 'summary' => ['postings' => 20, 'by_market' => ['Africa' => 20]], 'postings' => [],
            'roles' => [
                ['key' => 'any-developer', 'title' => 'Any Developer', 'postings' => 10, 'skills' => ['basics' => 0.5, 'server' => 0.5, 'screens' => 0.5]],
                ['key' => 'api-person', 'title' => 'API Person', 'postings' => 6, 'pathways' => ['backend'], 'skills' => ['basics' => 0.5, 'server' => 1, 'screens' => 0.5]],
                ['key' => 'junior-frontend', 'title' => 'Junior Frontend', 'postings' => 4, 'skills' => ['basics' => 0.5, 'screens' => 1]],
            ],
            'skills' => [$skill('basics', 'Basics', 0.5), $skill('server', 'Server work', 0.3), $skill('screens', 'Screens', 0.3)]]));
        try {
            $market = app(\App\Services\JobMarketService::class);
            // Choosing a pathway sets the role: named in the role's own list first, then by its key.
            $u = $this->fellow();
            $this->assertNotContains('server', array_column($market->readiness($u, $this->track)['beyond'], 'key'), 'Before choosing, nothing is ruled out.');
            app(PathwayService::class)->choose($u, $this->track, 'backend');
            $this->assertSame('api-person', $market->role($u, $this->track)['key']);

            // Skills only another pathway teaches are listed apart and never lower the score.
            $this->complete($u, 'core');
            $this->complete($u, 'back');
            $this->complete($u, 'team');
            $ready = app(\App\Services\JobMarketService::class)->readiness($u->fresh(), $this->track);
            $this->assertSame(['screens'], array_column($ready['beyond'], 'key'));
            $this->assertSame(100, $ready['percent']);
            $this->actingAs($u)->get(route('career.index'))->assertOk()->assertSee('Another pathway teaches it');

            // A minor from that pathway brings the skill back into the score.
            $v = $this->fellow('backend', ['front']);
            $this->assertContains('screens', array_column($market->readiness($v, $this->track)['taught'], 'key'));

            // A pathway lesson is measured against that pathway's adverts, a shared one against all of them.
            $this->a['front']->update(['skills' => ['screens']]);
            $this->m['front']->update(['pathways' => ['frontend']]);
            $why = $market->whyItMatters($this->track, $this->a['front']->fresh());
            $this->assertSame(['Junior Frontend', 4, 1.0], [$why['role'], $why['postings'], $why['skill']['frequency']]);
            $why = $market->whyItMatters($this->track, $this->a['core']->fresh());
            $this->assertSame([null, 20, 0.5], [$why['role'], $why['postings'], $why['skill']['frequency']]);
        } finally {
            @unlink($file);
        }
    }

    public function test_tracks_without_pathways_behave_as_before(): void
    {
        $plain = Track::create(['name' => 'Plain', 'slug' => 'plain', 'category' => 'technical', 'description' => 'D.', 'is_active' => true]);
        $m1 = TrackMilestone::create(['track_id' => $plain->id, 'title' => 'One', 'description' => 'D.', 'sequence_order' => 1, 'is_active' => true]);
        $m2 = TrackMilestone::create(['track_id' => $plain->id, 'title' => 'Two', 'description' => 'D.', 'sequence_order' => 2, 'is_active' => true, 'unlock_after_milestone_id' => $m1->id]);
        $a = TrackCurriculumActivity::create(['track_id' => $plain->id, 'milestone_id' => $m1->id, 'title' => 'L', 'description' => 'D.', 'type' => 'research', 'career_capital_category' => 'technical', 'points' => 5, 'is_active' => true, 'is_required' => true, 'sequence_order' => 1]);
        $u = User::factory()->create(['role' => 'fellow']);
        $this->assertFalse(app(PathwayService::class)->hasPathways($plain));
        $this->assertTrue($m1->isUnlockedFor($u));
        $this->assertFalse($m2->isUnlockedFor($u));
        FellowCurriculumProgress::create(['fellow_id' => $u->id, 'curriculum_activity_id' => $a->id, 'status' => CurriculumStatus::COMPLETED]);
        $this->assertTrue($m2->fresh()->isUnlockedFor($u));
    }

    public function test_before_choosing_only_shared_chapters_apply(): void
    {
        $u = $this->fellow();
        $this->assertSame(['core'], $this->unlocked($u));
        $dash = app(CurriculumService::class)->getFellowCurriculumDashboard($u, $this->track);
        $this->assertSame(['Chapter core', 'Chapter team'], $dash['milestones']->pluck('title')->all());
        $this->assertCount(3, $dash['pathwayInfo']['other_chapters']);
        $this->actingAs($u)->get(route('curriculum.index'))->assertOk()->assertSee('Choose your pathway');
    }

    public function test_the_shared_ending_waits_until_a_pathway_is_chosen(): void
    {
        $this->track->update(['experience' => $this->track->experience + ['company' => 'Nkwen Traders Ltd.', 'manager' => ['name' => 'Mrs. Ngum', 'title' => 'Head', 'initials' => 'NE']]]);
        $this->m['team']->update(['story' => ['chapter' => 'Chapter 5', 'brief' => 'The last brief.']]);
        $u = $this->fellow();
        $this->complete($u, 'core');
        $this->assertFalse($this->m['team']->fresh()->isUnlockedFor($u), 'No pathway chosen: the last chapter must stay locked.');
        $this->actingAs($u)->get(route('curriculum.index'))->assertOk()->assertSee('Your pathway: 3 chapters you choose')
            ->assertSee('1 of 5 chapters completed')->assertSee('This chapter comes after your pathway.')->assertSee('You have finished every shared chapter.')->assertDontSee('The last brief.');
        $next = fn ($v) => app(\App\Services\CurriculumPageService::class)->nextStep($v, $this->track, ($d = app(CurriculumService::class)->getFellowCurriculumDashboard($v, $this->track))['milestones'],
            FellowCurriculumProgress::where('fellow_id', $v->id)->get(), false, $d['pathwayInfo']);
        $this->assertSame('pathway', $next($u)['kind']);
        $this->get(route('curriculum.activity.show', $this->a['team']))->assertOk()->assertSee('This chapter comes after your pathway.');
        app()->forgetScopedInstances();

        app(PathwayService::class)->choose($u, $this->track, 'backend');
        app()->forgetScopedInstances();
        $this->assertTrue($this->m['back']->fresh()->isUnlockedFor($u));
        $this->assertFalse($this->m['team']->fresh()->isUnlockedFor($u));
        // A frontend fellow with a backend minor: their own pathway comes first, with the number of their route.
        $v = $this->fellow('frontend', ['back']);
        $this->complete($v, 'core');
        app(CurriculumService::class)->initializeFellowCurriculum($v, $this->track);
        $this->assertSame(['Lesson front', 2], [$next($v)['title'], $next($v)['chapter']]);
        $this->complete($u, 'back');
        $this->assertTrue($this->m['team']->fresh()->isUnlockedFor($u));
    }

    public function test_backend_major_unlocks_after_core_and_team_after_pathway(): void
    {
        $u = $this->fellow('backend');
        $this->assertSame(['core'], $this->unlocked($u));
        $this->complete($u, 'core');
        $this->assertSame(['core', 'back'], $this->unlocked($u));
        $this->complete($u, 'back');
        $this->assertSame(['core', 'back', 'team'], $this->unlocked($u));
        // Team chapter: the backend role activity counts for this fellow.
        $this->assertEqualsCanonicalizing([$this->a['team']->id, $this->a['teamBack']->id], app(PathwayService::class)->requiredIdsIn($u, $this->m['team'])->all());
    }

    public function test_fullstack_goes_backend_then_frontend_then_its_own_chapter(): void
    {
        $u = $this->fellow('fullstack');
        $this->complete($u, 'core');
        $this->assertSame(['core', 'back'], $this->unlocked($u));
        $this->complete($u, 'back');
        $this->assertSame(['core', 'back', 'front'], $this->unlocked($u));
        $this->complete($u, 'front');
        $this->assertSame(['core', 'back', 'front', 'fs'], $this->unlocked($u));
        $this->assertCount(6, app(PathwayService::class)->requiredActivityIds($u, $this->track));
    }

    public function test_minors_open_after_the_core_and_never_block(): void
    {
        $u = $this->fellow('frontend', ['back']);
        $this->complete($u, 'core');
        $this->assertSame(['core', 'back', 'front'], $this->unlocked($u));
        $this->complete($u, 'front');
        // Team opens although the backend minor is unfinished; the backend-only squad role is not theirs.
        $this->assertContains('team', $this->unlocked($u));
        $this->assertSame([$this->a['team']->id], app(PathwayService::class)->requiredIdsIn($u, $this->m['team'])->all());
        $this->assertNotContains($this->a['back']->id, app(PathwayService::class)->requiredActivityIds($u, $this->track)->all());
    }

    public function test_role_specific_activities_are_not_created_for_other_pathways(): void
    {
        $u = $this->fellow('frontend');
        $this->complete($u, 'core');
        $this->complete($u, 'front');
        app(CurriculumService::class)->initializeFellowCurriculum($u, $this->track);
        $this->assertTrue(FellowCurriculumProgress::where('fellow_id', $u->id)->where('curriculum_activity_id', $this->a['team']->id)->exists());
        $this->assertFalse(FellowCurriculumProgress::where('fellow_id', $u->id)->where('curriculum_activity_id', $this->a['teamBack']->id)->exists());
    }

    public function test_catch_up_lessons_do_not_block_a_finished_chapter(): void
    {
        $u = $this->fellow('backend');
        $this->complete($u, 'core');
        $new = TrackCurriculumActivity::create(['track_id' => $this->track->id, 'milestone_id' => $this->m['core']->id, 'title' => 'New lesson', 'description' => 'D.', 'type' => 'research',
            'career_capital_category' => 'technical', 'points' => 5, 'is_active' => true, 'is_required' => true, 'sequence_order' => 9]);
        $this->assertFalse($this->m['core']->fresh()->isCompletedBy($u));
        FellowCurriculumProgress::create(['fellow_id' => $u->id, 'curriculum_activity_id' => $new->id, 'status' => CurriculumStatus::AVAILABLE, 'catch_up' => true]);
        $this->assertTrue($this->m['core']->fresh()->isCompletedBy($u));
        $this->assertContains('back', $this->unlocked($u));
    }

    public function test_chapter_numbers_follow_one_route_through_the_track(): void
    {
        $p = app(PathwayService::class);
        $n = collect($this->m)->map(fn ($m) => $p->chapterNumber($m->fresh()))->all();
        // core 1; backend and frontend are both "chapter 2"; full-stack's own chapter comes after its
        // backend + frontend chapters (4); the shared team chapter follows the longest route (5).
        $this->assertSame(['core' => 1, 'back' => 2, 'front' => 2, 'fs' => 4, 'team' => 5], $n);
        // A full-stack fellow does the backend chapter first, so for them the frontend one is chapter 3.
        $this->assertSame(3, $p->chapterNumber($this->m['front']->fresh(), null, 'fullstack'));
        $this->assertSame(2, $p->chapterNumber($this->m['front']->fresh(), null, 'frontend'));
    }

    public function test_curriculum_page_labels_chapters_by_the_fellows_route(): void
    {
        // A frontend fellow: core M1, their frontend chapter M2 (not its track order 3), team chapter M5.
        $u = $this->fellow('frontend');
        $html = $this->actingAs($u)->get(route('curriculum.index'))->assertOk()->getContent();
        $label = fn (string $code) => preg_match('#>Chapter (\d+)</p>\s*<h2[^>]*>\s*' . preg_quote("Chapter {$code}", '#') . '\s*</h2>#', $html, $mm) ? (int) $mm[1] : null;
        $this->assertSame(1, $label('core'));
        $this->assertSame(2, $label('front'));
        $this->assertSame(5, $label('team'));

        // A minor is outside the route: called an extra chapter, not given a number that repeats one on the route.
        $v = $this->fellow('frontend', ['back']);
        $html = $this->actingAs($v)->get(route('curriculum.index'))->assertOk()->getContent();
        $this->assertSame(2, $label('front'));
        $this->assertNull($label('back'));
        $this->assertMatchesRegularExpression('#>Extra chapter</p>\s*<h2[^>]*>\s*Chapter back\s*</h2>#', $html);
    }

    public function test_score_and_skills_are_measured_against_the_fellows_own_route(): void
    {
        $this->track->update(['experience' => $this->track->experience + ['skills' => [['key' => 'git', 'label' => 'Git']]]]);
        foreach ($this->a as $a) {
            $a->update(['skills' => ['git'], 'points' => 1000]);
        }
        $score = fn (User $u) => app(\App\Services\CareerCapitalCalculator::class)->calculateCategoryScores($u, $this->track->fresh())['technical'];
        $git = fn (User $u) => collect(app(\App\Services\SkillMapService::class)->forFellow($u, $this->track->fresh()))->firstWhere('key', 'git');
        $u = $this->fellow('frontend');
        $none = $this->fellow();
        foreach ([$u, $none] as $f) {
            $this->complete($f, 'core');
            FellowCurriculumProgress::where('fellow_id', $f->id)->update(['points_awarded' => 1000]);
        }
        $this->assertSame(3, $git($u)['total'], 'core + frontend + team, not backend, full-stack or backend role work');
        $this->assertSame(6, $git($none)['total'], 'not chosen yet: the longest route (full-stack)');
        $before = [$score($u), $score($none)];

        // A new pathway nobody here is on changes nothing for them.
        $x = $this->track->experience;
        $x['pathways'][] = ['key' => 'game', 'title' => 'Game', 'stack' => 'Unity', 'summary' => 'Games.'];
        $this->track->update(['experience' => $x]);
        $m = TrackMilestone::create(['track_id' => $this->track->id, 'title' => 'Chapter game', 'description' => 'D.', 'sequence_order' => 6, 'is_active' => true, 'pathways' => ['game']]);
        TrackCurriculumActivity::create(['track_id' => $this->track->id, 'milestone_id' => $m->id, 'title' => 'Lesson game', 'description' => 'D.', 'type' => 'research', 'career_capital_category' => 'technical',
            'points' => 1000, 'is_active' => true, 'is_required' => true, 'sequence_order' => 9, 'skills' => ['git']]);
        app()->forgetScopedInstances();
        $this->assertSame($before, [$score($u), $score($none)]);
        $this->assertSame([3, 6], [$git($u)['total'], $git($none)['total']]);

        // Choosing never lowers a score, and the certificate needs only the fellow's own route.
        FellowTrack::where('fellow_id', $none->id)->update(['pathway' => 'backend']);
        app()->forgetScopedInstances();
        $this->assertGreaterThanOrEqual($before[1], $score($none));
        $this->assertCount(0, app(\App\Services\SkillCertificateService::class)->checkAndAward($u, $this->track->fresh(), false));
        $this->complete($u, 'front');
        $this->complete($u, 'team');
        $this->assertCount(1, app(\App\Services\SkillCertificateService::class)->checkAndAward($u, $this->track->fresh(), false));
    }

    public function test_the_chooser_uses_the_tracks_own_words_and_pathway_names(): void
    {
        $u = $this->fellow();
        $this->actingAs($u)->get(route('curriculum.pathway'))->assertSee('Software is a family of jobs.')->assertSee('Which stack will you build in?');

        $x = $this->track->experience;
        $x['pathway_words'] = ['intro' => 'Data work is a family of jobs.', 'stack_title' => 'Which tools will you use?'];
        $x['pathways'][] = ['key' => 'ml', 'title' => 'Machine Learning', 'stack' => 'scikit-learn'];
        $this->track->update(['experience' => $x]);
        app()->forgetScopedInstances();
        $this->actingAs($u)->get(route('curriculum.pathway'))->assertOk()->assertSee('Data work is a family of jobs.')->assertSee('Which tools will you use?')
            ->assertSee('You build with')->assertDontSee('Software is a family of jobs.');

        $pathways = app(\App\Services\PathwayService::class);
        $this->assertSame('Machine Learning', $pathways->title($this->track->fresh(), 'ml'));
        $this->assertSame('Retired', $pathways->title($this->track->fresh(), 'retired'));
        $this->assertNull($pathways->title($this->track->fresh(), null));
    }

    public function test_choosing_a_pathway_with_minor_and_stack(): void
    {
        $u = $this->fellow();
        $this->actingAs($u)->get(route('curriculum.pathway'))->assertOk()->assertSee('Choose your pathway')->assertSee('In 19% of African adverts.');
        $this->actingAs($u)->post(route('curriculum.pathway.store'), ['pathway' => 'backend', 'minors' => [$this->m['front']->id, $this->m['back']->id], 'stack' => 'Django'])
            ->assertRedirect(route('curriculum.index'));
        $ft = FellowTrack::where('fellow_id', $u->id)->first();
        $this->assertSame('backend', $ft->pathway);
        $this->assertSame([(string) $this->m['front']->id], $ft->minors, 'A chapter of the major cannot also be a minor.');
        $this->assertSame(['backend' => 'Django'], $ft->stacks);
        $this->actingAs($u)->post(route('curriculum.pathway.store'), ['pathway' => 'nope'])->assertSessionHasErrors('pathway');
        $this->actingAs($u)->get(route('curriculum.index'))->assertOk()->assertSee('Your pathway: Backend');
    }

    public function test_finishing_only_the_shared_chapters_is_not_finishing_the_route(): void
    {
        $calc = app(\App\Services\CareerCapitalCalculator::class);
        // Before choosing: the route the fellow is furthest along (frontend: core, front, team = 30 points).
        $u = $this->fellow();
        $this->complete($u, 'core');
        $this->complete($u, 'team');
        $this->assertEqualsWithDelta(25 * 20 / 30, $calc->curriculumFloor($u, $this->track), 0.001);

        // Backend: core, back, team and the backend role work. A frontend minor never makes the target bigger.
        $b = $this->fellow('backend', ['front']);
        foreach (['core', 'back', 'team'] as $code) {
            $this->complete($b, $code);
        }
        $this->assertEqualsWithDelta(25 * 30 / 40, $calc->curriculumFloor($b, $this->track), 0.001);
        $this->complete($b, 'teamBack');
        $this->assertEqualsWithDelta(25.0, $calc->curriculumFloor($b, $this->track), 0.001);
        $this->assertSame('intern', $calc->updateScore($b, $this->track)->tier);
    }
}
