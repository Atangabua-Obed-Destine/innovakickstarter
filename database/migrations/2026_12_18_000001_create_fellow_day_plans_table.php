<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each day's Today list as it was given to the fellow, so the next day can say what was missed. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fellow_day_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fellow_id')->constrained('users')->cascadeOnDelete();
            $table->date('day');
            $table->json('tasks'); // [{key, title, done}]
            $table->timestamps();
            $table->unique(['fellow_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fellow_day_plans');
    }
};
