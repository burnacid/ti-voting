@props(['game', 'player', 'viewer' => null])

{{-- The influence of a player as this viewer may see it, null for spectators. While influence is hidden, others see
     the maximum the player started the agenda phase with, or nothing when the Speaker turned that off --}}
@php
    $showsLeft = $game->influenceVisibleTo($viewer, $player);
    // Managed influence knows what the number means. Under Representative Government influence is not votes
    $caption = match (true) {
        !$showsLeft => $game->representative_government ? 'Max' : 'Max votes',
        $game->managed_influence => $game->representative_government ? 'Left' : 'Votes left',
        default => null,
    };
@endphp
@if($player->influence !== null && ($showsLeft || $game->show_max_influence))
    <span class="shrink-0 flex flex-col items-center gap-0.5">
        @if($showsLeft)
            <x-influence-hex :value="$player->influence" />
        @else
            <x-influence-hex :value="$player->maxInfluence()" title="Up to {{ $player->maxInfluence() }} influence this agenda phase" sr-label="influence at most" />
        @endif
        @if($caption)
            <span class="text-[11px] leading-none font-medium whitespace-nowrap text-gray-600 dark:text-gray-300" aria-hidden="true">{{ $caption }}</span>
        @endif
    </span>
@endif
