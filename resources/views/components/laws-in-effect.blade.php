@props(['game'])

{{-- Laws in effect, shown to every player and spectator --}}
@if($game->representative_government)
    <div class="flex items-start gap-3 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 rounded-xl p-4">
        <span class="shrink-0 mt-0.5 px-2 py-0.5 rounded text-xs font-semibold uppercase bg-amber-200 text-amber-900 dark:bg-amber-800 dark:text-amber-100">Law</span>
        <div>
            <p class="font-semibold text-amber-900 dark:text-amber-100">Representative Government is in effect</p>
            <p class="text-sm text-amber-800 dark:text-amber-200">
                @php($mecatolRex = $game->mecatolRexPlayer?->name)
                Players cannot exhaust planets to vote. Each player casts 1 vote on each agenda{{ $game->absol_agendas
                    ? ', except the player who controls Mecatol Rex' . ($mecatolRex ? " ({$mecatolRex})" : '') . ', who may cast 2. Players cannot cast additional votes.'
                    : '.' }}
            </p>
        </div>
    </div>
@endif
@if($game->termLimitsInEffect())
    <div class="flex items-start gap-3 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 rounded-xl p-4">
        <span class="shrink-0 mt-0.5 px-2 py-0.5 rounded text-xs font-semibold uppercase bg-amber-200 text-amber-900 dark:bg-amber-800 dark:text-amber-100">Law</span>
        <div>
            <p class="font-semibold text-amber-900 dark:text-amber-100">Term Limits is in effect</p>
            <p class="text-sm text-amber-800 dark:text-amber-200">
                When an agenda resolves the way the Speaker voted or predicted, or the Speaker broke the tie, the other player who cast the most votes for an outcome that was not resolved takes the speaker token.
            </p>
        </div>
    </div>
@endif
