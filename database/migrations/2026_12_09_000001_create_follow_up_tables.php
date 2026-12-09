<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin follow-up of fellows: private notes with follow-up reminders, pop-up
 * messages the fellow must acknowledge (with read receipts), and a recorded
 * sanctions ladder (warning, progress hold, suspension, removal).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fellow_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fellow_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->date('follow_up_on')->nullable();
            $table->timestamp('follow_up_done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['fellow_id', 'created_at']);
            $table->index(['follow_up_on', 'follow_up_done_at']);
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 20)->default('message'); // message | warning | sanction
            $table->string('audience', 20);                 // fellow | track | cohort | all
            $table->string('audience_id', 40)->nullable();
            $table->string('audience_label', 160)->nullable();
            $table->string('title', 160);
            $table->text('body');
            $table->string('action_url', 500)->nullable();
            $table->string('action_label', 60)->nullable();
            $table->unsignedInteger('recipients_count')->default(0);
            $table->timestamps();
        });

        Schema::create('announcement_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id')->constrained('announcements')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('seen_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();
            $table->unique(['announcement_id', 'user_id']);
            $table->index(['user_id', 'acknowledged_at']);
        });

        Schema::create('fellow_sanctions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fellow_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('level', 20); // warning | hold | suspension | removal
            $table->text('reason');
            $table->timestamp('ends_at')->nullable();
            $table->foreignId('announcement_id')->nullable()->constrained('announcements')->nullOnDelete();
            $table->timestamp('lifted_at')->nullable();
            $table->foreignId('lifted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('lift_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['fellow_id', 'lifted_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('suspended_until')->nullable()->after('suspension_reason');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('suspended_until'));
        Schema::dropIfExists('fellow_sanctions');
        Schema::dropIfExists('announcement_recipients');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('fellow_notes');
    }
};
