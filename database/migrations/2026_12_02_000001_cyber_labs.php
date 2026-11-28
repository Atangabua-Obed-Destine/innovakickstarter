<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Browser labs (Cybersecurity first): an activity can open a lab workspace (a simulated
 * terminal scenario or a SQL dataset of logs) and ask lab questions whose answers are checked
 * on the server. Answers are stored only as HMAC hashes (lab_checks), never in plain text.
 * Practice challenges and Detective cases can name the same workspaces.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('track_curriculum_activities', function (Blueprint $table) {
            $table->json('lab')->nullable()->after('api_contract');          // {"type": "terminal"|"sql", "scenario"?: "...", "dataset"?: "..."}
            $table->json('lab_checks')->nullable()->after('lab');            // {"salt": "...", "checks": [{key, label, prompt, normalize, points, answer_hashes}]}
            $table->boolean('lab_required')->default(false)->after('lab_checks');
        });
        Schema::table('practice_challenges', function (Blueprint $table) {
            $table->string('normalize', 30)->nullable()->after('expected_hash'); // answer normalisation for "flag" challenges
            $table->json('workspace')->nullable()->after('normalize');           // {"type": "terminal"|"sql", "scenario"|"dataset": "..."}
        });
        Schema::table('detective_cases', function (Blueprint $table) {
            $table->json('workspace')->nullable()->after('data_note');           // {"dataset"?: "...", "scenario"?: "..."}
        });
    }

    public function down(): void
    {
        Schema::table('track_curriculum_activities', fn (Blueprint $t) => $t->dropColumn(['lab', 'lab_checks', 'lab_required']));
        Schema::table('practice_challenges', fn (Blueprint $t) => $t->dropColumn(['normalize', 'workspace']));
        Schema::table('detective_cases', fn (Blueprint $t) => $t->dropColumn('workspace'));
    }
};
