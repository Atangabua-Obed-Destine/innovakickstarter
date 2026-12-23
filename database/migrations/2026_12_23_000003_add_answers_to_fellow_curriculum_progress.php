<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** What the fellow typed into the questions of the lesson: {"part-2:3": {"text": "...", "rate": 3, "at": "..."}} (App\Support\LessonAnswers). */
    public function up(): void
    {
        Schema::table('fellow_curriculum_progress', fn (Blueprint $table) => $table->json('answers')->nullable());
    }

    public function down(): void
    {
        Schema::table('fellow_curriculum_progress', fn (Blueprint $table) => $table->dropColumn('answers'));
    }
};
