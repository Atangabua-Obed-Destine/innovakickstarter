<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Readiness\AppTester;
use App\Models\Readiness\Check;
use App\Models\Readiness\ChecklistItem;
use App\Models\Readiness\Component;
use App\Models\Readiness\Member;
use App\Models\Readiness\Module;
use App\Models\Readiness\Programme;
use App\Models\Readiness\Report;
use App\Models\Readiness\Role as ReadinessRole;
use App\Models\Readiness\TestApp;
use App\Models\Readiness\TestPayment;
use App\Models\Readiness\TestRun;
use App\Models\Readiness\TestTask;
use App\Models\User;
use App\Services\Readiness\ReadinessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Client readiness programmes end to end: content import, client accounts kept apart from
 * fellows, training (lessons, questions, trainer-confirmed checklists), the Play closed test,
 * end-to-end test cases, test payments, reports with their workflows, the stakeholder overview,
 * the exit criteria and the two-party sign-off.
 */
class ReadinessTest extends TestCase
{
    use RefreshDatabase;

    private string $slug = 'test-eride';
    private User $admin;
    private Programme $programme;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'fellow', 'mentor', 'recruiter', 'client'] as $r) {
            Role::findOrCreate($r);
        }
        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->admin->assignRole('admin');
        Storage::fake('local');
        $this->writeContent();
        $this->artisan('readiness:import', ['slug' => $this->slug])->assertSuccessful();
        $this->programme = Programme::where('slug', $this->slug)->firstOrFail();
        $this->programme->update(['status' => 'active', 'launch_target_on' => now()->addDays(30)->toDateString()]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path("app/private/readiness-content/{$this->slug}"));
        parent::tearDown();
    }

    private function writeContent(): void
    {
        $dir = storage_path("app/private/readiness-content/{$this->slug}");
        File::ensureDirectoryExists("{$dir}/lessons");
        File::ensureDirectoryExists("{$dir}/assets/admin");
        File::put("{$dir}/lessons/zones.md", "## Zones\n\nA zone is an area.\n\n![The zones page](asset:admin/zones.png)\n\n| Field | Meaning |\n|---|---|\n| Name | The zone's name |");
        File::put("{$dir}/assets/admin/zones.png", base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
        File::put("{$dir}/programme.json", json_encode([
            'programme' => ['name' => 'E-Ride launch readiness', 'client_name' => 'E-RIDE', 'description' => 'Getting E-Ride ready.'],
            'components' => [
                ['key' => 'customer-app', 'name' => 'Customer app', 'kind' => 'app', 'layer' => 'Customers', 'users' => 'Customers', 'connects_to' => ['admin'], 'test_app' => 'customer'],
                ['key' => 'admin', 'name' => 'Admin panel', 'kind' => 'portal', 'layer' => 'Operations'],
                ['key' => 'bus-portal', 'name' => 'Bus agency portal', 'kind' => 'portal', 'layer' => 'Partners', 'test_app' => 'bus'],
            ],
            'milestones' => [
                ['key' => 'training', 'title' => 'Staff trained', 'due_on' => now()->addDays(10)->toDateString()],
                ['key' => 'closed-test', 'title' => 'Closed test complete'],
            ],
            'roles' => [[
                'key' => 'eride-admin', 'name' => 'E-RIDE admin', 'description' => 'Runs the admin panel.',
                'modules' => [
                    ['key' => 'zones', 'title' => 'Zones', 'minutes' => 10, 'body_file' => 'zones.md', 'pass_mark' => 50, 'questions' => [
                        ['key' => 'q1', 'question' => 'What is a zone?', 'options' => ['An area', 'A fare'], 'answer' => 0, 'explanation' => 'A zone is an area.'],
                        ['key' => 'q2', 'question' => 'Who sets fares?', 'options' => ['Drivers', 'Admins'], 'answer' => 1],
                    ]],
                    ['key' => 'intro', 'title' => 'Welcome', 'body' => 'Read me.'],
                ],
                'checklist' => [
                    ['key' => 'create-zone', 'title' => 'Create a training zone', 'module' => 'zones', 'requires_evidence' => true],
                    ['key' => 'restore', 'title' => 'Backup restore test passed', 'gate' => true],
                ],
            ]],
            'apps' => [
                ['key' => 'customer', 'name' => 'E-Ride (customer app)', 'package' => 'com.example.eride', 'required_testers' => 2, 'required_days' => 3, 'tasks' => [
                    ['key' => 'c1', 'day' => 1, 'title' => 'Install and sign up', 'steps' => '1. Install', 'expected' => 'Code arrives'],
                    ['key' => 'c2', 'day' => 2, 'title' => 'Pay for a ride', 'payment' => true],
                    ['key' => 'c3', 'day' => 3, 'title' => 'End-of-test survey', 'kind' => 'survey'],
                ]],
                ['key' => 'bus', 'name' => 'Bus agency test cases', 'play' => false, 'tasks' => [
                    ['key' => 'bus-01', 'day' => 1, 'title' => 'Sign-in', 'expected' => 'Each lands on the right page', 'severity' => 's2'],
                    ['key' => 'bus-02', 'day' => 2, 'title' => 'Sell a ticket', 'severity' => 's1'],
                ]],
            ],
        ]));
    }

    private function member(array $attrs = [], ?User $user = null): Member
    {
        $user ??= tap(User::factory()->create(['role' => 'client', 'is_active' => true]), fn ($u) => $u->assignRole('client'));

        return Member::create(['programme_id' => $this->programme->id, 'user_id' => $user->id, 'status' => 'active'] + $attrs);
    }

    private function role(): ReadinessRole
    {
        return ReadinessRole::where('programme_id', $this->programme->id)->firstOrFail();
    }

    public function test_import_is_valid_repeatable_and_keeps_progress(): void
    {
        $this->assertSame(2, Module::where('role_id', $this->role()->id)->count());
        $this->assertSame(3, Component::where('programme_id', $this->programme->id)->count());
        $this->assertTrue(Storage::disk('local')->exists("readiness-assets/{$this->slug}/admin/zones.png"));
        $bus = TestApp::where('key', 'bus')->first();
        $this->assertFalse($bus->is_play);
        $this->assertSame('s1', TestTask::where('key', 'bus-02')->first()->severity);

        $m = $this->member(['role_id' => $this->role()->id]);
        app(ReadinessService::class)->markRead($m, Module::where('key', 'intro')->first());
        $this->artisan('readiness:import', ['slug' => $this->slug])->assertSuccessful();
        $this->assertSame(1, \App\Models\Readiness\ModuleProgress::where('member_id', $m->id)->count(), 'Re-import keeps progress');
        $this->assertSame(2, Module::where('role_id', $this->role()->id)->count(), 'Re-import does not duplicate');
    }

    public function test_import_rejects_bad_content(): void
    {
        $dir = storage_path("app/private/readiness-content/{$this->slug}");
        $data = json_decode(File::get("{$dir}/programme.json"), true);
        $data['roles'][0]['modules'][0]['questions'][0]['answer'] = 5;
        $data['roles'][0]['checklist'][0]['module'] = 'nope';
        $data['components'][0]['connects_to'] = ['ghost'];
        File::put("{$dir}/programme.json", json_encode($data));
        $this->artisan('readiness:import', ['slug' => $this->slug, '--dry-run' => true])->assertFailed();
    }

    public function test_admin_creates_client_account_with_one_time_password_and_client_lands_on_programme(): void
    {
        $res = $this->actingAs($this->admin)->post(route('admin.readiness.members.store', $this->programme), [
            'name' => 'Brigitte Test', 'email' => 'Brigitte.Test@example.test', 'organisation' => 'E-RIDE', 'role_id' => $this->role()->id, 'is_stakeholder' => '1',
        ]);
        $res->assertSessionHas('credentials');
        $password = session('credentials')['password'];
        $user = User::where('email', 'brigitte.test@example.test')->firstOrFail();
        $this->assertSame(UserRole::CLIENT, $user->role);
        $this->assertTrue($user->hasRole('client'));
        $this->assertTrue(Member::where('user_id', $user->id)->first()->is_stakeholder);

        // Client is not a fellow anywhere.
        $this->assertFalse(User::fellows()->where('id', $user->id)->exists());

        auth()->logout();
        $this->post(route('login'), ['email' => 'brigitte.test@example.test', 'password' => $password])->assertRedirect(route('readiness.home'));
        $this->get(route('readiness.home'))->assertOk()->assertSee('E-RIDE admin');
        $this->get(route('readiness.overview', $this->programme))->assertOk()->assertSee('Customer app')->assertSee('Road to launch');
        $this->get(route('dashboard'))->assertRedirect(route('readiness.home'));
        $this->get(route('admin.dashboard'))->assertRedirect(route('readiness.home'));

        // They can change the temporary password.
        $this->post(route('readiness.password.update'), ['current_password' => 'wrong', 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123'])->assertSessionHasErrors('current_password');
        $this->post(route('readiness.password.update'), ['current_password' => $password, 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123'])->assertSessionHas('success');
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('NewPass123', $user->fresh()->password));

        // Adding an existing fellow keeps their account as it is.
        $fellow = User::factory()->create(['role' => 'fellow']);
        $fellow->assignRole('fellow');
        $this->actingAs($this->admin)->post(route('admin.readiness.members.store', $this->programme), ['name' => 'x', 'email' => $fellow->email, 'is_tester' => '1'])
            ->assertSessionMissing('credentials');
        $this->assertSame(UserRole::FELLOW, $fellow->fresh()->role);
    }

    public function test_add_many_people_and_setup_checklist_and_start_guide(): void
    {
        $fellow = User::factory()->create(['role' => 'fellow']);
        $fellow->assignRole('fellow');
        $people = "Name, email, phone, organisation, role, flags, Play email
"
            . "# a comment line
"
            . "Ama Admin, Ama.Admin@example.test, +237600000001, E-RIDE, eride-admin, stakeholder signatory,
"
            . "Tom Tester	tom@example.test		I-NNOVA		tester	tom.t@gmail.com
"
            . "{$fellow->name}, {$fellow->email}, , I-NNOVA, , tester trainer,
"
            . "Bad Role, bad@example.test, , , no-such-role, ,
"
            . "Bad Flag, flag@example.test, , , , boss,
"
            . "No Email, not-an-email, , , , ,
";
        $res = $this->actingAs($this->admin)->post(route('admin.readiness.members.many', $this->programme), ['people' => $people]);
        $res->assertSessionHas('success', '2 new accounts, 1 existing account added, 3 lines skipped.');
        $this->assertCount(2, session('credentials_many')['people']);
        $this->assertCount(3, session('add_problems'));
        $this->assertStringContainsString('unknown role', session('add_problems')[0]);

        $ama = Member::whereHas('user', fn ($q) => $q->where('email', 'ama.admin@example.test'))->firstOrFail();
        $this->assertSame($this->role()->id, $ama->role_id);
        $this->assertTrue($ama->is_stakeholder && $ama->is_signatory && !$ama->is_tester);
        $this->assertSame(UserRole::CLIENT, $ama->user->role);
        $tom = Member::whereHas('user', fn ($q) => $q->where('email', 'tom@example.test'))->firstOrFail();
        $this->assertTrue($tom->is_tester);
        $this->assertSame('tom.t@gmail.com', $tom->play_email);
        $this->assertSame(UserRole::FELLOW, $fellow->fresh()->role);

        // Adding the same people again adds nobody twice.
        $this->actingAs($this->admin)->post(route('admin.readiness.members.many', $this->programme), ['people' => "Ama Admin, ama.admin@example.test"])
            ->assertSessionHas('success', '0 new accounts, 0 existing accounts added, 1 line skipped.');

        // The setup checklist shows what is still missing.
        $setup = app(ReadinessService::class)->setupStatus($this->programme);
        $rows = collect($setup['rows'])->keyBy('label');
        $this->assertTrue($rows['Programme is active']['ok']);
        $this->assertFalse($rows['Help contact for people who are stuck']['ok']);
        $this->assertFalse($rows['Milestone dates']['ok']);
        $this->assertFalse($rows['Play opt-in link: E-Ride (customer app)']['ok']);
        $this->assertTrue($rows['Testers with a Google (Play) email']['ok'] === false);
        $this->assertTrue($rows['Someone in every role']['ok']);
        $this->assertTrue($rows['Signatory for E-RIDE']['ok']);
        $this->assertTrue($rows['At least one trainer']['ok']);
        $this->assertFalse($rows['Finance person for test payments']['ok']);
        $this->assertSame('1 of 2', $rows['Lessons with pictures']['detail']);
        $this->actingAs($this->admin)->get(route('admin.readiness.show', $this->programme))->assertOk()->assertSee('Setup checklist')->assertSee('Add many people at once');

        // The help contact is saved and shown on each person's start guide.
        $this->actingAs($this->admin)->put(route('admin.readiness.update', $this->programme), [
            'name' => $this->programme->name, 'client_name' => 'E-RIDE', 'status' => 'active', 'help_contact' => 'Test lead, WhatsApp +237 600 000 000',
            'exit' => ['max_open_s1' => 0, 'max_open_s2' => 0, 'min_ready_percent' => 100], 'sla' => ['s1' => 1, 's2' => 3, 's3' => 10, 'incident_report' => 5],
            'pay' => ['min' => 100, 'max' => 500, 'max_per_tester' => 2000],
        ])->assertSessionHas('success');
        $this->actingAs($ama->user)->get(route('readiness.home'))->assertOk()
            ->assertSee('Start here')->assertSee('Change your temporary password')->assertSee('Read your lessons in order')
            ->assertSee('Follow progress')->assertSee('Test lead, WhatsApp +237 600 000 000')->assertDontSee('Join the app test');
        $this->actingAs($tom->user)->get(route('readiness.home'))->assertOk()->assertSee('Join the app test')->assertSee('tom.t@gmail.com');
        $this->actingAs($fellow)->get(route('readiness.home'))->assertOk()->assertDontSee('Change your temporary password');
    }

    public function test_people_only_see_their_own_programme(): void
    {
        $other = Programme::create(['slug' => 'other', 'name' => 'Other', 'client_name' => 'Other Co', 'status' => 'active']);
        $m = $this->member(['role_id' => $this->role()->id]);
        $this->actingAs($m->user)->get(route('readiness.overview', $other))->assertForbidden();
        $this->actingAs($m->user)->get(route('readiness.reports.index', $other))->assertForbidden();

        $this->programme->update(['status' => 'draft']);
        $this->actingAs($m->user)->get(route('readiness.home'))->assertOk()->assertSee("not in a programme yet");
    }

    public function test_training_quiz_checklist_and_trainer_confirmation(): void
    {
        $m = $this->member(['role_id' => $this->role()->id]);
        $trainer = $this->member(['is_trainer' => true]);
        $zones = Module::where('key', 'zones')->first();
        $qs = $zones->questions()->get();

        $this->actingAs($m->user)->get(route('readiness.module', [$this->programme, $zones]))->assertOk()->assertSee('<table>', false)
            ->assertSee(route('readiness.asset', [$this->programme, 'admin/zones.png']), false);
        $this->get(route('readiness.asset', [$this->programme, 'admin/zones.png']))->assertOk();

        // 0/2 fails, 2/2 passes.
        $this->post(route('readiness.module.quiz', [$this->programme, $zones]), ['answers' => [$qs[0]->id => 1, $qs[1]->id => 0]])->assertSessionHas('error');
        $this->post(route('readiness.module.quiz', [$this->programme, $zones]), ['answers' => [$qs[0]->id => 0, $qs[1]->id => 1]])->assertSessionHas('success');
        $this->post(route('readiness.module.read', [$this->programme, Module::where('key', 'intro')->first()]));

        $item = ChecklistItem::where('key', 'create-zone')->first();
        $this->post(route('readiness.check', [$this->programme, $item]), ['note' => 'done'])->assertSessionHasErrors('evidence');
        $this->post(route('readiness.check', [$this->programme, $item]), ['note' => 'done', 'evidence' => UploadedFile::fake()->image('zone.png')])->assertSessionHas('success');
        $check = Check::where('member_id', $m->id)->first();
        $this->get(route('readiness.file', [$this->programme, $check->evidence_path]))->assertOk();

        // A plain member cannot confirm; a trainer can.
        $this->post(route('readiness.check.review', [$this->programme, $check]), ['decision' => 'confirm'])->assertForbidden();
        $this->actingAs($trainer->user)->get(route('readiness.review', $this->programme))->assertOk()->assertSee('Create a training zone');
        $this->post(route('readiness.check.review', [$this->programme, $check]), ['decision' => 'return'])->assertSessionHasErrors('review_note');
        $this->post(route('readiness.check.review', [$this->programme, $check]), ['decision' => 'confirm'])->assertSessionHas('success');

        $svc = app(ReadinessService::class);
        $this->assertFalse($svc->memberReadiness($m)['ready'], 'The gate item is still open');
        $gate = ChecklistItem::where('key', 'restore')->first();
        Check::create(['member_id' => $m->id, 'item_id' => $gate->id, 'status' => 'confirmed', 'submitted_at' => now(), 'reviewed_at' => now()]);
        $this->assertTrue($svc->memberReadiness($m->fresh())['ready']);
        $this->assertDatabaseHas('notifications', ['user_id' => $m->user_id, 'type' => 'readiness']);
    }

    public function test_closed_test_days_runs_failures_become_defects_and_payment_limits(): void
    {
        $m = $this->member(['is_tester' => true]);
        $app = TestApp::where('key', 'customer')->first();
        $this->actingAs($m->user)->post(route('readiness.testing.join', [$this->programme, $app]), ['play_email' => 'tester@gmail.com'])->assertSessionHas('success');

        $task1 = TestTask::where('key', 'c1')->first();
        $this->post(route('readiness.testing.run', [$this->programme, $task1]), ['result' => 'pass'])->assertSessionHas('success');

        Carbon::setTestNow(now()->addDay());
        $plan = app(ReadinessService::class)->testPlan($m->fresh());
        $this->assertSame(2, $plan->first()['day']);
        $this->get(route('readiness.testing', $this->programme))->assertOk()->assertSee('Pay for a ride');

        $task2 = TestTask::where('key', 'c2')->first();
        $this->post(route('readiness.testing.run', [$this->programme, $task2]), ['result' => 'fail'])->assertSessionHasErrors('note');
        $res = $this->post(route('readiness.testing.run', [$this->programme, $task2]), ['result' => 'fail', 'note' => 'Payment spun forever', 'device' => 'Tecno, Android 13', 'network' => 'weak']);
        $run = TestRun::latest('id')->first();
        $res->assertRedirect(route('readiness.reports.create', [$this->programme, 'type' => 'defect', 'run' => $run->id]));
        $this->get(route('readiness.reports.create', [$this->programme, 'type' => 'defect', 'run' => $run->id]))->assertOk()->assertSee('Payment spun forever');
        $component = Component::where('key', 'customer-app')->first();
        $this->post(route('readiness.reports.store', $this->programme), [
            'type' => 'defect', 'title' => 'Payment hangs', 'component_id' => $component->id, 'severity' => 's1', 'description' => 'Spins', 'run_id' => $run->id,
        ])->assertRedirect();
        $report = Report::latest('id')->first();
        $this->assertSame('D-001', $report->code());
        $this->assertSame('Customer app', $report->area);
        $this->assertSame($run->id, TestRun::where('report_id', $report->id)->value('id'));
        $this->assertSame($task2->id, $report->test_task_id);

        // Payments: limits per payment and per tester.
        $pay = fn ($amount) => $this->post(route('readiness.payments.store', $this->programme), ['app_id' => $app->id, 'trip_ref' => 'T1', 'provider_ref' => 'FP1', 'amount' => $amount, 'payer_phone' => '600000000', 'paid_on' => now()->toDateString()]);
        $pay(50)->assertSessionHasErrors('amount');
        $pay(600)->assertSessionHasErrors('amount');
        foreach (range(1, 4) as $i) {
            $pay(500)->assertSessionHas('success');
        }
        $pay(100)->assertSessionHasErrors('amount');
        $this->assertSame(4, TestPayment::where('member_id', $m->id)->count());

        // Survey on the last day.
        Carbon::setTestNow(now()->addDay());
        $survey = TestTask::where('key', 'c3')->first();
        $this->post(route('readiness.testing.run', [$this->programme, $survey]), ['rating' => 4, 'overall' => 'Good', 'problems' => 'Payments'])->assertSessionHas('success');
        $this->assertSame('Good', TestRun::where('task_id', $survey->id)->first()->answers['overall']);

        // Leaving stops the count; rejoining restarts it.
        $this->post(route('readiness.testing.leave', [$this->programme, $app]));
        $this->assertSame(0, AppTester::first()->daysIn());
        Carbon::setTestNow();
    }

    public function test_non_testers_cannot_join_and_suites_need_no_opt_in(): void
    {
        $plain = $this->member();
        $app = TestApp::where('key', 'customer')->first();
        $this->actingAs($plain->user)->post(route('readiness.testing.join', [$this->programme, $app]), ['play_email' => 'x@gmail.com'])->assertForbidden();
        $this->post(route('readiness.testing.run', [$this->programme, TestTask::where('key', 'c1')->first()]), ['result' => 'pass'])->assertForbidden();

        $staff = $this->member(['role_id' => $this->role()->id]);
        $case = TestTask::where('key', 'bus-01')->first();
        $this->actingAs($staff->user)->post(route('readiness.testing.run', [$this->programme, $case]), ['result' => 'pass'])->assertSessionHas('success');
        $res = $this->post(route('readiness.testing.run', [$this->programme, TestTask::where('key', 'bus-02')->first()]), ['result' => 'fail', 'note' => 'Ticket not printed']);
        $this->assertStringContainsString('severity=s1', $res->headers->get('Location'));
        $s = app(ReadinessService::class)->suiteStatus(TestApp::where('key', 'bus')->first());
        $this->assertSame([1, 1, 2, false], [$s['passed'], $s['failed'], $s['total'], $s['met']]);
    }

    public function test_report_workflows_retest_workaround_incident_and_feedback(): void
    {
        $tester = $this->member(['is_tester' => true]);
        $trainer = $this->member(['is_trainer' => true]);
        $svc = app(ReadinessService::class);

        Carbon::setTestNow(Carbon::parse('2026-12-04 10:00')); // a Friday
        $this->actingAs($tester->user)->post(route('readiness.reports.store', $this->programme), ['type' => 'defect', 'title' => 'Fare wrong', 'area' => 'Admin panel', 'severity' => 's2', 'description' => 'x']);
        $d = Report::latest('id')->first();
        $this->assertSame('2026-12-09', $d->due_at->toDateString(), 'S2: 3 working days, skipping the weekend');
        $this->assertDatabaseHas('notifications', ['user_id' => $trainer->user_id, 'type' => 'readiness']);

        // The reporter cannot triage.
        $this->post(route('readiness.reports.update', [$this->programme, $d]), ['status' => 'closed'])->assertForbidden();
        $this->post(route('readiness.reports.update', [$this->programme, $d]), ['comment' => 'More detail'])->assertSessionHas('success');

        $this->actingAs($trainer->user)->post(route('readiness.reports.update', [$this->programme, $d]), ['status' => 'accepted'])->assertSessionHasErrors('resolution');
        $this->post(route('readiness.reports.update', [$this->programme, $d]), ['status' => 'ready_for_retest', 'severity' => 's2', 'comment' => 'Fixed in 1.0.3'])->assertSessionHas('success');

        $this->actingAs($tester->user)->get(route('readiness.reports.show', [$this->programme, $d]))->assertSee('please retest');
        $this->post(route('readiness.reports.update', [$this->programme, $d]), ['status' => 'closed', 'comment' => 'Works now'])->assertSessionHas('success');
        $this->assertSame('closed', $d->fresh()->status);
        $this->assertNotNull($d->fresh()->closed_at);

        // Incidents: written report due in 5 working days, closing needs the report.
        $this->post(route('readiness.reports.store', $this->programme), ['type' => 'incident', 'title' => 'Double charge', 'area' => 'Admin panel', 'severity' => 's1', 'description' => 'x'])
            ->assertSessionHasErrors(['occurred_at', 'impact']);
        $this->post(route('readiness.reports.store', $this->programme), ['type' => 'incident', 'title' => 'Double charge', 'area' => 'Admin panel', 'severity' => 's1',
            'description' => 'x', 'occurred_at' => '2026-12-04 09:00', 'impact' => '3 testers charged twice']);
        $inc = Report::latest('id')->first();
        $this->assertSame('INC-002', $inc->code());
        $this->assertSame('2026-12-11', $inc->due_at->toDateString());
        $this->actingAs($trainer->user)->post(route('readiness.reports.update', [$this->programme, $inc]), ['status' => 'closed'])->assertSessionHasErrors('root_cause');
        $this->post(route('readiness.reports.update', [$this->programme, $inc]), ['status' => 'closed', 'root_cause' => 'Retry', 'actions_taken' => 'Refunded', 'prevention' => 'Idempotency key'])->assertSessionHas('success');

        // Feedback from a stakeholder.
        $stake = $this->member(['is_stakeholder' => true]);
        $this->actingAs($stake->user)->post(route('readiness.reports.store', $this->programme), ['type' => 'feedback', 'title' => 'Can drivers see tips?', 'area' => 'Driver app', 'description' => 'Question'])->assertRedirect();
        $fb = Report::latest('id')->first();
        $this->assertSame(['FB-003', null, null], [$fb->code(), $fb->severity, $fb->priority]);
        Carbon::setTestNow();
    }

    public function test_dashboard_criteria_access_and_two_party_signoff(): void
    {
        $role = $this->role();
        $staff = $this->member(['role_id' => $role->id]);
        $tester = $this->member(['is_tester' => true]);
        $stake = $this->member(['is_stakeholder' => true]);
        $signer = $this->member(['is_signatory' => true]);

        $this->actingAs($tester->user)->get(route('readiness.dashboard', $this->programme))->assertForbidden();
        $this->actingAs($stake->user)->get(route('readiness.dashboard', $this->programme))->assertOk()->assertSee('Not ready yet');
        $this->actingAs($stake->user)->get(route('readiness.results', $this->programme))->assertOk();

        $svc = app(ReadinessService::class);
        $d = $svc->dashboard($this->programme);
        $this->assertFalse($d['met']);
        $keys = collect($d['criteria'])->pluck('met', 'key');
        $this->assertFalse($keys['training']);
        $this->assertFalse($keys['gates']);
        $this->assertFalse($keys['play:customer']);
        $this->assertFalse($keys['suite:bus']);
        $this->assertTrue($keys['s1s2']);

        // Make everything pass.
        foreach (Module::where('role_id', $role->id)->get() as $mod) {
            \App\Models\Readiness\ModuleProgress::create(['member_id' => $staff->id, 'module_id' => $mod->id, 'read_at' => now(), 'passed_at' => now(), 'attempts' => 1]);
        }
        foreach (ChecklistItem::where('role_id', $role->id)->get() as $item) {
            Check::create(['member_id' => $staff->id, 'item_id' => $item->id, 'status' => 'confirmed', 'submitted_at' => now(), 'reviewed_at' => now()]);
        }
        $app = TestApp::where('key', 'customer')->first();
        foreach ([$tester, $this->member(['is_tester' => true])] as $t) {
            AppTester::create(['app_id' => $app->id, 'member_id' => $t->id, 'opted_in_on' => now()->subDays(5)->toDateString(), 'confirmed_at' => now()]);
        }
        foreach (TestTask::whereHas('app', fn ($q) => $q->where('key', 'bus'))->get() as $case) {
            TestRun::create(['task_id' => $case->id, 'member_id' => $staff->id, 'result' => 'pass', 'ran_on' => now()->toDateString()]);
        }
        $pay = TestPayment::create(['programme_id' => $this->programme->id, 'member_id' => $tester->id, 'amount' => 200, 'paid_on' => now()->toDateString(), 'refund_status' => 'pending']);
        $this->assertFalse(collect($svc->dashboard($this->programme)['criteria'])->firstWhere('key', 'payments')['met']);

        // Only finance or admins settle payments.
        $this->actingAs($tester->user)->post(route('readiness.payments.refund', [$this->programme, $pay]), ['refund_status' => 'refunded', 'refund_ref' => 'R1'])->assertForbidden();
        $finance = $this->member(['is_finance' => true]);
        $this->actingAs($finance->user)->post(route('readiness.payments.refund', [$this->programme, $pay]), ['refund_status' => 'refunded'])->assertSessionHasErrors('refund_ref');
        $this->post(route('readiness.payments.refund', [$this->programme, $pay]), ['refund_status' => 'refunded', 'refund_ref' => 'R1'])->assertSessionHas('success');

        $d = $svc->dashboard($this->programme->fresh());
        $this->assertTrue($d['met'], json_encode(collect($d['criteria'])->where('met', false)->values()));

        // An open S1 blocks it again; signing then needs exceptions.
        $r = $svc->createReport($this->programme, $tester->user, ['type' => 'defect', 'title' => 'Crash', 'area' => 'x', 'severity' => 's1', 'description' => 'x']);
        $this->assertFalse($svc->dashboard($this->programme)['met']);
        $this->actingAs($signer->user)->post(route('readiness.sign', $this->programme), ['signer_name' => 'B', 'signer_title' => 'GM', 'organisation' => 'E-RIDE', 'agree' => '1'])
            ->assertSessionHasErrors('exceptions');
        $r->update(['status' => 'closed']);

        $this->actingAs($signer->user)->post(route('readiness.sign', $this->programme), ['signer_name' => 'B', 'signer_title' => 'GM', 'organisation' => 'E-RIDE', 'agree' => '1'])->assertRedirect();
        $this->assertSame('client', $this->programme->signoffs()->first()->party);
        $this->assertTrue($this->programme->signoffs()->first()->snapshot['met']);
        $this->post(route('readiness.sign', $this->programme), ['signer_name' => 'B', 'signer_title' => 'GM', 'organisation' => 'E-RIDE', 'agree' => '1'])->assertStatus(422);
        $this->assertSame('active', $this->programme->fresh()->status);

        $this->actingAs($this->admin)->post(route('readiness.sign', $this->programme), ['signer_name' => 'A', 'signer_title' => 'CEO', 'organisation' => 'I-NNOVA', 'agree' => '1'])->assertRedirect();
        $this->assertSame('signed_off', $this->programme->fresh()->status);
        $this->actingAs($stake->user)->get(route('readiness.signoff', $this->programme))->assertOk()->assertSee('Signed');
    }

    public function test_every_page_renders_for_admin_and_members(): void
    {
        $staff = $this->member(['role_id' => $this->role()->id, 'is_tester' => true, 'is_trainer' => true, 'is_finance' => true, 'is_signatory' => true]);
        AppTester::create(['app_id' => TestApp::where('key', 'customer')->first()->id, 'member_id' => $staff->id, 'opted_in_on' => now()->toDateString()]);
        $r = app(ReadinessService::class)->createReport($this->programme, $staff->user, ['type' => 'change', 'title' => 'Add tips', 'area' => 'x', 'priority' => 'must', 'description' => 'x']);
        $p = $this->programme;
        foreach ([$this->admin, $staff->user] as $who) {
            $this->actingAs($who);
            foreach ([route('readiness.overview', $p), route('readiness.testing', $p), route('readiness.reports.index', $p), route('readiness.reports.create', [$p, 'type' => 'incident']),
                route('readiness.reports.show', [$p, $r]), route('readiness.review', $p), route('readiness.payments', $p), route('readiness.dashboard', $p), route('readiness.signoff', $p),
                route('readiness.module', [$p, Module::where('key', 'zones')->first()])] as $url) {
                $this->get($url)->assertOk();
            }
        }
        $this->actingAs($staff->user)->get(route('readiness.home'))->assertOk()->assertSee('Your role');
        $this->actingAs($this->admin)->get(route('admin.readiness.index'))->assertOk()->assertSee('E-Ride launch readiness');
        $this->get(route('admin.readiness.show', $p))->assertOk()->assertSee(route('readiness.module', [$p, Module::where('key', 'zones')->first()]), false);
        $this->put(route('admin.readiness.update', $p), [
            'name' => 'E-Ride launch readiness', 'client_name' => 'E-RIDE', 'status' => 'active',
            'exit' => ['max_open_s1' => 0, 'max_open_s2' => 1, 'min_ready_percent' => 80, 's3_need_workaround' => '1'],
            'sla' => ['s1' => 1, 's2' => 2, 's3' => 5, 'incident_report' => 5], 'pay' => ['min' => 100, 'max' => 500, 'max_per_tester' => 2000],
            'areas' => "Customer app\nDriver app",
        ])->assertSessionHas('success');
        $this->assertSame(1, $p->fresh()->setting('exit.max_open_s2'));
        $this->assertFalse($p->fresh()->setting('exit.payments_settled'));

        // Component and milestone updates are for leads only.
        $comp = Component::first();
        $this->post(route('readiness.components.update', [$p, $comp]), ['status' => 'testing', 'status_note' => 'In the closed test'])->assertSessionHas('success');
        $ms = \App\Models\Readiness\Milestone::first();
        $this->post(route('readiness.milestones.update', [$p, $ms]), ['status' => 'done'])->assertSessionHas('success');
        $this->assertNotNull($ms->fresh()->done_on);
        $stake = $this->member(['is_stakeholder' => true]);
        $this->actingAs($stake->user)->post(route('readiness.components.update', [$p, $comp]), ['status' => 'live'])->assertForbidden();
    }

    public function test_evidence_of_one_programme_is_not_readable_from_another(): void
    {
        $m = $this->member(['role_id' => $this->role()->id]);
        $other = Programme::create(['slug' => 'other', 'name' => 'Other', 'client_name' => 'Other Co', 'status' => 'active']);
        $outsider = Member::create(['programme_id' => $other->id, 'user_id' => User::factory()->create(['role' => 'client'])->id, 'status' => 'active']);
        Storage::disk('local')->put("readiness/{$this->programme->id}/checklist/a.png", 'x');
        $this->actingAs($outsider->user)->get(route('readiness.file', [$this->programme, "readiness/{$this->programme->id}/checklist/a.png"]))->assertForbidden();
        $this->actingAs($outsider->user)->get(route('readiness.file', [$other, "readiness/{$this->programme->id}/checklist/a.png"]))->assertNotFound();
        $this->actingAs($m->user)->get(route('readiness.file', [$this->programme, "readiness/{$this->programme->id}/../../.env"]))->assertNotFound();
    }
}
