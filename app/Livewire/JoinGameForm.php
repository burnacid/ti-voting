<?php

namespace App\Livewire;

use App\Events\TriggerRefresh;
use App\Models\Game;
use App\Models\Player;
use App\Support\PlayerGames;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

class JoinGameForm extends Component
{
    public $gameCode = '';
    public $playerName = '';
    public $faction = '';

    // Opened through the game's rejoin link: pick your name instead of joining as a new player
    public $rejoin = false;
    // The name is taken, the person can ask to rejoin as that player
    public $nameTaken = false;
    // Status of a request to rejoin: waiting, declined or expired
    public $rejoinStatus = null;

    public function mount($gameCode = '', $rejoin = false)
    {
        $this->gameCode = strtoupper($gameCode);
        $this->rejoin = (bool) $rejoin;

        // Still waiting on a request made before reloading the page
        if ($this->rejoinRequestPlayer()?->hasPendingRejoinRequest()) {
            $this->rejoinStatus = 'waiting';
            $this->playerName = $this->rejoinRequestPlayer()->name;
        }
    }

    public function rules()
    {
        return [
            'gameCode' => 'required|string|size:6|exists:games,code',
            'playerName' => 'required|string|max:' . Player::MAX_NAME_LENGTH,
        ];
    }

    public function joinGame()
    {
        $throttleKey = 'join-game|' . request()->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 30)) {
            $this->addError('gameCode', 'Too many attempts. Try again in ' . RateLimiter::availableIn($throttleKey) . ' seconds.');
            return;
        }
        RateLimiter::hit($throttleKey, 600);

        $this->playerName = trim((string) $this->playerName);
        $this->validate();

        $game = Game::where('code', strtoupper($this->gameCode))->first();

        if (!$game) {
            $this->addError('gameCode', 'Game not found.');
            return;
        }

        if ($game->status === 'completed') {
            $this->addError('gameCode', 'This game has already ended.');
            return;
        }

        // Locks the game, so two players joining at the same time cannot both take the same name or faction
        $player = DB::transaction(function () use ($game) {
            Game::whereKey($game->id)->lockForUpdate()->first();

            // Names differing only in case are the same name, as players pick theirs from a list to rejoin
            $taken = $game->players()->whereRaw('lower(name) = ?', [mb_strtolower($this->playerName)])->value('name');
            if ($taken !== null) {
                return $taken;
            }

            // With a Milty draft, players choose a drafted faction nobody else has chosen
            $factions = $game->availableFactions();
            if ($factions->isNotEmpty()) {
                $this->validate(
                    ['faction' => ['required', Rule::in($factions->keys())]],
                    ['faction.required' => 'Choose the faction you drafted.', 'faction.in' => 'Another player already chose this faction.']
                );
            }

            return Player::create([
                'game_id' => $game->id,
                'name' => $this->playerName,
                'session_token' => Player::generateSessionToken(),
                'faction' => $factions->has($this->faction) ? $this->faction : null,
                'is_speaker' => false,
            ]);
        });

        if (is_string($player)) {
            // Offers to rejoin as the player with that name, spelled as they joined
            $this->playerName = $player;
            $this->addError('playerName', 'This name is already taken in this game.');
            $this->nameTaken = true;
            return;
        }

        Log::info('Player joined', ['game' => $game->code, 'player' => $player->name, 'faction' => $player->faction ?: null]);

        TriggerRefresh::dispatch($game);

        // Remember the game in this browser
        PlayerGames::remember($player);

        return redirect()->route('game.show', $game->code);
    }

    // Polled while choosing a faction: another player may take the chosen faction in the meantime
    public function checkFaction()
    {
        $game = $this->game();

        if (!$game || $this->faction === '' || $game->availableFactions()->has($this->faction)) {
            return;
        }

        $this->addError('faction', "{$this->faction} was just chosen by another player. Choose another faction.");
        $this->faction = '';
    }

    private function game(): ?Game
    {
        return strlen($this->gameCode) === 6 ? Game::where('code', strtoupper($this->gameCode))->first() : null;
    }

    /**
     * Ask the other players to confirm that this browser is the player with this name, e.g. after losing the session.
     */
    public function requestRejoin()
    {
        $throttleKey = 'rejoin-request|' . request()->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $this->addError('playerName', 'Too many rejoin requests. Try again in ' . ceil(RateLimiter::availableIn($throttleKey) / 60) . ' minutes.');
            return;
        }
        RateLimiter::hit($throttleKey, 600);

        $game = Game::where('code', strtoupper($this->gameCode))->first();
        if ($game?->isEnded()) {
            $this->addError('playerName', 'This game has already ended.');
            return;
        }

        $player = $game?->players()->where('name', $this->playerName)->first();
        if (!$player) {
            $this->addError('playerName', 'Choose your name.');
            return;
        }

        $token = Str::random(40);
        $player->update(['rejoin_request_token' => $token, 'rejoin_requested_at' => now(), 'rejoin_approved_at' => null]);
        session(['rejoin_request' => ['player' => $player->id, 'token' => $token]]);

        Log::info('Rejoin requested', ['game' => $game->code, 'player' => $player->name]);
        TriggerRefresh::dispatch($game);

        $this->resetErrorBag();
        $this->nameTaken = false;
        $this->rejoinStatus = 'waiting';
    }

    // Polled while waiting for another player to confirm the request
    public function checkRejoin()
    {
        if ($this->rejoinStatus !== 'waiting') {
            return;
        }

        $player = $this->rejoinRequestPlayer();

        if (!$player || $player->rejoin_request_token !== session('rejoin_request.token')) {
            // Declined, or replaced by a newer request
            session()->forget('rejoin_request');
            $this->rejoinStatus = 'declined';
            return;
        }

        if ($player->rejoin_approved_at) {
            $player->clearRejoinRequest();
            session()->forget('rejoin_request');
            PlayerGames::remember($player);
            Log::info('Player rejoined', ['game' => $player->game->code, 'player' => $player->name]);

            return redirect()->route('game.show', $player->game->code);
        }

        if (!$player->hasPendingRejoinRequest()) {
            $player->clearRejoinRequest();
            session()->forget('rejoin_request');
            $this->rejoinStatus = 'expired';
        }
    }

    public function cancelRejoin()
    {
        $player = $this->rejoinRequestPlayer();
        if ($player && $player->rejoin_request_token === session('rejoin_request.token')) {
            $player->clearRejoinRequest();
            TriggerRefresh::dispatch($player->game);
        }

        session()->forget('rejoin_request');
        $this->rejoinStatus = null;
    }

    private function rejoinRequestPlayer(): ?Player
    {
        $playerId = session('rejoin_request.player');

        return $playerId ? Player::find($playerId) : null;
    }

    public function render()
    {
        $game = $this->game();
        $drafted = Game::factionsFromDraft($game?->milty_draft_data);

        return view('livewire.join-game-form', [
            'gamePlayers' => $this->rejoin ? $game?->players()->orderBy('name')->pluck('name') ?? collect() : collect(),
            'factions' => $game?->availableFactions() ?? collect(),
            // Drafted factions other players already chose, as faction => player name, shown but not selectable
            'takenFactions' => $game ? $game->players()->whereIn('faction', $drafted->keys())->orderBy('faction')->pluck('name', 'faction') : collect(),
        ]);
    }
}
