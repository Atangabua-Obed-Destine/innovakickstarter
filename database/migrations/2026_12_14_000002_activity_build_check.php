<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Automatic project check for activities that are not deployed APIs, such as Unity games:
 * {"kind":"unity","unity_version":"6000.3.30f1","tests":true,"credits":true,"itch":true}.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('track_curriculum_activities', function (Blueprint $table) {
            $table->json('build_check')->nullable()->after('api_contract');
        });
    }

    public function down(): void
    {
        Schema::table('track_curriculum_activities', fn (Blueprint $t) => $t->dropColumn('build_check'));
    }
};
