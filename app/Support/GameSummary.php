<?php

namespace App\Support;

use App\Models\Agenda;
use App\Models\Game;
use App\Models\Player;
use Illuminate\Support\Collection;

/**
 * The end-game report: every ended agenda with its outcome and votes, statistics per player and a few highlights.
 * Shown once the Speaker ends the game. It names how each player voted, also on agendas voted with Hidden Agenda,
 * so it must only be shown for an ended game.
 */
class GameSummary
{
    /**
     * @param Collection<int, array> $agendas Ended agendas in the order they were voted on
     * @param Collection<int, array> $players One row per player, most influence spent first
     */
    public function __construct(
        public readonly Game $game,
        public readonly Collection $agendas,
        public readonly Collection $players,
        public readonly array $highlights,
        public readonly ?\DateTimeInterface $startedAt,
        public readonly ?\DateTimeInterface $endedAt,
    ) {
    }

    public static function for(Game $game): self
    {
        $agendas = $game->agendas()
            ->where('status', 'completed')
            ->with(['votes.player', 'predictions.player'])
            ->orderBy('voting_ended_at')
            ->orderBy('created_at')
            ->get();

        $agendaRows = $agendas->values()->map(fn (Agenda $agenda, int $index) => self::agendaRow($agenda, $index + 1));
        $players = $game->players()->get();

        return new self(
            game: $game,
            agendas: $agendaRows,
            players: self::playerRows($players, $agendaRows),
            highlights: self::highlights($agendaRows, $players),
            startedAt: $agendas->min('created_at'),
            endedAt: $game->ended_at,
        );
    }

    private static function agendaRow(Agenda $agenda, int $number): array
    {
        $outcome = $agenda->outcome();
        $results = $agenda->getVoteResults();

        // Votes of players who were removed later are deleted with the player, so every vote has one
        $votes = $agenda->votes
            ->filter(fn ($vote) => $vote->player)
            ->sortBy([['influence_spent', 'desc'], fn ($a, $b) => strcasecmp($a->player->name, $b->player->name)])
            ->values();

        // The two options with the most votes, to find the closest vote of the game
        $top = collect($results)->except('Abstain')->pluck('influence')->sortDesc()->values();

        return [
            'number' => $number,
            'agenda' => $agenda,
            'outcome' => $outcome,
            'tied' => $outcome === null,
            'tiebreak' => $outcome !== null && $agenda->tiebreak_option === $outcome,
            // The card text of the resolved outcome, e.g. its "FOR:" paragraph. Null for elect agendas without one
            'effect' => $outcome !== null ? $agenda->outcomeEffect($outcome) : null,
            // Only options that got votes, most votes first
            'results' => collect($results)->filter(fn ($result) => $result['influence'] > 0)->sortByDesc('influence')->all(),
            'totalInfluence' => (int) collect($results)->sum('influence'),
            'margin' => $top->count() >= 2 && $top[0] > 0 ? $top[0] - $top[1] : null,
            'votes' => $votes,
            'predictions' => $agenda->predictions
                ->filter(fn ($prediction) => $prediction->player)
                ->map(fn ($prediction) => ['prediction' => $prediction, 'correct' => $outcome !== null && $prediction->option === $outcome])
                ->values(),
        ];
    }

    private static function playerRows(Collection $players, Collection $agendaRows): Collection
    {
        return $players->map(function (Player $player) use ($agendaRows) {
            $votes = $agendaRows->map(fn ($row) => [
                'vote' => $row['votes']->firstWhere('player_id', $player->id),
                'outcome' => $row['outcome'],
            ])->filter(fn ($entry) => $entry['vote'] !== null);

            $predictions = $agendaRows->flatMap(fn ($row) => $row['predictions'])
                ->filter(fn ($entry) => $entry['prediction']->player_id === $player->id);

            return [
                'player' => $player,
                'influence' => (int) $votes->sum(fn ($entry) => $entry['vote']->influence_spent),
                'voted' => $votes->count(),
                'abstained' => $votes->filter(fn ($entry) => $entry['vote']->option === 'Abstain')->count(),
                'withOutcome' => $votes->filter(fn ($entry) => $entry['outcome'] !== null && $entry['vote']->option === $entry['outcome'])->count(),
                'biggestVote' => (int) $votes->max(fn ($entry) => $entry['vote']->influence_spent),
                'predictionsCorrect' => $predictions->where('correct', true)->count(),
                'predictionsWrong' => $predictions->where('correct', false)->count(),
                'speakerFor' => $agendaRows->filter(fn ($row) => $row['agenda']->speaker_id === $player->id)->count(),
            ];
        })->sortBy([['influence', 'desc'], fn ($a, $b) => strcasecmp($a['player']->name, $b['player']->name)])->values();
    }

    private static function highlights(Collection $agendaRows, Collection $players): array
    {
        $allVotes = $agendaRows->flatMap(fn ($row) => $row['votes']->map(fn ($vote) => ['vote' => $vote, 'row' => $row]));
        $biggest = $allVotes->filter(fn ($entry) => $entry['vote']->influence_spent > 0)
            ->sortByDesc(fn ($entry) => $entry['vote']->influence_spent)
            ->first();

        $closest = $agendaRows->filter(fn ($row) => $row['margin'] !== null)->sortBy('margin')->first();

        return [
            // The single vote with the most influence
            'biggestVote' => $biggest ? [
                'player' => $biggest['vote']->player,
                'influence' => (int) $biggest['vote']->influence_spent,
                'option' => $biggest['vote']->option,
                'agenda' => $biggest['row']['agenda']->title,
            ] : null,
            // Smallest difference between the two options with the most votes
            'closest' => $closest ? [
                'agenda' => $closest['agenda']->title,
                'margin' => $closest['margin'],
                'outcome' => $closest['outcome'],
            ] : null,
            // Laws that were put into play: a law that did not resolve "Against"
            'lawsPassed' => $agendaRows
                ->filter(fn ($row) => $row['agenda']->type === 'law' && $row['outcome'] !== null && $row['outcome'] !== 'Against')
                ->map(fn ($row) => ['agenda' => $row['agenda']->title, 'outcome' => $row['outcome']])
                ->values()
                ->all(),
            'totalInfluence' => (int) $agendaRows->sum('totalInfluence'),
        ];
    }

    // Most influence spent over the whole game, null when nobody spent any
    public function topSpender(): ?array
    {
        $top = $this->players->first();

        return $top && $top['influence'] > 0 ? $top : null;
    }
}
