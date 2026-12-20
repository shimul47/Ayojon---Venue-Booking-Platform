<x-layouts.public title="My bookings">
    <h1 class="text-2xl font-bold">My bookings</h1>

    <nav class="mt-4 flex flex-wrap gap-2 text-sm">
        @foreach (['upcoming' => 'Upcoming', 'past' => 'Past', 'closed' => 'Rejected, expired, cancelled'] as $key => $label)
            <a href="{{ route('bookings.index', ['tab' => $key]) }}"
               class="rounded-full border px-3 py-1.5 {{ $tab === $key ? 'border-zinc-900 bg-zinc-900 text-white' : 'border-zinc-300 bg-white hover:bg-zinc-100' }}">{{ $label }}</a>
        @endforeach
    </nav>

    <div class="mt-4 space-y-3">
        @forelse ($bookings as $booking)
            <a href="{{ route('bookings.show', $booking) }}" class="flex flex-col gap-3 rounded-lg border border-zinc-200 bg-white p-4 hover:border-zinc-400 sm:flex-row sm:items-center">
                <div class="h-16 w-24 shrink-0 overflow-hidden rounded-md bg-zinc-200">
                    @if ($booking->venue->cover) <img src="{{ $booking->venue->cover->url() }}" alt="" class="h-full w-full object-cover"> @endif
                </div>
                <div class="min-w-0 flex-1">
                    <p class="font-semibold">{{ $booking->venue->name }} · {{ $booking->space->name }}</p>
                    <p class="text-sm text-zinc-600">{{ $booking->whenLabel() }} · {{ $booking->guest_count }} guests</p>
                    <p class="text-xs text-zinc-500">{{ $booking->booking_code }}</p>
                    @if ($tab === 'past' && ! $booking->review_exists) <p class="mt-1 text-sm font-semibold underline underline-offset-4">Leave a review</p> @endif
                </div>
                <div class="flex items-center gap-3 sm:flex-col sm:items-end">
                    <x-badge :variant="$booking->status->badge()">{{ $booking->status->label() }}</x-badge>
                    <span class="text-sm font-semibold">{{ taka($booking->total_price) }}</span>
                </div>
            </a>
        @empty
            <x-card class="text-center">
                <p class="text-sm text-zinc-600">No bookings here yet.</p>
                <x-button :href="route('home')" variant="secondary" class="mt-4">Find a venue</x-button>
            </x-card>
        @endforelse
    </div>

    <div class="mt-6">{{ $bookings->links() }}</div>
</x-layouts.public>
