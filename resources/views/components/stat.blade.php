{{-- Dashboard number tile. tone: warning (needs an answer) or success (money earned). <x-stat label="Requests waiting for you" value="3" hint="Oldest expires in 5 h" tone="warning" /> --}}
@props(['label', 'value', 'hint' => null, 'tone' => null])

<div {{ $attributes->merge(['class' => 'rounded-lg border p-5 '.($tone === 'warning' ? 'border-amber-300 bg-amber-50' : 'border-zinc-200 bg-white')]) }}>
    <p class="text-sm text-zinc-600">{{ $label }}</p>
    <p class="mt-1 text-2xl font-bold sm:text-3xl {{ ['warning' => 'text-amber-900', 'success' => 'text-emerald-700'][$tone] ?? '' }}">{{ $value }}</p>
    @if ($hint)
        <p class="mt-1 text-xs text-zinc-500">{{ $hint }}</p>
    @endif
</div>
