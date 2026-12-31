@props(['vote'])

{{-- How a player voted in the player list. The amount is written out, as a number in a hexagon there is available influence --}}
@php($votes = (int) $vote->influence_spent)
<span {{ $attributes->class('shrink-0 max-w-[50%] min-w-0 flex flex-col items-center gap-1') }}
      title="Voted {{ $vote->option }}{{ $vote->option !== 'Abstain' ? ' with ' . $votes . ' influence' : '' }}">
    <span class="max-w-full truncate px-2 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800 dark:bg-green-900/50 dark:text-green-300">{{ $vote->option }}</span>
    @if($vote->option !== 'Abstain')
        <span class="text-[11px] leading-none font-semibold whitespace-nowrap tabular-nums text-gray-600 dark:text-gray-300" title="{{ $votes }} influence spent">{{ $votes }} {{ Str::plural('vote', $votes) }}</span>
    @endif
</span>
