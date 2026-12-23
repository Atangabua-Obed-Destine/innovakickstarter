<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\DetectiveCase;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowTrack;
use App\Models\PracticeChallenge;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\TrackOrientation;
use App\Models\User;
use App\Services\AiReview\EvidenceCollector;
use App\Services\TypingService;
use App\Support\LabAnswer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Cybersecurity browser labs: terminal scenario, log datasets, server-checked lab answers, practice flags, Incident Detective, typing. */
class CyberLabsTest extends TestCase
{
    use RefreshDatabase;

    protected Track $track;
    protected User $fellow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([\App\Http\Middleware\EnsureProfileCompleted::class, \App\Http\Middleware\EnsureInternshipApproved::class]);
        Role::findOrCreate('fellow');
        Role::findOrCreate('admin');
        User::factory()->create(['role' => 'admin'])->assignRole('admin');
        $this->fellow = User::factory()->create(['role' => 'fellow', 'name' => 'Ada Fellow']);
        $this->fellow->assignRole('fellow');
        $this->track = Track::create(['name' => 'Cybersecurity', 'slug' => 'cybersecurity', 'category' => 'technical', 'description' => 'D.', 'is_active' => true]);
        $this->enrol($this->fellow);
    }

    protected function enrol(User $u, ?Track $track = null): void
    {
        $track ??= $this->track;
        FellowTrack::create(['fellow_id' => $u->id, 'track_id' => $track->id, 'status' => 'approved', 'is_primary' => true, 'score' => 0, 'tier' => 'rookie', 'started_at' => now()]);
        TrackOrientation::create(['fellow_id' => $u->id, 'track_id' => $track->id, 'completed_at' => now()]);
    }

    protected function draftActivity(array $overrides = []): array
    {
        return $overrides + [
            'key' => 'new-ssh-triage', 'order' => 1, 'title' => 'Triage an SSH brute force', 'type' => 'case_study', 'difficulty_level' => 'beginner', 'points' => 20,
            'career_capital_category' => 'technical', 'is_required' => true, 'deadline_days' => 3, 'prerequisites' => [], 'description' => 'Investigate web-01.',
            'instructions' => "### Steps\n1. Read the auth log.", 'evidence_requirements' => ['text'],
            'evaluation_rubric' => [['criterion' => 'Evidence', 'weight' => 100, 'description' => 'd']],
            'lab' => ['type' => 'terminal', 'scenario' => 'example-ssh-bruteforce', 'dataset' => 'example-incident'],
            'lab_checks' => [
                ['key' => 'attacker-ip', 'label' => 'Attacker IP', 'prompt' => 'Which **IP address** brute-forced SSH?', 'answer' => '203.0.113.77', 'normalize' => 'ip', 'points' => 5],
                ['key' => 'user', 'prompt' => 'Which account did the attacker get into?', 'answer' => ['deploy', 'deploy (uid 1002)'], 'normalize' => 'case_insensitive'],
                ['key' => 'fails', 'prompt' => 'How many failed SSH logins came from that IP?', 'answer' => '1250', 'normalize' => 'number'],
                ['key' => 'flag', 'prompt' => 'Submit the flag', 'answer' => 'IKS{cr0n_is_n0t_a_friend}', 'normalize' => 'exact'],
                ['key' => 'hash', 'prompt' => 'SHA-256 of the agent', 'answer' => 'D06E31C825AADD221F2F898998CB0EDCCC95EFB1035AD8DEDC2C48BC808755DA', 'normalize' => 'hash_lower'],
            ],
            'lab_required' => true,
        ];
    }

    protected function import(array $activity, string $milestone = 'new-c1'): \Illuminate\Testing\PendingCommand
    {
        $path = tempnam(sys_get_temp_dir(), 'draft');
        file_put_contents($path, json_encode(['milestones' => [['key' => $milestone, 'sequence_order' => 1, 'title' => 'Blue team basics', 'description' => 'D.', 'activities' => [$activity]]]]));

        return $this->artisan('curriculum:import-draft', ['file' => $path, '--track' => 'cybersecurity']);
    }

    protected function labActivity(): TrackCurriculumActivity
    {
        $this->import($this->draftActivity())->assertSuccessful();

        return TrackCurriculumActivity::where('title', 'Triage an SSH brute force')->firstOrFail();
    }

    protected function progress(TrackCurriculumActivity $a, ?User $u = null, CurriculumStatus $status = CurriculumStatus::IN_PROGRESS): FellowCurriculumProgress
    {
        return FellowCurriculumProgress::updateOrCreate(['fellow_id' => ($u ?? $this->fellow)->id, 'curriculum_activity_id' => $a->id], ['status' => $status, 'started_at' => now()]);
    }

    /** Page config is passed through @js (JSON.parse('...')): undo its escaping to look for URLs and keys. */
    protected function plain(string $html): string
    {
        return str_replace(['\\\/', '\/', '\u0022'], ['/', '/', '"'], $html);
    }

    protected function answer(FellowCurriculumProgress $p, string $key, string $value, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->fellow)->postJson(route('curriculum.lab-answer', $p), ['key' => $key, 'answer' => $value]);
    }

    // ------------------------------------------------------------------ import

    public function test_importer_hashes_lab_answers_and_never_stores_plain_ones(): void
    {
        $a = $this->labActivity();
        $this->assertSame(['type' => 'terminal', 'scenario' => 'example-ssh-bruteforce', 'dataset' => 'example-incident'], $a->lab);
        $this->assertTrue($a->lab_required);
        $checks = $a->lab_checks['checks'];
        $this->assertCount(5, $checks);
        $this->assertSame('ip', $checks[0]['normalize']);
        $this->assertSame(5, $checks[0]['points']);
        $this->assertCount(2, $checks[1]['answer_hashes'], 'Several accepted answers each get a hash.');
        $this->assertArrayNotHasKey('answer', $checks[0]);
        $this->assertSame(LabAnswer::hash('203.0.113.77', $a->lab_checks['salt']), $checks[0]['answer_hashes'][0]);

        $raw = (string) DB::table('track_curriculum_activities')->where('id', $a->id)->value('lab_checks');
        foreach (['203.0.113.77', 'deploy', '1250', 'IKS{cr0n_is_n0t_a_friend}', 'cr0n', 'd06e31c825aadd221f2f898998cb0edccc95efb1035ad8dedc2c48bc808755da', 'D06E31C8'] as $plain) {
            $this->assertStringNotContainsString($plain, $raw);
        }
        $this->assertArrayNotHasKey('lab_checks', $a->toArray(), 'Hashes and salt are never serialised.');

        // Re-importing keeps the salt (and so the found answers stay valid).
        $salt = $a->lab_checks['salt'];
        $this->import($this->draftActivity(['key' => $a->id]), $a->milestone_id)->assertSuccessful();
        $this->assertSame($salt, $a->fresh()->lab_checks['salt']);
    }

    public function test_importer_refuses_broken_lab_drafts(): void
    {
        $this->import($this->draftActivity(['lab' => ['type' => 'terminal', 'scenario' => 'no-such-scenario']]))->assertFailed()->expectsOutputToContain('no-such-scenario.json was not found');
        $this->import($this->draftActivity(['lab_checks' => [['key' => 'x', 'prompt' => 'P', 'answer_hash' => 'abc']]]))->assertFailed()->expectsOutputToContain('give the plain answer');
        $this->import($this->draftActivity(['lab_checks' => [['key' => 'x', 'prompt' => 'P', 'answer' => 'a', 'normalize' => 'fuzzy']]]))->assertFailed()->expectsOutputToContain('normalize must be one of');
        $this->import($this->draftActivity(['lab_checks' => [['key' => 'x', 'prompt' => 'P', 'answer' => 'many', 'normalize' => 'number']]]))->assertFailed()->expectsOutputToContain('is not a number');
        $this->import($this->draftActivity(['lab_checks' => [], 'lab_required' => true]))->assertFailed()->expectsOutputToContain('lab_required is set but the activity has no lab_checks');
        $this->assertSame(0, TrackCurriculumActivity::count());
    }

    // ------------------------------------------------------------------ lesson page

    public function test_lesson_page_opens_the_lab_tab_with_dataset_and_questions_but_no_answers(): void
    {
        $a = $this->labActivity();
        $this->progress($a);
        $res = $this->actingAs($this->fellow)->get(route('curriculum.activity.show', $a))->assertOk();
        $page = $this->plain($res->getContent());
        $this->assertStringContainsString('/course-files/cybersecurity/labs/example-ssh-bruteforce.json', $page);
        $this->assertStringContainsString('/course-files/cybersecurity/data/example-incident/auth_log.csv', $page);
        $html = $res->assertSee('>Terminal</button>', false)->assertSee('>SQL</button>', false)
            ->assertSee('Example incident: INC-0142 overnight compromise')
            ->assertSee('SSH, sudo and cron events from the Linux web server')
            ->assertSee('iks-terminal.js', false)
            ->assertSee('Lab questions')->assertSee('Which <strong>IP address</strong> brute-forced SSH?', false)
            ->assertSee('5 lab questions (required)')
            ->getContent();
        $this->assertStringContainsString('"tab":"terminal"', $page);
        $this->assertStringContainsString('iks-term:' . $this->fellow->id . ':' . $a->id . ':example-ssh-bruteforce', $page);
        $this->assertStringContainsString('"length":"INTEGER"', $page, 'Column types from the manifest reach the SQL engine.');
        foreach (['203.0.113.77', 'IKS{cr0n', 'answer_hashes', $a->lab_checks['salt'], $a->lab_checks['checks'][0]['answer_hashes'][0]] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }

        // A SQL lab opens on the SQL tab.
        $a->update(['lab' => ['type' => 'sql', 'dataset' => 'example-incident']]);
        $html = $this->get(route('curriculum.activity.show', $a))->assertOk()->assertDontSee('>Terminal</button>', false)->getContent();
        $this->assertStringContainsString('"tab":"sql"', $this->plain($html));
        $this->assertStringContainsString('SELECT * FROM auth_log LIMIT 5;', $html);
    }

    public function test_iam_lab_imports_and_opens_the_iam_simulator_tab(): void
    {
        $dir = public_path('course-files/cybersecurity/iam');
        $made = !is_dir($dir) && mkdir($dir, 0777, true);
        $file = $dir . '/unit-iam-basics.json';
        file_put_contents($file, json_encode(['id' => 'unit-iam-basics', 'version' => 1, 'title' => 'Unit IAM', 'account' => '123456789012', 'policies' => [], 'principals' => []]));
        try {
            $this->import($this->draftActivity(['lab' => ['type' => 'iam', 'iam' => 'unit-iam-basics', 'dataset' => 'example-incident']]))->assertSuccessful();
            $a = TrackCurriculumActivity::where('title', 'Triage an SSH brute force')->firstOrFail();
            $this->assertEquals(['type' => 'iam', 'dataset' => 'example-incident', 'iam' => 'unit-iam-basics'], $a->lab);
            $this->progress($a);
            $res = $this->actingAs($this->fellow)->get(route('curriculum.activity.show', $a))->assertOk()
                ->assertSee('>IAM simulator</button>', false)->assertSee('>SQL</button>', false)->assertDontSee('>Terminal</button>', false)->assertSee('iks-iam.js', false);
            $page = $this->plain($res->getContent());
            $this->assertStringContainsString('"tab":"iam"', $page);
            $this->assertStringContainsString('/course-files/cybersecurity/iam/unit-iam-basics.json', $page);

            // Missing scenario files and iam labs without a scenario are refused.
            $this->import($this->draftActivity(['lab' => ['type' => 'iam', 'iam' => 'no-such-iam']]))->assertFailed()->expectsOutputToContain('iam/no-such-iam.json was not found');
            $this->import($this->draftActivity(['lab' => ['type' => 'iam', 'dataset' => 'example-incident']]))->assertFailed()->expectsOutputToContain('an iam lab needs an iam scenario');
            $this->assertNull(\App\Support\LabWorkspace::iam('cybersecurity', '../labs/example-ssh-bruteforce'));
        } finally {
            @unlink($file);
            if ($made) {
                @rmdir($dir);
            }
        }
    }

    public function test_dataset_manifest_is_valid_and_matches_its_csv_files(): void
    {
        $ds = \App\Support\LabWorkspace::dataset('cybersecurity', 'example-incident');
        $this->assertNotNull($ds);
        $this->assertSame(['auth_log', 'web_access', 'firewall', 'dns_queries', 'alerts', 'windows_events', 'packets'], array_keys($ds['tables']));
        foreach ($ds['info'] as $t) {
            $header = str_getcsv(strtok((string) file_get_contents(public_path(ltrim($ds['tables'][$t['name']], '/'))), "\n"));
            $this->assertSame(array_column($t['columns'], 'name'), $header, "{$t['name']} columns");
            $this->assertNotEmpty($t['description']);
        }
        $this->assertSame('INTEGER', $ds['types']['packets']['length']);
        $this->assertNull(\App\Support\LabWorkspace::dataset('cybersecurity', '../data-science'));
        $this->assertNull(\App\Support\LabWorkspace::scenario('cybersecurity', '../../index'));
    }

    // ------------------------------------------------------------------ lab answers

    public function test_lab_answers_are_checked_with_normalisation_and_attempts_logged(): void
    {
        $a = $this->labActivity();
        $p = $this->progress($a);

        $this->answer($p, 'attacker-ip', '198.51.100.200')->assertOk()->assertExactJson(['ok' => true, 'found' => false, 'already' => false, 'attempts' => 1, 'found_count' => 0, 'total' => 5]);
        $this->answer($p, 'attacker-ip', ' 203.000.113.077 ')->assertOk()->assertJson(['found' => true, 'attempts' => 2, 'found_count' => 1]);
        $this->answer($p, 'attacker-ip', 'anything')->assertOk()->assertJson(['found' => true, 'already' => true, 'attempts' => 2]);
        $this->answer($p, 'user', 'DEPLOY')->assertJson(['found' => true]);
        $this->answer($p, 'fails', '1,250')->assertJson(['found' => true]);
        $this->answer($p, 'flag', 'iks{cr0n_is_n0t_a_friend}')->assertJson(['found' => false]);
        $this->answer($p, 'flag', 'IKS{cr0n_is_n0t_a_friend}')->assertJson(['found' => true]);
        $this->answer($p, 'hash', 'd06e31c825aadd221f2f898998cb0edccc95efb1035ad8dedc2c48bc808755da')->assertJson(['found' => true, 'found_count' => 5]);
        $this->answer($p, 'nope', 'x')->assertNotFound();

        $lab = $p->fresh()->evidence['lab']['checks'];
        $this->assertSame(2, $lab['attacker-ip']['attempts']);
        $this->assertTrue($lab['attacker-ip']['found']);
        $this->assertNotEmpty($lab['attacker-ip']['found_at']);
        $this->assertSame(2, $lab['flag']['attempts']);
        $this->assertStringNotContainsString('203.0', json_encode($p->fresh()->evidence), 'Typed answers are not stored.');
    }

    public function test_lab_answers_need_the_owner_and_a_started_activity(): void
    {
        $a = $this->labActivity();
        $p = $this->progress($a);
        $other = User::factory()->create(['role' => 'fellow']);
        $other->assignRole('fellow');
        $this->enrol($other);
        $this->answer($p, 'attacker-ip', '203.0.113.77', $other)->assertForbidden();

        $p->update(['status' => CurriculumStatus::AVAILABLE]);
        $this->answer($p, 'attacker-ip', '203.0.113.77')->assertStatus(422)->assertJsonPath('error', 'Start the activity first, then answer the lab questions.');
        $p->update(['status' => CurriculumStatus::SUBMITTED]);
        $this->answer($p, 'attacker-ip', '203.0.113.77')->assertStatus(422);
        $this->answer($p, 'attacker-ip', str_repeat('x', 301))->assertStatus(422);
        $this->assertEmpty($p->fresh()->evidence['lab'] ?? null);

        $plain = TrackCurriculumActivity::create(['track_id' => $this->track->id, 'milestone_id' => $a->milestone_id, 'title' => 'No lab', 'description' => 'D.', 'type' => 'research',
            'career_capital_category' => 'technical', 'points' => 5, 'sequence_order' => 9]);
        $this->answer($this->progress($plain), 'attacker-ip', 'x')->assertNotFound();
    }

    public function test_lab_answers_are_throttled(): void
    {
        $a = $this->labActivity();
        $p = $this->progress($a);
        for ($i = 0; $i < 20; $i++) {
            $this->answer($p, 'flag', "IKS{guess-{$i}}")->assertOk();
        }
        $this->answer($p, 'flag', 'IKS{one-more}')->assertStatus(429);
        $this->assertSame(20, $p->fresh()->evidence['lab']['checks']['flag']['attempts']);
    }

    public function test_required_lab_questions_block_submitting_and_evidence_reaches_every_reviewer(): void
    {
        $a = $this->labActivity();
        $p = $this->progress($a);
        $this->answer($p, 'attacker-ip', '203.0.113.77');

        $this->actingAs($this->fellow)->get(route('curriculum.submit.form', $p))->assertOk()
            ->assertSee('Your lab work')->assertSee('1 of 5 lab questions found')->assertSee('This lesson needs all of them first.')
            ->assertSee('Show my reviewer the commands I typed')->assertSee('iks-term:' . $this->fellow->id . ':' . $a->id . ':example-ssh-bruteforce', false);
        $this->post(route('curriculum.submit', $p), ['evidence_text' => 'Found it.', 'ai_used' => 'no'])->assertSessionHas('error', 'Answer every lab question first: 1 of 5 found so far.');
        $this->assertSame(CurriculumStatus::IN_PROGRESS, $p->fresh()->status);

        foreach ([['user', 'deploy'], ['fails', '1250'], ['flag', 'IKS{cr0n_is_n0t_a_friend}'], ['hash', 'D06E31C825AADD221F2F898998CB0EDCCC95EFB1035AD8DEDC2C48BC808755DA']] as [$k, $v]) {
            $this->answer($p, $k, $v)->assertJson(['found' => true]);
        }
        $history = json_encode(['cat notes.txt', "grep 'Failed password' /var/log/auth.log | wc -l", 'sudo crontab -l -u deploy', '', "bad\x07char"]);
        $this->actingAs($this->fellow)->post(route('curriculum.submit', $p), ['evidence_text' => 'Found it.', 'ai_used' => 'no', 'attach_terminal' => '1', 'terminal_history' => $history])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $p->refresh();
        $this->assertSame(CurriculumStatus::SUBMITTED, $p->status);
        $this->assertSame('Found it.', $p->evidence['evidence_text']);
        $this->assertTrue($p->evidence['lab']['checks']['flag']['found'], 'What was found while working survives the submission.');
        $this->assertSame(['cat notes.txt', "grep 'Failed password' /var/log/auth.log | wc -l", 'sudo crontab -l -u deploy', 'badchar'], $p->evidence['lab']['terminal_history']);

        $admin = User::role('admin')->first();
        $this->actingAs($admin)->get(route('admin.curriculum.reviews.show', $p))->assertOk()
            ->assertSee('Browser lab')->assertSee('Lab questions: 5 of 5 found')->assertSee('Attacker IP')->assertSee('found')
            ->assertSee('Lab terminal history (4 commands', false)->assertSee('sudo crontab -l -u deploy')
            ->assertDontSee('203.0.113.77')->assertDontSee('IKS{cr0n', false);

        $package = app(EvidenceCollector::class)->collect($p);
        $lab = $package['submission']['lab'];
        $this->assertSame(5, $lab['questions_found']);
        $this->assertSame(5, $lab['questions_total']);
        $this->assertTrue($lab['required_before_submit']);
        $this->assertSame('Attacker IP', $lab['questions'][0]['question']);
        $this->assertSame(1, $lab['questions'][0]['tries']);
        $this->assertContains('sudo crontab -l -u deploy', $lab['terminal_history']);
        $this->assertStringNotContainsString('203.0.113.77', json_encode($package));
    }

    public function test_terminal_history_is_only_attached_when_the_fellow_opts_in(): void
    {
        $a = $this->labActivity();
        $a->update(['lab_required' => false]);
        $p = $this->progress($a);
        $this->actingAs($this->fellow)->post(route('curriculum.submit', $p), ['evidence_text' => 'Done.', 'ai_used' => 'no', 'terminal_history' => json_encode(['ls'])])->assertSessionHas('success');
        $this->assertArrayNotHasKey('terminal_history', $p->fresh()->evidence['lab'] ?? []);
    }

    // ------------------------------------------------------------------ practice lab

    public function test_practice_flag_challenges_import_check_and_open_the_workspace(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'practice');
        file_put_contents($file, json_encode(['track' => 'cybersecurity', 'challenges' => [
            ['slug' => 'c2-ip', 'title' => 'Find the C2 server', 'kind' => 'flag', 'skill' => 'log_analysis', 'prompt' => 'Which IP does web-01 beacon to?', 'answer' => '198.51.100.23',
                'normalize' => 'ip', 'workspace' => ['type' => 'sql', 'dataset' => 'example-incident'], 'hint' => 'Look at outbound firewall rows.', 'explanation' => 'Group by **dst_ip**.'],
            ['slug' => 'agent-flag', 'title' => 'Hidden agent', 'kind' => 'flag', 'prompt' => 'Find the flag.', 'answer' => 'IKS{h1dden}', 'workspace' => ['type' => 'terminal', 'scenario' => 'example-ssh-bruteforce']],
        ]]));
        $this->artisan('practice:import', ['file' => $file])->assertSuccessful();
        $c = PracticeChallenge::where('slug', 'c2-ip')->firstOrFail();
        $this->assertSame('ip', $c->normalize);
        $this->assertSame('Hands-on lab', $c->kindLabel());
        $this->assertStringNotContainsString('198.51.100.23', json_encode(DB::table('practice_challenges')->get()));

        $html = $this->actingAs($this->fellow)->get(route('practice.show', $c))->assertOk()->assertSee('Your answer')->assertSee('Example incident: INC-0142', false)->getContent();
        $this->assertStringContainsString('/course-files/cybersecurity/data/example-incident/firewall.csv', $this->plain($html));
        $this->assertStringNotContainsString('198.51.100.23', $html);
        $this->assertStringNotContainsString((string) $c->expected_hash, $html);
        $this->get(route('practice.show', PracticeChallenge::where('slug', 'agent-flag')->first()))->assertOk()->assertSee('Lab terminal')->assertSee('iks-terminal.js', false);

        $this->postJson(route('practice.check', $c), ['answer' => '198.51.100.200'])->assertOk()->assertJson(['correct' => false, 'hint' => 'Look at outbound firewall rows.']);
        $this->postJson(route('practice.check', $c), ['answer' => '198.051.100.023'])->assertOk()->assertJson(['correct' => true, 'xp' => $c->xp * (app(\App\Services\PracticeService::class)->dailyChallenge($this->track)?->is($c) ? 1.5 : 1)]);
        $this->postJson(route('practice.check', $c), ['canonical' => 'x'])->assertJson(['correct' => false]);

        file_put_contents($file, json_encode(['track' => 'cybersecurity', 'challenges' => [['slug' => 'bad', 'title' => 'Bad', 'kind' => 'flag', 'prompt' => 'P']]]));
        $this->artisan('practice:import', ['file' => $file])->assertFailed()->expectsOutputToContain('needs a plain "answer"');
    }

    // ------------------------------------------------------------------ incident detective

    public function test_incident_detective_uses_lab_logs_and_text_answers_and_data_science_keeps_its_name(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'cases');
        file_put_contents($file, json_encode(['track' => 'cybersecurity', 'cases' => [[
            'slug' => 'inc-0142', 'title' => 'The 4444 beacon', 'story' => 'The IDS fired at 03:10.', 'dataset' => 'example-incident', 'xp' => 60,
            'questions' => [
                ['key' => 'c2', 'prompt' => 'Which domain did web-01 look up?', 'kind' => 'text', 'answer' => 'sync-update.example', 'normalize' => 'case_insensitive'],
                ['key' => 'beacons', 'prompt' => 'How many beacons?', 'kind' => 'number', 'expected_canonical' => '416'],
            ],
            'solution' => 'Filter **dns_queries**.',
        ]]]));
        $this->artisan('detective:import', ['file' => $file])->assertSuccessful();
        $case = DetectiveCase::where('slug', 'inc-0142')->firstOrFail();
        $this->assertSame(['dataset' => 'example-incident'], $case->workspace);
        $this->assertStringNotContainsString('sync-update', json_encode(DB::table('detective_cases')->get()));

        $html = $this->actingAs($this->fellow)->get(route('detective.show', $case))->assertOk()
            ->assertSee('Incident Detective')->assertSee('dns_queries')->assertSee('Names the internal resolver')
            ->assertDontSee('Python (pandas)')->getContent();
        $this->assertStringContainsString('/course-files/cybersecurity/data/example-incident/dns_queries.csv', $this->plain($html));
        $this->assertStringNotContainsString('sync-update.example', $html);
        $this->get(route('practice.index'))->assertOk()->assertSee('Incident Detective · this week', false)->assertSee('An incident hidden in the lab logs');

        $this->postJson(route('detective.answer', $case), ['key' => 'c2', 'value' => 'evil.example'])->assertJson(['correct' => false]);
        $this->postJson(route('detective.answer', $case), ['key' => 'c2', 'value' => ' Sync-Update.EXAMPLE '])->assertJson(['correct' => true, 'solved' => false]);
        $this->postJson(route('detective.answer', $case), ['key' => 'beacons', 'value' => '416'])->assertJson(['correct' => true, 'solved' => true, 'xp' => 60]);

        // Data Science keeps the Data Detective on company data.
        $ds = Track::create(['name' => 'Data Science', 'slug' => 'data-science', 'category' => 'technical', 'description' => 'D.', 'is_active' => true,
            'experience' => ['practice' => ['sql_tables' => ['sales' => '/course-files/data-science/data/nkwen_traders_ch2_sales.csv']]]]);
        $dsFellow = User::factory()->create(['role' => 'fellow']);
        $dsFellow->assignRole('fellow');
        $this->enrol($dsFellow, $ds);
        $dsCase = DetectiveCase::create(['track_id' => $ds->id, 'slug' => 'q2', 'title' => 'Missing revenue', 'story' => 'S.', 'questions' => [['key' => 'a', 'prompt' => 'P', 'kind' => 'number']],
            'answer_key' => ['a' => hash('sha256', '5')]]);
        $this->actingAs($dsFellow)->get(route('detective.show', $dsCase))->assertOk()->assertSee('Data Detective')->assertSee('Python (pandas)')->assertSee('nkwen_traders_ch2_sales.csv');
    }

    // ------------------------------------------------------------------ typing

    public function test_typing_trainer_gives_cybersecurity_fellows_defensive_bash_and_powershell(): void
    {
        $texts = app(TypingService::class)->texts();
        $this->assertSame(['bash-security', 'powershell'], $texts['track_code']['cybersecurity']);
        foreach (['bash-security', 'powershell'] as $set) {
            $this->assertGreaterThanOrEqual(20, count($texts['code'][$set]), $set);
            foreach ($texts['code'][$set] as $snippet) {
                $this->assertDoesNotMatchRegularExpression('/rm\s+-rf|mkfs|\bdd\s+if=|:\(\)\s*\{|Remove-Item|Format-Volume|Stop-Computer|Restart-Computer|shutdown|Invoke-Expression|\biex\b|DownloadString|curl[^|]*\|\s*(ba)?sh/i', $snippet, $snippet);
            }
        }

        $code = app(TypingService::class)->codeFor($this->fellow);
        $this->assertSame(['Bash', 'PowerShell'], array_values(array_unique(array_column($code, 'lang'))));
        $drill = app(TypingService::class)->drillText($this->fellow);
        $this->assertContains(collect($drill)->where('kind', 'code')->first()['lang'], ['Bash', 'PowerShell']);
        $this->actingAs($this->fellow)->get(route('typing.practice', 'drill'))->assertOk();
    }
}
