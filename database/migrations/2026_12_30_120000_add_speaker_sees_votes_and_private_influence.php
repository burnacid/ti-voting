<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            // With Hidden Agenda, the Speaker still sees how each player voted once voting ends
            $table->boolean('speaker_sees_votes')->default(false)->after('hidden_agenda');
            // With managed influence, each player only sees their own influence
            $table->boolean('private_influence')->default(false)->after('managed_influence');
        });

        Schema::table('agendas', function (Blueprint $table) {
            // Copied from the game when the agenda is revealed, so changing the setting later never reveals its votes
            $table->boolean('speaker_sees_votes')->default(false)->after('secret_votes');
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['speaker_sees_votes', 'private_influence']);
        });

        Schema::table('agendas', function (Blueprint $table) {
            $table->dropColumn('speaker_sees_votes');
        });
    }
};
