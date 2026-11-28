<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            // Secret part of the read-only spectator link, made when the link is first shown
            $table->string('spectator_token', 40)->nullable()->unique()->after('code');
            // When the Speaker ended the game, which shows the end-game report
            $table->timestamp('ended_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropUnique(['spectator_token']);
            $table->dropColumn(['spectator_token', 'ended_at']);
        });
    }
};
