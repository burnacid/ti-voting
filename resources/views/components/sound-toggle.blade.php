{{-- Turns the chime of resources/js/notify.js on or off on this device. Turning it on plays it once, which also
     lets the browser play it later --}}
<button type="button"
        x-data="{ muted: window.soundNotifications?.isMuted() ?? false }"
        x-on:click="muted = !muted; window.soundNotifications?.setMuted(muted); if (!muted) window.soundNotifications?.preview()"
        x-bind:aria-pressed="(!muted).toString()"
        x-bind:title="muted ? 'Sound is off. Tap to hear a chime when there is something to do' : 'Sound is on. Tap to mute the chime'"
        {{ $attributes->class('print:hidden inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-sm font-medium border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 transition-colors') }}>
    <svg x-show="!muted" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M19.114 5.636a9 9 0 0 1 0 12.728M16.463 8.288a5.25 5.25 0 0 1 0 7.424M6.75 8.25l4.72-4.72a.75.75 0 0 1 1.28.53v15.88a.75.75 0 0 1-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.009 9.009 0 0 1 2.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75Z"></path>
    </svg>
    <svg x-show="muted" x-cloak class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M17.25 9.75 19.5 12m0 0 2.25 2.25M19.5 12l2.25-2.25M19.5 12l-2.25 2.25m-10.5-6 4.72-4.72a.75.75 0 0 1 1.28.53v15.88a.75.75 0 0 1-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.009 9.009 0 0 1 2.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75Z"></path>
    </svg>
    <span x-text="muted ? 'Sound off' : 'Sound on'">Sound on</span>
</button>
