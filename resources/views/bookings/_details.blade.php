{{--
    Booking details, amounts and history. Used by the customer and owner booking pages.
    @include('bookings._details', ['booking' => $booking, 'forOwner' => true]), or 'forAdmin' => true
--}}
@php
    $forAdmin ??= false;
    $forOwner = $forAdmin || ($forOwner ?? false);
    $receive = $forAdmin ? 'The owner receives' : 'You receive';
@endphp

<x-card title="Booking">
    <dl class="grid gap-3 text-sm sm:grid-cols-2">
        <div><dt class="text-xs font-semibold text-zinc-500">Venue</dt><dd>{{ $booking->venue->name }} · {{ $booking->space->name }}</dd></div>
        <div><dt class="text-xs font-semibold text-zinc-500">When</dt><dd>{{ $booking->whenLabel() }}</dd></div>
        <div><dt class="text-xs font-semibold text-zinc-500">Guests</dt><dd>{{ number_format($booking->guest_count) }}</dd></div>
        <div><dt class="text-xs font-semibold text-zinc-500">Event</dt><dd>{{ App\Models\CustomerPreset::EVENT_TYPES[$booking->event_type] ?? '—' }}</dd></div>
        @if ($booking->customer_note)
            <div class="sm:col-span-2"><dt class="text-xs font-semibold text-zinc-500">Message from the customer</dt><dd class="whitespace-pre-line">{{ $booking->customer_note }}</dd></div>
        @endif
        @if ($booking->rejection_reason)
            <div class="sm:col-span-2"><dt class="text-xs font-semibold text-zinc-500">Reason for rejection</dt><dd>{{ $booking->rejection_reason }}</dd></div>
        @endif
        @if ($booking->cancellation_reason)
            <div class="sm:col-span-2"><dt class="text-xs font-semibold text-zinc-500">Reason for cancelling</dt><dd>{{ $booking->cancellation_reason }}</dd></div>
        @endif
        @if ($booking->expiry_reason)
            <div class="sm:col-span-2"><dt class="text-xs font-semibold text-zinc-500">Why it expired</dt><dd>{{ $booking->expiry_reason->label() }}</dd></div>
        @endif
    </dl>
</x-card>

<x-card title="Amounts">
    @php($units = rtrim(rtrim((string) $booking->billable_units, '0'), '.'))
    <dl class="space-y-2 text-sm">
        <div class="flex justify-between gap-4">
            <dt class="text-zinc-600">
                {{ taka($booking->unit_price) }}{{ $booking->slot_id ? ' / slot' : ($booking->is_full_day ? ' / day' : ' × '.$units.' h') }}
                @if ($booking->is_weekend) (weekend price) @endif
            </dt>
            <dd class="font-semibold">{{ taka($booking->total_price) }}</dd>
        </div>
        <div class="flex justify-between gap-4"><dt class="text-zinc-600">Down payment, paid online</dt><dd>{{ taka($booking->down_payment_amount) }}</dd></div>
        @if ((float) $booking->coupon_discount > 0)
            <div class="flex justify-between gap-4"><dt class="text-zinc-600">Coupon (paid by {{ config('app.name') }})</dt><dd>−{{ taka($booking->coupon_discount) }}</dd></div>
        @endif
        <div class="flex justify-between gap-4">
            <dt class="text-zinc-600">Rest, paid at the venue</dt>
            <dd>{{ taka($booking->balance_due_at_venue) }} @if ($booking->balance_status === 'paid') <span class="text-xs text-zinc-500">(paid)</span> @endif</dd>
        </div>

        @foreach ($booking->payments->filter(fn ($p) => $p->status === App\Enums\PaymentStatus::Completed || $p->refunds->isNotEmpty()) as $payment)
            <div class="flex justify-between gap-4">
                <dt class="text-zinc-600">Paid by card, {{ $payment->paid_at->format('j M Y, g:i A') }}</dt>
                <dd>{{ taka($payment->amount) }} <span class="block break-all text-right text-xs text-zinc-500">{{ $payment->gateway_trx_id }}</span></dd>
            </div>
            @foreach ($payment->refunds as $refund)
                <div class="flex justify-between gap-4">
                    <dt class="text-zinc-600">
                        @if ($refund->status === App\Enums\RefundStatus::Succeeded)
                            Refunded to the card, {{ $refund->refunded_at->format('j M Y, g:i A') }}
                        @elseif ($refund->status === App\Enums\RefundStatus::Pending)
                            Refund on its way
                        @else
                            Refund delayed, {{ config('app.name') }} is looking into it
                        @endif
                        <span class="block text-xs text-zinc-500">{{ $refund->reason }}</span>
                    </dt>
                    <dd>−{{ taka($refund->amount) }}</dd>
                </div>
            @endforeach
        @endforeach

        @if ($forOwner && $booking->confirmed_at && $booking->status === App\Enums\BookingStatus::Cancelled)
            <p class="mt-3 border-t border-zinc-200 pt-3 text-zinc-600">This booking was cancelled after it was paid. {{ $booking->payout && $booking->payout->status !== App\Enums\PayoutStatus::Cancelled ? $receive.' '.taka($booking->payout->amount).' of the down payment, with no commission taken.' : $receive.' nothing for it.' }}</p>
        @elseif ($forOwner)
            <div class="mt-3 border-t border-zinc-200 pt-3"></div>
            @php($rate = rtrim(rtrim((string) $booking->commission_rate, '0'), '.'))
            @if ($booking->commissionWithheld() > 0)
                <div class="flex justify-between gap-4"><dt class="text-zinc-600">Commission kept from the down payment ({{ $rate }}% of the total)</dt><dd>−{{ taka($booking->commissionWithheld()) }}</dd></div>
            @endif
            <div class="flex justify-between gap-4"><dt class="font-semibold">{{ $receive }} from {{ config('app.name') }} after the event</dt><dd class="font-semibold">{{ taka($booking->payout?->amount ?? $booking->owner_payout_amount) }}@if ($booking->payout) <span class="text-xs font-normal text-zinc-500">({{ strtolower($booking->payout->status->label()) }})</span>@endif</dd></div>
            @if ($booking->commissionOwed() > 0)
                <div class="flex justify-between gap-4">
                    <dt class="text-zinc-600">Commission {{ $forAdmin ? 'the owner pays' : 'you pay' }} after the event ({{ $rate }}% of the total)</dt>
                    <dd>{{ taka($booking->commissionOwed()) }}@if ($booking->commission) <span class="text-xs text-zinc-500">({{ strtolower($booking->commission->status->label()) }})</span>@endif</dd>
                </div>
            @endif
        @else
            <div class="mt-3 border-t border-zinc-200 pt-3"></div>
            <div class="flex justify-between gap-4"><dt class="font-semibold">{{ $booking->confirmed_at ? 'Paid online' : 'To pay online' }}</dt><dd class="font-semibold">{{ taka($booking->amount_paid_online) }}</dd></div>
        @endif
    </dl>
</x-card>

<x-card title="History">
    <ol class="space-y-3 text-sm">
        @foreach ($booking->histories as $history)
            <li>
                <span class="font-semibold">{{ $history->label() }}</span>
                @if ($history->changedBy) by {{ $history->changedBy->id === $booking->user_id ? 'customer' : $history->changedBy->name }} @endif
                <span class="block text-xs text-zinc-500">{{ $history->created_at->format('j M Y, g:i A') }}</span>
                @if ($history->note) <span class="block text-xs text-zinc-600">{{ $history->note }}</span> @endif
            </li>
        @endforeach
    </ol>
</x-card>
