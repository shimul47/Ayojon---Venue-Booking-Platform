{{-- <x-tabs :tabs="['open' => 'Open']" :counts="['open' => 3]" :current="$tab" :url="fn ($key) => route('...', ['tab' => $key])" label="Leads" /> --}}
@props(['tabs', 'current', 'url', 'counts' => [], 'label' => null])

<nav {{ $attributes->merge(['class' => 'mb-4 flex gap-1 overflow-x-auto border-b border-zinc-200 text-sm']) }} @if ($label) aria-label="{{ $label }}" @endif>
    @foreach ($tabs as $key => $text)
        <a href="{{ $url($key) }}" @if ($current === $key) aria-current="page" @endif
           class="-mb-px whitespace-nowrap border-b-2 px-3 py-2 {{ $current === $key ? 'border-zinc-900 font-semibold' : 'border-transparent text-zinc-600 hover:text-zinc-900' }}">{{ $text }} ({{ $counts[$key] ?? 0 }})</a>
    @endforeach
</nav>
