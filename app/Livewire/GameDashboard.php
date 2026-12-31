<?php

namespace App\Livewire;

use App\Events\TriggerRefresh;
use App\Livewire\Concerns\SharesGameLogContext;
use App\Services\PlanetService;
use App\Support\PlayerGames;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use App\Models\Game;
use App\Models\Player;
use App\Models\Agenda;
use App\Models\Prediction;
use App\Models\Vote;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class GameDashboard extends Component
{
    use SharesGameLogContext;

    // Planet agenda types and the planet type passed to Game::getPlanets()
    private const PLANET_AGENDA_TYPES = [
        'elect_planet_any' => null,
        'elect_planet_industrial' => 'industrial',
        'elect_planet_cultural' => 'cultural',
        'elect_planet_hazardous' => 'hazardous',
        'elect_planet_non_home' => 'non_home',
    ];

    // Set on mount only, a client cannot switch the component to another game
    #[Locked]
    public Game $game;

    // Limits for the options of a custom agenda
    private const MAX_CUSTOM_OPTIONS = 30;
    private const MAX_OPTION_LENGTH = 100;

    // Kept as an id and loaded on every request, as the Speaker can remove the player mid-game
    #[Locked]
    public string $playerId;
    protected ?Player $player = null;
    public $selectedOption = '';
    // Faction picked in the prompt shown when the game has a Milty draft and this player has no drafted faction yet
    public $chosenFaction = '';
    public $influenceSpent = 0;
    // Asked when the Speaker starts the agenda phase with managed influence
    public $phaseInfluence = '';

    // A prediction made aloud after the agenda is revealed, e.g. with a Rider. The Speaker can record one for another player
    public $predictionSource = '';
    public $predictionOption = '';
    public $predictionPlayerId = '';

    // Speaker-only properties for creating agendas
    public $newAgendaTitle = '';
    public $newAgendaDescription = '';
    public $newAgendaCardType = null; // law or directive when created from a preset agenda
    public $newAgendaElect = null; // Elect value of the preset agenda, e.g. planet or law
    public $newAgendaSource = null; // Deck of the preset agenda, e.g. pok or absol
    public $agendaType = 'for_against';
    public $customOptions = '';
    public $customTileNumbers = '';
    public $showCreateAgenda = false;
    public $speakerViewResults = false;
    public $showAffectedPlayers = false; // Speaker shows who an outcome like 'Each player who voted "For"' applies to
    public $selectedPresetAgenda = ''; // New property for preset agenda selection
    public $availableAgendas = []; // New property to store available agendas

    public function mount(Game $game, Player $player)
    {
        $this->game = $game;
        $this->playerId = $player->id;
        $this->player = $player;
        $this->loadAvailableAgendas();

        // Listen for game-specific channel
        $this->js('window.Echo.channel("games.' . $this->game->id . '").listen("TriggerRefresh", () => {
            Livewire.dispatch("triggerRefresh");
        })');
    }

    public function hydrate()
    {
        $this->player = Player::find($this->playerId);

        if (!$this->player) {
            $this->leaveRemovedGame();
        }
    }

    public function exception($e, $stopPropagation)
    {
        // Actions of a removed player fail on the missing player, they are sent away instead
        if (!$this->player) {
            $stopPropagation();
        }
    }

    private function leaveRemovedGame()
    {
        PlayerGames::forget($this->game->code);
        session()->flash('error', 'You were removed from this game.');
        $this->redirectRoute('join-group', $this->game->code);
    }

    private function loadAvailableAgendas()
    {
        $jsonPath = resource_path('data/agendas.json');
        if (file_exists($jsonPath)) {
            $agendas = json_decode(file_get_contents($jsonPath), true);
            // Absol's Lab agendas replace the official agenda deck
            $this->availableAgendas = collect($agendas)
                ->filter(fn ($agenda) => ($agenda['Absol'] ?? false) === (bool) $this->game->absol_agendas)
                ->sortBy('Name')
                ->values()
                ->all();
        }
    }

    public function updatedSelectedPresetAgenda($value)
    {
        if (empty($value)) {
            return;
        }

        $agenda = collect($this->availableAgendas)->firstWhere('Name', $value);

        if (!$agenda) {
            return;
        }

        // Populate form fields based on selected agenda
        $this->newAgendaTitle = $agenda['Name'];
        $this->newAgendaCardType = strtolower($agenda['Type'] ?? '') ?: null;
        $this->newAgendaDescription = $agenda['Effect'];

        // Determine agenda type based on Elect field
        $electType = strtolower($agenda['Elect'] ?? '');
        $this->newAgendaElect = $electType ?: null;
        $this->newAgendaSource = Agenda::sourceOf($agenda);

        $agendaType = array_search($electType, Agenda::ELECT_BY_AGENDA_TYPE, true) ?: 'for_against';

        if (in_array($electType, ['law', 'secret_objective', 'unit_upgrade'])) {
            // These are special cases that might need custom handling
            $this->agendaType = 'custom';
            $this->customOptions = match ($electType) {
                'law' => 'Law 1, Law 2, Law 3',
                'secret_objective' => 'Secret Objective 1, Secret Objective 2',
                // Only the ones a player owns can be elected, the Speaker removes the others
                'unit_upgrade' => 'Carrier II, Cruiser II, Destroyer II, Dreadnought II, Fighter II, Infantry II, PDS II, Space Dock II, War Sun',
            };
        } elseif (array_key_exists($agendaType, self::PLANET_AGENDA_TYPES) && $this->game->milty_draft_data == null) {
            // Planets come from the Milty draft
            $this->agendaType = 'custom';
        } else {
            $this->agendaType = $agendaType;
        }

        $this->dispatch('flashMessage', [
            'Agenda template loaded. You can modify the details before creating.',
            'success'
        ]);
    }

    public function clearPresetSelection()
    {
        $this->selectedPresetAgenda = '';
        $this->reset(['newAgendaTitle', 'newAgendaDescription', 'newAgendaCardType', 'newAgendaElect', 'newAgendaSource', 'agendaType', 'customOptions', 'customTileNumbers']);
    }

    #[On('triggerRefresh')]
    #[On('miltyUrlUpdated')]
    #[On('influence-saved')]
    public function listenForRefresh(){
        $this->refreshData();
    }

    public function refreshData()
    {
        // Refresh the game and player data from the database
        $this->game = $this->game->fresh();
        $this->player = Player::find($this->playerId);

        if (!$this->player) {
            $this->leaveRemovedGame();
        }
    }

    // Tells a player who is not the Speaker that only the Speaker can do this
    private function requireSpeaker(string $message): bool
    {
        if ($this->player->is_speaker) {
            return true;
        }

        $this->dispatch('flashMessage', [$message, 'error']);

        return false;
    }

    // After the Speaker ended the game nothing can be played until they reopen it
    private function refuseWhenEnded(): bool
    {
        if (!$this->game->isEnded()) {
            return false;
        }

        $this->dispatch('flashMessage', ['This game has ended.', 'error']);

        return true;
    }

    // After a change to the game: every other screen reloads it through the broadcast, this one right away
    private function broadcastChange(): void
    {
        TriggerRefresh::dispatch($this->game);
        $this->refreshData();
    }

    public function toggleCreateAgenda()
    {
        if (!$this->requireSpeaker('Only the Speaker can create agendas.')) {
            return;
        }

        if (!$this->showCreateAgenda && $this->refuseWhenEnded()) {
            return;
        }

        $this->showCreateAgenda = !$this->showCreateAgenda;

        if (!$this->showCreateAgenda) {
            $this->reset(['newAgendaTitle', 'newAgendaDescription', 'newAgendaCardType', 'newAgendaElect', 'newAgendaSource', 'agendaType', 'customOptions', 'customTileNumbers']);
        }
    }

    public function createAgenda()
    {
        if (!$this->requireSpeaker('Only the Speaker can create agendas.') || $this->refuseWhenEnded()) {
            return;
        }

        // Check if there's already an active agenda
        $currentAgenda = $this->game->currentAgenda();
        if ($currentAgenda) {
            $this->dispatch('flashMessage', [
                'There is already an active agenda. Please end the current voting first.',
                'error'
            ]);
            return;
        }

        $this->validate([
            'newAgendaTitle' => 'required|string|max:255',
            'newAgendaDescription' => 'required|string|max:1000',
            'newAgendaCardType' => 'required|in:law,directive',
            'newAgendaSource' => ['nullable', Rule::in(array_keys(Agenda::SOURCE_LABELS))],
            'agendaType' => 'required|in:for_against,elect_player,elect_planet_any,elect_planet_industrial,elect_planet_cultural,elect_planet_hazardous,elect_planet_non_home,custom'
        ]);

        // Determine options based on agenda type
        $options = $this->getAgendaOptions();

        if (empty($options)) {
            $this->dispatch('flashMessage', [
                'Please provide valid options for the agenda: at most ' . self::MAX_CUSTOM_OPTIONS . ', separated by commas, each up to ' . self::MAX_OPTION_LENGTH . ' characters.',
                'error'
            ]);
            return;
        }

        $agenda = Agenda::create([
            'game_id' => $this->game->id,
            // Term Limits looks at how this Speaker voted, even after the token moves
            'speaker_id' => $this->player->id,
            'title' => $this->newAgendaTitle,
            'description' => $this->newAgendaDescription,
            'type' => $this->newAgendaCardType,
            'elect' => $this->resolveAgendaElect(),
            'source' => $this->newAgendaSource,
            // Fixed for this agenda, so switching Hidden Agenda later cannot reveal its votes
            'secret_votes' => $this->game->hidden_agenda,
            'speaker_sees_votes' => $this->game->hidden_agenda && $this->game->speaker_sees_votes,
            'options' => $options,
            'status' => 'voting',
            'reveal_step' => Agenda::STEP_WHEN_REVEALED,
            'voting_started_at' => now(),
        ]);

        Log::info('Agenda revealed', ['agenda' => $agenda->title, 'options' => count($options)]);

        $this->reset(['newAgendaTitle', 'newAgendaDescription', 'newAgendaCardType', 'newAgendaElect', 'newAgendaSource', 'agendaType', 'customOptions', 'showCreateAgenda', 'showAffectedPlayers']);
        $this->dispatch('flashMessage', [
            'New agenda revealed. Ask the players for "When an agenda is revealed" action cards.',
            'success'
        ]);

        TriggerRefresh::dispatch($this->game);

        $this->refreshData();
    }

    private function resolveAgendaElect(): ?string
    {
        // A preset's own Elect value wins, as some (law, strategy card) use custom options
        if (array_key_exists($this->newAgendaElect ?? '', Agenda::ELECT_LABELS)) {
            return $this->newAgendaElect;
        }

        return Agenda::ELECT_BY_AGENDA_TYPE[$this->agendaType] ?? null;
    }

    private function getAgendaOptions(): array
    {
        $options = [];
        $planetService = app(PlanetService::class);
        $customTileNumbers = [];

        // Parse custom tile numbers if provided
        if (!empty($this->customTileNumbers)) {
            $customTileNumbers = array_map('trim', explode(',', $this->customTileNumbers));
            $customTileNumbers = array_filter($customTileNumbers, function($num) {
                return is_numeric($num);
            });
            $customTileNumbers = array_map('intval', $customTileNumbers);
        }

        if (array_key_exists($this->agendaType, self::PLANET_AGENDA_TYPES)) {
            $planets = $this->game->getPlanets(self::PLANET_AGENDA_TYPES[$this->agendaType]);

            // Add planets from custom tile numbers
            if (!empty($customTileNumbers)) {
                foreach ($planetService->getPlanetsByTileNumber($customTileNumbers) as $name => $planet) {
                    $planets[$name] = $planet;
                }
            }

            return [...$planets->pluck('name')->sort()->values(), 'Abstain'];
        }

        switch ($this->agendaType) {
            case 'for_against':
                $options = ['For', 'Against'];
                break;

            case 'elect_player':
                // Get all players in the game as options
                $options = $this->game->players()->pluck('name')->toArray();
                break;

            case 'custom':
                // Comma-separated. Abstain is added below, and an option differing only in case is the same option
                $options = collect(explode(',', (string) $this->customOptions))
                    ->map(fn ($option) => trim($option))
                    ->filter(fn ($option) => $option !== '' && strcasecmp($option, 'Abstain') !== 0)
                    ->unique(fn ($option) => mb_strtolower($option))
                    ->values()
                    ->all();

                if (empty($options) || count($options) > self::MAX_CUSTOM_OPTIONS
                    || collect($options)->contains(fn ($option) => mb_strlen($option) > self::MAX_OPTION_LENGTH)) {
                    return [];
                }
                break;

            default:
                return [];
        }

        // Add Abstain option to all agenda types
        $options[] = 'Abstain';

        return $options;
    }

    public function transferSpeaker($playerId)
    {
        if (!$this->requireSpeaker('Only the Speaker can transfer the Speaker token.')) {
            return;
        }

        $newSpeaker = $this->game->players()->find($playerId);
        if (!$newSpeaker) {
            $this->dispatch('flashMessage', [
                'Player not found.',
                'error'
            ]);
            return;
        }

        if ($newSpeaker->id === $this->player->id) {
            $this->dispatch('flashMessage', [
                'You are already the Speaker.',
                'error'
            ]);
            return;
        }

        try {
            $this->game->setSpeaker($newSpeaker);
            Log::info('Speaker token transferred', ['to' => $newSpeaker->name]);

            $this->dispatch('flashMessage', [
                "Speaker token transferred to {$newSpeaker->name}!",
                'success'
            ]);
            $this->broadcastChange();

        } catch (\Exception $e) {
            report($e);
            $this->dispatch('flashMessage', [
                'Failed to transfer the Speaker token. Please try again.',
                'error'
            ]);
        }
    }

    public function chooseFaction()
    {
        $factions = $this->game->availableFactions($this->player);

        $this->validate(
            ['chosenFaction' => ['required', Rule::in($factions->keys())]],
            ['chosenFaction.required' => 'Choose the faction you drafted.', 'chosenFaction.in' => 'Another player already chose this faction.']
        );

        $this->player->update(['faction' => $this->chosenFaction]);
        Log::info('Faction chosen', ['faction' => $this->chosenFaction]);

        $this->reset('chosenFaction');
        TriggerRefresh::dispatch($this->game);
    }

    // Another player confirms that the person asking to rejoin as this player really is them
    public function approveRejoin($playerId)
    {
        $requested = $this->rejoinRequestToAnswer($playerId);
        if (!$requested) {
            return;
        }

        $requested->update(['rejoin_approved_at' => now()]);
        Log::info('Rejoin approved', ['rejoined' => $requested->name]);

        $this->dispatch('flashMessage', ["{$requested->name} is let back in.", 'success']);
        TriggerRefresh::dispatch($this->game);
    }

    public function declineRejoin($playerId)
    {
        $requested = $this->rejoinRequestToAnswer($playerId);
        if (!$requested) {
            return;
        }

        $requested->clearRejoinRequest();
        Log::info('Rejoin declined', ['rejoined' => $requested->name]);

        TriggerRefresh::dispatch($this->game);
    }

    /**
     * The player whose pending rejoin request this player may answer. Never from the browser that sent the request,
     * and only for players who were in the game before it was made, see Player::canApproveRejoinOf().
     */
    private function rejoinRequestToAnswer($playerId): ?Player
    {
        $requested = $this->game->players()->find($playerId);

        if (!$requested || !$this->player->canApproveRejoinOf($requested) || session('rejoin_request.player') === $requested->id) {
            return null;
        }

        return $requested;
    }

    public function removePlayer($playerId)
    {
        if (!$this->requireSpeaker('Only the Speaker can remove players.')) {
            return;
        }

        $removedPlayer = $this->game->players()->find($playerId);
        if (!$removedPlayer || $removedPlayer->id === $this->player->id) {
            return;
        }

        $this->game->removePlayer($removedPlayer);
        Log::info('Player removed', ['removed' => $removedPlayer->name]);

        $this->dispatch('flashMessage', [
            "{$removedPlayer->name} was removed from the game.",
            'info'
        ]);
        $this->broadcastChange();
    }

    public function toggleVotingBlock($playerId)
    {
        if (!$this->requireSpeaker('Only the Speaker can decide who may vote.')) {
            return;
        }

        // Only while checking "When" and "After" action cards, before anyone can vote
        $currentAgenda = $this->game->currentAgenda();
        if (!$currentAgenda || $currentAgenda->reveal_step === null) {
            return;
        }

        $blockedPlayer = $this->game->players()->find($playerId);
        if (!$blockedPlayer) {
            return;
        }

        $blockedIds = collect($currentAgenda->blocked_player_ids ?? []);

        if ($blockedIds->contains($blockedPlayer->id)) {
            $blockedIds = $blockedIds->reject(fn ($id) => $id === $blockedPlayer->id);
            $message = "{$blockedPlayer->name} can vote on this agenda again.";
            Log::info('Player allowed to vote again', ['target' => $blockedPlayer->name, 'agenda' => $currentAgenda->title]);
        } else {
            $blockedIds->push($blockedPlayer->id);
            $message = "{$blockedPlayer->name} cannot vote on this agenda.";
            Log::info('Player blocked from voting', ['target' => $blockedPlayer->name, 'agenda' => $currentAgenda->title]);
        }

        $currentAgenda->update(['blocked_player_ids' => $blockedIds->values()->all()]);

        $this->dispatch('flashMessage', [$message, 'info']);
        $this->broadcastChange();
    }

    public function makePrediction()
    {
        if ($this->refuseWhenEnded()) {
            return;
        }

        // Only while checking "When" and "After" action cards, before anyone can vote
        $currentAgenda = $this->game->currentAgenda();
        if (!$currentAgenda || $currentAgenda->reveal_step === null) {
            $this->dispatch('flashMessage', [
                'Predictions can only be made before voting opens.',
                'error'
            ]);
            return;
        }

        $this->validate([
            'predictionSource' => ['required', Rule::in(array_keys(Prediction::SOURCES))],
            'predictionOption' => ['required', 'string', Rule::in(array_diff($currentAgenda->options, ['Abstain']))],
        ], [
            'predictionSource.required' => 'Choose the card or ability you predict with.',
            'predictionOption.required' => 'Choose the outcome you predict.',
        ]);

        // The Speaker can record a prediction for another player, everyone else only for themselves
        $predictor = $this->player->is_speaker && $this->predictionPlayerId
            ? $this->game->players()->find($this->predictionPlayerId)
            : $this->player;

        if (!$predictor) {
            return;
        }

        try {
            Prediction::create([
                'agenda_id' => $currentAgenda->id,
                'player_id' => $predictor->id,
                'source' => $this->predictionSource,
                'option' => $this->predictionOption,
            ]);
        } catch (UniqueConstraintViolationException) {
            $this->dispatch('flashMessage', [
                "{$predictor->name} already predicted with this card on this agenda.",
                'error'
            ]);
            return;
        }

        $sourceLabel = Prediction::SOURCES[$this->predictionSource]['label'];
        Log::info('Prediction made', ['agenda' => $currentAgenda->title, 'player' => $predictor->name, 'source' => $sourceLabel, 'option' => $this->predictionOption]);

        $this->dispatch('flashMessage', [
            "{$predictor->name} predicts {$this->predictionOption} with {$sourceLabel}, and cannot vote on this agenda.",
            'success'
        ]);
        $this->reset(['predictionSource', 'predictionOption', 'predictionPlayerId']);

        $this->broadcastChange();
    }

    // A prediction recorded by mistake can be removed by its player or the Speaker, until voting opens
    public function removePrediction($predictionId)
    {
        $currentAgenda = $this->game->currentAgenda();
        if (!$currentAgenda || $currentAgenda->reveal_step === null) {
            return;
        }

        $prediction = $currentAgenda->predictions()->with('player')->find($predictionId);
        if (!$prediction || (!$this->player->is_speaker && $prediction->player_id !== $this->player->id)) {
            return;
        }

        $prediction->delete();
        Log::info('Prediction removed', ['agenda' => $currentAgenda->title, 'player' => $prediction->player->name, 'source' => $prediction->source_label]);

        $this->broadcastChange();
    }

    public function submitVote()
    {
        if ($this->refuseWhenEnded()) {
            return;
        }

        $currentAgenda = $this->game->currentAgenda();

        if (!$currentAgenda) {
            $this->dispatch('flashMessage', [
                'No active agenda to vote on.',
                'error'
            ]);
            return;
        }

        if (!$currentAgenda->isVotingOpen()) {
            $this->dispatch('flashMessage', [
                'Voting has not started yet. The Speaker is still checking for action cards.',
                'error'
            ]);
            return;
        }

        if ($this->player->hasVotedOn($currentAgenda)) {
            $this->dispatch('flashMessage', [
                'You have already voted on this agenda.',
                'error'
            ]);
            return;
        }

        if ($currentAgenda->isPlayerBlocked($this->player)) {
            $this->dispatch('flashMessage', [
                'You cannot vote on this agenda.',
                'error'
            ]);
            return;
        }

        if ($this->game->needsInfluenceFrom($this->player)) {
            $this->dispatch('flashMessage', [
                'Enter your influence for this agenda phase first.',
                'error'
            ]);
            return;
        }

        $oneVoteEach = $this->game->representative_government;
        // Under Absol's Representative Government the player who controls Mecatol Rex may cast 1 or 2 votes
        $representativeVotes = $oneVoteEach ? $this->game->representativeVotesFor($this->player) : 1;
        $choosesVotes = $representativeVotes > 1 && $this->selectedOption !== 'Abstain';
        // With managed influence the votes are taken from the player's influence. Abstaining and Representative Government cost nothing
        $spendsInfluence = $this->game->managed_influence && !$oneVoteEach && $this->selectedOption !== 'Abstain' && $this->player->influence !== null;
        $maxVotes = $spendsInfluence ? min(99, $this->player->influence) : 99;

        if ($spendsInfluence && $maxVotes < 1) {
            $this->addError('influenceSpent', 'You have no influence left. Abstain instead.');
            return;
        }

        $this->validate([
            'selectedOption' => ['required', 'string', Rule::in($currentAgenda->options)],
            'influenceSpent' => match (true) {
                $choosesVotes => "required|integer|min:1|max:{$representativeVotes}",
                $this->selectedOption === 'Abstain' || $oneVoteEach => 'nullable',
                default => "required|integer|min:1|max:{$maxVotes}",
            },
        ], $choosesVotes ? [
            'influenceSpent.*' => "Choose to cast 1 or {$representativeVotes} votes.",
        ] : [
            'influenceSpent.max' => "You have {$maxVotes} influence available.",
        ]);

        // Force influence to 0 when abstaining, and to 1 vote under Representative Government (2 for Mecatol Rex under Absol's)
        if ($this->selectedOption === 'Abstain') {
            $this->influenceSpent = 0;
        } elseif ($oneVoteEach && !$choosesVotes) {
            $this->influenceSpent = 1;
        }

        try {
            $castVote = fn () => Vote::create([
                'agenda_id' => $currentAgenda->id,
                'player_id' => $this->player->id,
                'option' => $this->selectedOption,
                'influence_spent' => $this->influenceSpent,
            ]);

            if ($spendsInfluence) {
                // The vote only counts when the influence is still there, e.g. not lowered in another tab in the meantime
                DB::transaction(function () use ($castVote) {
                    $castVote();

                    if (!Player::whereKey($this->player->id)->where('influence', '>=', (int) $this->influenceSpent)->decrement('influence', (int) $this->influenceSpent, [
                        'phase_influence_spent' => DB::raw('phase_influence_spent + ' . (int) $this->influenceSpent),
                    ])) {
                        throw new \RuntimeException('Not enough influence');
                    }
                });
            } else {
                $castVote();
            }
        } catch (UniqueConstraintViolationException) {
            $this->dispatch('flashMessage', [
                'You have already voted on this agenda.',
                'error'
            ]);
            return;
        } catch (\RuntimeException) {
            $this->addError('influenceSpent', 'Your influence changed. Check it and vote again.');
            $this->refreshData();
            return;
        }

        if ($spendsInfluence) {
            // Updates the influence in the game header
            $this->dispatch('influence-changed');
        }

        Log::info('Vote cast', ['agenda' => $currentAgenda->title, 'option' => $this->selectedOption, 'influence' => (int) $this->influenceSpent]);

        $this->selectedOption = '';
        $this->influenceSpent = 0;

        $this->dispatch('flashMessage', [
            'Your vote has been recorded!',
            'success'
        ]);

        // The last vote ends voting, so the Speaker does not have to
        if ($currentAgenda->allPlayersVoted()) {
            $this->completeAgenda($currentAgenda);
        }

        TriggerRefresh::dispatch($this->game);

        $this->refreshData();
    }

    public function endVoting()
    {
        if (!$this->requireSpeaker('Only the Speaker can end voting.')) {
            return;
        }

        $currentAgenda = $this->game->currentAgenda();
        if ($currentAgenda && !$currentAgenda->isVotingOpen()) {
            $this->dispatch('flashMessage', [
                'Voting has not started yet. Finish checking for action cards first.',
                'error'
            ]);
            return;
        }

        if ($currentAgenda) {
            $this->completeAgenda($currentAgenda);
            $this->dispatch('flashMessage', [
                $this->game->show_results
                    ? 'Voting has ended. Every player can see the results.'
                    : 'Voting has ended. Please announce the results to the other players.',
                'info'
            ]);
            $this->broadcastChange();
        }
    }

    // Ends voting, by the Speaker or by itself once every player who may vote has voted
    private function completeAgenda(Agenda $agenda): void
    {
        // Only ends it once when the last two votes come in at the same time
        $ended = Agenda::whereKey($agenda->id)->where('status', 'voting')->update([
            'status' => 'completed',
            'voting_ended_at' => now(),
        ]);
        if (!$ended) {
            return;
        }
        $agenda->refresh();
        Log::info('Voting ended', ['agenda' => $agenda->title, 'votes' => $agenda->votes()->count()]);

        $this->applyRepresentativeGovernment($agenda);
        $this->applyTermLimits($agenda);
    }

    /**
     * Put Representative Government in effect when it was voted "For". On a tie it waits for the Speaker to break it.
     */
    private function applyRepresentativeGovernment(Agenda $agenda): void
    {
        if (strcasecmp($agenda->title, Game::REPRESENTATIVE_GOVERNMENT) !== 0 || $this->game->representative_government) {
            return;
        }

        $outcome = $agenda->outcome();

        if ($outcome === 'For') {
            $this->game->update(['representative_government' => true]);
            Log::info('Representative Government put in effect', ['tiebreak' => $agenda->tiebreak_option !== null]);
            $this->dispatch('flashMessage', [
                $this->game->absol_agendas
                    ? 'Representative Government passed: from now on each player casts 1 vote on each agenda, the player who controls Mecatol Rex up to 2. Pick who controls it in the Speaker Settings.'
                    : 'Representative Government passed: from now on each player casts 1 vote on each agenda.',
                'success'
            ]);
        } elseif ($outcome === null && $this->player->is_speaker) {
            $this->dispatch('flashMessage', [
                'Representative Government is tied. As Speaker you decide: break the tie in the results.',
                'info'
            ]);
        }
    }

    /**
     * Put Term Limits in effect when it was voted "For". On a tie it waits for the Speaker to break it.
     */
    private function applyTermLimits(Agenda $agenda): void
    {
        if (strcasecmp($agenda->title, Game::TERM_LIMITS) !== 0 || !$this->game->absol_agendas || $this->game->term_limits) {
            return;
        }

        $outcome = $agenda->outcome();

        if ($outcome === 'For') {
            $this->game->update(['term_limits' => true]);
            Log::info('Term Limits put in effect', ['tiebreak' => $agenda->tiebreak_option !== null]);
            $this->dispatch('flashMessage', [
                'Term Limits passed: from now on the speaker token can move after each agenda.',
                'success'
            ]);
        } elseif ($outcome === null && $this->player->is_speaker) {
            $this->dispatch('flashMessage', [
                'Term Limits is tied. As Speaker you decide: break the tie in the results.',
                'info'
            ]);
        }
    }

    // On a tie the Speaker decides the outcome of the agenda that just ended
    public function breakTie($option)
    {
        if (!$this->player->is_speaker || $this->game->currentAgenda()) {
            return;
        }

        $agenda = $this->game->lastCompletedAgenda();
        if (!$agenda || !$agenda->isTied() || !in_array($option, $agenda->leadingOptions(), true)) {
            return;
        }

        $agenda->update(['tiebreak_option' => $option]);
        Log::info('Tie broken by the Speaker', ['agenda' => $agenda->title, 'outcome' => $option]);

        $this->dispatch('flashMessage', ["You broke the tie: {$option} wins.", 'success']);
        $this->applyRepresentativeGovernment($agenda);
        $this->applyTermLimits($agenda);
        $this->broadcastChange();
    }

    public function toggleAffectedPlayers()
    {
        if (!$this->player->is_speaker) {
            return;
        }

        $this->showAffectedPlayers = !$this->showAffectedPlayers;
    }

    public function toggleRepresentativeGovernment()
    {
        if (!$this->player->is_speaker) {
            return;
        }

        $this->game->update(['representative_government' => !$this->game->representative_government]);
        Log::info($this->game->representative_government ? 'Representative Government put in effect' : 'Representative Government removed');

        $this->dispatch('flashMessage', [
            $this->game->representative_government
                ? 'Representative Government is in effect: each player casts 1 vote on each agenda.'
                : 'Representative Government is no longer in effect: players spend influence to vote again.',
            'info'
        ]);
        $this->broadcastChange();
    }

    // Absol's Representative Government: the player who controls Mecatol Rex may cast 2 votes. Empty for nobody
    public function setMecatolRexPlayer($playerId)
    {
        if (!$this->player->is_speaker) {
            return;
        }

        $controller = $playerId ? $this->game->players()->find($playerId) : null;
        if ($playerId && !$controller) {
            return;
        }

        $this->game->update(['mecatol_rex_player_id' => $controller?->id]);
        Log::info('Mecatol Rex controller set', ['player' => $controller?->name]);

        $this->dispatch('flashMessage', [
            $controller ? "{$controller->name} controls Mecatol Rex." : 'Nobody controls Mecatol Rex.',
            'info'
        ]);
        $this->broadcastChange();
    }

    public function toggleTermLimits()
    {
        if (!$this->player->is_speaker || !$this->game->absol_agendas) {
            return;
        }

        $this->game->update(['term_limits' => !$this->game->term_limits]);
        Log::info($this->game->term_limits ? 'Term Limits put in effect' : 'Term Limits removed');

        $this->dispatch('flashMessage', [
            $this->game->term_limits
                ? 'Term Limits is in effect: after each agenda you see if the speaker token moves.'
                : 'Term Limits is no longer in effect.',
            'info'
        ]);
        $this->broadcastChange();
    }

    // Star Chart: draw a random system tile that is not on the map yet. Any player can draw, everyone sees the result
    public function drawStarChart()
    {
        if (!$this->game->milty_draft_data || $this->refuseWhenEnded()) {
            return;
        }

        $tile = $this->game->drawStarChartTile($this->player);

        if (!$tile) {
            $this->dispatch('flashMessage', ['There are no system tiles left to draw.', 'error']);
            return;
        }

        Log::info('Star Chart tile drawn', ['tile' => $tile]);
        $this->dispatch('flashMessage', ["Star Chart drew system tile {$tile}.", 'success']);
        $this->broadcastChange();
    }

    // The Speaker can undo a draw made by mistake, which puts the tile back in the pool
    public function removeStarChartTile($tile)
    {
        if (!$this->player->is_speaker || !$this->game->starChartTileNumbers()->contains((string) $tile)) {
            return;
        }

        $this->game->removeStarChartTile((string) $tile);
        Log::info('Star Chart tile removed', ['tile' => (string) $tile]);
        $this->broadcastChange();
    }

    // Hidden Agenda: votes are secret. Only changed between agendas and only applies to the next agenda,
    // so the Speaker cannot switch it off to see how players voted on an open or ended agenda
    public function toggleHiddenAgenda()
    {
        if (!$this->player->is_speaker) {
            return;
        }

        if ($this->game->currentAgenda()) {
            $this->dispatch('flashMessage', [
                'Hidden Agenda can only be changed between agendas.',
                'error'
            ]);
            return;
        }

        $this->game->update(['hidden_agenda' => !$this->game->hidden_agenda]);
        Log::info($this->game->hidden_agenda ? 'Hidden Agenda turned on' : 'Hidden Agenda turned off');

        $this->dispatch('flashMessage', [
            $this->game->hidden_agenda
                ? 'Hidden Agenda is on: votes on the next agenda are secret.'
                : 'Hidden Agenda is off: every player sees how each player votes on the next agenda.',
            'info',
        ]);
        $this->broadcastChange();
    }

    // With Hidden Agenda, the Speaker sees how each player voted once voting ends. Like Hidden Agenda it only applies
    // to the next agenda, so players know it before they vote
    public function toggleSpeakerSeesVotes()
    {
        if (!$this->player->is_speaker || !$this->game->hidden_agenda) {
            return;
        }

        if ($this->game->currentAgenda()) {
            $this->dispatch('flashMessage', [
                'Who sees the votes can only be changed between agendas.',
                'error'
            ]);
            return;
        }

        $this->game->update(['speaker_sees_votes' => !$this->game->speaker_sees_votes]);
        Log::info($this->game->speaker_sees_votes ? 'Votes shown to the Speaker' : 'Votes no longer shown to the Speaker');

        $this->dispatch('flashMessage', [
            $this->game->speaker_sees_votes
                ? 'From the next agenda you see how each player voted once voting ends. Players are told before they vote.'
                : 'From the next agenda you only see the totals.',
            'info',
        ]);
        $this->broadcastChange();
    }

    // Managed influence: the Speaker starts the agenda phase, players enter their influence and votes are taken from it
    public function toggleManagedInfluence()
    {
        if (!$this->player->is_speaker) {
            return;
        }

        if ($this->game->currentAgenda()) {
            $this->dispatch('flashMessage', [
                'Managed influence can only be changed between agendas.',
                'error'
            ]);
            return;
        }

        $on = !$this->game->managed_influence;
        // Without managed influence every player sees the influence again
        if ($this->game->hidesInfluence()) {
            $this->clearHiddenInfluence();
        }
        $this->game->players()->update(['phase_influence_spent' => 0]);
        $this->game->update(['managed_influence' => $on, 'agenda_phase_started_at' => null]);
        Log::info($on ? 'Managed influence turned on' : 'Managed influence turned off');

        $this->dispatch('flashMessage', [
            $on
                ? 'Managed influence is on. Start the agenda phase to ask every player for their influence.'
                : 'Managed influence is off. Players keep track of their own influence.',
            'info',
        ]);
        $this->dispatch('influence-changed');
        $this->broadcastChange();
    }

    // Managed influence as a reminder for each player only: the others do not see how much they have left
    public function togglePrivateInfluence()
    {
        if (!$this->player->is_speaker || !$this->game->managed_influence) {
            return;
        }

        if ($this->game->currentAgenda()) {
            $this->dispatch('flashMessage', [
                'Hiding influence can only be changed between agendas.',
                'error'
            ]);
            return;
        }

        $on = !$this->game->private_influence;
        if (!$on) {
            $this->clearHiddenInfluence();
        }
        $this->game->update(['private_influence' => $on]);
        Log::info($on ? 'Influence hidden from other players' : 'Influence shown to all players');

        $this->dispatch('flashMessage', [
            $on
                ? ($this->game->show_max_influence
                    ? 'Players now see the maximum of the others, not how much they have left.'
                    : 'Each player now only sees their own influence.')
                : 'Every player sees the influence of the others again. The entered influence is cleared: start a new agenda phase to ask for it.',
            'info',
        ]);
        $this->dispatch('influence-changed');
        $this->broadcastChange();
    }

    // While influence is hidden: whether the others see the maximum a player started the agenda phase with
    public function toggleShowMaxInfluence()
    {
        if (!$this->player->is_speaker || !$this->game->hidesInfluence()) {
            return;
        }

        if ($this->game->currentAgenda()) {
            $this->dispatch('flashMessage', [
                'Showing the maximum influence can only be changed between agendas.',
                'error'
            ]);
            return;
        }

        $on = !$this->game->show_max_influence;
        // Players entered their influence while they were told that only they can see it
        if ($on) {
            $this->clearHiddenInfluence();
        }
        $this->game->update(['show_max_influence' => $on]);
        Log::info($on ? 'Maximum influence shown to all players' : 'Maximum influence hidden from other players');

        $this->dispatch('flashMessage', [
            $on
                ? 'Every player sees the maximum influence of the others. The entered influence is cleared: start a new agenda phase to ask for it.'
                : 'Each player now only sees their own influence.',
            'info',
        ]);
        $this->dispatch('influence-changed');
        $this->broadcastChange();
    }

    // Influence entered while it was hidden is never shown to others afterwards, so the agenda phase starts over
    private function clearHiddenInfluence(): void
    {
        DB::transaction(function () {
            $this->game->players()->update(['influence' => null, 'phase_influence_spent' => 0]);
            $this->game->update(['agenda_phase_started_at' => null]);
        });
    }

    public function startAgendaPhase()
    {
        if (!$this->player->is_speaker || !$this->game->managed_influence || $this->refuseWhenEnded()) {
            return;
        }

        if ($this->game->currentAgenda()) {
            $this->dispatch('flashMessage', [
                'Finish the current agenda first.',
                'error'
            ]);
            return;
        }

        // Everyone enters the influence they have for this agenda phase
        DB::transaction(function () {
            $this->game->players()->update(['influence' => null, 'phase_influence_spent' => 0]);
            $this->game->update(['agenda_phase_started_at' => now()]);
        });
        Log::info('Agenda phase started');

        $this->dispatch('flashMessage', [
            'Agenda phase started. Every player is asked for their influence.',
            'success',
        ]);
        $this->dispatch('influence-changed');
        $this->broadcastChange();
    }

    public function savePhaseInfluence()
    {
        // Entered once for the agenda phase. After that it is locked while an agenda is open, as votes are taken from it
        if (!$this->game->needsInfluenceFrom($this->player) && $this->game->currentAgenda()) {
            return;
        }

        $this->validate(
            ['phaseInfluence' => 'required|integer|min:0|max:99'],
            [
                'phaseInfluence.required' => 'Enter your influence.',
                'phaseInfluence.integer' => 'Enter a whole number.',
                'phaseInfluence.min' => 'Influence cannot be negative.',
                'phaseInfluence.max' => 'Influence can be at most 99.',
            ]
        );

        $this->player->update(['influence' => (int) $this->phaseInfluence]);
        Log::info('Influence entered for the agenda phase', ['influence' => (int) $this->phaseInfluence]);

        $this->reset('phaseInfluence');
        $this->dispatch('influence-changed');
        $this->broadcastChange();
    }

    // Shows every player and spectator the end-game report. Only between agendas, so no vote is left half done
    public function endGame()
    {
        if (!$this->requireSpeaker('Only the Speaker can end the game.') || $this->game->isEnded()) {
            return;
        }

        if ($this->game->currentAgenda()) {
            $this->dispatch('flashMessage', ['Finish the current agenda first.', 'error']);
            return;
        }

        $this->game->update(['status' => 'completed', 'ended_at' => now()]);
        Log::info('Game ended', ['agendas' => $this->game->agendas()->where('status', 'completed')->count()]);

        $this->dispatch('flashMessage', ['The game has ended. Every player and spectator now sees the end-game report.', 'success']);
        $this->broadcastChange();
    }

    // E.g. when the game was ended by mistake
    public function reopenGame()
    {
        if (!$this->requireSpeaker('Only the Speaker can reopen the game.') || !$this->game->isEnded()) {
            return;
        }

        $this->game->update(['status' => 'active', 'ended_at' => null]);
        Log::info('Game reopened');

        $this->dispatch('flashMessage', ['The game is open again. You can reveal the next agenda.', 'success']);
        $this->broadcastChange();
    }

    // A new spectator link, so the old one stops working, e.g. when it was shared too widely
    public function regenerateSpectatorLink()
    {
        if (!$this->requireSpeaker('Only the Speaker can change the spectator link.')) {
            return;
        }

        $this->game->regenerateSpectatorToken();
        Log::info('Spectator link replaced');

        $this->dispatch('flashMessage', ['New spectator link made. The old link no longer works.', 'success']);
        $this->dispatch('spectator-link-changed', url: $this->game->spectateUrl());
        $this->broadcastChange();
    }

    public function toggleShowResults()
    {
        if (!$this->player->is_speaker) {
            return;
        }

        $this->game->update(['show_results' => !$this->game->show_results]);
        Log::info($this->game->show_results ? 'Results shown to all players' : 'Results shown to the Speaker only');

        $this->dispatch('flashMessage', [
            $this->game->show_results
                ? 'Every player now sees the results when voting ends.'
                : 'Only you see the results when voting ends.',
            'info',
        ]);
        $this->broadcastChange();
    }

    public function toggleAbsolAgendas()
    {
        if (!$this->player->is_speaker) {
            return;
        }

        $this->game->update(['absol_agendas' => !$this->game->absol_agendas]);
        Log::info($this->game->absol_agendas ? "Absol's agendas turned on" : "Absol's agendas turned off");

        $this->clearPresetSelection();
        $this->loadAvailableAgendas();

        $this->dispatch('flashMessage', [
            $this->game->absol_agendas
                ? "The agenda list now shows the agendas of Absol's Lab."
                : 'The agenda list now shows the official agendas.',
            'info',
        ]);
        $this->broadcastChange();
    }

    public function toggleFracture()
    {
        if (!$this->player->is_speaker || !$this->game->isThundersEdgeGame()) {
            return;
        }

        $this->game->update(['fracture_in_play' => !$this->game->fracture_in_play]);

        $keptPlanets = $this->syncFracturePlanetsOnCurrentAgenda();
        Log::info($this->game->fracture_in_play ? 'Fracture put in play' : 'Fracture taken out of play');

        if ($this->game->fracture_in_play) {
            $message = 'The Fracture is in play. Its planets are added to planet agendas, including the current one.';
        } else {
            $message = 'The Fracture is no longer in play. Its planets are removed from planet agendas, including the current one.';

            if ($keptPlanets->isNotEmpty()) {
                $message .= ' ' . $keptPlanets->implode(', ') . ' stayed on the current agenda because players already voted for them.';
            }
        }

        $this->dispatch('flashMessage', [$message, 'info']);
        $this->broadcastChange();
    }

    /**
     * Add or remove the Fracture planets on the open agenda to match the Fracture toggle.
     * Returns the Fracture planets that were kept because players already voted for them.
     */
    private function syncFracturePlanetsOnCurrentAgenda(): Collection
    {
        // The Fracture planets have no trait, so only these agendas can elect them
        $currentAgenda = $this->game->currentAgenda();
        if (!$currentAgenda || !in_array($currentAgenda->elect, ['planet', 'non_home_non_mecathol'])) {
            return collect();
        }

        $fracturePlanets = collect(app(PlanetService::class)->getPlanetsByTileNumber(PlanetService::FRACTURE_TILES))->pluck('name');
        $planets = collect($currentAgenda->options)->reject(fn ($option) => $option === 'Abstain');
        $keptPlanets = collect();

        if ($this->game->fracture_in_play) {
            $planets = $planets->merge($fracturePlanets)->unique();
        } else {
            // Removing an option that has votes would drop those votes from the results
            $keptPlanets = $currentAgenda->votes()->whereIn('option', $fracturePlanets)->distinct()->pluck('option');
            $planets = $planets->reject(fn ($planet) => $fracturePlanets->contains($planet) && !$keptPlanets->contains($planet));
        }

        $currentAgenda->update(['options' => $planets->sort()->values()->push('Abstain')->all()]);

        return $keptPlanets->sort()->values();
    }

    public function completeRevealStep()
    {
        if (!$this->requireSpeaker('Only the Speaker can continue the agenda.')) {
            return;
        }

        $currentAgenda = $this->game->currentAgenda();
        if (!$currentAgenda || $currentAgenda->reveal_step === null) {
            return;
        }

        Log::info('Reveal step done', ['agenda' => $currentAgenda->title, 'step' => $currentAgenda->reveal_step_label]);
        $nextStep = $currentAgenda->nextRevealStep();

        if ($nextStep) {
            $currentAgenda->update(['reveal_step' => $nextStep]);
            $message = $nextStep === Agenda::STEP_ARGENT_VOTES
                ? 'The Argent Flight votes first. Ask them to announce their votes to everyone.'
                : 'Ask the players for "After an agenda is revealed" action cards.';
        } else {
            $currentAgenda->update(['reveal_step' => null, 'voting_started_at' => now()]);
            $message = 'Voting has started!';
            Log::info('Voting opened', ['agenda' => $currentAgenda->title]);
        }

        $this->dispatch('flashMessage', [$message, 'success']);
        $this->broadcastChange();
    }

    public function discardAgenda()
    {
        if (!$this->requireSpeaker('Only the Speaker can discard the agenda.')) {
            return;
        }

        // Only before voting opens, e.g. when the agenda is vetoed
        $currentAgenda = $this->game->currentAgenda();
        if (!$currentAgenda || $currentAgenda->reveal_step === null) {
            return;
        }

        $currentAgenda->delete();
        Log::info('Agenda discarded', ['agenda' => $currentAgenda->title]);

        $this->dispatch('flashMessage', [
            'Agenda discarded. Reveal the next agenda.',
            'info'
        ]);
        $this->broadcastChange();
    }

    /**
     * This player's correct predictions on the agenda that just ended whose reward depends on who voted for the outcome,
     * e.g. The Nekro Virus taking a technology. Shown until the next agenda is revealed.
     */
    private function correctVoterPredictions(): Collection
    {
        if ($this->game->currentAgenda()) {
            return collect();
        }

        $agenda = $this->game->lastCompletedAgenda();

        return $agenda
            ? $agenda->predictions()->with('agenda')->where('player_id', $this->player->id)->get()
                ->filter(fn ($prediction) => $prediction->showsVoters() && $prediction->isCorrect())
                ->map(fn ($prediction) => [
                    'prediction' => $prediction,
                    'voters' => $agenda->playersWhoVoted($prediction->option),
                ])
                ->values()
            : collect();
    }

    /**
     * What this player has to do now, one key for each, such as "vote:12". The browser chimes when a new key
     * appears, see resources/js/notify.js. A key names the agenda or request, so the next one chimes again.
     */
    private function attentionKeys(?Agenda $agenda, bool $hasVoted, Collection $rejoinRequests, bool $needsPhaseInfluence): array
    {
        $keys = [];

        if ($agenda?->isVotingOpen() && !$hasVoted && !$agenda->isPlayerBlocked($this->player)) {
            $keys[] = 'vote:'.$agenda->id;
        }

        if ($needsPhaseInfluence) {
            $keys[] = 'influence:'.$this->game->agenda_phase_started_at?->timestamp;
        }

        foreach ($rejoinRequests as $requested) {
            $keys[] = 'rejoin:'.$requested->id.':'.$requested->rejoin_requested_at?->timestamp;
        }

        // Only the Speaker sees the ended agenda before announcing it, and only they break a tie
        if ($this->player->is_speaker && $agenda?->status === 'completed' && $agenda->isTied() && $agenda->outcome() === null) {
            $keys[] = 'tie:'.$agenda->id;
        }

        return $keys;
    }

    public function render()
    {
        if (!$this->player) {
            return '<div></div>';
        }

        $ended = $this->game->isEnded();
        $currentAgenda = $ended ? null : $this->game->currentAgenda();

        // Results of the last ended agenda remain visible to the Speaker, and to everyone when the Speaker shows them
        if (!$ended && !$currentAgenda && ($this->player->is_speaker || $this->game->show_results)) {
            $currentAgenda = $this->game->lastCompletedAgenda();
        }

        $players = $this->game->players()->get();
        $hasVoted = $currentAgenda ? $this->player->hasVotedOn($currentAgenda) : false;
        // Same as Agenda::allPlayersVoted(), the counts are also shown as the voting progress
        $voteCount = $currentAgenda ? $currentAgenda->votes()->count() : 0;
        $eligibleCount = $currentAgenda ? $currentAgenda->eligiblePlayerCount() : 0;
        $allVoted = $currentAgenda && $voteCount >= $eligibleCount;

        if($currentAgenda) {
            if ($allVoted && $this->player->is_speaker) {
                $this->speakerViewResults = true;
            }else{
                $this->speakerViewResults = false;
            }
        }

        // Show results if:
        // 1. Voting is completed (for everyone)
        // 2. Speaker wants to see results during voting (speaker only)

        $showResults = $currentAgenda && (
            $currentAgenda->status === 'completed' ||
            ($this->player->is_speaker && $this->speakerViewResults)
        );

        $voteResults = $showResults ? $currentAgenda->getVoteResults() : null;

        // A player without influence abstains, unless Representative Government gives everyone 1 vote.
        // With managed influence it is the only choice, as the votes are taken from their influence
        $noInfluence = $this->player->influence === 0 && !$this->game->representative_government;
        $onlyAbstain = $noInfluence && $this->game->managed_influence;
        if ($noInfluence && $currentAgenda?->isVotingOpen() && !$hasVoted
            && ($this->selectedOption === '' || ($onlyAbstain && $this->selectedOption !== 'Abstain'))) {
            $this->selectedOption = 'Abstain';
        }

        $rejoinRequests = $players->filter(fn ($gamePlayer) => $this->player->canApproveRejoinOf($gamePlayer) && session('rejoin_request.player') !== $gamePlayer->id);
        $needsPhaseInfluence = !$ended && $this->game->needsInfluenceFrom($this->player);

        return view('livewire.game-dashboard', [
            'player' => $this->player,
            'attention' => $ended ? [] : $this->attentionKeys($currentAgenda, $hasVoted, $rejoinRequests, $needsPhaseInfluence),
            // Asked when the game has a Milty draft and this player's faction is not one of the drafted factions
            'factionChoices' => Game::factionsFromDraft($this->game->milty_draft_data)->has($this->player->faction ?? '')
                ? collect()
                : $this->game->availableFactions($this->player),
            'starChartDraws' => collect($this->game->star_chart_tiles ?? [])->reverse()->map(fn ($draw) => [
                ...$draw,
                'planets' => app(PlanetService::class)->getTile($draw['tile'])['planets'] ?? [],
            ])->values(),
            'starChartPoolSize' => $this->game->milty_draft_data ? $this->game->starChartPool()->count() : 0,
            'rejoinRequests' => $rejoinRequests,
            'currentAgenda' => $currentAgenda,
            'players' => $players,
            'noInfluence' => $noInfluence,
            'onlyAbstain' => $onlyAbstain,
            'needsPhaseInfluence' => $needsPhaseInfluence,
            // The end-game report, which shows every vote, so only once the Speaker ended the game
            'summary' => $ended ? $this->game->summary() : null,
            // For the Speaker: who did not enter their influence for this agenda phase yet
            'missingInfluence' => $ended ? collect() : $players->filter(fn ($gamePlayer) => $this->game->needsInfluenceFrom($gamePlayer))->values(),
            // How each player voted, keyed by player id. Empty when this player may not see it
            'openVotes' => $currentAgenda?->votesVisibleTo($this->player) ? $currentAgenda->votes()->get()->keyBy('player_id') : collect(),
            'hasVoted' => $hasVoted,
            'allVoted' => $allVoted,
            'voteCount' => $voteCount,
            'eligibleCount' => $eligibleCount,
            'showResults' => $showResults,
            'voteResults' => $voteResults,
            'predictions' => $currentAgenda ? $currentAgenda->predictions()->with('player')->oldest()->get() : collect(),
            'correctVoterPredictions' => $ended ? collect() : $this->correctVoterPredictions(),
        ]);
    }
}
