<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Professional language: key-word questions (answers stay in the database, the
 * source file is private), each fellow's progress per word, chapter key-word
 * checks, and spoken workplace moments rated on the communication standard.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('language_questions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('track_id')->constrained('tracks')->cascadeOnDelete();
            $table->string('key', 40);
            $table->unsignedTinyInteger('chapter');
            $table->string('term_key', 80);
            $table->string('type', 12);
            $table->text('question');
            $table->json('options');
            $table->unsignedTinyInteger('answer_index');
            $table->text('explanation')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['track_id', 'key']);
            $table->index(['track_id', 'chapter']);
            $table->index(['track_id', 'term_key']);
        });

        Schema::create('language_words', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fellow_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('track_id')->constrained('tracks')->cascadeOnDelete();
            $table->string('term_key', 80);
            $table->unsignedTinyInteger('box')->default(0);
            $table->date('due_on')->nullable();
            $table->unsignedSmallInteger('times_right')->default(0);
            $table->unsignedSmallInteger('times_wrong')->default(0);
            $table->unsignedSmallInteger('right_days')->default(0);
            $table->date('last_right_on')->nullable();
            $table->date('last_practised_on')->nullable();
            $table->boolean('last_correct')->nullable();
            $table->unsignedSmallInteger('used_count')->default(0);
            $table->timestamp('owned_at')->nullable();
            $table->timestamps();
            $table->unique(['fellow_id', 'track_id', 'term_key']);
            $table->index(['fellow_id', 'track_id', 'due_on']);
        });

        Schema::create('language_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fellow_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('track_id')->constrained('tracks')->cascadeOnDelete();
            $table->unsignedTinyInteger('chapter');
            $table->json('question_ids');
            $table->json('answers')->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->unsignedTinyInteger('total');
            $table->boolean('passed')->default(false);
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['fellow_id', 'track_id', 'chapter']);
        });

        Schema::create('language_speeches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fellow_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('track_id')->constrained('tracks')->cascadeOnDelete();
            $table->unsignedTinyInteger('chapter');
            $table->string('moment_key', 40);
            $table->string('mode', 8);
            $table->text('transcript');
            $table->decimal('duration_seconds', 6, 1)->nullable();
            $table->unsignedSmallInteger('words')->default(0);
            $table->unsignedSmallInteger('wpm')->nullable();
            $table->unsignedSmallInteger('fillers')->default(0);
            $table->json('scores');
            $table->decimal('overall', 3, 2);
            $table->json('feedback')->nullable();
            $table->json('terms_used')->nullable();
            $table->string('model', 80)->nullable();
            $table->timestamps();
            $table->index(['fellow_id', 'track_id', 'chapter']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('language_speeches');
        Schema::dropIfExists('language_checks');
        Schema::dropIfExists('language_words');
        Schema::dropIfExists('language_questions');
    }
};
