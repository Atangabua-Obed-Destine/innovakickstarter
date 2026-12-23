<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The fellow's choice for the portal: dark, light, or auto (follow the device). Null: the usual one (App\Support\Portal::DEFAULT_LOOK). */
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('look', 8)->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('look'));
    }
};
