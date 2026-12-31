<?php

use App\Events\TriggerRefresh;
use App\Livewire\GameDashboard;
use App\Livewire\JoinGameForm;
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
function spectatedGame(array $attributes = []): array
{
    $game = Game::create(array_merge(['code' => Game::generateCode(), 'name' => 'Watched Game', 'status' => 'waiting'], $attributes));

    $players = collect(['Alice', 'Bob', 'Carol'])->map(fn ($name, $index) => Player::create([
        'game_id' => $game->id,
        'name' => $name,
        'session_token' => Player::generateSessionToken(),
        'is_speaker' => $index === 0,
    ]));
    $game->update(['speaker_id' => $players[0]->id]);

    return [$game->fresh(), ...$players];
}

function spectatedAgenda(Game $game, array $attributes = []): Agenda
{
    return Agenda::create(array_merge([
        'game_id' => $game->id,
        'title' => 'Mutiny',
        'description' => 'Test',
        'type' => 'directive',
        'options' => ['For', 'Against', 'Abstain'],
        'status' => 'voting',
        'secret_votes' => true,
        'voting_started_at' => now(),
    ], $attributes));
}

function castVote(Agenda $agenda, Player $player, string $option, int $influence): void
{
    Vote::create(['agenda_id' => $agenda->id, 'player_id' => $player->id, 'option' => $option, 'influence_spent' => $influence]);
}

test('the spectator link opens a read-only view of the game', function () {
    [$game] = spectatedGame();

    $this->get($game->spectateUrl())
        ->assertOk()
        ->assertSee('Watched Game')
        ->assertSee('Spectating')
        ->assertSee('noindex', false)
        ->assertDontSee('Create New Agenda')
        ->assertDontSee($game->code);
});

test('a wrong or replaced spectator token is not found', function () {
    [$game, $alice] = spectatedGame();
    $oldUrl = $game->spectateUrl();

    $this->get(route('game.spectate', str_repeat('a', 40)))->assertNotFound();
    $this->get(route('game.spectate', 'short'))->assertNotFound();

    Livewire::test(GameDashboard::class, ['game' => $game, 'player' => $alice])->call('regenerateSpectatorLink');

    $this->get($oldUrl)->assertNotFound();
    $this->get($game->fresh()->spectateUrl())->assertOk();
});

test('only the Speaker can replace the spectator link', function () {
    [$game, , $bob] = spectatedGame();
    $token = $game->spectatorToken();

    Livewire::test(GameDashboard::class, ['game' => $game, 'player' => $bob])->call('regenerateSpectatorLink');

    expect($game->fresh()->spectator_token)->toBe($token);
});

test('the game code alone does not give the spectator link', function () {
    [$game] = spectatedGame();

    expect($game->spectatorToken())->toHaveLength(40)->not->toContain($game->code);
});

test('spectators see who voted but not how on a secret agenda', function () {
    [$game, , $bob] = spectatedGame();
    $agenda = spectatedAgenda($game, ['options' => ['Plenty', 'Scarcity', 'Abstain']]);
    castVote($agenda, $bob, 'Scarcity', 4);

    Livewire::test(SpectatorDashboard::class, ['game' => $game])
        ->assertSee('1 / 3 players voted')
        ->assertSee('Voted')
        ->assertDontSee('title="Voted Scarcity"', false);
});

test('spectators see how each player voted when votes are open', function () {
    [$game, , $bob] = spectatedGame();
    $agenda = spectatedAgenda($game, ['secret_votes' => false]);
    castVote($agenda, $bob, 'Against', 4);

    Livewire::test(SpectatorDashboard::class, ['game' => $game])
        ->assertSee('title="Voted Against with 4 influence"', false);
});

test('spectators see the outcome of a finished vote, also when results are not shown to players', function () {
    [$game, $alice, $bob, $carol] = spectatedGame(['show_results' => false]);
    $agenda = spectatedAgenda($game, ['title' => 'Mutiny', 'options' => ['Plenty', 'Scarcity', 'Abstain']]);
    castVote($agenda, $bob, 'Scarcity', 4);
    castVote($agenda, $carol, 'Plenty', 1);
    $agenda->update(['status' => 'completed', 'voting_ended_at' => now()->subMinute()]);

    // Players wait for the Speaker to announce it
    Livewire::test(GameDashboard::class, ['game' => $game, 'player' => $bob])->assertDontSee('Voting Results');

    Livewire::test(SpectatorDashboard::class, ['game' => $game])
        ->assertSee('Voting Results')
        ->assertSee('Scarcity wins')
        // Totals only, the secret votes stay secret
        ->assertDontSee('title="Voted Scarcity"', false);

    // Once the next agenda is revealed, the earlier outcome stays listed
    spectatedAgenda($game, ['title' => 'Arms Reduction']);

    Livewire::test(SpectatorDashboard::class, ['game' => $game])
        ->assertSee('Earlier agendas')
        ->assertSeeInOrder(['Mutiny', 'Scarcity'])
        ->assertDontSee('Voting Results');
});

test('the spectator view has no actions that change the game', function () {
    [$game] = spectatedGame();

    $component = new ReflectionClass(SpectatorDashboard::class);
    $actions = collect($component->getMethods(ReflectionMethod::IS_PUBLIC))
        ->filter(fn ($method) => $method->class === SpectatorDashboard::class)
        ->pluck('name')
        ->sort()
        ->values()
        ->all();

    expect($actions)->toBe(['mount', 'refreshData', 'render']);

    Livewire::test(SpectatorDashboard::class, ['game' => $game])
        ->call('endGame');
})->throws(\Livewire\Exceptions\MethodNotFoundException::class);

test('only the Speaker can end the game, and not while an agenda is open', function () {
    [$game, $alice, $bob] = spectatedGame();

    Livewire::test(GameDashboard::class, ['game' => $game, 'player' => $bob])->call('endGame');
    expect($game->fresh()->isEnded())->toBeFalse();

    $agenda = spectatedAgenda($game);
    Livewire::test(GameDashboard::class, ['game' => $game, 'player' => $alice])->call('endGame');
    expect($game->fresh()->isEnded())->toBeFalse();

    $agenda->update(['status' => 'completed', 'voting_ended_at' => now()]);
    Livewire::test(GameDashboard::class, ['game' => $game->fresh(), 'player' => $alice])->call('endGame');

    expect($game->fresh())
        ->isEnded()->toBeTrue()
        ->ended_at->not->toBeNull();
});

test('an ended game cannot be played until the Speaker reopens it', function () {
    [$game, $alice, $bob] = spectatedGame(['status' => 'completed', 'ended_at' => now()]);

    Livewire::test(GameDashboard::class, ['game' => $game, 'player' => $alice])
        ->set('newAgendaTitle', 'Mutiny')
        ->set('newAgendaDescription', 'Test')
        ->set('newAgendaCardType', 'directive')
        ->call('createAgenda');
    expect($game->agendas()->count())->toBe(0);

    // An agenda left open, e.g. from before the game ended, cannot be voted on
    $agenda = spectatedAgenda($game);
    Livewire::test(GameDashboard::class, ['game' => $game, 'player' => $bob])
        ->set('selectedOption', 'For')
        ->set('influenceSpent', 2)
        ->call('submitVote');
    expect($agenda->votes()->count())->toBe(0);

    Livewire::test(JoinGameForm::class, ['gameCode' => $game->code])
        ->set('playerName', 'Dave')
        ->call('joinGame')
        ->assertHasErrors('gameCode');
    expect($game->players()->count())->toBe(3);

    Livewire::test(JoinGameForm::class, ['gameCode' => $game->code, 'rejoin' => true])
        ->set('playerName', 'Bob')
        ->call('requestRejoin')
        ->assertHasErrors('playerName');
    expect($bob->fresh()->rejoin_request_token)->toBeNull();

    Livewire::test(GameDashboard::class, ['game' => $game, 'player' => $bob])->call('reopenGame');
    expect($game->fresh()->isEnded())->toBeTrue();

    Livewire::test(GameDashboard::class, ['game' => $game, 'player' => $alice])->call('reopenGame');
    expect($game->fresh())
        ->isEnded()->toBeFalse()
        ->ended_at->toBeNull();
});

test('the summary counts influence, winning votes and predictions per player', function () {
    [$game, $alice, $bob, $carol] = spectatedGame();

    // Open agenda: For wins 6 to 3
    $first = spectatedAgenda($game, ['title' => 'Minister of War', 'type' => 'law', 'secret_votes' => false, 'speaker_id' => $alice->id]);
    castVote($first, $alice, 'For', 2);
    castVote($first, $bob, 'For', 4);
    castVote($first, $carol, 'Against', 3);
    $first->update(['status' => 'completed', 'voting_ended_at' => now()->subMinutes(30)]);

    // Secret agenda: Against wins 5 to 4, Carol predicted Against, Alice abstained
    $second = spectatedAgenda($game, ['title' => 'Arms Reduction', 'speaker_id' => $alice->id]);
    Prediction::create(['agenda_id' => $second->id, 'player_id' => $carol->id, 'source' => array_key_first(Prediction::SOURCES), 'option' => 'Against']);
    castVote($second, $alice, 'Abstain', 0);
    castVote($second, $bob, 'For', 4);
    $second->update(['status' => 'completed', 'voting_ended_at' => now()]);
    castVote($second, $carol, 'Against', 5);

    $summary = $game->summary();
    $rows = $summary->players->keyBy(fn ($row) => $row['player']->name);

    expect($summary->agendas->pluck('agenda.title')->all())->toBe(['Minister of War', 'Arms Reduction'])
        ->and($summary->agendas->pluck('outcome')->all())->toBe(['For', 'Against'])
        ->and($rows['Bob'])->influence->toBe(8)->withOutcome->toBe(1)->voted->toBe(2)->biggestVote->toBe(4)
        ->and($rows['Alice'])->influence->toBe(2)->abstained->toBe(1)->speakerFor->toBe(2)
        ->and($rows['Carol'])->influence->toBe(8)->withOutcome->toBe(1)->predictionsCorrect->toBe(1)->predictionsWrong->toBe(0)
        ->and($summary->highlights['biggestVote'])->influence->toBe(5)
        ->and($summary->highlights['closest'])->agenda->toBe('Arms Reduction')->margin->toBe(1)
        ->and($summary->highlights['lawsPassed'])->toBe([['agenda' => 'Minister of War', 'outcome' => 'For']])
        ->and($summary->highlights['totalInfluence'])->toBe(18);
});

test('secret votes are only shown in the report once the game ended', function () {
    [$game, $alice, $bob] = spectatedGame(['show_results' => true]);
    $agenda = spectatedAgenda($game, ['title' => 'Arms Reduction', 'options' => ['Plenty', 'Scarcity', 'Abstain']]);
    castVote($agenda, $bob, 'Scarcity', 4);
    $agenda->update(['status' => 'completed', 'voting_ended_at' => now()]);

    // Before the end only the totals are shown, to players and spectators
    Livewire::test(GameDashboard::class, ['game' => $game, 'player' => $alice])
        ->assertDontSee('End-game report');
    Livewire::test(SpectatorDashboard::class, ['game' => $game])
        ->assertSee('Scarcity')
        ->assertDontSee('secret during the game');

    Livewire::test(GameDashboard::class, ['game' => $game, 'player' => $alice])->call('endGame');
    $game = $game->fresh();

    Livewire::test(GameDashboard::class, ['game' => $game, 'player' => $bob])
        ->assertSee('End-game report')
        ->assertSee('secret during the game')
        ->assertDontSee('Create New Agenda');

    $this->get($game->spectateUrl())
        ->assertOk()
        ->assertSee('End-game report')
        ->assertSeeInOrder(['Bob', 'Scarcity']);
});

test('the report shows each full agenda card and what its outcome did', function () {
    [$game, $alice, $bob] = spectatedGame(['status' => 'completed', 'ended_at' => now()]);
    $agenda = spectatedAgenda($game, [
        'title' => 'Economic Equality',
        'description' => "FOR : Each player returns all of their trade goods to the supply.\nAGAINST : Each player gains 5 trade goods.",
    ]);
    castVote($agenda, $bob, 'Against', 3);
    $agenda->update(['status' => 'completed', 'voting_ended_at' => now()]);

    Livewire::test(GameDashboard::class, ['game' => $game, 'player' => $alice])
        ->assertSee('agenda-card-title', false)
        ->assertSee('Each player returns all of their trade goods to the supply.')
        ->assertSeeInOrder(['Resolved', 'Against', 'Each player gains 5 trade goods.']);
});
