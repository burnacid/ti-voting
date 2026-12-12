@props(['keys' => []])
{{-- Passes what needs this screen's attention to resources/js/notify.js, which chimes for a new key.
     The wire:key changes with the keys, so Livewire replaces the element and Alpine runs x-init again --}}
<div wire:key="attention-{{ md5(implode('|', $keys)) }}" hidden x-data x-init="window.notifyAttention?.(@js($keys))"></div>
