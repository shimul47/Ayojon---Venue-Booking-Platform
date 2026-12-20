{{-- Number of new things behind a link; nothing at 0. Blue for messages, red for notifications. <x-count :value="$unread" /> --}}
@props(['value', 'color' => 'blue'])

@if ($value > 0)
    <span {{ $attributes->merge(['class' => 'inline-flex h-5 min-w-5 items-center justify-center rounded-full px-1.5 text-xs font-bold text-white '.($color === 'red' ? 'bg-red-600' : 'bg-blue-600')]) }}>{{ $value > 99 ? '99+' : $value }}<span class="sr-only"> new</span></span>
@endif
