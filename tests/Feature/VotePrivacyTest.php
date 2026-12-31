<?php

use App\Events\TriggerRefresh;
use App\Livewire\GameDashboard;
use App\Livewire\PlayerInfluence;
use App\Livewire\SpectatorDashboard;
use App\Models\Agenda;
use App\Models\Game;
use App\Models\Player;
use App\Models\Vote;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

beforeEach(function () {
    Event::fake([TriggerRefresh::class]);
});

// Game with a Speaker (Alice) and two other players (Bob, Carol)
function privacyGame(array $attributes = []): array
{
    $game = Game::create(array_merge(['code' => Game::generateCode(), 'name' => 'Private Game', 'status' => 'waiting'], $attributes));

    $players = collect(['Alice', 'Bob', 'Carol'])->map(fn ($name, $index) => Player::create([
        'game_id' => $game->id,
        'name' => $name,
        'session_token' => Player::generateSessionToken(),
        'is_speaker' => $index === 0,
    ]));
    $game->update(['speaker_id' => $players[0]->id]);

    return [$game->fresh(), ...$players];
}

// Revealed by the Speaker through the dashboard, so it gets the settings of the game, with voting open
function privacyAgenda(Game $game, Player $speaker): Agenda
{
    privacyDashboard($game, $speaker)
        ->set('newAgendaTitle', 'Test Agenda')
        ->set('newAgendaDescription', 'Test')
        ->set('newAgendaCardType', 'law')
        ->call('createAgenda');

    $agenda = $game->currentAgenda();
    $agenda->update(['reveal_step' => null]);

    return $agenda;
}

function privacyDashboard(Game $game, Player $player)
{
    return Livewire::test(GameDashboard::class, ['game' => $game->fresh(), 'player' => $player->fresh()]);
}

// Bob votes Against with 4, Carol abstains
function privacyVotes(Agenda $agenda, Player $bob, Player $carol): void
{
    Vote::create(['agenda_id' => $agenda->id, 'player_id' => $bob->id, 'option' => 'Against', 'influence_spent' => 4]);
    Vote::create(['agenda_id' => $agenda->id, 'player_id' => $carol->id, 'option' => 'Abstain', 'influence_spent' => 0]);
}

test('only the speaker sees how each player voted, once voting ended', function () {
    [$game, $alice, $bob, $carol] = privacyGame(['show_results' => true]);
    privacyDashboard($game, $alice)->call('toggleSpeakerSeesVotes');
    $agenda = privacyAgenda($game, $alice);

    // Players know before they vote
    privacyDashboard($game, $bob)->assertSee('The Speaker sees how you voted once voting ends');

    // Not while voting is open, as the Speaker votes too
    privacyVotes($agenda, $bob, $carol);
    privacyDashboard($game, $alice)
        ->assertDontSee('influence spent')
        ->assertDontSeeHtml('title="Voted ')
        ->call('endVoting')
        ->assertSee('4 influence spent')
        ->assertSeeHtml('title="Voted Against with 4 influence"')
        ->assertSeeHtml('title="Voted Abstain"');

    // The others see the totals only, also when results are shown to them
    privacyDashboard($game, $carol)
        ->assertSee('Voting Results')
        ->assertDontSee('influence spent')
        ->assertDontSeeHtml('title="Voted ');
    Livewire::test(SpectatorDashboard::class, ['game' => $game->fresh()])
        ->assertSee('Voting Results')
        ->assertDontSee('influence spent')
        ->assertDontSeeHtml('title="Voted ');
});

test('a new speaker does not see the votes of an earlier agenda', function () {
    [$game, $alice, $bob, $carol] = privacyGame(['speaker_sees_votes' => true]);
    $agenda = privacyAgenda($game, $alice);
    privacyVotes($agenda, $bob, $carol);

    privacyDashboard($game, $alice)->call('endVoting')->call('transferSpeaker', $carol->id);

    privacyDashboard($game, $carol)->assertSee('Voting Results')->assertDontSee('influence spent');
    privacyDashboard($game, $alice)->assertDontSee('influence spent');
});

test('showing votes to the speaker never reveals votes that were already cast', function () {
    [$game, $alice, $bob, $carol] = privacyGame();
    $agenda = privacyAgenda($game, $alice);
    privacyDashboard($game, $bob)->assertDontSee('The Speaker sees how you voted');
    privacyVotes($agenda, $bob, $carol);

    privacyDashboard($game, $alice)->call('toggleSpeakerSeesVotes');
    expect($game->fresh()->speaker_sees_votes)->toBeFalse();

    privacyDashboard($game, $alice)->call('endVoting')->call('toggleSpeakerSeesVotes')
        ->assertSee('Voting Results')
        ->assertDontSee('influence spent');
    expect($game->fresh()->speaker_sees_votes)->toBeTrue()
        ->and($agenda->fresh()->speaker_sees_votes)->toBeFalse();
});

test('only the speaker can change who sees votes and influence', function () {
    [$game, , $bob] = privacyGame(['managed_influence' => true]);

    privacyDashboard($game, $bob)->call('toggleSpeakerSeesVotes')->call('togglePrivateInfluence');

    expect($game->fresh())->speaker_sees_votes->toBeFalse()->private_influence->toBeFalse();
});

test('hidden influence is only shown to the player themselves', function () {
    [$game, $alice, $bob] = privacyGame(['managed_influence' => true, 'show_max_influence' => false]);
    privacyDashboard($game, $alice)->call('togglePrivateInfluence')->call('startAgendaPhase');
    $bob->update(['influence' => 87]);
    $game->players()->whereKeyNot($bob->id)->update(['influence' => 5]);
    $agenda = privacyAgenda($game, $alice);

    // The influence hexagon of the player list
    $hex = fn (int $value) => Blade::render('<x-influence-hex :value="$value" />', ['value' => $value]);
    $sees = fn ($component, int $value) => str_contains(preg_replace('/\s+/', ' ', $component->html()), trim(preg_replace('/\s+/', ' ', $hex($value))));

    expect($sees(privacyDashboard($game, $bob), 87))->toBeTrue()
        ->and($sees(privacyDashboard($game, $bob), 5))->toBeFalse()
        ->and($sees(privacyDashboard($game, $alice), 87))->toBeFalse()
        ->and($sees(Livewire::test(SpectatorDashboard::class, ['game' => $game->fresh()]), 87))->toBeFalse();

    privacyDashboard($game, $bob)->set('selectedOption', 'For')->set('influenceSpent', 7)->call('submitVote')->assertHasNoErrors();

    // Bob still sees what is left for the next agenda, nobody else does
    Livewire::test(PlayerInfluence::class, ['game' => $game->fresh(), 'player' => $bob->fresh()])
        ->assertSet('influence', 80)
        ->assertSee('Only you can see it');
    expect($sees(privacyDashboard($game, $bob), 80))->toBeTrue()
        ->and($sees(privacyDashboard($game, $alice), 80))->toBeFalse();

    $agenda->update(['status' => 'completed', 'voting_ended_at' => now()]);
    privacyAgenda($game, $alice);
    privacyDashboard($game, $bob)->assertSee('You have 80 influence available');

    // The same check does find it when influence is not hidden
    $game->fresh()->update(['private_influence' => false]);
    expect($sees(privacyDashboard($game, $alice), 80))->toBeTrue()
        ->and($sees(Livewire::test(SpectatorDashboard::class, ['game' => $game->fresh()]), 80))->toBeTrue();
});

test('hidden influence is cleared before it can be shown again', function (string $toggle) {
    [$game, $alice, $bob] = privacyGame(['managed_influence' => true, 'private_influence' => true, 'agenda_phase_started_at' => now()]);
    $bob->update(['influence' => 6]);

    privacyDashboard($game, $alice)->call($toggle)->assertDispatched('influence-changed');

    expect($bob->fresh()->influence)->toBeNull()
        ->and($game->fresh()->hidesInfluence())->toBeFalse()
        ->and($game->fresh()->agenda_phase_started_at)->toBeNull();
})->with(['togglePrivateInfluence', 'toggleManagedInfluence']);

test('hiding influence cannot be changed while an agenda is open', function () {
    [$game, $alice, $bob] = privacyGame(['managed_influence' => true, 'private_influence' => true]);
    $bob->update(['influence' => 6]);
    privacyAgenda($game, $alice);

    privacyDashboard($game, $alice)->call('togglePrivateInfluence')->call('toggleManagedInfluence');

    expect($game->fresh()->hidesInfluence())->toBeTrue()
        ->and($bob->fresh()->influence)->toBe(6);
});

test('the managed influence warning disappears once influence is hidden', function () {
    [$game, $alice] = privacyGame(['managed_influence' => true]);

    privacyDashboard($game, $alice)
        ->assertSee('hint at who voted for what')
        ->call('togglePrivateInfluence')
        ->assertDontSee('hint at who voted for what');
});

test('everyone is told that the speaker can see the votes', function () {
    $notice = 'The Speaker can see how each player voted';
    $spectator = fn (Game $game) => Livewire::test(SpectatorDashboard::class, ['game' => $game->fresh()]);
    [$game, $alice, $bob] = privacyGame();
    privacyDashboard($game, $bob)->assertDontSee($notice);

    // Between agendas it follows the setting
    privacyDashboard($game, $alice)->call('toggleSpeakerSeesVotes')->assertSee($notice);
    privacyDashboard($game, $bob)->assertSee($notice);
    $spectator($game)->assertSee($notice);

    // Without Hidden Agenda everyone sees the votes
    $game->fresh()->update(['hidden_agenda' => false]);
    privacyDashboard($game, $bob)->assertDontSee($notice);
    $game->fresh()->update(['hidden_agenda' => true]);

    // During an agenda it follows that agenda
    $agenda = privacyAgenda($game, $alice);
    privacyDashboard($game, $bob)->assertSee($notice);
    $agenda->update(['speaker_sees_votes' => false]);
    privacyDashboard($game, $bob)->assertDontSee($notice);

    // The end-game report shows every vote to everyone
    $agenda->update(['status' => 'completed', 'voting_ended_at' => now()]);
    $game->fresh()->update(['status' => 'completed']);
    privacyDashboard($game, $bob)->assertDontSee($notice);
});

test('others keep seeing the maximum influence while the rest is hidden', function () {
    [$game, $alice, $bob] = privacyGame(['managed_influence' => true, 'private_influence' => true]);
    privacyDashboard($game, $alice)->call('startAgendaPhase');
    $game->players()->whereKeyNot($bob->id)->update(['influence' => 5]);
    privacyDashboard($game, $bob)->assertSee('Others see the maximum')->set('phaseInfluence', 87)->call('savePhaseInfluence');

    $max = 'title="Up to 87 influence this agenda phase"';
    $left = 'title="80 influence"';
    $agenda = privacyAgenda($game, $alice);
    privacyDashboard($game, $alice)->assertSeeHtml($max);

    privacyDashboard($game, $bob)->set('selectedOption', 'For')->set('influenceSpent', 7)->call('submitVote')->assertHasNoErrors();

    // Bob sees what is left, the Speaker and spectators the unchanged maximum
    privacyDashboard($game, $bob)->assertSeeHtml($left)->assertDontSeeHtml($max);
    privacyDashboard($game, $alice)->assertSeeHtml($max)->assertDontSeeHtml($left);
    Livewire::test(SpectatorDashboard::class, ['game' => $game->fresh()])->assertSeeHtml($max)->assertDontSeeHtml($left);

    // Clearing and entering the influence that is left does not reveal it
    $agenda->update(['status' => 'completed', 'voting_ended_at' => now()]);
    Livewire::test(PlayerInfluence::class, ['game' => $game->fresh(), 'player' => $bob->fresh()])
        ->set('influence', '')->call('save')->set('influence', 80)->call('save')->assertHasNoErrors();
    privacyDashboard($game, $alice)->assertSeeHtml($max)->assertDontSeeHtml($left);

    // A new agenda phase starts over
    privacyDashboard($game, $alice)->call('startAgendaPhase');
    $bob->fresh()->update(['influence' => 3]);
    expect($bob->fresh()->maxInfluence())->toBe(3);
});

test('the speaker can turn the maximum influence off and on', function () {
    [$game, $alice, $bob] = privacyGame(['managed_influence' => true, 'private_influence' => true, 'agenda_phase_started_at' => now()]);
    $bob->update(['influence' => 87]);
    $max = 'title="Up to 87 influence this agenda phase"';

    privacyDashboard($game, $bob)->call('toggleShowMaxInfluence');
    expect($game->fresh()->show_max_influence)->toBeTrue();

    privacyDashboard($game, $alice)->assertSeeHtml($max)->call('toggleShowMaxInfluence')->assertDontSeeHtml($max);
    expect($game->fresh()->show_max_influence)->toBeFalse()
        ->and($bob->fresh()->influence)->toBe(87);

    // Not during an agenda
    $agenda = privacyAgenda($game, $alice);
    privacyDashboard($game, $alice)->call('toggleShowMaxInfluence');
    expect($game->fresh()->show_max_influence)->toBeFalse();
    $agenda->update(['status' => 'completed', 'voting_ended_at' => now()]);

    // What players entered as visible to only themselves is cleared before the maximum shows
    privacyDashboard($game, $alice)->call('toggleShowMaxInfluence');
    expect($game->fresh()->show_max_influence)->toBeTrue()
        ->and($bob->fresh()->influence)->toBeNull();
});
