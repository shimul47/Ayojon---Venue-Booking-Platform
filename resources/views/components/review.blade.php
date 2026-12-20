{{--
    One review with the owner's reply. Needs: customer (and venue, with with-venue) loaded.
    <x-review :review="$review" />            on the venue page
    <x-review :review="$review" with-venue /> in lists of several venues
--}}
@props(['review', 'withVenue' => false])

<div {{ $attributes->merge(['class' => 'min-w-0 text-sm']) }}>
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
        <x-stars :rating="$review->rating" />
        <span class="font-semibold">{{ $review->authorName() }}</span>
        <span class="text-xs text-zinc-500">{{ $review->created_at->format('j M Y') }}</span>
        @if ($withVenue) <span class="text-xs text-zinc-500">{{ $review->venue->name }}</span> @endif
    </div>
    <p class="mt-1 whitespace-pre-line break-words text-zinc-700">{{ $review->comment }}</p>
    @if ($review->owner_reply)
        <div class="mt-2 border-l-2 border-zinc-300 pl-3">
            <p class="text-xs font-semibold text-zinc-500">Reply from the venue, {{ $review->replied_at->format('j M Y') }}</p>
            <p class="whitespace-pre-line break-words text-zinc-700">{{ $review->owner_reply }}</p>
        </div>
    @endif
</div>
