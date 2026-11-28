@props(['summary'])

{{--
    End-game report. It shows how each player voted on every agenda, also on agendas voted with Hidden Agenda:
    once the Speaker ends the game the votes no longer matter, and seeing them is part of the fun of the report.
    Only render it for an ended game, see Game::isEnded().
--}}
@php
    $game = $summary->game;
    $highlights = $summary->highlights;
    $minutes = $summary->startedAt && $summary->endedAt ? (int) round($summary->startedAt->diffInMinutes($summary->endedAt, true)) : null;
    $duration = $minutes === null ? null : ($minutes >= 60 ? intdiv($minutes, 60) . 'h ' . str_pad($minutes % 60, 2, '0', STR_PAD_LEFT) . 'm' : $minutes . ' min');
    $topSpender = $summary->topSpender();

    // Position of each player per sortable column, so the table can be sorted without a request
    $columns = [
        'influence' => fn ($row) => -$row['influence'],
        'withOutcome' => fn ($row) => -$row['withOutcome'],
        'biggestVote' => fn ($row) => -$row['biggestVote'],
        'predictions' => fn ($row) => -$row['predictionsCorrect'],
        'name' => fn ($row) => mb_strtolower($row['player']->name),
    ];
    $ranks = collect($columns)->map(fn ($value) => $summary->players->sortBy($value)->values()
        ->mapWithKeys(fn ($row, $index) => [$row['player']->id => $index])->all())->all();
    $stat = 'bg-gray-50 dark:bg-gray-900/40 border border-gray-200 dark:border-gray-700 rounded-lg p-3';
@endphp

<section x-data x-on:beforeprint.window="$root.querySelectorAll('details').forEach((details) => details.open = true)"
         aria-labelledby="summary-title"
         class="bg-white dark:bg-gray-800 rounded-lg shadow-md p-4 sm:p-6 space-y-6 print:shadow-none print:p-0">
    <!-- Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-blue-700 dark:text-blue-400">Game over</p>
            <h2 id="summary-title" class="text-2xl font-bold text-gray-900 dark:text-white">End-game report</h2>
            <p class="text-sm text-gray-600 dark:text-gray-400">
                {{ $game->name }}{{ $summary->endedAt ? ' · ended ' . $summary->endedAt->format('j M Y, H:i') : '' }}
            </p>
        </div>
        <button type="button" x-on:click="window.print()"
                class="print:hidden w-full sm:w-auto inline-flex items-center justify-center gap-2 bg-gray-200 hover:bg-gray-300 dark:bg-gray-700 dark:hover:bg-gray-600 text-gray-800 dark:text-gray-100 font-semibold py-3 sm:py-2 px-4 rounded-lg transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0 .229 2.523a1.125 1.125 0 0 1-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0 0 21 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 0 0-1.913-.247M6.34 18H5.25A2.25 2.25 0 0 1 3 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 0 1 1.913-.247m10.5 0a48.536 48.536 0 0 0-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5Zm-3 0h.008v.008H15V10.5Z"></path>
            </svg>
            Print or save as PDF
        </button>
    </div>

    @if($summary->agendas->isEmpty())
        <p class="text-gray-600 dark:text-gray-400">No agendas were voted on in this game.</p>
    @else
        <!-- Game in numbers -->
        <dl class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div class="{{ $stat }}">
                <dt class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">Agendas</dt>
                <dd class="text-2xl font-bold text-gray-900 dark:text-white tabular-nums">{{ $summary->agendas->count() }}</dd>
            </div>
            <div class="{{ $stat }}">
                <dt class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">Influence spent</dt>
                <dd class="text-2xl font-bold text-gray-900 dark:text-white tabular-nums">{{ $highlights['totalInfluence'] }}</dd>
            </div>
            <div class="{{ $stat }}">
                <dt class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">Players</dt>
                <dd class="text-2xl font-bold text-gray-900 dark:text-white tabular-nums">{{ $summary->players->count() }}</dd>
            </div>
            <div class="{{ $stat }}">
                <dt class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">Agenda time</dt>
                <dd class="text-2xl font-bold text-gray-900 dark:text-white tabular-nums">{{ $duration ?? '–' }}</dd>
            </div>
        </dl>

        <!-- Highlights -->
        @if($topSpender || $highlights['biggestVote'] || $highlights['closest'] || $highlights['lawsPassed'])
            <ul role="list" class="grid grid-cols-1 md:grid-cols-2 gap-3">
                @if($topSpender)
                    <li class="flex items-center gap-3 p-3 rounded-lg border border-amber-200 bg-amber-50 dark:border-amber-800 dark:bg-amber-900/20">
                        <x-player-avatar :player="$topSpender['player']" />
                        <p class="text-sm text-amber-900 dark:text-amber-100">
                            <span class="block font-semibold">Biggest spender</span>
                            {{ $topSpender['player']->name }} spent {{ $topSpender['influence'] }} influence in total.
                        </p>
                    </li>
                @endif
                @if($highlights['biggestVote'])
                    @php($biggest = $highlights['biggestVote'])
                    <li class="flex items-center gap-3 p-3 rounded-lg border border-blue-200 bg-blue-50 dark:border-blue-800 dark:bg-blue-900/20">
                        <x-player-avatar :player="$biggest['player']" />
                        <p class="text-sm text-blue-900 dark:text-blue-100">
                            <span class="block font-semibold">Biggest single vote</span>
                            {{ $biggest['player']->name }} put {{ $biggest['influence'] }} on {{ $biggest['option'] }} for {{ $biggest['agenda'] }}.
                        </p>
                    </li>
                @endif
                @if($highlights['closest'])
                    @php($closest = $highlights['closest'])
                    <li class="p-3 rounded-lg border border-purple-200 bg-purple-50 dark:border-purple-800 dark:bg-purple-900/20 text-sm text-purple-900 dark:text-purple-100">
                        <span class="block font-semibold">Closest vote</span>
                        {{ $closest['agenda'] }}:
                        @if($closest['margin'] === 0)
                            a tie{{ $closest['outcome'] ? ', broken in favour of ' . $closest['outcome'] : '' }}.
                        @else
                            {{ $closest['outcome'] }} won by {{ $closest['margin'] }} {{ Str::plural('vote', $closest['margin']) }}.
                        @endif
                    </li>
                @endif
                @if($highlights['lawsPassed'])
                    <li class="p-3 rounded-lg border border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-900/40 text-sm text-gray-900 dark:text-white">
                        <span class="block font-semibold">Laws passed</span>
                        {{ collect($highlights['lawsPassed'])->map(fn ($law) => $law['outcome'] === 'For' ? $law['agenda'] : "{$law['agenda']} ({$law['outcome']})")->implode(', ') }}
                    </li>
                @endif
            </ul>
        @endif

        <!-- Players -->
        <div x-data="{ sort: 'influence', ranks: @js($ranks) }">
            <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-2">Players</h3>
            @php($headers = ['name' => 'Player', 'influence' => 'Influence', 'withOutcome' => 'Won', 'biggestVote' => 'Biggest', 'predictions' => 'Predicted'])
            <div class="overflow-x-auto -mx-4 sm:mx-0 px-4 sm:px-0">
                <div class="min-w-[36rem] text-sm">
                    <div class="grid grid-cols-[minmax(10rem,2fr)_repeat(4,minmax(4.5rem,1fr))] gap-2 px-3 pb-2 border-b border-gray-200 dark:border-gray-700 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                        @foreach($headers as $key => $label)
                            <button type="button" x-on:click="sort = '{{ $key }}'"
                                    x-bind:class="sort === '{{ $key }}' ? 'text-gray-900 dark:text-white' : ''"
                                    x-bind:aria-pressed="sort === '{{ $key }}'"
                                    class="{{ $key === 'name' ? 'text-left' : 'text-right' }} uppercase hover:text-gray-900 dark:hover:text-white">
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>
                    <ul role="list" class="flex flex-col">
                        @foreach($summary->players as $row)
                            <li x-bind:style="'order: ' + ranks[sort][@js($row['player']->id)]"
                                class="grid grid-cols-[minmax(10rem,2fr)_repeat(4,minmax(4.5rem,1fr))] gap-2 items-center px-3 py-2 border-b border-gray-100 dark:border-gray-700/60">
                                <div class="flex items-center gap-2 min-w-0">
                                    <x-player-avatar :player="$row['player']" class="w-8! h-8! text-xs!" />
                                    <div class="min-w-0">
                                        <p class="font-semibold text-gray-900 dark:text-white truncate">
                                            {{ $row['player']->name }}
                                            @if($row['player']->is_speaker)
                                                <span class="ml-1 px-1.5 py-0.5 rounded text-[10px] font-semibold uppercase bg-yellow-100 text-yellow-800 dark:bg-yellow-900/60 dark:text-yellow-200">Speaker</span>
                                            @endif
                                        </p>
                                        <p class="text-xs text-gray-600 dark:text-gray-400 truncate">
                                            {{ collect([$row['player']->faction, $row['abstained'] ? "abstained {$row['abstained']}×" : null, $row['speakerFor'] ? "Speaker for {$row['speakerFor']}" : null])->filter()->implode(' · ') }}
                                        </p>
                                    </div>
                                </div>
                                <span class="text-right font-semibold tabular-nums text-gray-900 dark:text-white">{{ $row['influence'] }}</span>
                                <span class="text-right tabular-nums text-gray-700 dark:text-gray-300" title="Votes for the winning outcome, of all votes cast">{{ $row['withOutcome'] }}/{{ $row['voted'] }}</span>
                                <span class="text-right tabular-nums text-gray-700 dark:text-gray-300">{{ $row['biggestVote'] ?: '–' }}</span>
                                <span class="text-right tabular-nums text-gray-700 dark:text-gray-300" title="Correct predictions, of all predictions">
                                    {{ $row['predictionsCorrect'] + $row['predictionsWrong'] ? $row['predictionsCorrect'] . '/' . ($row['predictionsCorrect'] + $row['predictionsWrong']) : '–' }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">Won: votes for the outcome that was resolved, of all votes cast. Tap a column to sort.</p>
        </div>

        <!-- Every agenda in the order it was voted on -->
        <div>
            <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-2">Agendas</h3>
            <ol role="list" class="space-y-2">
                @foreach($summary->agendas as $row)
                    @php($agenda = $row['agenda'])
                    <li wire:key="summary-agenda-{{ $agenda->id }}">
                        <details class="group rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/30 break-inside-avoid">
                            <summary class="flex items-center gap-3 p-3 cursor-pointer list-none [&::-webkit-details-marker]:hidden">
                                <span class="shrink-0 w-7 h-7 grid place-items-center rounded-full bg-gray-200 dark:bg-gray-700 text-xs font-bold text-gray-700 dark:text-gray-200 tabular-nums">{{ $row['number'] }}</span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold text-gray-900 dark:text-white truncate">{{ $agenda->title }}</span>
                                    <span class="block text-xs text-gray-600 dark:text-gray-400">
                                        {{ collect([$agenda->type ? ucfirst($agenda->type) : null, $agenda->elect_label, $row['totalInfluence'] . ' influence', $agenda->secret_votes ? 'Hidden Agenda' : null])->filter()->implode(' · ') }}
                                    </span>
                                </span>
                                @if($row['tied'])
                                    <span class="shrink-0 px-2 py-1 rounded-full text-xs font-semibold bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-300">Tied</span>
                                @else
                                    <span class="shrink-0 max-w-[40%] truncate px-2 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800 dark:bg-green-900/50 dark:text-green-300"
                                          title="{{ $row['outcome'] }}{{ $row['tiebreak'] ? ' (tie broken by the Speaker)' : '' }}">
                                        {{ $row['outcome'] }}
                                    </span>
                                @endif
                                <svg class="shrink-0 w-4 h-4 text-gray-500 transition-transform group-open:rotate-180 print:hidden" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5"></path>
                                </svg>
                            </summary>

                            <div class="px-3 pb-3 flex flex-col md:flex-row gap-4 print:flex-row">
                                <!-- The full agenda card, so a reader knows what was voted on -->
                                <div class="flex justify-center items-start md:w-80 print:w-64 shrink-0">
                                    <x-agenda-card :agenda="$agenda" />
                                </div>

                                <div class="flex-1 min-w-0 space-y-3">
                                <!-- What happened -->
                                <div class="rounded-lg border p-3 {{ $row['tied'] ? 'border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-800' : 'border-green-200 bg-green-50 dark:border-green-900 dark:bg-green-900/20' }}">
                                    @if($row['tied'])
                                        <p class="font-semibold text-gray-900 dark:text-white">Tied, and the tie was not broken</p>
                                    @else
                                        <p class="font-semibold text-green-900 dark:text-green-100">
                                            @if(in_array($row['outcome'], ['For', 'Against'], true))
                                                Resolved &ldquo;{{ $row['outcome'] }}&rdquo;
                                            @else
                                                {{ $row['outcome'] }} was elected
                                            @endif
                                            @if($row['tiebreak'])
                                                <span class="font-normal">(tie broken by the Speaker)</span>
                                            @endif
                                        </p>
                                        @if($row['effect'])
                                            <p class="mt-1 text-sm text-green-900 dark:text-green-100">{{ $row['effect'] }}</p>
                                        @endif
                                    @endif
                                </div>

                                <!-- Results per option -->
                                @if($row['results'])
                                    <div class="space-y-2">
                                        @foreach($row['results'] as $option => $result)
                                            <div>
                                                <div class="flex justify-between text-sm">
                                                    <span class="font-medium text-gray-900 dark:text-white">{{ $option }}</span>
                                                    <span class="tabular-nums text-gray-600 dark:text-gray-300">{{ $result['influence'] }} · {{ $result['percentage'] }}%</span>
                                                </div>
                                                <div class="mt-1 w-full bg-gray-200 dark:bg-gray-600 rounded-full h-1.5">
                                                    <div class="{{ $option === $row['outcome'] ? 'bg-green-600' : 'bg-blue-600' }} h-1.5 rounded-full" style="width: {{ $result['percentage'] }}%"></div>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    <p class="text-sm text-gray-600 dark:text-gray-400">No influence was spent on this agenda.</p>
                                @endif

                                <!-- How each player voted -->
                                @if($row['votes']->isNotEmpty())
                                    <div>
                                        <p class="text-sm font-medium text-gray-900 dark:text-white">
                                            Votes
                                            @if($agenda->secret_votes)
                                                <span class="font-normal text-gray-500 dark:text-gray-400">· secret during the game</span>
                                            @endif
                                        </p>
                                        <ul role="list" class="mt-1 flex flex-wrap gap-2">
                                            @foreach($row['votes'] as $vote)
                                                <li class="flex items-center gap-1.5 pl-2.5 pr-0.5 rounded-full bg-white dark:bg-gray-800 border {{ $vote->option === $row['outcome'] ? 'border-green-300 dark:border-green-800' : 'border-gray-200 dark:border-gray-600' }} text-sm text-gray-900 dark:text-white">
                                                    <span class="font-medium">{{ $vote->player->name }}</span>
                                                    <span class="text-gray-600 dark:text-gray-400">{{ $vote->option }}</span>
                                                    @if($vote->option !== 'Abstain')
                                                        <x-influence-hex :value="$vote->influence_spent" small title="{{ $vote->influence_spent }} influence spent" sr-label="influence spent" />
                                                    @else
                                                        <span class="w-1"></span>
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif

                                <!-- Predictions -->
                                @if($row['predictions']->isNotEmpty())
                                    <div>
                                        <p class="text-sm font-medium text-gray-900 dark:text-white">Predictions</p>
                                        <ul role="list" class="mt-1 flex flex-wrap gap-2">
                                            @foreach($row['predictions'] as ['prediction' => $prediction, 'correct' => $correct])
                                                <li class="px-2.5 py-1 rounded-full text-sm border {{ $correct ? 'border-green-300 bg-green-50 text-green-900 dark:border-green-800 dark:bg-green-900/30 dark:text-green-200' : 'border-gray-200 bg-white text-gray-700 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300' }}">
                                                    <span class="font-medium">{{ $prediction->player->name }}</span>
                                                    {{ $prediction->option }} with {{ $prediction->source_label }}
                                                    · {{ $correct ? 'correct' : 'wrong' }}
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                                </div>
                            </div>
                        </details>
                    </li>
                @endforeach
            </ol>
        </div>
    @endif

    <p class="text-xs text-gray-500 dark:text-gray-400 print:hidden">
        Games are deleted after {{ \App\Models\Game::retentionDays() }} days without activity. Print or save this report as a PDF to keep it.
    </p>
</section>
