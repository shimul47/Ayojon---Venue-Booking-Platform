{{-- Admin: one payout. Record the transfer, or change the amount before it is paid. --}}
@use('App\Enums\PayoutStatus')
@use('App\Enums\RefundStatus')
@php
    $booking = $payout->booking;
    $refunded = $booking->payments->flatMap->refunds->where('status', '!=', RefundStatus::Failed)->sum('amount');
@endphp

<x-layouts.admin :title="'Payout for '.$booking->booking_code">
    <a href="{{ route('admin.payouts.index') }}" class="text-sm underline underline-offset-4">&larr; Owner payouts</a>

    <div class="mt-2 flex flex-wrap items-center gap-3">
        <h1 class="text-2xl font-bold">{{ taka($payout->amount) }} for {{ $booking->booking_code }}</h1>
        <x-badge :variant="$payout->status->badge()">{{ $payout->status->label() }}</x-badge>
    </div>

    <div class="mt-6 grid gap-4 xl:grid-cols-[1fr_22rem]">
        <div class="min-w-0 space-y-4">
            <x-card title="Payout">
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs font-semibold text-zinc-500">Owner</dt><dd>{{ $payout->owner->ownerProfile?->business_name ?? $payout->owner->name }}<span class="block break-all text-zinc-600">{{ $payout->owner->email }}</span></dd></div>
                    <div><dt class="text-xs font-semibold text-zinc-500">Event</dt><dd>{{ $booking->venue->name }} · {{ $booking->whenLabel() }}<span class="block text-zinc-600">{{ $booking->status->ownerLabel() }}</span></dd></div>
                    <div><dt class="text-xs font-semibold text-zinc-500">Down payment</dt><dd>{{ taka($booking->down_payment_amount) }}</dd></div>
                    <div><dt class="text-xs font-semibold text-zinc-500">Commission kept from it</dt><dd>{{ taka($booking->commissionWithheld()) }}@if ($booking->commissionWithheld() == 0) <span class="text-zinc-600">(older booking: the owner pays it after the event)</span>@endif</dd></div>
                    <div><dt class="text-xs font-semibold text-zinc-500">Refunded to the customer</dt><dd>{{ taka($refunded) }}</dd></div>
                    @if ($payout->note) <div class="sm:col-span-2"><dt class="text-xs font-semibold text-zinc-500">Note (the owner sees this)</dt><dd>{{ $payout->note }}</dd></div> @endif
                    @if ($booking->commission?->isOverdue()) <div class="sm:col-span-2 text-red-700">The commission for this booking ({{ taka($booking->commission->amount) }}) is overdue.</div> @endif
                </dl>
            </x-card>

            @if ($payout->status === PayoutStatus::Paid)
                <x-card title="Paid">
                    <p class="text-sm">{{ $payout->paid_at->format('j M Y, g:i A') }}, transaction <strong>{{ $payout->transaction_id }}</strong></p>
                    <p class="text-sm text-zinc-600">To {{ $payout->paid_to }}. Recorded by {{ $payout->paidBy?->name ?? 'an admin' }}.</p>
                </x-card>
            @elseif ($account)
                <x-card title="Send the money to">
                    <dl class="grid gap-3 text-sm sm:grid-cols-2">
                        <div><dt class="text-xs font-semibold text-zinc-500">Method</dt><dd>{{ $account->method->label() }}</dd></div>
                        <div><dt class="text-xs font-semibold text-zinc-500">Account holder</dt><dd>{{ $account->account_name }}</dd></div>
                        <div><dt class="text-xs font-semibold text-zinc-500">Number</dt><dd class="font-semibold">{{ $account->account_number }}</dd></div>
                        @if ($account->bank_name)
                            <div><dt class="text-xs font-semibold text-zinc-500">Bank</dt><dd>{{ $account->bank_name }}, {{ $account->branch }}{{ $account->routing_number ? ', routing '.$account->routing_number : '' }}</dd></div>
                        @endif
                    </dl>
                    @if ($account->updated_at->gt(now()->subDays(7)))
                        <p class="mt-3 text-sm text-amber-900">This account was saved or changed on {{ $account->updated_at->format('j M Y, g:i A') }}. If you are not sure, call the owner first.</p>
                    @endif
                </x-card>
            @else
                <x-card title="Send the money to"><p class="text-sm text-zinc-600">The owner has not added a payout account yet.</p></x-card>
            @endif
        </div>

        <aside class="space-y-4">
            @if ($payout->status === PayoutStatus::Ready && $account)
                <x-card title="Mark as paid">
                    <p class="text-sm text-zinc-600">Transfer {{ taka($payout->amount) }} first, then save the transaction ID.</p>
                    <form method="POST" action="{{ route('admin.payouts.paid', $payout) }}" class="mt-3 space-y-3" data-confirm="Did you transfer {{ taka($payout->amount) }}?">
                        @csrf
                        <input type="hidden" name="account" value="{{ $account->fingerprint() }}">
                        <input type="hidden" name="expected" value="{{ to_paisa($payout->amount) }}">
                        <x-input name="transaction_id" label="Transaction ID" minlength="4" maxlength="100" autocomplete="off" required />
                        <x-button class="w-full">Mark as paid</x-button>
                    </form>
                </x-card>
            @elseif ($payout->status === PayoutStatus::OnHold)
                <x-card title="On hold"><p class="text-sm text-zinc-600">Ready to pay on {{ $payout->release_on->format('j M Y') }}.</p></x-card>
            @endif

            @if ($payout->isOpen())
                <x-card title="Change the amount">
                    <form method="POST" action="{{ route('admin.payouts.adjust', $payout) }}" class="space-y-3" data-confirm="Change what the owner receives?">
                        @csrf
                        <input type="hidden" name="expected" value="{{ to_paisa($payout->amount) }}">
                        <x-input name="amount" type="number" label="New amount (৳), 0 to cancel the payout" :value="to_paisa($payout->amount) / 100" min="0" :max="to_paisa($booking->down_payment_amount) / 100" step="0.01" required />
                        <p class="text-xs text-zinc-500">Up to the whole down payment, {{ taka($booking->down_payment_amount) }}: more than {{ taka($booking->owner_payout_amount) }} gives commission back.</p>
                        <x-input name="note" label="Reason (the owner sees this)" minlength="5" maxlength="255" required />
                        <x-button variant="secondary" class="w-full">Change</x-button>
                    </form>
                </x-card>
            @endif
        </aside>
    </div>
</x-layouts.admin>
