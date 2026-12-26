<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A warm-up interview counts whatever its score, so the lesson keeps no score: empty, and every average leaves it out. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fellow_curriculum_progress', fn (Blueprint $t) => $t->integer('score_awarded')->nullable()->default(0)
            ->comment('Final score out of 100 based on rubric evaluation; empty when the lesson has none (warm-up interview)')->change());
    }

    public function down(): void
    {
        \Illuminate\Support\Facades\DB::table('fellow_curriculum_progress')->whereNull('score_awarded')->update(['score_awarded' => 0]);
        Schema::table('fellow_curriculum_progress', fn (Blueprint $t) => $t->integer('score_awarded')->nullable(false)->default(0)
            ->comment('Final score out of 100 based on rubric evaluation')->change());
    }
};
