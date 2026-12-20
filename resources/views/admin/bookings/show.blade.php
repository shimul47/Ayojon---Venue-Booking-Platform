{{-- Admin: one booking, read only. Links lead to what the admin may change. --}}
@use('App\Enums\BookingStatus')
@php
    $owner = $booking->venue->owner;
    $payments = $booking->payments->filter(fn ($payment) => $payment->status->isSettled());
@endphp

<x-layouts.admin :title="'Booking '.$booking->booking_code">
    <a href="{{ route('admin.bookings.index') }}" class="text-sm underline underline-offset-4">&larr; All bookings</a>
    <div class="mt-2 flex flex-wrap items-center gap-3">
        <h1 class="text-2xl font-bold">{{ $booking->booking_code }}</h1>
        <x-badge :variant="$booking->status->badge()">{{ $booking->status === BookingStatus::Pending ? 'Waiting for owner' : $booking->status->ownerLabel() }}</x-badge>
    </div>
    @if ($booking->status === BookingStatus::Pending) <p class="mt-1 text-sm text-zinc-600">The owner must answer by {{ $booking->respond_by->format('j M, g:i A') }}.</p> @endif
    @if ($booking->status === BookingStatus::Approved) <p class="mt-1 text-sm text-zinc-600">The customer must pay by {{ $booking->pay_by->format('j M, g:i A') }}.</p> @endif

    <div class="mt-6 grid gap-4 xl:grid-cols-[1fr_22rem]">
        <div class="min-w-0 space-y-4">
            @include('bookings._details', ['forAdmin' => true])
        </div>

        <aside class="space-y-4">
            @foreach (['Customer' => $booking->customer, 'Venue owner' => $owner] as $title => $person)
                <x-card :title="$title">
                    @if ($person)
                        <p class="text-sm font-semibold">{{ $person->name }}</p>
                        <p class="break-all text-sm text-zinc-600">{{ $person->email }}</p>
                        @if ($phone = $person->ownerProfile?->business_phone ?? $person->phone) <p class="text-sm text-zinc-600">{{ $phone }}</p> @endif
                        @if (auth()->user()->can('users.manage') && ! $person->trashed()) <x-button :href="route('admin.users.show', $person)" variant="secondary" size="sm" class="mt-3">Open account</x-button> @endif
                    @else
                        <p class="text-sm text-zinc-600">Deleted account</p>
                    @endif
                </x-card>
            @endforeach

            @if (($payments->isNotEmpty() && auth()->user()->can('refunds.manage')) || (($booking->payout || $booking->commission) && auth()->user()->can('payouts.manage')))
                <x-card title="Money">
                    <div class="flex flex-col items-start gap-2">
                        @can('refunds.manage')
                            @foreach ($payments as $payment) <x-button :href="route('admin.payments.show', $payment)" variant="secondary" size="sm">Payment of {{ taka($payment->amount) }}: refund or cancel</x-button> @endforeach
                        @endcan
                        @can('payouts.manage')
                            @if ($booking->payout) <x-button :href="route('admin.payouts.show', $booking->payout)" variant="secondary" size="sm">Payout to the owner</x-button> @endif
                            @if ($booking->commission) <x-button :href="route('admin.commissions.show', $booking->commission)" variant="secondary" size="sm">Commission</x-button> @endif
                        @endcan
                    </div>
                </x-card>
            @endif

            <x-card title="Refund policy of this booking">
                <ul class="list-disc space-y-1 pl-5 text-sm text-zinc-600">
                    @foreach ($booking->refundRules() as $rule) <li>{{ $rule->sentence() }}</li> @endforeach
                </ul>
            </x-card>
        </aside>
    </div>
</x-layouts.admin>
