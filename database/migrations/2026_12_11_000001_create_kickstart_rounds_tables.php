<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IKS Kickstart Rounds: timed, ranked monthly rounds per track (Code Jam style).
 * Each fellow downloads their own input, runs their code on their own machine and uploads
 * the output plus their source code before the timer ends. Inputs and expected outputs
 * are generated privately and imported; nothing that solves a problem lives in the repo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kickstart_rounds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('track_id')->index();
            $table->string('slug')->unique();
            $table->unsignedInteger('number')->default(1);
            $table->string('title');
            $table->text('intro')->nullable();
            $table->dateTime('starts_at');
            $table->unsignedInteger('duration_minutes')->default(180);
            $table->unsignedTinyInteger('rookie_max_chapter')->default(5);
            $table->dateTime('published_at')->nullable();
            $table->dateTime('finalized_at')->nullable();
            $table->timestamps();
        });

        Schema::create('kickstart_problems', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('round_id')->index();
            $table->string('letter', 2);
            $table->string('title');
            $table->longText('statement');
            $table->text('sample_input')->nullable();
            $table->text('sample_output')->nullable();
            $table->string('input_extension', 10)->default('txt');
            $table->longText('analysis')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['round_id', 'letter']);
        });

        Schema::create('kickstart_test_sets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('problem_id')->index();
            $table->string('kind', 10); // small | large
            $table->unsignedInteger('points');
            $table->unsignedInteger('minutes');
            $table->decimal('tolerance', 12, 6)->nullable(); // null: exact tokens; else numbers may differ by this much
            $table->timestamps();
            $table->unique(['problem_id', 'kind']);
        });

        Schema::create('kickstart_inputs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('test_set_id')->index();
            $table->unsignedInteger('variant');
            $table->string('path');
            $table->text('expected'); // encrypted
            $table->timestamps();
            $table->unique(['test_set_id', 'variant']);
        });

        Schema::create('kickstart_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('round_id')->index();
            $table->unsignedBigInteger('fellow_id')->index();
            $table->string('division', 10); // rookie | open
            $table->unsignedTinyInteger('chapter_at_entry')->nullable();
            $table->dateTime('pledged_at');
            $table->unsignedInteger('score')->default(0);
            $table->unsignedInteger('penalty_seconds')->default(0);
            $table->unsignedInteger('rank')->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->text('verification_note')->nullable();
            $table->dateTime('disqualified_at')->nullable();
            $table->text('disqualified_reason')->nullable();
            $table->timestamps();
            $table->unique(['round_id', 'fellow_id']);
        });

        Schema::create('kickstart_attempts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('entry_id')->index();
            $table->uuid('test_set_id')->index();
            $table->uuid('input_id');
            $table->boolean('is_practice')->default(false);
            $table->dateTime('downloaded_at');
            $table->dateTime('deadline_at');
            $table->dateTime('submitted_at')->nullable();
            $table->string('status', 12)->default('open'); // open | correct | wrong | expired
            $table->longText('output')->nullable();
            $table->string('source_path')->nullable();
            $table->string('source_name')->nullable();
            $table->decimal('similarity', 5, 2)->nullable();
            $table->uuid('similar_to_attempt_id')->nullable();
            $table->timestamps();
            $table->index(['entry_id', 'test_set_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kickstart_attempts');
        Schema::dropIfExists('kickstart_entries');
        Schema::dropIfExists('kickstart_inputs');
        Schema::dropIfExists('kickstart_test_sets');
        Schema::dropIfExists('kickstart_problems');
        Schema::dropIfExists('kickstart_rounds');
    }
};
