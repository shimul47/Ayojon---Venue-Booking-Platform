{{-- Admin: one payment. Refund it, cancel its booking, or decide about a payment in review. --}}
@use('App\Enums\BookingStatus')
@use('App\Enums\PaymentStatus')
@use('App\Enums\RefundStatus')
@php
    $booking = $payment->booking;
@endphp

<x-layouts.admin :title="'Payment for '.$booking->booking_code">
    <a href="{{ route('admin.payments.index') }}" class="text-sm underline underline-offset-4">&larr; Payments and refunds</a>

    <div class="mt-2 flex flex-wrap items-center gap-3">
        <h1 class="text-2xl font-bold">{{ taka($payment->amount) }} for {{ $booking->booking_code }}</h1>
        <x-badge :variant="$booking->status->badge()">{{ $booking->status->ownerLabel() }}</x-badge>
    </div>

    @if ($payment->needs_attention)
        <p role="alert" class="mt-4 rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            Needs your decision: {{ $payment->attentionReason() }}.
        </p>
    @endif

    <div class="mt-6 grid gap-4 xl:grid-cols-[1fr_22rem]">
        <div class="min-w-0 space-y-4">
            <x-card title="Payment">
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs font-semibold text-zinc-500">Customer</dt><dd>{{ $booking->customer->name }}<span class="block break-all text-zinc-600">{{ $booking->customer->email }}</span></dd></div>
                    <div><dt class="text-xs font-semibold text-zinc-500">Venue</dt><dd>{{ $booking->venue->name }} · {{ $booking->space->name }}</dd></div>
                    <div><dt class="text-xs font-semibold text-zinc-500">Event</dt><dd>{{ $booking->whenLabel() }}</dd></div>
                    <div><dt class="text-xs font-semibold text-zinc-500">Paid</dt><dd>{{ $payment->paid_at?->format('j M Y, g:i A') }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-xs font-semibold text-zinc-500">Stripe payment</dt><dd class="break-all">{{ $payment->gateway_trx_id ?? '—' }}</dd></div>
                </dl>
            </x-card>

            <x-card title="Refunds">
                @if ($payment->refunds->isEmpty())
                    <p class="text-sm text-zinc-600">Nothing was refunded.</p>
                @else
                    <ul class="divide-y divide-zinc-200 text-sm">
                        @foreach ($payment->refunds as $refund)
                            <li class="py-3">
                                <div class="flex items-center justify-between gap-4">
                                    <span class="font-semibold">{{ taka($refund->amount) }}</span>
                                    <x-badge :variant="match ($refund->status) { RefundStatus::Succeeded => 'success', RefundStatus::Pending => 'warning', RefundStatus::Failed => 'danger' }">{{ $refund->status->label() }}</x-badge>
                                </div>
                                <p class="text-zinc-600">{{ $refund->reason }}</p>
                                @if ($refund->failure_reason) <p class="text-red-700">{{ $refund->failure_reason }}</p> @endif
                                <p class="break-all text-xs text-zinc-500">
                                    {{ $refund->created_at->format('j M Y, g:i A') }}
                                    @if ($refund->requestedBy) · by {{ $refund->requestedBy->name }} @endif
                                    @if ($refund->gateway_refund_id) · {{ $refund->gateway_refund_id }} @endif
                                </p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>

        <aside class="space-y-4">
            @if ($payment->canBeAccepted())
                <x-card title="Use for the booking">
                    <p class="text-sm text-zinc-600">The booking asks for {{ taka($booking->amount_paid_online) }}; we asked the customer for {{ taka($payment->amount) }}. Check in Stripe what was really paid first.</p>
                    <form method="POST" action="{{ route('admin.payments.accept', $payment) }}" class="mt-3" data-confirm="Confirm the booking with this payment?">
                        @csrf
                        <x-button class="w-full">Confirm the booking</x-button>
                    </form>
                </x-card>
            @endif

            @if ($booking->status === BookingStatus::Confirmed && $payment->status === PaymentStatus::Completed && $booking->startsAt()->isFuture())
                <x-card title="Cancel the booking">
                    <p class="text-sm text-zinc-600">For when the event can't take place. Frees the date, refunds everything that is left and tells the customer and the owner.</p>
                    <form method="POST" action="{{ route('admin.payments.cancel-booking', $payment) }}" class="mt-3 space-y-3" data-confirm="Cancel this booking and refund the customer?">
                        @csrf
                        <x-input name="cancel_reason" label="Reason (the customer and the owner see this)" required minlength="5" maxlength="200" />
                        <x-button variant="secondary" class="w-full">Cancel and refund</x-button>
                    </form>
                </x-card>
            @endif

            @if ($left > 0)
                <x-card title="Refund money">
                    <p class="text-sm text-zinc-600">Up to {{ taka($left / 100) }}. This does not cancel the booking.</p>
                    <form method="POST" action="{{ route('admin.payments.refund', $payment) }}" class="mt-3 space-y-3" data-confirm="Send this money back to the customer?">
                        @csrf
                        <input type="hidden" name="left" value="{{ $left }}">
                        <x-input name="amount" type="number" label="Amount (৳)" :value="$left / 100" min="1" :max="$left / 100" step="0.01" required />
                        <x-input name="reason" label="Reason (the customer sees this)" required minlength="5" maxlength="200" />
                        <x-button variant="secondary" class="w-full">Refund</x-button>
                    </form>
                </x-card>
            @endif

            @if ($payment->canBeMarkedHandled())
                <x-card title="Solved another way?">
                    <p class="text-sm text-zinc-600">For example refunded in Stripe or by bank transfer. This only removes it from the list.</p>
                    <form method="POST" action="{{ route('admin.payments.handled', $payment) }}" class="mt-3 space-y-3">
                        @csrf
                        <x-input name="note" label="What was done (only admins see this)" required minlength="5" maxlength="255" />
                        <x-button variant="secondary" class="w-full">Mark as handled</x-button>
                    </form>
                </x-card>
            @endif
        </aside>
    </div>
</x-layouts.admin>
