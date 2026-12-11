<?php

namespace Tests\Feature;

use App\Models\FellowBadge;
use App\Models\FellowTrack;
use App\Models\KickstartAttempt;
use App\Models\KickstartEntry;
use App\Models\KickstartInput;
use App\Models\KickstartProblem;
use App\Models\KickstartRound;
use App\Models\KickstartTestSet;
use App\Models\Notification;
use App\Models\Track;
use App\Models\TrackOrientation;
use App\Models\User;
use App\Services\KickstartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** IKS Kickstart Rounds: import, registration, timed inputs, judging, hidden large verdicts, ranking, results, copy check, practice. */
class KickstartRoundsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $ada;
    protected User $grace;
    protected Track $track;
    protected KickstartRound $round;
    protected KickstartTestSet $small;
    protected KickstartTestSet $large;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([\App\Http\Middleware\EnsureProfileCompleted::class, \App\Http\Middleware\EnsureInternshipApproved::class]);
        Http::preventStrayRequests();
        Storage::fake('local');
        Role::findOrCreate('fellow');
        Role::findOrCreate('admin');
        $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Team Admin']);
        $this->admin->assignRole('admin');
        $this->track = Track::create(['name' => 'Software Engineering', 'slug' => 'software-engineering', 'category' => 'technical', 'description' => 'S.', 'is_active' => true]);
        $this->ada = $this->makeFellow('Ada Lovelace');
        $this->grace = $this->makeFellow('Grace Hopper');
        $this->round = $this->makeRound(now()->subMinutes(30));
    }

    protected function has($response, string ...$texts)
    {
        $html = html_entity_decode($response->getContent(), ENT_QUOTES | ENT_HTML5);
        foreach ($texts as $t) {
            $this->assertTrue(str_contains($html, $t), "Page does not contain: {$t}");
        }

        return $response;
    }

    protected function hasNot($response, string ...$texts)
    {
        $html = html_entity_decode($response->getContent(), ENT_QUOTES | ENT_HTML5);
        foreach ($texts as $t) {
            $this->assertFalse(str_contains($html, $t), "Page should not contain: {$t}");
        }

        return $response;
    }

    protected function makeFellow(string $name, ?Track $track = null): User
    {
        $u = User::factory()->create(['role' => 'fellow', 'name' => $name]);
        $u->assignRole('fellow');
        $t = $track ?? $this->track;
        FellowTrack::create(['fellow_id' => $u->id, 'track_id' => $t->id, 'status' => 'approved', 'is_primary' => true, 'score' => 0, 'tier' => 'rookie', 'started_at' => now()->subWeeks(2)]);
        TrackOrientation::create(['fellow_id' => $u->id, 'track_id' => $t->id, 'completed_at' => now()->subWeeks(2)]);

        return $u;
    }

    /** One problem "A. Sum it" with 3 small and 2 large variants: output "Case #1: <sum>". */
    protected function makeRound($startsAt, bool $published = true): KickstartRound
    {
        $round = KickstartRound::create(['track_id' => $this->track->id, 'slug' => 'se-round-' . uniqid(), 'number' => 1, 'title' => 'Kickstart Round 1',
            'starts_at' => $startsAt, 'duration_minutes' => 180, 'rookie_max_chapter' => 5, 'published_at' => $published ? now()->subDay() : null]);
        $p = KickstartProblem::create(['round_id' => $round->id, 'letter' => 'A', 'title' => 'Sum it', 'statement' => 'Add the numbers of each case.',
            'sample_input' => "1\n2 3\n", 'sample_output' => "Case #1: 5\n", 'analysis' => 'SECRET-ANALYSIS: loop and add.', 'sort' => 0]);
        $this->small = KickstartTestSet::create(['problem_id' => $p->id, 'kind' => 'small', 'points' => 5, 'minutes' => 4]);
        $this->large = KickstartTestSet::create(['problem_id' => $p->id, 'kind' => 'large', 'points' => 9, 'minutes' => 8]);
        foreach ([[$this->small, [[1, 2], [3, 4], [5, 6]]], [$this->large, [[100, 200], [300, 400]]]] as [$set, $pairs]) {
            foreach ($pairs as $i => [$a, $b]) {
                $path = "kickstart/{$round->slug}/A/{$set->kind}/{$i}.txt";
                Storage::disk('local')->put($path, "1\n{$a} {$b}\n");
                KickstartInput::create(['test_set_id' => $set->id, 'variant' => $i, 'path' => $path, 'expected' => 'Case #1: ' . ($a + $b)]);
            }
        }

        return $round;
    }

    protected function register(User $u, string $division = 'rookie')
    {
        return $this->actingAs($u)->post(route('rounds.register', $this->round), ['division' => $division, 'pledge' => '1']);
    }

    /** Start an attempt and return [attempt, input text]. */
    protected function startSet(User $u, KickstartTestSet $set): array
    {
        $res = $this->actingAs($u)->postJson(route('rounds.start', [$this->round, $set]))->assertOk();
        $attempt = KickstartAttempt::findOrFail($res->json('attempt'));
        $input = $this->actingAs($u)->get($res->json('download_url'))->assertOk()->getContent();

        return [$attempt, $input];
    }

    protected function answerFor(string $input): string
    {
        [$a, $b] = array_map('intval', explode(' ', trim(explode("\n", $input)[1])));

        return 'Case #1: ' . ($a + $b);
    }

    protected function submit(User $u, KickstartAttempt $attempt, string $output, string $code = "const lines = require('fs').readFileSync(0, 'utf8');")
    {
        return $this->actingAs($u)->post(route('rounds.submit', $attempt), [
            'output_text' => $output,
            'source' => UploadedFile::fake()->createWithContent('solution.js', $code),
        ]);
    }

    public function test_import_creates_a_draft_round_with_private_inputs_and_encrypted_answers(): void
    {
        $dir = sys_get_temp_dir() . '/ks_pkg_' . uniqid();
        foreach (['small', 'large'] as $kind) {
            mkdir("{$dir}/inputs/A/{$kind}", 0777, true);
            file_put_contents("{$dir}/inputs/A/{$kind}/001.in", "1\n4 5\n");
            file_put_contents("{$dir}/inputs/A/{$kind}/001.out", "Case #1: 9\n");
        }
        file_put_contents("{$dir}/round.json", json_encode([
            'slug' => 'se-r1-test', 'track' => 'software-engineering', 'number' => 1, 'title' => 'Round One', 'starts_at' => '2027-01-02T10:00:00+01:00',
            'problems' => [['letter' => 'A', 'title' => 'Sum', 'statement' => 'Add.', 'sample_input' => "1\n1 1\n", 'sample_output' => 'Case #1: 2', 'analysis' => 'Loop.',
                'sets' => [['kind' => 'small', 'points' => 5, 'minutes' => 4], ['kind' => 'large', 'points' => 9, 'minutes' => 8]]]],
        ]));

        $this->artisan('kickstart:import', ['dir' => $dir, '--dry-run' => true])->assertSuccessful();
        $this->assertNull(KickstartRound::where('slug', 'se-r1-test')->first());
        $this->artisan('kickstart:import', ['dir' => $dir])->assertSuccessful();

        $round = KickstartRound::where('slug', 'se-r1-test')->firstOrFail();
        $this->assertNull($round->published_at, 'imported as a draft');
        $this->assertSame('2027-01-02 09:00:00', $round->starts_at->format('Y-m-d H:i:s'), 'stored in UTC');
        $input = KickstartInput::whereIn('test_set_id', KickstartTestSet::whereIn('problem_id', $round->problems()->pluck('id'))->pluck('id'))->firstOrFail();
        $this->assertSame("Case #1: 9\n", $input->expected);
        $this->assertStringNotContainsString('Case #1: 9', (string) DB::table('kickstart_inputs')->where('id', $input->id)->value('expected'), 'answer stored encrypted');
        Storage::disk('local')->assertExists($input->path);

        $this->actingAs($this->ada)->get(route('rounds.show', $round))->assertNotFound();
    }

    public function test_registration_divisions_pledge_and_track(): void
    {
        $other = Track::create(['name' => 'Data Science', 'slug' => 'data-science', 'category' => 'technical', 'description' => 'D.', 'is_active' => true]);
        $outsider = $this->makeFellow('Outsider', $other);
        $this->actingAs($outsider)->get(route('rounds.show', $this->round))->assertNotFound();

        $this->actingAs($this->ada)->post(route('rounds.register', $this->round), ['division' => 'rookie'])->assertSessionHasErrors('pledge');
        $this->register($this->ada)->assertRedirect();
        $this->assertSame('rookie', KickstartEntry::where('fellow_id', $this->ada->id)->value('division'));

        // Past the Rookie chapter limit: Open only.
        $this->round->update(['rookie_max_chapter' => 0]);
        $this->register($this->grace, 'rookie')->assertSessionHas('error');
        $this->register($this->grace, 'open');
        $this->assertSame('open', KickstartEntry::where('fellow_id', $this->grace->id)->value('division'));
    }

    public function test_small_input_flow_wrong_then_right_with_penalty(): void
    {
        $this->register($this->ada);
        [$first, $input] = $this->startSet($this->ada, $this->small);
        $this->assertStringStartsWith("1\n", $input);

        $this->submit($this->ada, $first, 'Case #1: 0')->assertSessionHas('error');
        $this->assertSame('wrong', $first->fresh()->status);

        [$second, $input2] = $this->startSet($this->ada, $this->small);
        $this->assertNotSame($first->input_id, $second->input_id, 'a new input after a wrong try');
        $this->submit($this->ada, $second, "  case #1:   " . explode(': ', $this->answerFor($input2))[1] . "  \r\n\n")->assertSessionHas('success');
        $this->assertSame('correct', $second->fresh()->status);

        $row = app(KickstartService::class)->standings($this->round)->firstWhere('name', 'Ada Lovelace');
        $this->assertSame(5, $row['score']);
        $this->assertGreaterThanOrEqual(30 * 60 + 240, $row['penalty'], 'time since start + 4 minutes for the wrong try');

        $this->actingAs($this->ada)->postJson(route('rounds.start', [$this->round, $this->small]))->assertStatus(422);
        Storage::disk('local')->assertExists($second->fresh()->source_path);
    }

    public function test_timer_expiry_and_ownership(): void
    {
        $this->register($this->ada);
        $this->register($this->grace);
        [$attempt] = $this->startSet($this->ada, $this->small);

        $this->actingAs($this->grace)->get(route('rounds.download', $attempt))->assertForbidden();
        $this->submit($this->grace, $attempt, 'x')->assertForbidden();

        $this->travel(5)->minutes();
        $this->submit($this->ada, $attempt, 'Case #1: 3')->assertSessionHas('error');
        $this->assertSame('expired', $attempt->fresh()->status);
        $this->actingAs($this->ada)->get(route('rounds.download', $attempt))->assertStatus(410);

        $this->actingAs($this->ada)->post(route('rounds.submit', $attempt), ['output_text' => 'Case #1: 3'])->assertSessionHasErrors('source');
    }

    public function test_large_is_locked_single_and_hidden_until_the_end_then_ranked_with_badges(): void
    {
        $this->register($this->ada);
        $this->register($this->grace);

        $this->actingAs($this->ada)->postJson(route('rounds.start', [$this->round, $this->large]))->assertStatus(422)->assertJsonFragment(['message' => 'Solve the small input first: it unlocks the large one.']);

        foreach ([$this->ada, $this->grace] as $u) {
            [$a, $in] = $this->startSet($u, $this->small);
            $this->submit($u, $a, $this->answerFor($in));
        }
        [$large, $in] = $this->startSet($this->ada, $this->large);
        $this->submit($this->ada, $large, $this->answerFor($in))->assertSessionHas('success', fn ($m) => str_contains($m, 'judged when the round ends'));
        $this->assertTrue($this->actingAs($this->ada)->postJson(route('rounds.start', [$this->round, $this->large]))->json('attempt') === $large->id, 'same large input while its timer runs');

        [$gLarge, $gIn] = $this->startSet($this->grace, $this->large);
        $this->submit($this->grace, $gLarge, 'Case #1: 1');

        // During the round: large shows "?" and does not count.
        $live = app(KickstartService::class)->standings($this->round);
        $this->assertSame(5, $live->firstWhere('name', 'Ada Lovelace')['score']);
        $this->assertSame('pending', $live->firstWhere('name', 'Ada Lovelace')['cells'][$this->large->id]['state']);
        $page = $this->actingAs($this->ada)->get(route('rounds.show', $this->round))->assertOk();
        $this->has($page, 'Sum it', 'Scoreboard', 'Submitted. Large inputs are judged when the round ends', 'judged when the round ends');
        $this->hasNot($page, 'SECRET-ANALYSIS');

        // After the end (and the grace minute) results are final.
        $this->travel(3)->hours();
        $this->assertTrue(app(KickstartService::class)->finalize($this->round->fresh()));
        $ada = KickstartEntry::where('fellow_id', $this->ada->id)->first();
        $this->assertSame([14, 1], [$ada->score, $ada->rank]);
        $this->assertSame([5, 2], [KickstartEntry::where('fellow_id', $this->grace->id)->value('score'), KickstartEntry::where('fellow_id', $this->grace->id)->value('rank')]);
        $this->assertSame(1, FellowBadge::where('fellow_id', $this->ada->id)->count());
        $this->assertStringContainsString('1st (Rookie)', FellowBadge::where('fellow_id', $this->ada->id)->value('badge_name'));
        $this->assertSame(2, Notification::where('type', 'kickstart_results')->count());
        $this->assertFalse(app(KickstartService::class)->finalize($this->round->fresh()), 'only once');

        $after = $this->actingAs($this->ada)->get(route('rounds.show', $this->round))->assertOk();
        $this->has($after, 'SECRET-ANALYSIS', 'Practice mode', 'Your score', '14 pts');

        // Disqualifying removes the badge and re-ranks.
        $this->actingAs($this->admin)->post(route('admin.rounds.disqualify', $ada), ['reason' => 'Copied the large solution from a friend.'])->assertRedirect();
        $this->assertSame(0, FellowBadge::where('fellow_id', $this->ada->id)->count());
        $this->assertSame(1, KickstartEntry::where('fellow_id', $this->grace->id)->value('rank'));
    }

    public function test_answer_matching_rules(): void
    {
        $s = app(KickstartService::class);
        $this->assertTrue($s->matches("Case #1: 5\nCase #2: 7", "case #1: 5\r\nCase #2:   7\n\n", null));
        $this->assertTrue($s->matches('Case #1: 007', 'Case #1: 7', null));
        $this->assertFalse($s->matches('Case #1: 5', 'Case #1: 5.0', null));
        $this->assertFalse($s->matches('Case #1: 5', 'Case #1: -5', null));
        $this->assertFalse($s->matches("Case #1: 5\nCase #2: 7", 'Case #1: 5', null));
        $this->assertTrue($s->matches('Q1: 1234.57', 'Q1: 1234.565', 0.01));
        $this->assertFalse($s->matches('Q1: 1234.57', 'Q1: 1234.50', 0.01));
        $this->assertFalse($s->matches('Case #1: YES', 'Case #1: yes', null));
        $this->assertFalse($s->matches('Case #1: 5', '', null));
    }

    public function test_ai_mentor_is_off_while_competing(): void
    {
        $this->register($this->ada);
        $this->actingAs($this->ada)->postJson(route('ai-mentor.ask'), ['message' => 'How do I sum?'])->assertStatus(422)
            ->assertJsonFragment(['ok' => false])->assertJson(fn ($j) => $j->where('error', fn ($e) => str_contains($e, 'off while you compete'))->etc());
    }

    public function test_copy_check_flags_identical_code(): void
    {
        $this->register($this->ada);
        $this->register($this->grace);
        $code = implode("\n", array_map(fn ($i) => "const value{$i} = readNumbers(line{$i}).reduce((total, n) => total + n, 0); console.log(value{$i});", range(1, 8)));
        foreach ([$this->ada, $this->grace] as $u) {
            [$a, $in] = $this->startSet($u, $this->small);
            $this->submit($u, $a, $this->answerFor($in), $code);
        }
        $this->travel(3)->hours();
        app(KickstartService::class)->finalize($this->round->fresh());
        $this->assertSame(2, KickstartAttempt::where('similarity', '>=', 80)->count());

        $page = $this->actingAs($this->admin)->get(route('admin.rounds.show', $this->round))->assertOk();
        $this->has($page, 'Similar code (2)', 'Ada Lovelace', 'Grace Hopper', 'SECRET-ANALYSIS');
    }

    public function test_practice_after_the_round_does_not_change_the_ranking(): void
    {
        $this->travel(3)->hours();
        $this->actingAs($this->grace)->post(route('rounds.register', $this->round), ['division' => 'rookie', 'pledge' => '1'])->assertSessionHas('error');

        [$a, $in] = $this->startSet($this->grace, $this->small);
        $this->assertTrue($a->is_practice);
        $this->submit($this->grace, $a, $this->answerFor($in))->assertSessionHas('success', fn ($m) => str_contains($m, 'practice'));
        $this->assertSame('practice', KickstartEntry::where('fellow_id', $this->grace->id)->value('division'));
        $this->assertTrue(app(KickstartService::class)->standings($this->round)->isEmpty());

        // Practice large can be retried and shows its verdict at once.
        [$l, $lin] = $this->startSet($this->grace, $this->large);
        $this->submit($this->grace, $l, 'Case #1: 0')->assertSessionHas('error');
    }

    public function test_pages_for_fellows_and_admins(): void
    {
        $upcoming = $this->makeRound(now()->addDays(10));
        $draft = $this->makeRound(now()->addDays(40), false);

        $index = $this->actingAs($this->ada)->get(route('rounds.index'))->assertOk();
        $this->has($index, 'Kickstart Rounds', 'Live now', 'Next round', 'How a round works');
        $this->actingAs($this->ada)->get(route('rounds.show', $draft))->assertNotFound();
        $this->has($this->actingAs($this->ada)->get(route('rounds.show', $upcoming))->assertOk(), 'Register', 'My pledge');
        $this->hasNot($this->actingAs($this->ada)->get(route('rounds.show', $upcoming)), 'Sum it');
        $this->has($this->actingAs($this->ada)->get(route('practice.index'))->assertOk(), 'Kickstart Rounds');
        $this->has($this->actingAs($this->ada)->get(route('dashboard')), 'Kickstart Rounds', 'LIVE');

        $this->has($this->actingAs($this->admin)->get(route('admin.rounds.index'))->assertOk(), 'Kickstart Round 1', 'Draft', 'Upcoming', 'Live now');
        $this->has($this->actingAs($this->admin)->get(route('admin.rounds.show', $draft))->assertOk(), 'Publish', 'Sum it', '3 inputs');

        $this->actingAs($this->admin)->put(route('admin.rounds.update', $draft), ['title' => 'Round 2', 'starts_at' => now()->addDays(20)->timezone('Africa/Douala')->format('Y-m-d\TH:i'),
            'duration_minutes' => 180, 'rookie_max_chapter' => 4])->assertSessionHas('success');
        $this->actingAs($this->admin)->post(route('admin.rounds.publish', $draft))->assertSessionHas('success');
        $this->assertNotNull($draft->fresh()->published_at);

        $this->actingAs($this->admin)->post(route('admin.rounds.announce', $upcoming))->assertSessionHas('success');
        $this->assertDatabaseHas('announcements', ['title' => 'Kickstart Round 1: ' . $upcoming->localStart()->format('l j F, H:i') . ' WAT']);

        $this->actingAs($this->ada)->get(route('admin.rounds.index'))->assertForbidden();
    }
}
