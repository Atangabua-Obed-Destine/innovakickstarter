<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Client readiness programmes (e.g. the E-Ride launch): role training with questions and
 * trainer-confirmed checklists, Google Play closed tests with daily tasks, a log for
 * defects, change requests and incidents, test payments to refund, and a two-party sign-off.
 * Client staff get the "client" role so they never appear in fellow features.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('readiness_programmes', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 80)->unique();
            $t->string('name');
            $t->string('client_name');
            $t->text('description')->nullable();
            $t->string('status', 20)->default('draft'); // draft, active, signed_off, closed
            $t->date('launch_target_on')->nullable();
            $t->json('settings')->nullable(); // exit criteria, SLA days, report areas
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('readiness_roles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('programme_id')->constrained('readiness_programmes')->cascadeOnDelete();
            $t->string('key', 80);
            $t->string('name');
            $t->text('description')->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['programme_id', 'key']);
        });

        Schema::create('readiness_modules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('role_id')->constrained('readiness_roles')->cascadeOnDelete();
            $t->string('key', 80);
            $t->string('title');
            $t->text('summary')->nullable();
            $t->longText('body')->nullable();
            $t->string('video_url')->nullable();
            $t->unsignedSmallInteger('minutes')->nullable();
            $t->unsignedTinyInteger('pass_mark')->default(80);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['role_id', 'key']);
        });

        Schema::create('readiness_questions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('module_id')->constrained('readiness_modules')->cascadeOnDelete();
            $t->string('key', 80);
            $t->text('question');
            $t->json('options');
            $t->unsignedTinyInteger('answer_index');
            $t->text('explanation')->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['module_id', 'key']);
        });

        Schema::create('readiness_checklist_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('role_id')->constrained('readiness_roles')->cascadeOnDelete();
            $t->foreignId('module_id')->nullable()->constrained('readiness_modules')->nullOnDelete();
            $t->string('key', 80);
            $t->string('title');
            $t->text('description')->nullable();
            $t->boolean('requires_evidence')->default(false);
            $t->boolean('is_gate')->default(false); // a launch gate: must be confirmed before sign-off (e.g. backup restore test)
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['role_id', 'key']);
        });

        Schema::create('readiness_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('programme_id')->constrained('readiness_programmes')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('role_id')->nullable()->constrained('readiness_roles')->nullOnDelete();
            $t->string('organisation')->nullable();
            $t->boolean('is_trainer')->default(false);
            $t->boolean('is_tester')->default(false);
            $t->boolean('is_signatory')->default(false); // signs the results for their organisation
            $t->boolean('is_finance')->default(false);   // settles test payments
            $t->boolean('is_stakeholder')->default(false); // follows progress: overview, readiness dashboard, all reports
            $t->string('play_email')->nullable(); // the Google account added to the Play tester list
            $t->string('status', 20)->default('active'); // active, removed
            $t->timestamps();
            $t->unique(['programme_id', 'user_id']);
        });

        // The client's system as stakeholders see it: apps, web portals and services, and how they connect.
        Schema::create('readiness_components', function (Blueprint $t) {
            $t->id();
            $t->foreignId('programme_id')->constrained('readiness_programmes')->cascadeOnDelete();
            $t->string('key', 80);
            $t->string('name');
            $t->string('kind', 20)->default('portal'); // app, portal, service
            $t->string('layer', 40)->nullable();       // e.g. "Customers", "Operations", "Partners", "Platform"
            $t->text('description')->nullable();
            $t->string('users')->nullable();           // who uses it
            $t->json('connects_to')->nullable();       // keys of other components
            $t->string('test_app_key', 80)->nullable(); // linked Play closed test, if any
            $t->string('status', 20)->default('in_progress'); // planned, in_progress, testing, ready, live
            $t->text('status_note')->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['programme_id', 'key']);
        });

        // The road to launch: milestones stakeholders can follow.
        Schema::create('readiness_milestones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('programme_id')->constrained('readiness_programmes')->cascadeOnDelete();
            $t->string('key', 80);
            $t->string('title');
            $t->text('description')->nullable();
            $t->date('due_on')->nullable();
            $t->string('status', 20)->default('planned'); // planned, in_progress, done, at_risk
            $t->date('done_on')->nullable();
            $t->text('note')->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['programme_id', 'key']);
        });

        Schema::create('readiness_module_progress', function (Blueprint $t) {
            $t->id();
            $t->foreignId('member_id')->constrained('readiness_members')->cascadeOnDelete();
            $t->foreignId('module_id')->constrained('readiness_modules')->cascadeOnDelete();
            $t->timestamp('read_at')->nullable();
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->unsignedTinyInteger('last_score')->nullable();
            $t->unsignedTinyInteger('best_score')->nullable();
            $t->json('last_answers')->nullable();
            $t->timestamp('passed_at')->nullable();
            $t->timestamps();
            $t->unique(['member_id', 'module_id']);
        });

        Schema::create('readiness_checks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('member_id')->constrained('readiness_members')->cascadeOnDelete();
            $t->foreignId('item_id')->constrained('readiness_checklist_items')->cascadeOnDelete();
            $t->string('status', 20)->default('submitted'); // submitted, confirmed, returned
            $t->text('note')->nullable();
            $t->string('evidence_path')->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->text('review_note')->nullable();
            $t->timestamps();
            $t->unique(['member_id', 'item_id']);
        });

        Schema::create('readiness_test_apps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('programme_id')->constrained('readiness_programmes')->cascadeOnDelete();
            $t->string('key', 80);
            $t->string('name');
            $t->string('package')->nullable();
            $t->boolean('is_play')->default(true); // a Google Play closed test (daily tasks); false = an end-to-end test case suite (e.g. bus portals)
            $t->string('play_test_url')->nullable();
            $t->unsignedSmallInteger('required_testers')->default(12);
            $t->unsignedSmallInteger('required_days')->default(14);
            $t->date('started_on')->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
            $t->unique(['programme_id', 'key']);
        });

        Schema::create('readiness_test_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('app_id')->constrained('readiness_test_apps')->cascadeOnDelete();
            $t->string('key', 80);
            $t->unsignedSmallInteger('day');
            $t->string('title');
            $t->text('steps')->nullable();
            $t->text('expected')->nullable();
            $t->string('kind', 20)->default('task'); // task, survey
            $t->string('severity', 20)->nullable(); // for test cases: how serious a failure is (s1..s4)
            $t->boolean('involves_payment')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['app_id', 'key']);
        });

        Schema::create('readiness_app_testers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('app_id')->constrained('readiness_test_apps')->cascadeOnDelete();
            $t->foreignId('member_id')->constrained('readiness_members')->cascadeOnDelete();
            $t->date('opted_in_on')->nullable();   // the tester says they joined and installed
            $t->timestamp('confirmed_at')->nullable(); // an admin saw them in the Play Console tester list
            $t->date('left_on')->nullable();
            $t->timestamps();
            $t->unique(['app_id', 'member_id']);
        });

        Schema::create('readiness_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('programme_id')->constrained('readiness_programmes')->cascadeOnDelete();
            $t->unsignedInteger('number');
            $t->string('type', 20); // defect, change, incident, feedback
            $t->string('title');
            $t->string('area', 80)->nullable();
            $t->foreignId('component_id')->nullable()->constrained('readiness_components')->nullOnDelete();
            $t->string('severity', 20)->nullable(); // s1..s4 (defects, incidents)
            $t->string('priority', 20)->nullable(); // must, should, could (change requests)
            $t->text('description');
            $t->text('steps')->nullable();
            $t->text('expected')->nullable();
            $t->text('actual')->nullable();
            $t->string('app_version', 40)->nullable();
            $t->string('device')->nullable();
            $t->string('network', 20)->nullable();
            $t->string('trip_ref', 80)->nullable();
            $t->string('provider_ref', 120)->nullable();
            $t->timestamp('occurred_at')->nullable();
            $t->text('impact')->nullable();
            $t->text('root_cause')->nullable();
            $t->text('actions_taken')->nullable();
            $t->text('prevention')->nullable();
            $t->json('evidence')->nullable();
            $t->string('status', 30)->default('open');
            $t->foreignId('reported_by')->constrained('users')->cascadeOnDelete();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('test_task_id')->nullable()->constrained('readiness_test_tasks')->nullOnDelete();
            $t->timestamp('due_at')->nullable();
            $t->text('resolution')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->unique(['programme_id', 'number']);
            $t->index(['programme_id', 'type', 'status']);
        });

        Schema::create('readiness_report_updates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('report_id')->constrained('readiness_reports')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('from_status', 30)->nullable();
            $t->string('to_status', 30)->nullable();
            $t->text('body')->nullable();
            $t->timestamps();
        });

        Schema::create('readiness_test_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('task_id')->constrained('readiness_test_tasks')->cascadeOnDelete();
            $t->foreignId('member_id')->constrained('readiness_members')->cascadeOnDelete();
            $t->string('result', 20); // pass, fail, blocked
            $t->string('device')->nullable();
            $t->string('network', 20)->nullable(); // good, weak, lost
            $t->text('note')->nullable();
            $t->json('answers')->nullable(); // survey answers
            $t->string('evidence_path')->nullable();
            $t->foreignId('report_id')->nullable()->constrained('readiness_reports')->nullOnDelete();
            $t->date('ran_on');
            $t->timestamps();
            $t->index(['member_id', 'ran_on']);
        });

        Schema::create('readiness_test_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('programme_id')->constrained('readiness_programmes')->cascadeOnDelete();
            $t->foreignId('member_id')->constrained('readiness_members')->cascadeOnDelete();
            $t->foreignId('app_id')->nullable()->constrained('readiness_test_apps')->nullOnDelete();
            $t->foreignId('run_id')->nullable()->constrained('readiness_test_runs')->nullOnDelete();
            $t->string('trip_ref', 80)->nullable();
            $t->string('provider_ref', 120)->nullable();
            $t->unsignedInteger('amount');
            $t->unsignedInteger('fee')->nullable();
            $t->string('payer_phone', 30)->nullable();
            $t->date('paid_on');
            $t->string('refund_status', 20)->default('pending'); // pending, refunded, not_needed
            $t->string('refund_ref', 120)->nullable();
            $t->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('refunded_at')->nullable();
            $t->text('note')->nullable();
            $t->timestamps();
        });

        Schema::create('readiness_signoffs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('programme_id')->constrained('readiness_programmes')->cascadeOnDelete();
            $t->string('party', 20); // client, provider
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('signer_name');
            $t->string('signer_title')->nullable();
            $t->string('organisation');
            $t->text('statement');
            $t->text('exceptions')->nullable();
            $t->json('snapshot');
            $t->string('ip', 45)->nullable();
            $t->timestamp('signed_at');
            $t->timestamps();
            $t->unique(['programme_id', 'party']);
        });

        if (class_exists(\Spatie\Permission\Models\Role::class) && Schema::hasTable('roles')) {
            \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'client', 'guard_name' => 'web']);
        }
    }

    public function down(): void
    {
        foreach (['readiness_signoffs', 'readiness_test_payments', 'readiness_test_runs', 'readiness_report_updates', 'readiness_reports',
            'readiness_app_testers', 'readiness_test_tasks', 'readiness_test_apps', 'readiness_checks', 'readiness_module_progress',
            'readiness_members', 'readiness_milestones', 'readiness_components', 'readiness_checklist_items', 'readiness_questions', 'readiness_modules', 'readiness_roles', 'readiness_programmes'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
