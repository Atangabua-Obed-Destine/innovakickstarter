<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowTrack;
use App\Models\FlashCard;
use App\Models\FlashReview;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\TrackOrientation;
use App\Models\User;
use App\Models\WorkshopRun;
use App\Services\WorkshopService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The guided workshop of a lesson: who may open it, what is kept, and how it comes back into the lesson. */
class WorkshopTest extends TestCase
{
    use RefreshDatabase;

    protected User $fellow;
    protected Track $track;
    protected TrackCurriculumActivity $lesson;
    protected array $keys;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        foreach (['fellow', 'admin'] as $r) {
            Role::findOrCreate($r);
        }
        $this->track = Track::create(['name' => 'Software Engineering', 'slug' => 'software-engineering', 'category' => 'technical', 'description' => 'D.', 'is_active' => true]);
        $chapter = TrackMilestone::create(['track_id' => $this->track->id, 'title' => 'Web pages', 'description' => 'W.', 'sequence_order' => 1, 'is_active' => true]);
        $this->lesson = TrackCurriculumActivity::create(['track_id' => $this->track->id, 'milestone_id' => $chapter->id, 'title' => 'HTML', 'description' => 'L.', 'type' => 'project', 'career_capital_category' => 'technical',
            'points' => 10, 'is_active' => true, 'is_required' => true, 'sequence_order' => 1, 'evidence_requirements' => ['text'], 'workshop' => 'limbe-page',
            'instructions' => "### Goal\nA page.\n\n### Steps\n1. **Do the guided workshop.** One line at a time.\n2. **Build the page** on your own."]);
        $this->fellow = User::factory()->create(['profile_completed_at' => now(), 'role' => 'fellow', 'is_active' => true]);
        $this->fellow->assignRole('fellow');
        FellowTrack::create(['fellow_id' => $this->fellow->id, 'track_id' => $this->track->id, 'status' => 'approved', 'is_primary' => true, 'score' => 0, 'tier' => 'rookie', 'started_at' => now()->subWeek()]);
        TrackOrientation::create(['fellow_id' => $this->fellow->id, 'track_id' => $this->track->id, 'completed_at' => now()->subWeek()]);
        $this->keys = array_column(WorkshopService::get('limbe-page')['steps'], 'key');
        $this->actingAs($this->fellow);
    }

    protected function start(CurriculumStatus $s = CurriculumStatus::IN_PROGRESS): FellowCurriculumProgress
    {
        return FellowCurriculumProgress::create(['fellow_id' => $this->fellow->id, 'curriculum_activity_id' => $this->lesson->id, 'status' => $s, 'started_at' => now()]);
    }

    protected function keep(array $with)
    {
        return $this->postJson(route('curriculum.activity.workshop.save', $this->lesson), $with + ['round' => 1, 'at' => 'heading', 'done' => [], 'code' => '<h1>Hi</h1>', 'tries' => [], 'game' => null]);
    }

    protected function run1(): WorkshopRun
    {
        return WorkshopRun::firstOrFail();
    }

    public function test_the_lesson_leads_to_the_workshop_and_the_workshop_leads_back(): void
    {
        $this->start();
        $url = route('curriculum.activity.workshop', $this->lesson);
        $this->get(route('curriculum.activity.show', $this->lesson))->assertOk()->assertSee($url)->assertSee('Open the workshop');
        $this->get($url)->assertOk()->assertSee('A page for the Limbe shop')->assertSee('Begin with step 1 of ' . count($this->keys))
            ->assertSee(route('curriculum.activity.show', $this->lesson) . '#step-steps-1', false);
    }

    public function test_it_opens_when_the_lesson_is_started_and_only_for_its_track(): void
    {
        $url = route('curriculum.activity.workshop', $this->lesson);
        $this->get($url)->assertRedirect(route('curriculum.activity.show', $this->lesson));
        $this->keep([])->assertNotFound();
        $p = $this->start(CurriculumStatus::AVAILABLE);
        $this->get($url)->assertRedirect(route('curriculum.activity.show', $this->lesson));
        $p->update(['status' => CurriculumStatus::COMPLETED]);
        $this->get($url)->assertOk(); // finished lessons stay open for practice

        $other = Track::create(['name' => 'Cloud', 'slug' => 'cloud', 'category' => 'technical', 'description' => 'D.', 'is_active' => true]);
        $this->lesson->forceFill(['track_id' => $other->id])->save();
        $this->get($url)->assertRedirect(route('curriculum.index'));
        $this->lesson->forceFill(['track_id' => $this->track->id, 'workshop' => null])->save();
        $this->get($url)->assertNotFound();
        $this->get(route('curriculum.activity.show', $this->lesson))->assertOk()->assertDontSee('Open the workshop');
    }

    public function test_two_devices_add_up_and_nothing_goes_backwards(): void
    {
        $this->start();
        $this->keep(['at' => 'title', 'done' => ['heading', 'paragraph'], 'tries' => ['paragraph' => ['wrong' => 3, 'shown' => true]], 'code' => 'one'])->assertOk();
        $this->keep(['at' => 'picture', 'done' => ['heading', 'title', 'not a step'], 'tries' => ['paragraph' => ['wrong' => 1, 'shown' => false], 'x' => ['wrong' => 1]], 'code' => 'two'])
            ->assertOk()->assertJsonPath('done', ['heading', 'paragraph', 'title'])->assertJsonPath('finished', false);
        $run = $this->run1();
        $this->assertSame(['picture', 'two'], [$run->at, $run->code]);
        $this->assertSame(['paragraph' => ['wrong' => 3, 'shown' => true]], $run->tries);

        $this->keep(['game' => ['found' => 5, 'of' => 6, 'seconds' => 40, 'missed' => ['list', 'nonsense']]])->assertOk();
        $this->keep(['game' => ['found' => 2, 'of' => 6, 'seconds' => 20, 'missed' => []]])->assertOk();
        $this->assertSame(5, $this->run1()->game['found'], 'the best game stays');
        $this->assertSame(['list'], $this->run1()->game['missed']);
        $this->assertSame(1, WorkshopRun::count());
        $this->keep(['done' => 'x'])->assertUnprocessable();
        $this->keep(['code' => str_repeat('a', 20001)])->assertUnprocessable();
    }

    public function test_the_end_ticks_the_step_and_goes_with_the_work(): void
    {
        $p = $this->start();
        $page = fn () => $this->get(route('curriculum.activity.show', $this->lesson))->assertOk();
        $this->keep(['done' => array_slice($this->keys, 0, 3)])->assertOk();
        $page()->assertSee('Go on with the workshop')->assertSee('3 of ' . count($this->keys) . ' steps done');
        $this->assertSame([], (array) $p->fresh()->checked_steps);

        $this->keep(['done' => $this->keys])->assertOk()->assertJsonPath('finished', true);
        $page()->assertSee('Open it again')->assertSee('All ' . count($this->keys) . ' steps done');
        $this->assertSame(['steps:1'], $p->fresh()->checked_steps);

        // from the start again: what was finished stays finished, and an old tab changes nothing
        $this->keep(['round' => 2, 'done' => [], 'code' => 'new'])->assertOk()->assertJsonPath('finished', true)->assertJsonPath('done', []);
        $this->keep(['round' => 1, 'done' => $this->keys, 'code' => 'old'])->assertOk()->assertJsonPath('done', []);
        $this->assertSame('new', $this->run1()->code);
        $page()->assertSee('All ' . count($this->keys) . ' steps done');

        $this->post(route('curriculum.submit', $p), ['evidence_text' => 'What I did: I built the page on my own after the workshop.', 'ai_used' => 'no'])->assertSessionHasNoErrors();
        $this->assertSame(['workshop'], array_column($p->fresh()->evidence['portal'], 'key'));
    }

    public function test_what_was_hard_comes_back_in_the_daily_review(): void
    {
        $this->start();
        $card = fn (string $key) => FlashCard::create(['track_id' => $this->track->id, 'key' => $key, 'chapter' => 3, 'skill' => 'html_css', 'question' => 'Q?', 'options' => ['a', 'b'], 'answer_index' => 0, 'explanation' => 'E.', 'is_active' => true]);
        $label = $card('c3-label-id-mismatch');
        $alt = $card('c3-alt-decorative');
        FlashReview::create(['fellow_id' => $this->fellow->id, 'card_id' => $label->id, 'box' => 4, 'due_on' => now()->addDays(20)->toDateString(), 'times_right' => 3, 'times_wrong' => 0]);

        $back = $this->keep(['done' => $this->keys, 'tries' => ['label' => ['wrong' => 4, 'shown' => false], 'picture' => ['wrong' => 1, 'shown' => false]]])->assertOk()->json('back');
        $this->assertSame([WorkshopService::get('limbe-page')['ideas']['label']], $back);
        $review = FlashReview::where('card_id', $label->id)->firstOrFail();
        $this->assertSame([now()->addDay()->toDateString(), 4], [$review->due_on->toDateString(), $review->box], 'sooner, and not back to the first box');
        $this->assertFalse(FlashReview::where('card_id', $alt->id)->exists(), 'one slip is not a hard idea');
        $this->assertSame([], $this->keep(['done' => $this->keys])->json('back'), 'once');
    }

    public function test_the_team_can_try_it_and_nothing_is_saved(): void
    {
        $this->get(route('admin.workshops.try', 'limbe-page'))->assertStatus($this->get(route('admin.dashboard'))->status());
        $admin = User::factory()->create(['profile_completed_at' => now(), 'role' => 'admin', 'is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin)->get(route('admin.workshops.try', 'limbe-page'))->assertOk()->assertSee('A page for the Limbe shop')->assertDontSee('Ask a person');
        $this->get(route('admin.workshops.try', 'nothing-here'))->assertNotFound();
        $this->assertSame(0, WorkshopRun::count());
    }

    public function test_every_workshop_is_whole(): void
    {
        foreach (glob(database_path('data/workshops/*.json')) as $file) {
            $w = WorkshopService::get(basename($file, '.json'));
            foreach ($w['files'] ?? [] as $path) {
                $this->assertFileExists(public_path($path));
            }
            $page = WorkshopService::page($w);
            $this->assertCount(count($w['steps']), $page['steps']);
            foreach ($page['steps'] as $s) {
                $this->assertStringNotContainsString('<p>', $s['text'] . $s['task'], $s['key']);
                if (isset($s['mark']) && $w['language'] === 'html') {
                    $this->assertStringContainsString($s['mark'], $page['start'], $s['key']);
                }
            }
            $admin ??= tap(User::factory()->create(['profile_completed_at' => now(), 'role' => 'admin', 'is_active' => true]))->assignRole('admin');
            $this->actingAs($admin)->get(route('admin.workshops.try', $w['key']))->assertOk()->assertSee($w['title']);
        }
    }

    /** SQL: the people of the story call the fellow by name, the queries of every step are kept, and the database comes from this server. */
    public function test_a_workshop_with_a_database(): void
    {
        $this->lesson->forceFill(['workshop' => 'nkwen-till'])->save();
        $this->fellow->update(['name' => 'Ada Lum']);
        $this->start();
        $url = route('curriculum.activity.workshop', $this->lesson);
        $this->get($url)->assertOk()->assertSee('Good evening, Ada.')->assertSee('Check my query')->assertDontSee('Check my code')->assertSee('id="i-talk"', false);
        $page = WorkshopService::page(WorkshopService::get('nkwen-till'), 'Ada');
        foreach ($page['engine'] as $file) {
            $this->assertStringStartsWith(url('/'), $file);
            $this->assertFileExists(public_path('vendor/' . basename($file)));
        }
        $wasm = file_get_contents(public_path('vendor/' . basename($page['engine']['wasm'])));
        $this->assertSame($wasm, gzdecode(file_get_contents(public_path('vendor/' . basename($page['engine']['wasm']) . '.gz'))), 'the packed copy is the same file');
        $this->assertSame('colleague', WorkshopService::page(WorkshopService::get('nkwen-till'), ' ')['name']);

        $queries = json_encode(['table' => "SELECT *\nFROM sales", 'message' => 'The total is 187,800.']);
        $this->keep(['at' => 'columns', 'done' => ['table'], 'tries' => ['table' => ['wrong' => 2, 'shown' => false], 'more-text' => ['wrong' => 9, 'shown' => true]], 'code' => $queries])->assertOk();
        $this->assertSame($queries, $this->run1()->code);
        $this->assertSame(['table'], array_keys($this->run1()->tries), 'one more question is practice only');
        $this->get($url)->assertOk()->assertSee('187,800.', false);
    }

    /** SQL on a log: the questions of the case, a line of time, a verdict, and a ticket instead of a message. The till has none of them. */
    public function test_a_workshop_with_a_log(): void
    {
        $this->lesson->forceFill(['workshop' => 'nkwen-mail-log'])->save();
        $this->fellow->update(['name' => 'Ada Lum']);
        $this->start();
        $url = route('curriculum.activity.workshop', $this->lesson);
        $this->get($url)->assertOk()->assertSee('Good morning, Ada.')->assertSee('ws__night', false)->assertSee('ws__five', false)->assertSee('Check my ticket')->assertSee('ws__lines--log', false)->assertSee('--n: 54', false)->assertDontSee('Check my message');
        $page = WorkshopService::page(WorkshopService::get('nkwen-mail-log'), 'Ada');
        $steps = collect($page['steps'])->keyBy('key');
        $this->assertSame([5, 'ticket'], [count($page['board']), $page['writing']]);
        $this->assertCount(3, $steps['phone']['verdict']['options']);
        $this->assertSame(['198.51.100.8'], $steps['phone']['values']);
        $this->assertCount(4, $steps['message']['parts']);
        $this->assertStringStartsWith("What I did: \nWhat I found: ", $steps['message']['start']);
        foreach ($steps->whereNotNull('verdict') as $s) {
            $this->assertTrue($s['pro']['after'], "{$s['key']}: the note would give the answer away");
            $this->assertStringNotContainsString($s['verdict']['options'][$s['verdict']['right']][0], $s['text'] . $s['task']);
        }

        $this->lesson->forceFill(['workshop' => 'nkwen-till'])->save();
        $this->get($url)->assertOk()->assertDontSee('ws__night', false)->assertDontSee('ws__five', false)->assertSee('Check my message')->assertSee('What you found out');
    }

    /** Python: one program that grows. What people of the story ask, and what is said when a step is right, goes along. */
    public function test_a_workshop_with_a_program(): void
    {
        $this->lesson->forceFill(['workshop' => 'odette-receipt'])->save();
        $this->fellow->update(['name' => 'Ada Lum']);
        $this->start();
        $url = route('curriculum.activity.workshop', $this->lesson);
        $this->get($url)->assertOk()->assertSee('Good morning, Ada.')->assertSee('Check my code')->assertSee('What it prints')->assertSee('What Python remembers')->assertDontSee('Check my query');
        $page = WorkshopService::page(WorkshopService::get('odette-receipt'), 'Ada');
        $steps = collect($page['steps'])->keyBy('key');
        $this->assertSame('receipt.py', $page['file']);
        $this->assertSame(['more', 'bags ='], [$steps['int']['pick'], $steps['int']['change']]);
        $this->assertNotEmpty($steps['int']['right']);
        $this->assertNotEmpty($steps['cash']['stop']);
        $this->assertTrue($steps['delivery']['alone']);
        $this->assertSame(['fee = 5000', 'print("Fee:", fee)', 'fee = fee + 500'], collect($page['more'])->firstWhere('key', 'more-order')['start']);
        $this->assertCount(count($page['end']['form']['others']), $page['end']['form']['names']);

        $program = "print(\"NKWEN TRADERS\")\nseller = \"Ada\"\nprint(\"Served by\", seller)";
        $this->keep(['at' => 'numbers', 'done' => ['shop', 'seller'], 'code' => $program])->assertOk();
        $this->assertSame($program, $this->run1()->code);
        $this->get($url)->assertOk()->assertSee('NKWEN TRADERS');
    }

    /** Permissions: the policy beside every file and its doors, a verdict, a second policy at the bucket, and a message at the end. */
    public function test_a_workshop_with_permissions(): void
    {
        $this->lesson->forceFill(['workshop' => 'ghef-closed-file'])->save();
        $this->fellow->update(['name' => 'Ada Lum']);
        $this->start();
        $url = route('curriculum.activity.workshop', $this->lesson);
        $this->get($url)->assertOk()->assertSee('Good morning, Ada.')->assertSee('Check my policy')->assertSee('Check my message')->assertSee('ws__grid', false)->assertSee('ws__letter', false)->assertDontSee('Check my query')->assertDontSee('What Python remembers');
        $page = WorkshopService::page(WorkshopService::get('ghef-closed-file'), 'Ada');
        $steps = collect($page['steps'])->keyBy('key');
        $this->assertStringContainsString("\n  \"Statement\": [\n", $page['docs']['policy']);
        $this->assertSame(['bucket', 'p.ewane'], [$steps['deny']['doc'], $steps['deny']['who']]);
        $this->assertSame(['JustWorks', '  "Sid": "JustWorks",'], [$steps['quick']['cut'], $steps['quick']['add'][1]]);
        $this->assertTrue($steps['quick']['pro']['after'], 'the note would give the answer away');
        $this->assertCount(2, $steps['exact']['replies']);
        $this->assertTrue($steps['knock']['plain']);
        foreach ([['start', 1], ['who', 1], ['keys', 0]] as [$key, $all]) {
            $this->assertGreaterThan($all ? count($page['more']) - 1 : 0, collect($page['more'])->whereNotNull($key)->count(), $key);
        }

        $work = json_encode(['policy' => $page['docs']['policy'], 'bucket' => $page['docs']['bucket'], 'message' => 'The report of December opens.', 'from' => ['deny', '{}']]);
        $this->keep(['at' => 'code', 'done' => ['knock', 'line'], 'code' => $work])->assertOk();
        $this->assertSame($work, $this->run1()->code);
        $this->get($url)->assertOk()->assertSee('The report of December opens.', false);
    }
}
