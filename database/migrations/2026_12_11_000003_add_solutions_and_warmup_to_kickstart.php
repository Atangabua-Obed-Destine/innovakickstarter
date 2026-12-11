<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kickstart_problems', function (Blueprint $table) {
            $table->longText('solution')->nullable()->after('analysis');      // reference program (admins; fellows after the round)
            $table->string('solution_file', 40)->nullable()->after('solution'); // e.g. A.py, A.js
        });
        Schema::table('kickstart_rounds', function (Blueprint $table) {
            $table->boolean('is_warmup')->default(false)->after('number'); // always-open practice round: never ranked
        });
    }

    public function down(): void
    {
        Schema::table('kickstart_problems', fn (Blueprint $table) => $table->dropColumn(['solution', 'solution_file']));
        Schema::table('kickstart_rounds', fn (Blueprint $table) => $table->dropColumn('is_warmup'));
    }
};
