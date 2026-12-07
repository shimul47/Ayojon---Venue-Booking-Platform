{{-- Dashboard number tile. <x-stat label="Requests waiting for you" value="3" hint="Oldest expires in 5 h" /> --}}
@props(['label', 'value', 'hint' => null])

<div {{ $attributes->merge(['class' => 'rounded-lg border border-zinc-200 bg-white p-5']) }}>
    <p class="text-sm text-zinc-600">{{ $label }}</p>
    <p class="mt-1 text-2xl font-bold sm:text-3xl">{{ $value }}</p>
    @if ($hint)
        <p class="mt-1 text-xs text-zinc-500">{{ $hint }}</p>
    @endif
</div>
