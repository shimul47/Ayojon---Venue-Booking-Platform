{{--
    <x-button>Save</x-button>                          primary (black)
    <x-button variant="secondary">Cancel</x-button>    white with border
    <x-button variant="success">Approve</x-button>     green: accept something
    <x-button variant="danger">Reject</x-button>       red: refuse, cancel or remove something
    <x-button variant="link">Clear all</x-button>      underlined text
    <x-button href="/somewhere">Go</x-button>          renders an <a> instead of <button>
    <x-button size="sm">Edit</x-button>
--}}
@props(['variant' => 'primary', 'size' => 'md', 'href' => null, 'type' => 'submit'])

@php
    $variants = [
        'primary' => 'bg-zinc-900 text-white hover:bg-zinc-700',
        'secondary' => 'border border-zinc-900 bg-white text-zinc-900 hover:bg-zinc-100',
        'success' => 'bg-emerald-700 text-white hover:bg-emerald-800',
        'danger' => 'border border-red-600 bg-white text-red-700 hover:bg-red-50',
        'link' => 'text-zinc-900 underline underline-offset-4 hover:text-zinc-600',
    ];
    $sizes = [
        'sm' => 'px-3 py-1.5 text-xs',
        'md' => 'px-4 py-2.5 text-sm',
        'lg' => 'px-5 py-3 text-base',
    ];
    $classes = 'inline-flex items-center justify-center gap-2 rounded-md font-semibold transition '
        .'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-900 '
        .'disabled:cursor-not-allowed disabled:opacity-50 '
        .$variants[$variant].' '.($variant === 'link' ? 'p-0 text-sm' : $sizes[$size]);
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</button>
@endif
