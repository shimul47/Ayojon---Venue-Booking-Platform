{{--
    Status pill. The colour says what kind of status it is, the text says which one:
      success – green (Confirmed, Paid, Approved venue)
      warning – amber (someone must do something: new request, on hold)
      danger  – red (Rejected, Cancelled, Failed, Overdue)
      info    – blue (pay to confirm, new lead, ready to pay)
      accent  – violet (Completed, reviews)
      muted   – grey fill (Expired, Lost, Off)
      solid   – black, outline – thin border: labels that are not a status
--}}
@props(['variant' => 'outline'])

@php
    $variants = [
        'solid' => 'border border-zinc-900 bg-zinc-900 text-white',
        'success' => 'border border-emerald-300 bg-emerald-100 text-emerald-900',
        'warning' => 'border border-amber-300 bg-amber-100 text-amber-900',
        'danger' => 'border border-red-300 bg-red-100 text-red-900',
        'info' => 'border border-blue-300 bg-blue-100 text-blue-900',
        'accent' => 'border border-violet-300 bg-violet-100 text-violet-900',
        'muted' => 'border border-zinc-300 bg-zinc-200 text-zinc-800',
        'outline' => 'border border-zinc-400 bg-white text-zinc-700',
    ];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold '.$variants[$variant]]) }}>
    {{ $slot }}
</span>
