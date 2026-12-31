<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            // While influence is hidden, the others still see the most a player could vote with this agenda phase
            $table->boolean('show_max_influence')->default(true)->after('private_influence');
        });

        Schema::table('players', function (Blueprint $table) {
            // Taken from the influence by votes this agenda phase. Together they are what the player started with
            $table->unsignedSmallInteger('phase_influence_spent')->default(0)->after('influence');
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('show_max_influence');
        });

        Schema::table('players', function (Blueprint $table) {
            $table->dropColumn('phase_influence_spent');
        });
    }
};
