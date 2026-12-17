<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lesson talks: a short spoken conversation about the lesson the fellow is on. Chapter moments keep these columns empty. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('language_speeches', function (Blueprint $table) {
            $table->foreignUuid('curriculum_activity_id')->nullable()->after('track_id')->constrained('track_curriculum_activities')->cascadeOnDelete();
            $table->unsignedBigInteger('parent_id')->nullable()->after('curriculum_activity_id'); // the answer this follow-up belongs to
            $table->unsignedTinyInteger('understanding')->nullable()->after('overall');           // 1-5: is the idea right?
            $table->string('focus', 24)->nullable()->after('understanding');                      // the part they were asked to work on
            $table->index(['fellow_id', 'curriculum_activity_id']);
        });
    }

    public function down(): void
    {
        Schema::table('language_speeches', function (Blueprint $table) {
            $table->dropForeign(['curriculum_activity_id']);
            $table->dropIndex(['fellow_id', 'curriculum_activity_id']);
            $table->dropColumn(['curriculum_activity_id', 'parent_id', 'understanding', 'focus']);
        });
    }
};
