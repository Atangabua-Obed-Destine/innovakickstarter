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
use App\Services\ApiContractService;
use App\Services\UnityProjectCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UnityProjectCheckTest extends TestCase
{
    use RefreshDatabase;

    private const REPO = 'https://github.com/ada/market-rush';
    private const ITCH = 'https://ada.itch.io/market-rush';
    private array $config = ['kind' => 'unity', 'unity_version' => '6000.3.30f1', 'tests' => true, 'credits' => true, 'itch' => true];

    protected function setUp(): void
    {
        parent::setUp();
        // No real DNS lookups in tests: itch.io counts as a public host.
        $this->mock(ApiContractService::class, fn ($m) => $m->shouldReceive('hostIsPublic')->andReturn(true));
    }

    /** A GitHub repository and an itch.io page, healthy unless told otherwise. */
    private function fake(array $opt = []): void
    {
        $o = $opt + ['private' => false, 'version' => '6000.3.30f1', 'library' => false, 'tests' => true, 'run' => 'success', 'itch' => 'html', 'credits' => true];
        $tree = [
            ['path' => '.gitignore', 'type' => 'blob'],
            ['path' => 'Assets', 'type' => 'tree'],
            ['path' => 'Assets/Scripts/Logic/Wallet.cs', 'type' => 'blob'],
            ['path' => 'Assets/Scripts/Shopkeeper.cs', 'type' => 'blob'],
            ['path' => 'ProjectSettings/ProjectVersion.txt', 'type' => 'blob'],
            ['path' => '.github/workflows/logic-tests.yml', 'type' => 'blob'],
        ];
        if ($o['credits']) {
            $tree[] = ['path' => 'CREDITS.md', 'type' => 'blob'];
        }
        if ($o['tests']) {
            $tree[] = ['path' => 'Tests/MarketRush.Logic.Tests/MarketRush.Logic.Tests.csproj', 'type' => 'blob'];
        }
        if ($o['library']) {
            $tree[] = ['path' => 'Library/ArtifactDB', 'type' => 'blob'];
        }
        Http::fake(function (HttpRequest $r) use ($o, $tree) {
            $url = $r->url();
            $path = (string) parse_url($url, PHP_URL_PATH);

            return match (true) {
                str_starts_with($url, self::ITCH) => match ($o['itch']) {
                    'html' => Http::response('<div class="html_embed_widget"><div class="iframe_placeholder"></div></div>'),
                    'download' => Http::response('<div class="game_frame">Download</div>'),
                    default => Http::response('Not found', 404),
                },
                $o['private'] => Http::response(['message' => 'Not Found'], 404),
                $path === '/repos/ada/market-rush' => Http::response(['default_branch' => 'main']),
                $path === '/repos/ada/market-rush/git/trees/main' => Http::response(['tree' => $tree, 'truncated' => false]),
                $path === '/repos/ada/market-rush/contents/ProjectSettings/ProjectVersion.txt' => Http::response("m_EditorVersion: {$o['version']}\nm_EditorVersionWithRevision: {$o['version']} (abc)\n"),
                $path === '/repos/ada/market-rush/contents/.gitignore' => Http::response("# Unity\n/[Ll]ibrary/\n/[Tt]emp/\n"),
                $path === '/repos/ada/market-rush/actions/runs' => Http::response(['workflow_runs' => [['status' => 'completed', 'conclusion' => $o['run'], 'name' => 'Logic tests']]]),
                default => Http::response(['message' => 'Not Found'], 404),
            };
        });
    }

    private function byKey(array $r): array
    {
        return collect($r['results'])->keyBy('key')->map(fn ($c) => $c['ok'])->all();
    }

    public function test_links_must_be_a_github_repository_and_an_itch_page(): void
    {
        $c = app(UnityProjectCheckService::class);
        foreach (['https://gitlab.com/ada/x', 'https://github.com/ada', 'nonsense', 'https://gist.github.com/ada/123'] as $u) {
            $this->assertFalse($c->validateRepoUrl($u)['ok'], $u);
        }
        $this->assertSame(self::REPO, $c->validateRepoUrl(self::REPO . '/tree/main/Assets')['repo']);
        foreach (['http://ada.itch.io/game', 'https://itch.io/game', 'https://ada.itch.io', 'https://evil.com/ada.itch.io/x', 'https://a.itch.io.evil.com/x'] as $u) {
            $this->assertFalse($c->validateItchUrl($u)['ok'], $u);
        }
        $this->assertTrue($c->validateItchUrl(self::ITCH . '/')['ok']);
        Http::fake();
        $this->assertFalse($c->run($this->config, self::REPO, 'https://evil.com/x')['ok']);
        Http::assertNothingSent();
    }

    public function test_a_healthy_project_passes_every_check(): void
    {
        $this->fake();
        $r = app(UnityProjectCheckService::class)->run($this->config, self::REPO, self::ITCH);
        $this->assertTrue($r['ok']);
        $this->assertSame($r['total'], $r['passed'], json_encode($r['results']));
        $this->assertSame(9, $r['total']);
        $this->assertSame('6000.3.30f1', $r['unity_version']);
    }

    public function test_common_mistakes_are_explained(): void
    {
        $this->fake(['version' => '2022.3.10f1', 'library' => true, 'tests' => false, 'run' => 'failure', 'itch' => 'download', 'credits' => false]);
        $r = app(UnityProjectCheckService::class)->run($this->config, self::REPO, self::ITCH);
        $ok = $this->byKey($r);
        foreach (['version', 'generated', 'tests', 'actions', 'itch', 'credits'] as $key) {
            $this->assertFalse($ok[$key], $key);
        }
        $this->assertTrue($ok['repo'] && $ok['scripts'] && $ok['gitignore']);
        $msg = collect($r['results'])->keyBy('key');
        $this->assertStringContainsString('2022.3.10f1', $msg['version']['message']);
        $this->assertStringContainsString('Library/', $msg['generated']['message']);
        $this->assertStringContainsString('Kind of project to HTML', $msg['itch']['message']);
    }

    public function test_a_newer_patch_of_the_same_version_line_is_accepted(): void
    {
        $this->fake(['version' => '6000.3.31f1']);
        $this->assertTrue($this->byKey(app(UnityProjectCheckService::class)->run($this->config, self::REPO, self::ITCH))['version']);
    }

    public function test_private_repositories_and_missing_itch_pages_fail_clearly(): void
    {
        $this->fake(['private' => true, 'itch' => 'missing']);
        $r = app(UnityProjectCheckService::class)->run($this->config, self::REPO, self::ITCH);
        $this->assertSame(0, $r['passed']);
        $this->assertSame(2, $r['total']);
        $this->assertStringContainsString('private', $r['results'][0]['message']);
        $this->assertStringContainsString('Public', $r['results'][1]['message']);
    }

    public function test_submission_runs_the_check_and_reviewers_see_it(): void
    {
        $this->withoutMiddleware([\App\Http\Middleware\EnsureProfileCompleted::class, \App\Http\Middleware\EnsureInternshipApproved::class]);
        Role::findOrCreate('fellow');
        Role::findOrCreate('admin');
        $fellow = User::factory()->create(['role' => 'fellow']);
        $fellow->assignRole('fellow');
        $track = Track::create(['name' => 'SE', 'slug' => 'se-test', 'category' => 'technical', 'description' => 'D.', 'is_active' => true]);
        FellowTrack::create(['fellow_id' => $fellow->id, 'track_id' => $track->id, 'status' => 'approved', 'is_primary' => true, 'score' => 0, 'tier' => 'rookie', 'started_at' => now()]);
        TrackOrientation::create(['fellow_id' => $fellow->id, 'track_id' => $track->id, 'completed_at' => now()]);
        $m = TrackMilestone::create(['track_id' => $track->id, 'title' => 'Game', 'description' => 'D.', 'sequence_order' => 1, 'is_active' => true]);
        $a = TrackCurriculumActivity::create(['track_id' => $track->id, 'milestone_id' => $m->id, 'title' => 'Project: Market Rush 1.0', 'description' => 'Ship it.', 'type' => 'project',
            'career_capital_category' => 'technical', 'points' => 30, 'is_active' => true, 'is_required' => true, 'sequence_order' => 1, 'build_check' => $this->config]);
        $p = FellowCurriculumProgress::create(['fellow_id' => $fellow->id, 'curriculum_activity_id' => $a->id, 'status' => CurriculumStatus::IN_PROGRESS, 'started_at' => now()]);
        $this->fake();

        $this->actingAs($fellow)->get(route('curriculum.submit.form', $p))->assertOk()->assertSee('Your Unity project')->assertSee('itch.io game page');
        $this->actingAs($fellow)->postJson(route('curriculum.unity-check', $p), ['repo' => self::REPO, 'itch' => self::ITCH])->assertOk()->assertJsonPath('passed', 9);
        $this->actingAs($fellow)->postJson(route('curriculum.unity-check', $p), ['repo' => 'https://gitlab.com/x/y', 'itch' => self::ITCH])->assertStatus(422);
        $other = User::factory()->create(['role' => 'fellow']);
        $this->actingAs($other)->postJson(route('curriculum.unity-check', $p), ['repo' => self::REPO, 'itch' => self::ITCH])->assertForbidden();

        $this->actingAs($fellow)->post(route('curriculum.submit', $p), ['evidence_url' => self::REPO, 'evidence_text' => 'Done.', 'ai_used' => 'no'])->assertSessionHasErrors('itch_url');
        $this->actingAs($fellow)->post(route('curriculum.submit', $p), ['evidence_url' => 'https://example.com/x', 'itch_url' => self::ITCH, 'evidence_text' => 'Done.', 'ai_used' => 'no'])->assertSessionHasErrors('evidence_url');
        $this->actingAs($fellow)->post(route('curriculum.submit', $p), ['evidence_url' => self::REPO, 'itch_url' => self::ITCH, 'evidence_text' => 'Done.', 'ai_used' => 'no'])->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame(9, $p->evidence['unity']['passed']);

        $package = app(\App\Services\AiReview\EvidenceCollector::class)->collect($p);
        $this->assertSame(9, $package['submission']['unity_project_check']['passed']);

        $admin = User::factory()->create(['role' => 'admin']);
        $admin->assignRole('admin');
        $this->actingAs($admin)->get(route('admin.curriculum.reviews.show', $p))->assertOk()->assertSee('Unity project check')->assertSee('9 of 9 passed');
        $this->actingAs($fellow)->get(route('curriculum.activity.show', $a))->assertOk()->assertSee('9 of 9 passed');
    }
}
