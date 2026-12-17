<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which pop-ups a fellow has already had: the daily "today" window and each page's guide. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fellow_prompts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fellow_id')->constrained('users')->cascadeOnDelete();
            $table->string('key', 60); // 'today' or 'guide:<page>'
            $table->timestamp('seen_at');
            $table->unique(['fellow_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fellow_prompts');
    }
};
