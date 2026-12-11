<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Updates to approved work. A fellow can improve an approved submission and send the new version for
 * review; the approved version and its points stay until a reviewer accepts the update. The previous
 * version is kept on the row, so the history of what was submitted is never lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_submission_updates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('progress_id')->index();
            $table->foreignId('fellow_id')->constrained('users')->cascadeOnDelete();
            $table->json('evidence');
            $table->text('submission_notes')->nullable();
            $table->string('status', 12)->default('pending'); // pending | accepted | declined
            $table->dateTime('submitted_at');
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_notes')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->json('rubric_scores')->nullable();
            $table->unsignedInteger('score_awarded')->nullable();
            $table->unsignedInteger('points_awarded')->nullable();
            // The approved version before this update (kept for history).
            $table->json('previous_evidence')->nullable();
            $table->text('previous_notes')->nullable();
            $table->unsignedInteger('previous_score')->nullable();
            $table->unsignedInteger('previous_points')->nullable();
            $table->text('previous_review_notes')->nullable();
            $table->timestamps();
            $table->index(['status', 'submitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_submission_updates');
    }
};
