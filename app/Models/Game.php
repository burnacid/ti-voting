<?php

namespace App\Models;

use App\Services\PlanetService;
use App\Support\GameSummary;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class Game extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'code',
        'name',
        'speaker_id',
        'milty_url',
        'milty_draft_id',
        'milty_draft_data',
        'fracture_in_play',
        'representative_government',
        'term_limits',
        'mecatol_rex_player_id',
        'absol_agendas',
        'show_results',
        'hidden_agenda',
        'speaker_sees_votes',
        'managed_influence',
        'private_influence',
        'show_max_influence',
        'agenda_phase_started_at',
        'star_chart_tiles',
        'status',
        'spectator_token',
        'ended_at',
    ];

    // Same as the column defaults, so they apply to a new game before it is reloaded
    protected $attributes = [
        'hidden_agenda' => true,
        'show_max_influence' => true,
    ];

    protected $casts = [
        'status' => 'string',
        'milty_draft_data' => 'array',
        'fracture_in_play' => 'boolean',
        'representative_government' => 'boolean',
        'term_limits' => 'boolean',
        'absol_agendas' => 'boolean',
        'show_results' => 'boolean',
        'hidden_agenda' => 'boolean',
        'speaker_sees_votes' => 'boolean',
        'managed_influence' => 'boolean',
        'private_influence' => 'boolean',
        'show_max_influence' => 'boolean',
        'agenda_phase_started_at' => 'datetime',
        'star_chart_tiles' => 'array',
        'ended_at' => 'datetime',
    ];

    public function players(): HasMany
    {
        return $this->hasMany(Player::class);
    }

    public function speaker(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'speaker_id');
    }

    public function agendas(): HasMany
    {
        return $this->hasMany(Agenda::class);
    }

    public function currentAgenda(): ?Agenda
    {
        return $this->agendas()->where('status', 'voting')->first();
    }

    // Law that, when voted "For", lets each player cast only 1 vote on each agenda
    public const REPRESENTATIVE_GOVERNMENT = 'Representative Government';

    // Absol's law that, when voted "For", can move the speaker token after each agenda
    public const TERM_LIMITS = 'Term Limits';

    // Who controls Mecatol Rex, picked by the Speaker for Absol's Representative Government
    public function mecatolRexPlayer(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'mecatol_rex_player_id');
    }

    /**
     * The most votes a player may cast under Representative Government. Absol's version lets the player who
     * controls Mecatol Rex cast up to 2 votes instead of 1.
     */
    public function representativeVotesFor(Player $player): int
    {
        return $this->absol_agendas && $this->mecatol_rex_player_id === $player->id ? 2 : 1;
    }

    // Term Limits is one of Absol's agendas, so it only counts while those are in the game
    public function termLimitsInEffect(): bool
    {
        return $this->term_limits && $this->absol_agendas;
    }

    // Page where new players join this game, shared as a link or QR code
    public function joinUrl(): string
    {
        return route('join-group', $this->code);
    }

    /**
     * QR code of the join link as inline SVG, made here so the link is not sent to a QR service.
     */
    public function joinQrSvg(int $size = 240): string
    {
        return self::qrSvg($this->joinUrl(), $size);
    }

    private static function qrSvg(string $url, int $size): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd())))->writeString($url);

        return preg_replace('/^<\?xml[^>]*>\s*/', '', $svg);
    }

    /**
     * Secret part of the read-only spectator link. Unlike the game code it does not let anyone join,
     * and the Speaker can replace it to stop old links from working.
     */
    public function spectatorToken(): string
    {
        if (!$this->spectator_token) {
            $this->regenerateSpectatorToken();
        }

        return $this->spectator_token;
    }

    public function regenerateSpectatorToken(): void
    {
        $this->update(['spectator_token' => Str::random(40)]);
    }

    // Page where anyone with the link follows the game without playing
    public function spectateUrl(): string
    {
        return route('game.spectate', $this->spectatorToken());
    }

    public function spectateQrSvg(int $size = 240): string
    {
        return self::qrSvg($this->spectateUrl(), $size);
    }

    // Ended by the Speaker: no more agendas or votes, every player and spectator sees the end-game report
    public function isEnded(): bool
    {
        return $this->status === 'completed';
    }

    // The end-game report. It shows how each player voted, also on secret agendas, so only show it for an ended game
    public function summary(): GameSummary
    {
        return GameSummary::for($this);
    }

    // The draft URL to show as a link, only when it is a https URL, so a stored javascript: URL is never linked
    public function getSafeMiltyUrlAttribute(): ?string
    {
        return is_string($this->milty_url) && str_starts_with($this->milty_url, 'https://') ? $this->milty_url : null;
    }

    // Page where players who lost their session ask to rejoin, another player has to confirm it
    public function rejoinUrl(): string
    {
        return route('game.rejoin', $this->code);
    }

    // With managed influence, players enter their influence after the Speaker starts the agenda phase
    public function needsInfluenceFrom(Player $player): bool
    {
        return $this->managed_influence && $this->agenda_phase_started_at !== null && $player->influence === null;
    }

    /**
     * Whether players are told that the Speaker sees how they vote: on the open agenda, or on the next one between
     * agendas. Not once the game ended, as the report shows every vote to everyone.
     */
    public function announcesVotesToSpeaker(): bool
    {
        if ($this->isEnded()) {
            return false;
        }

        $agenda = $this->currentAgenda();

        return $agenda ? $agenda->speaker_sees_votes : $this->hidden_agenda && $this->speaker_sees_votes;
    }

    // Managed influence as a reminder for each player only: nobody else sees how much they have left
    public function hidesInfluence(): bool
    {
        return $this->managed_influence && $this->private_influence;
    }

    /**
     * Whether the influence a player has left may be shown to this viewer, null for spectators. While it is hidden the
     * Speaker does not see it either, as they could tell from it how much someone voted with.
     */
    public function influenceVisibleTo(?Player $viewer, Player $owner): bool
    {
        return !$this->hidesInfluence() || $viewer?->id === $owner->id;
    }

    // Told to a player next to their own influence while it is hidden from the others
    public function hiddenInfluenceNote(): ?string
    {
        if (!$this->hidesInfluence()) {
            return null;
        }

        return $this->show_max_influence
            ? 'Others see the maximum you start the agenda phase with, not how much you have left.'
            : 'Only you can see it.';
    }

    public static function retentionDays(): int
    {
        return (int) config('app.game_retention_days', 7);
    }

    /**
     * Scope to games without any activity in the given number of days: no change to the game,
     * no player joining and no agenda changed or voted on.
     */
    public function scopeInactiveFor($query, int $days)
    {
        $cutoff = now()->subDays($days);

        return $query
            ->where('updated_at', '<', $cutoff)
            ->whereDoesntHave('players', fn ($query) => $query->where('created_at', '>=', $cutoff))
            ->whereDoesntHave('agendas', fn ($query) => $query->where('updated_at', '>=', $cutoff))
            ->whereDoesntHave('agendas.votes', fn ($query) => $query->where('created_at', '>=', $cutoff));
    }

    /**
     * Remove a player and their votes. They are also taken off an open "Elect Player" agenda,
     * unless someone already voted for them. A removed Speaker passes the token to the longest-joined player.
     */
    public function removePlayer(Player $player): void
    {
        if ($player->game_id !== $this->id) {
            throw new \InvalidArgumentException('Player does not belong to this game');
        }

        $player->delete();

        $currentAgenda = $this->currentAgenda();
        if ($currentAgenda?->elect === 'player' && !$currentAgenda->votes()->where('option', $player->name)->exists()) {
            $currentAgenda->update([
                'options' => collect($currentAgenda->options)->reject(fn ($option) => $option === $player->name)->values()->all(),
            ]);
        }

        if ($player->is_speaker && $newSpeaker = $this->players()->oldest()->first()) {
            $this->setSpeaker($newSpeaker);
        }
    }

    public function lastCompletedAgenda(): ?Agenda
    {
        return $this->agendas()->where('status', 'completed')->latest('voting_ended_at')->first();
    }

    public function setSpeaker(Player $player): void
    {
        if ($player->game_id !== $this->id) {
            throw new \InvalidArgumentException('Player does not belong to this game');
        }

        // Start a database transaction to ensure consistency
        \DB::transaction(function () use ($player) {
            // Remove speaker status from all players in this game
            $this->players()->update(['is_speaker' => false]);

            // Set the new speaker
            $player->update(['is_speaker' => true]);

            // Update the game's speaker_id
            $this->update(['speaker_id' => $player->id]);
        });
    }

    // Characters of a game code, without the ones that are easily mixed up when read aloud or typed: 0/O and 1/I
    public const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function generateCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (self::where('code', $code)->exists());

        return $code;
    }

    public function getPlanets($type = null)
    {
        if(!$this->milty_draft_data) {
            return collect([]);
        }

        $planetService = new PlanetService();

        $Slices = $this->miltySelectedSlices();
        $Tiles = $this->miltyTilesFromSlices($Slices)->merge($this->milty_draft_data['map_tiles'] ?? []);
        $Factions = $this->miltyFactionNames();
        $HomePlanets = $planetService->getFactionPlanets($Factions->toArray());
        $HomePlanets = collect($HomePlanets);

        if ($this->isFractureInPlay()) {
            $Tiles = $Tiles->merge(PlanetService::FRACTURE_TILES);
        }

        // Systems drawn with Star Chart are on the map too
        $Tiles = $Tiles->merge($this->starChartTileNumbers());

        $planetInfo = $planetService->getPlanetsByTileNumber($Tiles->toArray());
        $planetInfo = collect($planetInfo);
        $planetInfo = $planetInfo->sortBy('name');

        if(in_array($type, ['industrial', 'cultural', 'hazardous'])){
            // Some Thunder's Edge planets have multiple traits stored as an array
            return $planetInfo->filter(fn ($planet) => in_array($type, (array) $planet['trait']));
        }

        if($type == 'non_home'){
            return $planetInfo->where('tile_id', '!=', 18);
        }

        $planetInfo = $planetInfo->merge($HomePlanets);
        $planetInfo = $planetInfo->sortBy('name');
        return $planetInfo;
    }

    // Where the map of a game comes from, see DraftImporter. Milty drafts have no source
    public const MAP_SOURCE_LABELS = [
        'milty' => 'Milty draft',
        'tidraft' => 'TI4 Lab draft',
        'map_string' => 'Map string',
    ];

    // Expansions in the map's config, keyed by filter, with the config settings that turn them on
    public const EXPANSIONS = [
        'pok' => ['label' => 'Prophecy of Kings', 'settings' => ['include_pok']],
        'te' => ['label' => "Thunder's Edge", 'settings' => ['include_te_tiles', 'include_te_factions']],
        'ds' => ['label' => 'Discordant Stars', 'settings' => ['include_ds_tiles']],
    ];

    public function mapSource(): ?string
    {
        if (!$this->milty_draft_data) {
            return null;
        }

        return array_key_exists($this->milty_draft_data['source'] ?? 'milty', self::MAP_SOURCE_LABELS)
            ? ($this->milty_draft_data['source'] ?? 'milty')
            : null;
    }

    /**
     * The expansions in play according to the map, as filter key => label.
     */
    public function expansions(): array
    {
        $config = $this->milty_draft_data['config'] ?? [];

        return collect(self::EXPANSIONS)
            ->filter(fn ($expansion) => collect($expansion['settings'])->contains(fn ($setting) => !empty($config[$setting])))
            ->map(fn ($expansion) => $expansion['label'])
            ->all();
    }

    public function isThundersEdgeGame(): bool
    {
        $config = $this->milty_draft_data['config'] ?? [];

        return !empty($config['include_te_tiles']) || !empty($config['include_te_factions']);
    }

    public function isFractureInPlay(): bool
    {
        return $this->isThundersEdgeGame() && $this->fracture_in_play;
    }

    public function miltySelectedSlices()
    {
        if(!$this->milty_draft_data) {
            return collect([]);
        }

        $selectedSlices = collect($this->milty_draft_data['draft']['players'] ?? [])->pluck('slice');

        $slices = collect([]);
        foreach($selectedSlices as $slice) {
            // Players who did not pick a slice yet, e.g. when the draft is not finished
            if ($slice === null || !isset($this->milty_draft_data['slices'][$slice])) {
                continue;
            }

            $slices->push($this->milty_draft_data['slices'][$slice]);
        }

        return $slices;
    }

    public function miltyTilesFromSlices($slices)
    {
        $tiles = collect([18]);
        foreach($slices as $slice) {
            $tiles = $tiles->merge(collect($slice['tiles'] ?? []));
        }

        return $tiles;
    }

    public static function isArgentFlight(?string $faction): bool
    {
        return $faction !== null && stripos($faction, 'Argent') !== false;
    }

    /**
     * Whether The Argent Flight is in play, from the Milty draft or a faction a player entered.
     */
    public function hasArgentFlight(): bool
    {
        return $this->miltyFactionNames()->contains(fn ($faction) => self::isArgentFlight($faction))
            || $this->players()->where('faction', 'like', '%Argent%')->exists();
    }

    /**
     * Name of the player playing The Argent Flight, from the players in this game or else the Milty draft.
     */
    public function argentFlightPlayerName(): ?string
    {
        $player = $this->players()->where('faction', 'like', '%Argent%')->oldest()->first();
        if ($player) {
            return $player->name;
        }

        $miltyPlayer = collect($this->milty_draft_data['draft']['players'] ?? [])
            ->first(fn ($player) => self::isArgentFlight($player['faction'] ?? null));

        return $miltyPlayer['name'] ?? null;
    }

    /**
     * The factions picked in a Milty draft, as faction => name of the player in the draft, sorted by faction.
     */
    public static function factionsFromDraft(?array $draftData): Collection
    {
        return collect($draftData['draft']['players'] ?? [])
            ->filter(fn ($player) => !empty($player['faction']))
            ->mapWithKeys(fn ($player) => [$player['faction'] => $player['name'] ?? null])
            ->sortKeys();
    }

    /**
     * The drafted factions no other player in this game has chosen yet. Empty without Milty data.
     */
    public function availableFactions(?Player $except = null): Collection
    {
        $taken = $this->players()
            ->when($except, fn ($query) => $query->whereKeyNot($except->id))
            ->whereNotNull('faction')
            ->pluck('faction');

        return self::factionsFromDraft($this->milty_draft_data)->except($taken->all());
    }

    // Expansion of each system tile in planets.json and the Milty setting that puts its tiles in the game, null for always
    private const STAR_CHART_SETS = [
        'BaseGame' => null,
        'PoK' => 'include_pok',
        'TE' => 'include_te_tiles',
        'DSPlus' => 'include_ds_tiles',
    ];

    /**
     * Numbers of the system tiles drawn with Star Chart so far.
     */
    public function starChartTileNumbers(): Collection
    {
        return collect($this->star_chart_tiles ?? [])->pluck('tile');
    }

    /**
     * The blue system tiles Star Chart can draw from: tiles of the expansions in the Milty draft
     * that are not on the map yet, i.e. not in a drafted slice or the map string and not drawn before.
     */
    public function starChartPool(): Collection
    {
        $config = $this->milty_draft_data['config'] ?? [];
        $slices = $this->milty_draft_data['slices'] ?? [];

        $onMap = collect($this->milty_draft_data['draft']['players'] ?? [])
            ->pluck('slice')
            ->filter(fn ($slice) => $slice !== null && isset($slices[$slice]))
            ->flatMap(fn ($slice) => $slices[$slice]['tiles'] ?? [])
            ->merge($this->milty_draft_data['map_tiles'] ?? [])
            ->map(fn ($tile) => (string) $tile)
            ->merge($this->starChartTileNumbers());

        return collect(app(PlanetService::class)->getTiles())
            ->filter(function ($tile, $number) use ($config, $onMap) {
                $set = $tile['set'] ?? '';
                $inGame = array_key_exists($set, self::STAR_CHART_SETS)
                    && (self::STAR_CHART_SETS[$set] === null || !empty($config[self::STAR_CHART_SETS[$set]]));

                return ($tile['type'] ?? null) === 'blue'
                    && empty($tile['nonDraftable'])
                    && $inGame
                    && !$onMap->contains((string) $number);
            })
            ->keys()
            ->map(fn ($number) => (string) $number)
            ->values();
    }

    /**
     * Draw a random tile from the Star Chart pool for this player. Returns the tile number, or null when the pool is empty.
     */
    public function drawStarChartTile(Player $player): ?string
    {
        $pool = $this->starChartPool();
        if ($pool->isEmpty()) {
            return null;
        }

        $tile = $pool[random_int(0, $pool->count() - 1)];

        $this->update(['star_chart_tiles' => [
            ...($this->star_chart_tiles ?? []),
            ['tile' => $tile, 'player' => $player->name, 'drawn_at' => now()->toIso8601String()],
        ]]);

        return $tile;
    }

    public function removeStarChartTile(string $tile): void
    {
        $this->update(['star_chart_tiles' => collect($this->star_chart_tiles ?? [])
            ->reject(fn ($draw) => $draw['tile'] === $tile)
            ->values()
            ->all() ?: null]);
    }

    public function miltyFactionNames()
    {
        if(!$this->milty_draft_data) {
            return collect([]);
        }

        $factionNames = collect($this->milty_draft_data['draft']['players'] ?? [])->pluck('faction');

        return $factionNames;
    }
}
