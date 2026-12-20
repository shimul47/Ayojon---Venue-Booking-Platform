{{-- Owner: one booking. Approve / reject a new request, mark the balance as paid. --}}
@use('App\Enums\BookingStatus')

<x-layouts.owner :title="'Booking '.$booking->booking_code">
    <a href="{{ route('owner.bookings.index') }}" class="text-sm underline underline-offset-4">&larr; Bookings</a>

    <div class="mt-2 flex flex-wrap items-center gap-3">
        <h1 class="text-2xl font-bold">{{ $booking->booking_code }}</h1>
        <x-badge :variant="$booking->status->badge()">{{ $booking->status->ownerLabel() }}</x-badge>
    </div>
    <p class="mt-1 text-sm text-zinc-600">{{ $booking->customer->name }} · {{ $booking->whenLabel() }}</p>

    <div class="mt-6 grid gap-4 xl:grid-cols-[1fr_22rem]">
        <div class="min-w-0 space-y-4">
            @include('bookings._details', ['forOwner' => true])
        </div>

        <aside class="space-y-4">
            @can('respond', $booking)
                <x-card title="Answer this request">
                    <p class="text-sm text-zinc-600">Answer by <strong>{{ $booking->respond_by->format('j M, g:i A') }}</strong>, or it expires and the time is released.</p>

                    <form method="POST" action="{{ route('owner.bookings.approve', $booking) }}" class="mt-4">
                        @csrf
                        <x-button variant="success" class="w-full">Approve</x-button>
                    </form>
                    <p class="mt-2 text-xs text-zinc-500">The customer then has {{ App\Support\Settings::paymentWindowHours() }} hours to pay the down payment.</p>

                    <form method="POST" action="{{ route('owner.bookings.reject', $booking) }}" class="mt-5 space-y-3 border-t border-zinc-200 pt-4">
                        @csrf
                        <x-input name="reason" label="Reason for rejecting (shown to the customer)" required maxlength="255"
                                 placeholder="e.g. Already booked offline for that day" />
                        <x-button variant="danger" class="w-full">Reject</x-button>
                    </form>
                </x-card>
            @endcan

            @if ($booking->status === BookingStatus::Approved)
                <x-card title="Waiting for payment">
                    <p class="text-sm text-zinc-600">The customer must pay {{ taka($booking->amount_paid_online) }} by {{ $booking->pay_by->format('j M, g:i A') }}. The booking is confirmed automatically when they pay.</p>
                </x-card>
            @endif

            @can('markBalancePaid', $booking)
                <x-card title="Payment at the venue">
                    <p class="text-sm text-zinc-600">Received the rest ({{ taka($booking->balance_due_at_venue) }}) from the customer?</p>
                    <form method="POST" action="{{ route('owner.bookings.balance-paid', $booking) }}" class="mt-3" data-confirm="Mark {{ taka($booking->balance_due_at_venue) }} as received?">
                        @csrf
                        <x-button variant="secondary" class="w-full">Mark as paid</x-button>
                    </form>
                </x-card>
            @endcan

            <x-card title="Customer">
                <dl class="space-y-2 text-sm">
                    <div><dt class="text-xs font-semibold text-zinc-500">Name</dt><dd>{{ $booking->customer->name }}</dd></div>
                    @if ($booking->status->holdsSpace() && $booking->status !== BookingStatus::Pending)
                        {{-- Contact details once the owner has accepted the request. --}}
                        <div><dt class="text-xs font-semibold text-zinc-500">Email</dt><dd>{{ $booking->customer->email }}</dd></div>
                        @if ($booking->customer->phone)
                            <div><dt class="text-xs font-semibold text-zinc-500">Phone</dt><dd>{{ $booking->customer->phone }}</dd></div>
                        @endif
                    @else
                        <p class="text-xs text-zinc-500">Contact details are shown after you approve.</p>
                    @endif
                </dl>
                <x-button :href="route('owner.bookings.message', $booking)" variant="secondary" class="mt-4 w-full">Message the customer</x-button>
            </x-card>
        </aside>
    </div>
</x-layouts.owner>
