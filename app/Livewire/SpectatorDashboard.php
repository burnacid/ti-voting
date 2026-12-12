<?php

namespace App\Livewire;

use App\Models\Game;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Read-only view of a game for spectators, opened with the spectator link. It has no actions. Like players,
 * spectators see who voted, but how they voted only when the agenda's votes are not secret. Unlike players,
 * they see the results and outcome of every finished vote.
 */
class SpectatorDashboard extends Component
{
    // Set on mount only, a client cannot switch the component to another game
    #[Locked]
    public Game $game;

    public function mount(Game $game)
    {
        $this->game = $game;

        $this->js('window.Echo.channel("games.' . $this->game->id . '").listen("TriggerRefresh", () => {
            Livewire.dispatch("triggerRefresh");
        })');
    }

    #[On('triggerRefresh')]
    public function refreshData()
    {
        $this->game = $this->game->fresh();
    }

    public function render()
    {
        if ($this->game->isEnded()) {
            return view('livewire.spectator-dashboard', ['summary' => $this->game->summary()]);
        }

        $currentAgenda = $this->game->currentAgenda();

        // Between agendas the last ended agenda stays visible with its results. Spectators are not at the table,
        // so unlike players they do not wait for the Speaker to announce them. Secret votes stay secret
        if (!$currentAgenda) {
            $currentAgenda = $this->game->lastCompletedAgenda();
        }

        $showResults = $currentAgenda?->status === 'completed';
        $votes = $currentAgenda ? $currentAgenda->votes()->get()->keyBy('player_id') : collect();

        return view('livewire.spectator-dashboard', [
            'summary' => null,
            // The browser chimes when a new agenda is revealed, see resources/js/notify.js
            'attention' => $currentAgenda?->status === 'voting' ? ['agenda:'.$currentAgenda->id] : [],
            'currentAgenda' => $currentAgenda,
            'players' => $this->game->players()->get(),
            'votedIds' => $votes->keys(),
            // Same rule as for players: without Hidden Agenda everyone sees how each player votes
            'openVotes' => $currentAgenda && !$currentAgenda->secret_votes ? $votes : collect(),
            'voteCount' => $votes->count(),
            'eligibleCount' => $currentAgenda ? $currentAgenda->eligiblePlayerCount() : 0,
            'showResults' => $showResults,
            'voteResults' => $showResults ? $currentAgenda->getVoteResults() : null,
            'outcome' => $showResults ? $currentAgenda->outcome() : null,
            'predictions' => $currentAgenda ? $currentAgenda->predictions()->with('player')->oldest()->get() : collect(),
            // Outcomes of the agendas before the one shown, most recent first
            'earlierAgendas' => $this->game->agendas()
                ->where('status', 'completed')
                ->when($currentAgenda, fn ($query) => $query->whereKeyNot($currentAgenda->id))
                ->latest('voting_ended_at')
                ->get(),
        ]);
    }
}
