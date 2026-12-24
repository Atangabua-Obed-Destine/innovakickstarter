<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What somebody has put away in the activity bubble: for good (until is empty) or until a moment. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bubble_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('key', 80); // 'help:12', 'fix:<progress id>', 'hello'
            $table->timestamp('until')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bubble_marks');
    }
};
