<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Guided workshops: which one a lesson has (database/data/workshops/{key}.json), and how far each fellow is in it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('track_curriculum_activities', fn (Blueprint $table) => $table->string('workshop', 60)->nullable());
        Schema::create('workshop_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fellow_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('curriculum_activity_id')->constrained('track_curriculum_activities')->cascadeOnDelete();
            $table->unsignedSmallInteger('round')->default(1); // "Do it again from the start" begins a new one
            $table->string('at', 40)->nullable(); // the step they are on
            $table->json('done'); // keys of the finished steps
            $table->text('code')->nullable();
            $table->json('tries')->nullable(); // {"list": {"wrong": 2, "shown": true}}
            $table->json('game')->nullable(); // {"found": 5, "of": 6, "seconds": 48, "missed": ["link"]}
            $table->timestamp('finished_at')->nullable(); // the first time every step was done
            $table->timestamps();
            $table->unique(['fellow_id', 'curriculum_activity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workshop_runs');
        Schema::table('track_curriculum_activities', fn (Blueprint $table) => $table->dropColumn('workshop'));
    }
};
