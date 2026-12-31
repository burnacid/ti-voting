<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Help & FAQ - TI4 Hidden Agenda</title>
    @include('partials.seo', ['title' => 'Help & FAQ - TI4 Hidden Agenda', 'description' => 'How to create, join and vote in a TI4 Hidden Agenda game: secret voting for the agenda phase of Twilight Imperium 4. Riders, Speaker Settings, spectators and more.'])
    @include('partials.icons')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-100 dark:bg-gray-900 min-h-screen">
    @php($link = 'text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300 underline')
    @php($h2 = 'text-xl font-bold text-gray-900 dark:text-white')
    @php($item = 'group rounded-md border border-gray-200 dark:border-gray-700 scroll-mt-4')
    @php($question = 'flex cursor-pointer list-none items-center justify-between gap-3 p-3 sm:px-4 font-medium text-gray-900 dark:text-white [&::-webkit-details-marker]:hidden')
    @php($answer = 'px-3 sm:px-4 pb-3 space-y-2')
    @php($chevron = '<svg class="w-4 h-4 shrink-0 text-gray-500 transition-transform group-open:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>')
    @php($days = \App\Models\Game::retentionDays())
    <div class="container mx-auto px-4 py-8">
        <div class="max-w-2xl mx-auto">
            <div class="text-center mb-8">
                <a href="{{ route('home') }}" class="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300">
                    ← Back to Home
                </a>
                <h1 class="text-3xl font-bold text-gray-900 dark:text-white mt-4">Help & FAQ</h1>
                <p class="text-gray-600 dark:text-gray-300 mt-2">Everything you need to run the agenda phase on your phones</p>
            </div>

            <article class="bg-white dark:bg-gray-800 rounded-lg shadow-md p-6 sm:p-8 space-y-8 text-gray-700 dark:text-gray-300 leading-relaxed">
                <section class="space-y-3" aria-labelledby="getting-started">
                    <h2 id="getting-started" class="{{ $h2 }}">Getting started</h2>
                    <p>
                        TI4 Hidden Agenda replaces open voting in the agenda phase of Twilight Imperium 4 with secret voting on each player's phone.
                        Nobody needs an account.
                    </p>
                    <ol class="list-decimal pl-5 space-y-2">
                        <li><strong class="text-gray-900 dark:text-white">Create a game.</strong> The player who creates it becomes the Speaker.</li>
                        <li><strong class="text-gray-900 dark:text-white">Invite the table.</strong> Share the 6-character code, the link or the QR code under Invite.</li>
                        <li><strong class="text-gray-900 dark:text-white">Reveal an agenda.</strong> The Speaker picks the agenda card that was drawn and goes through the "When" and "After" steps.</li>
                        <li><strong class="text-gray-900 dark:text-white">Vote.</strong> Every player picks an outcome and the influence to spend, in secret.</li>
                        <li><strong class="text-gray-900 dark:text-white">Resolve.</strong> When voting ends, the Speaker sees the results and announces the outcome.</li>
                    </ol>
                    <p>
                        <a href="{{ route('create-game') }}" class="{{ $link }}">Create a game</a> to try it out.
                    </p>
                </section>

                <section class="space-y-3" aria-labelledby="faq-games">
                    <h2 id="faq-games" class="{{ $h2 }}">Creating and joining</h2>

                    <details id="create-game" class="{{ $item }}">
                        <summary class="{{ $question }}">How do I create a game? {!! $chevron !!}</summary>
                        <div class="{{ $answer }}">
                            <p>
                                Choose Create Game on the home page and give the game a name. You can add a Milty draft URL, a TI4 Lab draft or a map string,
                                now or later in the Speaker Settings. The map is used for planet agendas, the factions players can choose and Star Chart.
                            </p>
                        </div>
                    </details>

                    <details id="join-game" class="{{ $item }}">
                        <summary class="{{ $question }}">How do other players join? {!! $chevron !!}</summary>
                        <div class="{{ $answer }}">
                            <p>
                                They enter the 6-character game code on the home page, open the invite link, or scan the QR code under Invite in the game.
                                Then they choose a name of up to 40 characters and, when the game has a map, their faction.
                            </p>
                        </div>
                    </details>

                    <details id="accounts" class="{{ $item }}">
                        <summary class="{{ $question }}">Do I need an account? {!! $chevron !!}</summary>
                        <div class="{{ $answer }}">
                            <p>
                                No. Your browser remembers the games you play in for 30 days. They are listed under "Continue your game" on the home page,
                                where you can also remove a game from the list.
                            </p>
                        </div>
                    </details>

                    <details id="rejoin" class="{{ $item }}">
                        <summary class="{{ $question }}">I lost my session or switched phones. How do I get back in? {!! $chevron !!}</summary>
                        <div class="{{ $answer }}">
                            <p>
                                Open the game with its code and choose to rejoin as your player. Another player in the game is asked to confirm that it's you.
                                Once they approve, you continue where you left off, votes included.
                            </p>
                        </div>
                    </details>

                    <details id="install" class="{{ $item }}">
                        <summary class="{{ $question }}">Can I install it as an app? {!! $chevron !!}</summary>
                        <div class="{{ $answer }}">
                            <p>
                                Yes. Use "Install app" or "Add to Home Screen" in your browser. The app opens on the home page with your games.
                            </p>
                        </div>
                    </details>
                </section>

                <section class="space-y-3" aria-labelledby="faq-voting">
                    <h2 id="faq-voting" class="{{ $h2 }}">Voting</h2>

                    <details id="how-to-vote" class="{{ $item }}">
                        <summary class="{{ $question }}">How do I vote? {!! $chevron !!}</summary>
                        <div class="{{ $answer }}">
                            <p>
                                Once the Speaker opens voting, pick an outcome or Abstain and enter how much influence you spend.
                                Submit Vote shows a summary to confirm. Votes are final: you can't change your vote after confirming.
                            </p>
                        </div>
                    </details>

                    <details id="who-sees-votes" class="{{ $item }}">
                        <summary class="{{ $question }}">Who can see how I voted? {!! $chevron !!}</summary>
                        <div class="{{ $answer }}">
                            <p>
                                With Hidden Agenda on, which is the default, other players only see the totals, not who voted for what.
                                With it off, every player sees how each player voted. Everyone can see who has already voted.
                                The Speaker can also choose to see how each player voted once voting ends. A notice at the top of the game and the voting form then tell you before you vote.
                            </p>
                            <p>
                                After the game ends, the end-game report shows how every player voted on every agenda.
                            </p>
                        </div>
                    </details>

                    <details id="predictions" class="{{ $item }}">
                        <summary class="{{ $question }}">How do Riders and other predictions work? {!! $chevron !!}</summary>
                        <div class="{{ $answer }}">
                            <p>
                                While the Speaker asks for "When" and "After an agenda is revealed" action cards, before voting opens, you can record a prediction:
                                a Rider, The Nekro Virus' Galactic Threat or another card or ability, and the outcome you predict.
                                Predictions are visible to everyone, as on the table. When the agenda resolves you see whether you were right and what you gain.
                            </p>
                        </div>
                    </details>

                    <details id="argent" class="{{ $item }}">
                        <summary class="{{ $question }}">What about The Argent Flight? {!! $chevron !!}</summary>
                        <div class="{{ $answer }}">
                            <p>
                                When The Argent Flight is in the game, the reveal steps include a step where they vote first and announce their votes to everyone.
                            </p>
                        </div>
                    </details>

                    <details id="star-chart" class="{{ $item }}">
                        <summary class="{{ $question }}">What is the Star Chart tab? {!! $chevron !!}</summary>
                        <div class="{{ $answer }}">
                            <p>
                                When the game has a map, any player can draw a random system tile that isn't on the map yet, for example for a Star Chart.
                                Everyone sees the tiles that were drawn.
                            </p>
                        </div>
                    </details>
                </section>

                <section class="space-y-3" aria-labelledby="faq-speaker">
                    <h2 id="faq-speaker" class="{{ $h2 }}">For the Speaker</h2>

                    <details id="run-agenda" class="{{ $item }}">
                        <summary class="{{ $question }}">How do I run an agenda? {!! $chevron !!}</summary>
                        <div class="{{ $answer }}">
                            <p>
                                Choose the agenda card from the list, which you can search, or make a custom agenda with your own outcomes.
                                Then follow the reveal steps: ask for "When" and "After an agenda is revealed" action cards, and open voting.
                                A vetoed agenda can be discarded before voting opens.
                            </p>
                            <p>
                                When everyone has voted, or when you decide, end voting. On a tie you break it in the results.
                                For agendas that affect particular players, "Show who is affected" lists them.
                            </p>
                        </div>
                    </details>

                    <details id="speaker-settings" class="{{ $item }}">
                        <summary class="{{ $question }}">What do the Speaker Settings do? {!! $chevron !!}</summary>
                        <div class="{{ $answer }}">
                            <ul class="list-disc pl-5 space-y-2">
                                <li><strong class="text-gray-900 dark:text-white">Hidden Agenda:</strong> votes are secret and only the totals are revealed. On by default.</li>
                                <li><strong class="text-gray-900 dark:text-white">Speaker sees how players voted:</strong> with Hidden Agenda on, you see how each player voted once voting ends, and the other players don't. A notice at the top of the game tells everyone. Off by default.</li>
                                <li><strong class="text-gray-900 dark:text-white">Managed influence:</strong> players enter their influence when you start the agenda phase, and their votes are taken from it.</li>
                                <li><strong class="text-gray-900 dark:text-white">Hide influence from other players:</strong> with Managed influence on, each player only sees how much influence they have left themselves, as a reminder for the next agenda. You don't see it for the others either. Off by default.</li>
                                <li><strong class="text-gray-900 dark:text-white">Show maximum influence:</strong> while influence is hidden, everyone still sees the influence each player entered for the agenda phase, as the most they could vote with. It doesn't go down when they vote. On by default.</li>
                                <li><strong class="text-gray-900 dark:text-white">Show results to all players:</strong> when voting ends, every player sees the results. Off: only you see them and you announce them.</li>
                                <li><strong class="text-gray-900 dark:text-white">Play with Absol's agendas:</strong> use the agendas of Absol's Lab instead of the official ones.</li>
                                <li><strong class="text-gray-900 dark:text-white">Laws in effect:</strong> Representative Government, and with Absol's agendas Term Limits, change how voting works. They turn on automatically when the law passes For.</li>
                                <li><strong class="text-gray-900 dark:text-white">The Fracture is in play:</strong> in a Thunder's Edge game, adds the Fracture planets to planet agendas.</li>
                            </ul>
                        </div>
                    </details>

                    <details id="manage-players" class="{{ $item }}">
                        <summary class="{{ $question }}">Can I manage the players? {!! $chevron !!}</summary>
                        <div class="{{ $answer }}">
                            <p>
                                Yes. You can block a player from voting on an agenda, give the Speaker role to another player, and remove a player from the game.
                            </p>
                        </div>
                    </details>

                    <details id="end-game" class="{{ $item }}">
                        <summary class="{{ $question }}">How do I end the game? {!! $chevron !!}</summary>
                        <div class="{{ $answer }}">
                            <p>
                                End the game in the Speaker Settings, between agendas. Every player and spectator then sees an end-game report with each agenda,
                                its outcome and how each player voted, a table of player stats and highlights. The report can be printed or saved as a PDF.
                            </p>
                            <p>
                                An ended game can't be joined and no more votes can be cast. You can reopen it if you ended it by mistake.
                            </p>
                        </div>
                    </details>
                </section>

                <section class="space-y-3" aria-labelledby="faq-spectators">
                    <h2 id="faq-spectators" class="{{ $h2 }}">Spectators</h2>

                    <details id="spectate" class="{{ $item }}">
                        <summary class="{{ $question }}">Can someone watch without playing? {!! $chevron !!}</summary>
                        <div class="{{ $answer }}">
                            <p>
                                Yes. Share the spectator link from Invite in the game. Spectators see the agenda, the voting progress and who voted,
                                and the results once voting ends. While Hidden Agenda is on, they don't see how players voted. They can't vote or change anything.
                            </p>
                            <p>
                                The link has its own secret token, so knowing the game code is not enough to watch.
                                The Speaker can replace the link in the Speaker Settings, and the old link stops working.
                            </p>
                        </div>
                    </details>
                </section>

                <section class="space-y-3" aria-labelledby="faq-data">
                    <h2 id="faq-data" class="{{ $h2 }}">Your data</h2>

                    <details id="deleted" class="{{ $item }}">
                        <summary class="{{ $question }}">How long is a game kept? {!! $chevron !!}</summary>
                        <div class="{{ $answer }}">
                            <p>
                                A game is deleted automatically, with its players, agendas and votes, after {{ $days }} {{ Str::plural('day', $days) }} without any activity.
                                Read the <a href="{{ route('privacy') }}" class="{{ $link }}">Privacy Policy</a> for what is stored and why.
                            </p>
                        </div>
                    </details>

                    <details id="problem" class="{{ $item }}">
                        <summary class="{{ $question }}">I found a bug or have an idea. Where do I report it? {!! $chevron !!}</summary>
                        <div class="{{ $answer }}">
                            <p>
                                @if(config('app.feedback'))
                                    Use Feedback at the bottom of any page, or open an issue on
                                @else
                                    Open an issue on
                                @endif
                                <a href="https://github.com/burnacid/ti-voting/issues" target="_blank" rel="noopener noreferrer" class="{{ $link }}">GitHub</a>.
                            </p>
                        </div>
                    </details>
                </section>
            </article>
        </div>
    </div>

    <script>
        // Opens the question a link points to, such as /help#spectate
        const target = location.hash && document.getElementById(location.hash.slice(1));
        if (target && target.tagName === 'DETAILS') target.open = true;
    </script>

    @include('partials.footer')
</body>
</html>
