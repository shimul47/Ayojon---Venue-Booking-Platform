{{-- Customer: one booking, what happens next, cancel. --}}
@use('App\Enums\BookingStatus')

<x-layouts.public :title="'Booking '.$booking->booking_code">
    <a href="{{ route('bookings.index') }}" class="text-sm underline underline-offset-4">&larr; My bookings</a>

    <div class="mt-2 flex flex-wrap items-center gap-3">
        <h1 class="text-2xl font-bold">{{ $booking->booking_code }}</h1>
        <x-badge :variant="$booking->status->badge()">{{ $booking->status->label() }}</x-badge>
    </div>
    <p class="mt-1 text-sm text-zinc-600">{{ $booking->venue->name }} · {{ $booking->whenLabel() }}</p>

    <div class="mt-6 grid gap-6 lg:grid-cols-[1fr_20rem]">
        <div class="min-w-0 space-y-4">
            @include('bookings._details')
        </div>

        <aside class="space-y-4">
            <x-card title="What happens next">
                <p class="text-sm text-zinc-700">
                    @switch($booking->status)
                        @case(BookingStatus::Pending)
                            The owner has until <strong>{{ $booking->respond_by->format('j M, g:i A') }}</strong> to answer.
                            The time is held for you until then. We will email you.
                            @break
                        @case(BookingStatus::Approved)
                            Approved! Pay the down payment of <strong>{{ taka($booking->amount_paid_online) }}</strong>
                            by <strong>{{ $booking->pay_by->format('j M, g:i A') }}</strong> to confirm, or the request expires.
                            @break
                        @case(BookingStatus::Confirmed)
                            Your booking is confirmed. Pay the rest ({{ taka($booking->balance_due_at_venue) }}) at the venue.
                            @break
                        @case(BookingStatus::Completed)
                            We hope your event went well.
                            @break
                        @default
                            This request is closed and the time was released. You can send a new request any time.
                    @endswitch
                </p>

                @if ($booking->status === BookingStatus::Approved)
                    {{-- Online payment (SSLCommerz) arrives in the next phase. --}}
                    <x-button type="button" class="mt-4 w-full" disabled>Pay {{ taka($booking->amount_paid_online) }} online (coming soon)</x-button>
                @endif
            </x-card>

            @can('cancel', $booking)
                <x-card title="Cancel request">
                    <form method="POST" action="{{ route('bookings.cancel', $booking) }}" class="space-y-3" data-confirm="Cancel this booking request?">
                        @csrf
                        <x-input name="reason" label="Reason (optional)" maxlength="255" />
                        <x-button variant="secondary" class="w-full">Cancel request</x-button>
                    </form>
                    <p class="mt-2 text-xs text-zinc-500">Nothing has been paid yet, so nothing is charged.</p>
                </x-card>
            @endcan

            <x-card title="Venue">
                <p class="text-sm font-semibold">{{ $booking->venue->name }}</p>
                <p class="text-sm text-zinc-600">{{ $booking->venue->address }}, {{ $booking->venue->city->name }}</p>
                @php($phone = $booking->venue->contact_phone ?? $booking->venue->owner->ownerProfile?->business_phone)
                @if ($phone) <p class="mt-2 text-sm"><a href="tel:{{ $phone }}" class="underline underline-offset-4">{{ $phone }}</a></p> @endif
                <a href="{{ route('venues.show', $booking->venue) }}" class="mt-2 inline-block text-sm underline underline-offset-4">Venue page</a>
            </x-card>
        </aside>
    </div>
</x-layouts.public>
