<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Agenda extends Model
{
    use HasFactory, HasUuids;

    // Before voting opens, the Speaker checks for these action card timings, in this order
    public const STEP_WHEN_REVEALED = 'when_revealed';
    public const STEP_AFTER_REVEALED = 'after_revealed';
    // Only when The Argent Flight is in the game: they vote first and announce their votes publicly
    public const STEP_ARGENT_VOTES = 'argent_votes';

    public const REVEAL_STEP_LABELS = [
        self::STEP_WHEN_REVEALED => 'When an agenda is revealed',
        self::STEP_AFTER_REVEALED => 'After an agenda is revealed',
        self::STEP_ARGENT_VOTES => 'The Argent Flight votes first',
    ];

    // Elect line as printed on the agenda cards, keyed by the "Elect" value in agendas.json
    public const ELECT_LABELS = [
        'player' => 'Elect Player',
        'planet' => 'Elect Planet',
        'industrial_planet' => 'Elect Industrial Planet',
        'cultural_planet' => 'Elect Cultural Planet',
        'hazardous_planet' => 'Elect Hazardous Planet',
        'non_home_non_mecathol' => 'Elect Non-Home Planet Other Than Mecatol Rex',
        'law' => 'Elect Law',
        'strategy card' => 'Elect Strategy Card',
        'secret_objective' => 'Elect Scored Secret Objective',
        'unit_upgrade' => 'Elect Owned Non-Faction Unit Upgrade Technology',
    ];

    // Decks a preset agenda can come from, shown as a tag on the card
    public const SOURCE_POK = 'pok';
    public const SOURCE_ABSOL = 'absol';

    public const SOURCE_LABELS = [
        self::SOURCE_POK => 'Prophecy of Kings',
        self::SOURCE_ABSOL => 'Absol’s Lab',
    ];

    // Elect value for agendas created without a preset, keyed by the agenda type picked in the form
    public const ELECT_BY_AGENDA_TYPE = [
        'elect_player' => 'player',
        'elect_planet_any' => 'planet',
        'elect_planet_industrial' => 'industrial_planet',
        'elect_planet_cultural' => 'cultural_planet',
        'elect_planet_hazardous' => 'hazardous_planet',
        'elect_planet_non_home' => 'non_home_non_mecathol',
    ];

    protected $fillable = [
        'game_id',
        'speaker_id',
        'title',
        'description',
        'type',
        'elect',
        'source',
        'secret_votes',
        'speaker_sees_votes',
        'options',
        'status',
        'reveal_step',
        'blocked_player_ids',
        'tiebreak_option',
        'voting_started_at',
        'voting_ended_at',
    ];

    protected $casts = [
        'options' => 'array',
        'blocked_player_ids' => 'array',
        'secret_votes' => 'boolean',
        'speaker_sees_votes' => 'boolean',
        'voting_started_at' => 'datetime',
        'voting_ended_at' => 'datetime',
    ];

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /**
     * Outcomes like 'each other player that voted for them ... (from most votes to least)': the voters in that order,
     * one entry per option it mentions, e.g. [['option' => 'Alice', 'other' => true, 'voters' => [['name' => 'Bob', 'influence' => 5]]]].
     * A plain 'voted for them' means the outcome itself, e.g. the elected player. 'Other' leaves out the elected player.
     * Equal votes are sorted by name.
     */
    public function votersInOrderBy(string $outcome): array
    {
        $text = $this->outcomeEffect($outcome) ?? $this->description ?? '';
        preg_match_all(
            '/\beach\s+(other\s+)?player\s+(?:that|who)\s+voted\s+(?:["“](for|against)["”]?|for\b)[^.]*?\(from\s+most(?:\s+votes)?\s+to\s+least(?:\s+votes)?\)/i',
            $text, $matches, PREG_SET_ORDER
        );

        $results = [];

        foreach ($matches as $match) {
            $option = ($match[2] ?? '') !== '' ? ucfirst(strtolower($match[2])) : $outcome;
            $other = trim($match[1] ?? '') !== '';

            $results[$option . ($other ? '|other' : '')] = [
                'option' => $option,
                'other' => $other,
                'voters' => $this->votes()->with('player')->where('option', $option)->where('influence_spent', '>', 0)->get()
                    ->filter(fn ($vote) => $vote->player && !($other && $vote->player->name === $outcome))
                    ->map(fn ($vote) => ['name' => $vote->player->name, 'influence' => (int) $vote->influence_spent])
                    ->sortBy([['influence', 'desc'], ['name', 'asc']])
                    ->values()
                    ->all(),
            ];
        }

        return array_values($results);
    }

    // Who was Speaker when the agenda was revealed
    public function speaker(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'speaker_id');
    }

    /**
     * Term Limits "For": when the agenda resolves the way the Speaker voted or predicted, or the Speaker broke a tie,
     * the other player who cast the most votes for an outcome that was not resolved takes the speaker token.
     *
     * Returns null when it does not apply: the law is not in effect, this is Term Limits itself, the outcome is not
     * decided yet, or the Speaker did not vote for, predict or pick the outcome. Otherwise:
     * - reasons: why it applies, e.g. ['voted', 'tiebreak']
     * - candidates: the players with the most votes for an outcome that was not resolved, each with their
     *   'player', 'option' and 'influence'. More than one is a tie, none means the Speaker keeps the token.
     */
    public function termLimitsHandover(): ?array
    {
        $outcome = $this->outcome();

        if (!$this->game->termLimitsInEffect() || strcasecmp($this->title, Game::TERM_LIMITS) === 0
            || $this->status !== 'completed' || $outcome === null || !$this->speaker_id) {
            return null;
        }

        $reasons = array_values(array_filter([
            $this->votes()->where('player_id', $this->speaker_id)->where('option', $outcome)->exists() ? 'voted' : null,
            $this->predictions()->where('player_id', $this->speaker_id)->where('option', $outcome)->exists() ? 'predicted' : null,
            $this->tiebreak_option !== null ? 'tiebreak' : null,
        ]));

        if (empty($reasons)) {
            return null;
        }

        // Abstaining is not an outcome
        $votes = $this->votes()->with('player')
            ->whereNotIn('option', [$outcome, 'Abstain'])
            ->where('player_id', '!=', $this->speaker_id)
            ->where('influence_spent', '>', 0)
            ->get()
            ->filter(fn ($vote) => $vote->player);
        $most = (int) $votes->max('influence_spent');

        return [
            'reasons' => $reasons,
            'candidates' => $votes->filter(fn ($vote) => (int) $vote->influence_spent === $most)
                ->sortBy('player.name')
                ->map(fn ($vote) => ['player' => $vote->player, 'option' => $vote->option, 'influence' => $most])
                ->values()
                ->all(),
        ];
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    public function predictions(): HasMany
    {
        return $this->hasMany(Prediction::class);
    }

    // Results of getVoteResults(), kept until the agenda is refreshed, as one render asks for them several times
    private ?array $voteResults = null;

    /**
     * The influence on each option and its share of all influence spent, in the order of the options.
     */
    public function getVoteResults(): array
    {
        if ($this->voteResults !== null) {
            return $this->voteResults;
        }

        // One query for all options, as planet agendas have dozens
        $totals = $this->votes()
            ->selectRaw('option, SUM(influence_spent) as total')
            ->groupBy('option')
            ->pluck('total', 'option')
            ->map(fn ($total) => (int) $total);
        $totalInfluence = $totals->sum();

        $results = [];
        foreach ($this->options as $option) {
            $influenceTotal = $totals[$option] ?? 0;

            $results[$option] = [
                'influence' => $influenceTotal,
                'percentage' => $totalInfluence > 0 ? round(($influenceTotal / $totalInfluence) * 100, 1) : 0,
            ];
        }

        return $this->voteResults = $results;
    }

    public function refresh()
    {
        $this->voteResults = null;

        return parent::refresh();
    }

    /**
     * The options with the most votes, Abstain left out. More than one means a tie the Speaker breaks,
     * which includes no votes being cast at all.
     */
    public function leadingOptions(): array
    {
        $results = collect($this->getVoteResults())->except('Abstain');
        $most = $results->max('influence');

        return $results->filter(fn ($result) => $result['influence'] === $most)->keys()->all();
    }

    public function isTied(): bool
    {
        return count($this->leadingOptions()) > 1;
    }

    /**
     * The winning option, or null while a tie is not broken by the Speaker yet.
     */
    public function outcome(): ?string
    {
        $leading = $this->leadingOptions();

        if (count($leading) === 1) {
            return $leading[0];
        }

        return in_array($this->tiebreak_option, $leading, true) ? $this->tiebreak_option : null;
    }

    // 'The player who cast the most votes "For"', 'the other player that cast the most votes for them',
    // 'the non-elected player that cast the most votes for the elected player'. Group 1: other/non-elected, group 2: For/Against.
    // Leaves out 'the most votes for an outcome that was not resolved', which is about a later agenda.
    private const MOST_VOTES_PATTERN = '/\b(other\s+|non-elected\s+)?player\s+(?:that|who)\s+cast\s+the\s+most\s+votes\s+(?:["“](for|against)["”]|for\s+(?!an\b))/i';

    // Agendas whose outcome depends on how players voted, e.g. 'Each player who voted "For" gains 1 victory point'
    // or 'The player who cast the most votes "For" takes the speaker token'
    public function affectsVoters(): bool
    {
        return preg_match('/\bvoted\s+["“]?(for|against)\b/i', $this->description ?? '') === 1
            || preg_match(self::MOST_VOTES_PATTERN, $this->description ?? '') === 1;
    }

    /**
     * The players an outcome names as having cast the most votes, one entry per option it mentions,
     * e.g. [['option' => 'For', 'other' => false, 'players' => ['Alice'], 'influence' => 6]].
     * A plain 'most votes for them' means the outcome itself, e.g. the elected player. 'Other' or 'non-elected'
     * leaves out the elected player. More than one player is a tie; none means nobody spent influence on it.
     */
    public function topVotersBy(string $outcome): array
    {
        $text = $this->outcomeEffect($outcome) ?? $this->description ?? '';
        preg_match_all(self::MOST_VOTES_PATTERN, $text, $matches, PREG_SET_ORDER);

        $results = [];

        foreach ($matches as $match) {
            $option = ($match[2] ?? '') !== '' ? ucfirst(strtolower($match[2])) : $outcome;
            $other = trim($match[1] ?? '') !== '';
            $key = $option . ($other ? '|other' : '');

            if (isset($results[$key])) {
                continue;
            }

            $votes = $this->votes()->with('player')->where('option', $option)->where('influence_spent', '>', 0)->get()
                ->filter(fn ($vote) => $vote->player && !($other && $vote->player->name === $outcome));
            $most = (int) $votes->max('influence_spent');

            $results[$key] = [
                'option' => $option,
                'other' => $other,
                'players' => $votes->filter(fn ($vote) => (int) $vote->influence_spent === $most)->pluck('player.name')->sort()->values()->all(),
                'influence' => $most,
            ];
        }

        return array_values($results);
    }

    /**
     * The effect text of an outcome, i.e. the "FOR :" or "AGAINST :" paragraph of the card.
     */
    public function outcomeEffect(string $option): ?string
    {
        foreach (preg_split('/\R+/', trim($this->description ?? '')) as $paragraph) {
            if (preg_match('/^' . preg_quote($option, '/') . '\s*:\s*(.+)$/i', trim($paragraph), $matches)) {
                return $matches[1];
            }
        }

        return null;
    }

    /**
     * The players an outcome applies to, grouped by the vote it names, e.g. ['For' => [players who voted For]].
     * Empty when the outcome does not depend on how players voted.
     */
    public function playersAffectedBy(string $option): array
    {
        preg_match_all('/\bvoted\s+["“]?(for|against)\b/i', $this->outcomeEffect($option) ?? '', $matches);

        return collect($matches[1])
            ->map(fn ($vote) => ucfirst(strtolower($vote)))
            ->unique()
            ->mapWithKeys(fn ($vote) => [
                $vote => $this->votes()->with('player')->where('option', $vote)->get()->pluck('player.name')->filter()->sort()->values()->all(),
            ])
            ->all();
    }

    /**
     * The players who voted for an option, e.g. for The Nekro Virus to take a technology from after a correct prediction.
     */
    public function playersWhoVoted(string $option): Collection
    {
        return $this->votes()->with('player')->where('option', $option)->get()->pluck('player')->filter()->sortBy('name')->values();
    }

    /**
     * Whether this player may see how each player voted. Secret votes are only shown to the Speaker, when the game
     * lets them, and only once voting ended, as they vote too. A later Speaker does not see the votes of this agenda.
     */
    public function votesVisibleTo(Player $player): bool
    {
        if (!$this->secret_votes) {
            return true;
        }

        return $this->speaker_sees_votes
            && $this->status === 'completed'
            && $player->is_speaker
            && $player->id === $this->speaker_id;
    }

    public function allPlayersVoted(): bool
    {
        return $this->votes()->count() >= $this->eligiblePlayerCount();
    }

    // Blocked by the Speaker, e.g. by Assassinate Representative, or by predicting an outcome
    public function isPlayerBlocked(Player $player): bool
    {
        return in_array($player->id, $this->blocked_player_ids ?? [], true) || $this->hasPredicted($player);
    }

    // A player who predicts an outcome, e.g. with a Rider, cannot vote on this agenda
    public function hasPredicted(Player $player): bool
    {
        return $this->predictions()->where('player_id', $player->id)->exists();
    }

    // Players who may vote on this agenda, i.e. everyone the Speaker did not block and who did not predict
    public function eligiblePlayerCount(): int
    {
        $ineligibleIds = [...($this->blocked_player_ids ?? []), ...$this->predictions()->pluck('player_id')];

        return $this->game->players()->whereNotIn('id', $ineligibleIds)->count();
    }

    public function isVotingOpen(): bool
    {
        return $this->status === 'voting' && $this->reveal_step === null;
    }

    /**
     * The steps the Speaker goes through before voting opens, in order.
     */
    public function revealSteps(): array
    {
        return array_values(array_filter([
            self::STEP_WHEN_REVEALED,
            self::STEP_AFTER_REVEALED,
            $this->game->hasArgentFlight() ? self::STEP_ARGENT_VOTES : null,
        ]));
    }

    /**
     * The step after the current one, or null when voting opens next.
     */
    public function nextRevealStep(): ?string
    {
        $steps = $this->revealSteps();
        $index = array_search($this->reveal_step, $steps, true);

        return $index === false ? null : ($steps[$index + 1] ?? null);
    }

    public function getRevealStepLabelAttribute(): ?string
    {
        return self::REVEAL_STEP_LABELS[$this->reveal_step] ?? null;
    }

    /**
     * The deck of an agenda in agendas.json, null for the base game.
     */
    public static function sourceOf(array $preset): ?string
    {
        return match (true) {
            (bool) ($preset['Absol'] ?? false) => self::SOURCE_ABSOL,
            (bool) ($preset['Pok'] ?? false) => self::SOURCE_POK,
            default => null,
        };
    }

    public function isAbsol(): bool
    {
        return $this->source === self::SOURCE_ABSOL;
    }

    public function getSourceLabelAttribute(): ?string
    {
        return self::SOURCE_LABELS[$this->source] ?? null;
    }

    public function getElectLabelAttribute(): ?string
    {
        return self::ELECT_LABELS[$this->elect] ?? null;
    }

    public function getFormattedDescriptionAttribute(): string
    {
        $paragraphs = preg_split('/\R+/', trim($this->description));

        return collect($paragraphs)->map(function ($paragraph) {
            $paragraph = e(trim($paragraph));

            // Style "FOR :" and "AGAINST :" like the printed cards ("For:" / "Against:")
            $paragraph = preg_replace_callback('/^(FOR|AGAINST)\s*:/', function ($matches) {
                return '<strong class="agenda-card-outcome">' . ucfirst(strtolower($matches[1])) . ':</strong>';
            }, $paragraph);

            // Game terms written in capitals (e.g. SUSTAIN DAMAGE) are printed in small caps
            $paragraph = preg_replace_callback('/\b[A-Z]{2,}(?:\s+[A-Z]{2,})*\b/', function ($matches) {
                return '<span class="agenda-card-keyword">' . strtolower($matches[0]) . '</span>';
            }, $paragraph);

            return "<p>{$paragraph}</p>";
        })->implode('');
    }
}
