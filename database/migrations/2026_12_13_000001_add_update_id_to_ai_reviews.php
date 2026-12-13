<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_reviews', function (Blueprint $table) {
            // Set when the review is of an update to approved work (curriculum_submission_updates), not of the submission itself.
            $table->uuid('update_id')->nullable()->after('progress_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('ai_reviews', function (Blueprint $table) {
            $table->dropIndex(['update_id']);
            $table->dropColumn('update_id');
        });
    }
};
