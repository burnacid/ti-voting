<?php

use App\Events\TriggerRefresh;
use App\Livewire\GameDashboard;
use App\Livewire\SpectatorDashboard;
use App\Models\Agenda;
use App\Models\Game;
use App\Models\Player;
use App\Models\Prediction;
use App\Models\Vote;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

beforeEach(function () {
    Event::fake([TriggerRefresh::class]);
});

// Game with a Speaker (Alice) and two other players (Bob, Carol)
function chimeGame(array $attributes = []): array
{
    $game = Game::create(array_merge(['code' => Game::generateCode(), 'name' => 'Chime Game', 'status' => 'waiting'], $attributes));

    $players = collect(['Alice', 'Bob', 'Carol'])->map(fn ($name, $index) => Player::create([
        'game_id' => $game->id,
        'name' => $name,
        'session_token' => Player::generateSessionToken(),
        'is_speaker' => $index === 0,
        'influence' => 5,
    ]));
    $game->update(['speaker_id' => $players[0]->id]);

    return [$game->fresh(), ...$players];
}

function chimeAgenda(Game $game, array $attributes = []): Agenda
{
    return Agenda::create(array_merge([
        'game_id' => $game->id,
        'title' => 'Mutiny',
        'description' => 'Test',
        'type' => 'directive',
        'options' => ['For', 'Against', 'Abstain'],
        'status' => 'voting',
        'voting_started_at' => now(),
    ], $attributes));
}

function attentionOf(Game $game, Player $player): array
{
    return Livewire::test(GameDashboard::class, ['game' => $game, 'player' => $player])->viewData('attention');
}

test('nothing needs attention without an agenda', function () {
    [$game, $alice, $bob] = chimeGame();

    expect(attentionOf($game, $alice))->toBe([])
        ->and(attentionOf($game, $bob))->toBe([]);
});

test('a player who can vote is asked to vote until they did', function () {
    [$game, , $bob] = chimeGame();
    $agenda = chimeAgenda($game);

    expect(attentionOf($game, $bob))->toBe(['vote:'.$agenda->id]);

    Vote::create(['agenda_id' => $agenda->id, 'player_id' => $bob->id, 'option' => 'For', 'influence_spent' => 2]);

    expect(attentionOf($game, $bob))->toBe([]);
});

test('no vote is asked while the Speaker checks for action cards', function () {
    [$game, , $bob] = chimeGame();
    chimeAgenda($game, ['reveal_step' => Agenda::STEP_WHEN_REVEALED, 'voting_started_at' => null]);

    expect(attentionOf($game, $bob))->toBe([]);
});

test('a blocked player or one who predicted is not asked to vote', function () {
    [$game, , $bob, $carol] = chimeGame();
    $agenda = chimeAgenda($game, ['blocked_player_ids' => [$bob->id]]);
    Prediction::create(['agenda_id' => $agenda->id, 'player_id' => $carol->id, 'source' => 'leadership_rider', 'option' => 'For']);

    expect(attentionOf($game, $bob))->toBe([])
        ->and(attentionOf($game, $carol))->toBe([]);
});

test('the Speaker is asked to break a tie', function () {
    [$game, $alice, $bob, $carol] = chimeGame();
    $agenda = chimeAgenda($game, ['status' => 'completed', 'voting_ended_at' => now()]);
    Vote::create(['agenda_id' => $agenda->id, 'player_id' => $bob->id, 'option' => 'For', 'influence_spent' => 2]);
    Vote::create(['agenda_id' => $agenda->id, 'player_id' => $carol->id, 'option' => 'Against', 'influence_spent' => 2]);

    expect(attentionOf($game, $alice))->toBe(['tie:'.$agenda->id])
        ->and(attentionOf($game, $bob))->toBe([]);

    $agenda->update(['tiebreak_option' => 'For']);

    expect(attentionOf($game, $alice))->toBe([]);
});

test('players are asked for their influence when the agenda phase starts', function () {
    [$game, , $bob] = chimeGame(['managed_influence' => true]);
    $game->update(['agenda_phase_started_at' => now()]);
    $bob->update(['influence' => null]);

    expect(attentionOf($game->fresh(), $bob))->toBe(['influence:'.$game->agenda_phase_started_at->timestamp]);
});

test('other players are asked to confirm a rejoin request', function () {
    [$game, $alice, $bob] = chimeGame();
    $bob->update(['rejoin_request_token' => 'token', 'rejoin_requested_at' => now()->addSecond()]);

    expect(attentionOf($game, $alice))->toBe(['rejoin:'.$bob->id.':'.$bob->rejoin_requested_at->timestamp]);
});

test('nothing needs attention once the game ended', function () {
    [$game, , $bob] = chimeGame(['status' => 'completed', 'ended_at' => now()]);
    chimeAgenda($game);

    expect(attentionOf($game, $bob))->toBe([]);
});

test('spectators are told when a new agenda is revealed', function () {
    [$game] = chimeGame();
    $spectator = fn () => Livewire::test(SpectatorDashboard::class, ['game' => $game->fresh()])->viewData('attention');

    expect($spectator())->toBe([]);

    $agenda = chimeAgenda($game, ['reveal_step' => Agenda::STEP_WHEN_REVEALED, 'voting_started_at' => null]);

    expect($spectator())->toBe(['agenda:'.$agenda->id]);

    $agenda->update(['status' => 'completed', 'reveal_step' => null, 'voting_ended_at' => now()]);

    expect($spectator())->toBe([]);
});

test('the spectator page has a sound button', function () {
    [$game, $alice] = chimeGame();

    $this->get($game->spectateUrl())->assertOk()->assertSee('Sound on');
});
