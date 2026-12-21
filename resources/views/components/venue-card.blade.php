{{--
    Search result card. Needs: city, cover, active spaces loaded; from_price set.
    <x-venue-card :venue="$venue" :saved="in_array($venue->id, $savedIds)" />
--}}
@props(['venue', 'saved' => false, 'date' => null])

@php
    $capacity = $venue->spaces->max('capacity_max');
    $modes = $venue->spaces->pluck('booking_mode')->unique()->map->label()->implode(', ');
    // With an event date from the search, the calendar shows that month; the page still opens at the top.
    $url = $date
        ? route('venues.show', ['venue' => $venue, 'month' => substr($date, 0, 7)])
        : route('venues.show', $venue);
@endphp

<article class="group/card relative flex flex-col overflow-hidden rounded-lg border border-zinc-200 bg-white transition hover:shadow-md">
    <a href="{{ $url }}" class="block aspect-[4/3] bg-zinc-200">
        @if ($venue->cover)
            <img src="{{ $venue->cover->url() }}" alt="{{ $venue->name }}" class="h-full w-full object-cover" loading="lazy">
        @else
            <span class="flex h-full items-center justify-center text-sm text-zinc-500">No photo</span>
        @endif
    </a>

    <div class="absolute right-2 top-2">
        <x-wishlist-button :venue="$venue" :saved="$saved" compact />
    </div>

    <div class="flex flex-1 flex-col gap-1 p-4">
        <div class="flex items-start justify-between gap-2">
            <h3 class="font-semibold leading-snug">
                <a href="{{ $url }}" class="hover:underline">{{ $venue->name }}</a>
            </h3>
            <span class="shrink-0 text-sm">
                @if ($venue->review_count > 0)
                    ★ {{ number_format((float) $venue->avg_rating, 1) }} <span class="text-zinc-500">({{ $venue->review_count }})</span>
                @else
                    <span class="text-zinc-500">New</span>
                @endif
            </span>
        </div>
        <p class="text-sm text-zinc-600">{{ collect([$venue->area, $venue->city->name])->filter()->implode(', ') }}</p>
        <p class="text-sm text-zinc-600">Up to {{ number_format((int) $capacity) }} guests · {{ $modes }}</p>
        <p class="mt-auto pt-2 text-sm">
            @if ($venue->from_price !== null)
                From <span class="font-semibold">{{ taka($venue->from_price) }}</span>
            @else
                <span class="text-zinc-500">Price on request</span>
            @endif
        </p>
    </div>
</article>
