{{--
    Status pill, matching the wireframes:
      solid   – black (Confirmed, Active, Default)
      muted   – grey fill (Approved · pay now, Contacted)
      dashed  – dashed border (Pending, New, On hold)
      outline – thin border (Completed, Expired, Owner portal)
--}}
@props(['variant' => 'outline'])

@php
    $variants = [
        'solid' => 'border border-zinc-900 bg-zinc-900 text-white',
        'muted' => 'border border-zinc-300 bg-zinc-200 text-zinc-800',
        'dashed' => 'border border-dashed border-zinc-500 bg-white text-zinc-800',
        'outline' => 'border border-zinc-400 bg-white text-zinc-700',
    ];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold '.$variants[$variant]]) }}>
    {{ $slot }}
</span>
