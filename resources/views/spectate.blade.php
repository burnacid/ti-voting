<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- The link is secret, search engines should not list it even if it ends up on a public page --}}
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $game->name }} - Spectating - TI4 Hidden Agenda</title>
    @include('partials.icons')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-100 dark:bg-gray-900 min-h-screen">
    <div class="container mx-auto px-4 py-8">
        <div class="max-w-6xl mx-auto">
            <a href="{{ route('home') }}"
               class="print:hidden inline-flex items-center gap-2 mb-4 py-1 pr-2 text-sm font-medium text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white">
                <img src="/favicon.svg" alt="" class="w-7 h-7">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                </svg>
                Home
            </a>

            <header class="bg-white dark:bg-gray-800 rounded-lg shadow-md p-4 sm:p-6 mb-6 print:shadow-none print:p-0">
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 dark:text-white break-words">{{ $game->name }}</h1>
                    <span class="print:hidden inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold uppercase tracking-wide bg-purple-100 text-purple-800 dark:bg-purple-900/60 dark:text-purple-200">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"></path>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"></path>
                        </svg>
                        Spectating
                    </span>
                    <x-sound-toggle class="ml-auto" />
                </div>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-400 print:hidden">You follow this game live. Spectators cannot vote or change anything.</p>
            </header>

            <livewire:spectator-dashboard :game="$game" />
        </div>
    </div>

    @include('partials.footer')
</body>
</html>
