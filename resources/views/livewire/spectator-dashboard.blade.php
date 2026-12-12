<div class="space-y-6">
    <x-attention-chime :keys="$attention ?? []" />

    @if($summary)
        <x-game-summary :summary="$summary" />
    @else
        <x-laws-in-effect :game="$game" />

        @if($currentAgenda)
            <div class="bg-white dark:bg-gray-800 rounded-lg shadow-md p-6">
                <div class="flex flex-col md:flex-row gap-6">
                    <div class="flex flex-col items-center gap-3 md:w-80 shrink-0">
                        <x-agenda-card :agenda="$currentAgenda" />
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                            @if($currentAgenda->reveal_step) bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200
                            @elseif($currentAgenda->status === 'voting') bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200
                            @else bg-gray-100 text-gray-800 dark:bg-gray-900 dark:text-gray-200 @endif">
                            {{ $currentAgenda->reveal_step_label ?? ($currentAgenda->status === 'voting' ? 'Voting' : 'Voting ended') }}
                        </span>
                    </div>

                    <div class="flex-1 min-w-0">
                        @if($currentAgenda->reveal_step)
                            <p class="text-gray-700 dark:text-gray-300">
                                The Speaker is checking for &ldquo;{{ $currentAgenda->reveal_step_label }}&rdquo; before voting opens.
                            </p>
                        @endif

                        <!-- Vote Progress -->
                        @if($currentAgenda->reveal_step === null)
                            <div>
                                <div class="flex justify-between items-center mb-2">
                                    <span class="text-sm text-gray-600 dark:text-gray-300">Voting Progress</span>
                                    <span class="text-sm text-gray-600 dark:text-gray-300">{{ $voteCount }} / {{ $eligibleCount }} players voted</span>
                                </div>
                                <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-2">
                                    <div class="bg-blue-600 h-2 rounded-full" style="width: {{ $eligibleCount > 0 ? min(100, ($voteCount / $eligibleCount) * 100) : 0 }}%"></div>
                                </div>
                                @if($currentAgenda->secret_votes)
                                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">Hidden Agenda: votes are secret until the end of the game.</p>
                                @endif
                            </div>
                        @endif

                        <!-- Results once voting ended. Spectators see them without waiting for the Speaker to announce them -->
                        @if($showResults)
                            <div class="border-t border-gray-200 dark:border-gray-700 pt-4 mt-4">
                                <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-1">Voting Results</h3>
                                <p class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-4">
                                    @if($outcome === null)
                                        The vote is tied. The Speaker breaks the tie.
                                    @else
                                        {{ $outcome }} wins{{ $currentAgenda->tiebreak_option === $outcome ? ' (tie broken by the Speaker)' : '' }}
                                    @endif
                                </p>
                                <div class="space-y-3">
                                    @foreach($voteResults as $option => $result)
                                        @if($result['influence'] > 0)
                                            <div class="bg-gray-50 dark:bg-gray-700 rounded-lg p-4">
                                                <div class="flex justify-between items-center mb-2">
                                                    <span class="font-medium text-gray-900 dark:text-white">{{ $option }}</span>
                                                    <span class="text-sm text-gray-600 dark:text-gray-300">{{ $result['percentage'] }}%</span>
                                                </div>
                                                <div class="w-full bg-gray-200 dark:bg-gray-600 rounded-full h-2">
                                                    <div class="bg-blue-600 h-2 rounded-full" style="width: {{ $result['percentage'] }}%"></div>
                                                </div>
                                                <div class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $result['influence'] }} influence</div>
                                                @if(!$currentAgenda->secret_votes)
                                                    <ul class="mt-2 flex flex-wrap gap-2">
                                                        @foreach($openVotes->where('option', $option)->sortByDesc('influence_spent') as $vote)
                                                            @php($voter = $players->firstWhere('id', $vote->player_id))
                                                            @if($voter)
                                                                <li class="flex items-center gap-1.5 pl-2.5 pr-0.5 rounded-full bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-600 text-sm font-medium text-gray-900 dark:text-white">
                                                                    {{ $voter->name }}
                                                                    <x-influence-hex :value="$vote->influence_spent" small title="{{ $vote->influence_spent }} influence spent" sr-label="influence spent" />
                                                                </li>
                                                            @endif
                                                        @endforeach
                                                    </ul>
                                                @endif
                                            </div>
                                        @endif
                                    @endforeach
                                    @if(collect($voteResults)->sum('influence') == 0)
                                        <p class="text-sm text-gray-600 dark:text-gray-400">All players abstained or no influence was spent on votes.</p>
                                    @endif
                                </div>
                            </div>
                        @endif

                        @if($predictions->isNotEmpty())
                            <x-agenda-predictions :agenda="$currentAgenda" :predictions="$predictions" :player="null" :players="$players"
                                                  :outcome="$showResults ? $outcome : null" />
                        @endif
                    </div>
                </div>
            </div>
        @else
            <div class="bg-white dark:bg-gray-800 rounded-lg shadow-md p-6 text-center">
                <p class="text-gray-700 dark:text-gray-300">Waiting for the Speaker to reveal the next agenda.</p>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">This page updates by itself.</p>
            </div>
        @endif

        <!-- Outcomes of the agendas voted on before -->
        @if($earlierAgendas->isNotEmpty())
            <section class="bg-white dark:bg-gray-800 rounded-lg shadow-md p-4 sm:p-6">
                <h2 class="text-xl font-bold text-gray-900 dark:text-white mb-3">Earlier agendas</h2>
                <ul role="list" class="divide-y divide-gray-200 dark:divide-gray-700">
                    @foreach($earlierAgendas as $agenda)
                        @php($agendaOutcome = $agenda->outcome())
                        <li wire:key="earlier-{{ $agenda->id }}" class="flex items-center justify-between gap-3 py-2">
                            <span class="min-w-0">
                                <span class="block font-medium text-gray-900 dark:text-white truncate">{{ $agenda->title }}</span>
                                <span class="block text-xs text-gray-600 dark:text-gray-400">{{ collect([$agenda->type ? ucfirst($agenda->type) : null, $agenda->elect_label])->filter()->implode(' · ') }}</span>
                            </span>
                            @if($agendaOutcome === null)
                                <span class="shrink-0 px-2 py-1 rounded-full text-xs font-semibold bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-300">Tied</span>
                            @else
                                <span class="shrink-0 max-w-[50%] truncate px-2 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800 dark:bg-green-900/50 dark:text-green-300"
                                      title="{{ $agendaOutcome }}{{ $agenda->tiebreak_option === $agendaOutcome ? ' (tie broken by the Speaker)' : '' }}">{{ $agendaOutcome }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <!-- Players -->
        <section class="bg-white dark:bg-gray-800 rounded-lg shadow-md p-4 sm:p-6">
            <h2 class="text-xl font-bold text-gray-900 dark:text-white">Players</h2>
            <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">
                {{ $players->count() }} {{ Str::plural('player', $players->count()) }} in this game
            </p>
            <ul role="list" class="grid grid-cols-1 gap-2 md:grid-cols-2">
                @foreach($players as $gamePlayer)
                    @php($hasVotedHere = $votedIds->contains($gamePlayer->id))
                    @php($openVote = $openVotes->get($gamePlayer->id))
                    @php($hasPredicted = $currentAgenda?->status === 'voting' && $predictions->contains('player_id', $gamePlayer->id))
                    <li wire:key="spectate-player-{{ $gamePlayer->id }}"
                        class="min-w-0 flex items-center gap-3 p-3 rounded-lg border border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-900/30">
                        <x-player-avatar :player="$gamePlayer" />
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1.5 min-w-0">
                                <span class="font-semibold text-gray-900 dark:text-white truncate">{{ $gamePlayer->name }}</span>
                                @if($gamePlayer->is_speaker)
                                    <span class="shrink-0 px-1.5 py-0.5 rounded text-[11px] font-semibold uppercase tracking-wide bg-yellow-100 text-yellow-800 dark:bg-yellow-900/60 dark:text-yellow-200">Speaker</span>
                                @endif
                            </div>
                            @if($gamePlayer->faction)
                                <p class="text-sm text-gray-600 dark:text-gray-400 truncate">{{ $gamePlayer->faction }}</p>
                            @endif
                        </div>

                        @if($gamePlayer->influence !== null)
                            <x-influence-hex :value="$gamePlayer->influence" />
                        @endif

                        @if($hasPredicted)
                            <span class="shrink-0 px-2 py-1 rounded-full text-xs font-semibold bg-purple-100 text-purple-800 dark:bg-purple-900/50 dark:text-purple-200">Predicted</span>
                        @elseif($openVote)
                            <span class="shrink-0 max-w-[50%] min-w-0 flex items-center gap-1" title="Voted {{ $openVote->option }}">
                                <span class="min-w-0 truncate px-2 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800 dark:bg-green-900/50 dark:text-green-300">{{ $openVote->option }}</span>
                                @if($openVote->option !== 'Abstain')
                                    <x-influence-hex :value="$openVote->influence_spent" title="{{ $openVote->influence_spent }} influence spent" sr-label="influence spent" />
                                @endif
                            </span>
                        @elseif($hasVotedHere)
                            <span class="shrink-0 px-2 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800 dark:bg-green-900/50 dark:text-green-300">Voted</span>
                        @elseif($currentAgenda?->isVotingOpen())
                            <span class="shrink-0 px-2 py-1 rounded-full text-xs font-semibold bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-300">Waiting</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
