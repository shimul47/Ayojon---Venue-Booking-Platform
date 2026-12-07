{{--
    Heart button. Customers: saves/unsaves (wishlist.js does it without reloading).
    Visitors: link to log in. Owners and admins: not shown.
    <x-wishlist-button :venue="$venue" :saved="true" compact />
--}}
@props(['venue', 'saved' => false, 'compact' => false])

@php
    $user = auth()->user();
    $heart = 'h-5 w-5 fill-none stroke-current group-aria-pressed:fill-red-500 group-aria-pressed:stroke-red-500';
    $classes = $compact
        ? 'group inline-flex rounded-full bg-white/90 p-2 shadow hover:bg-white'
        : 'group inline-flex items-center gap-2 rounded-md border border-zinc-300 bg-white px-3 py-2 text-sm font-semibold hover:bg-zinc-100';
@endphp

@if (! $user || $user->isCustomer())
    @if ($user)
        <form method="POST" action="{{ route('wishlist.toggle', $venue) }}" data-wishlist>
            @csrf
            <button type="submit" aria-pressed="{{ $saved ? 'true' : 'false' }}" class="{{ $classes }}"
                    aria-label="Save {{ $venue->name }}" title="Save">
                <svg class="{{ $heart }}" viewBox="0 0 24 24" stroke-width="2"><path d="M12 21s-7.5-4.6-9.5-9.3C1.1 8.4 3.2 5 6.6 5c2 0 3.4 1.1 4.4 2.5C12 6.1 13.4 5 15.4 5c3.4 0 5.5 3.4 4.1 6.7C19.5 16.4 12 21 12 21z"/></svg>
                @unless ($compact)
                    <span data-saved-label="Saved" data-unsaved-label="Save">{{ $saved ? 'Saved' : 'Save' }}</span>
                @endunless
            </button>
        </form>
    @else
        <a href="{{ route('login') }}" class="{{ $classes }}" aria-label="Log in to save {{ $venue->name }}" title="Log in to save">
            <svg class="{{ $heart }}" viewBox="0 0 24 24" stroke-width="2"><path d="M12 21s-7.5-4.6-9.5-9.3C1.1 8.4 3.2 5 6.6 5c2 0 3.4 1.1 4.4 2.5C12 6.1 13.4 5 15.4 5c3.4 0 5.5 3.4 4.1 6.7C19.5 16.4 12 21 12 21z"/></svg>
            @unless ($compact) <span>Save</span> @endunless
        </a>
    @endif
@endif
