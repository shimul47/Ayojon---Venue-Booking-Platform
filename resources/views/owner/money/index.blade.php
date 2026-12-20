{{-- Owner: payouts to receive (the down payment less our commission), commission left from older bookings, and the payout account. --}}
@use('App\Enums\CommissionStatus')
@use('App\Enums\PayoutStatus')
@use('App\Enums\TransferMethod')
@php
    $overdue = $owed->filter(fn ($c) => $c->isOverdue());
@endphp

<x-layouts.owner title="Payouts and commission">
    <h1 class="mb-6 text-2xl font-bold sm:text-3xl">Payouts and commission</h1>

    @if ($overdue->isNotEmpty())
        <p role="alert" class="mb-4 rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ taka($overdue->sum('amount')) }} commission is overdue. Your venues are hidden from customers until it is paid.
        </p>
    @endif

    <div @class(['mb-4 grid gap-4', 'sm:grid-cols-3' => $owed->isNotEmpty(), 'sm:grid-cols-2' => $owed->isEmpty()])>
        <x-stat label="You will receive" :value="taka($coming)" hint="Payouts on hold or ready to pay" />
        <x-stat label="Received so far" :value="taka($received)" />
        @if ($owed->isNotEmpty())
            <x-stat label="Commission to pay" :value="taka($owed->sum('amount'))" :hint="'From older bookings. Next due '.$owed->first()->due_on->format('j M Y')" />
        @endif
    </div>

    <div class="grid gap-4 xl:grid-cols-[1fr_22rem]">
        <div class="min-w-0 space-y-4">
            <p class="rounded-md bg-zinc-100 px-4 py-3 text-sm text-zinc-700">Our commission is kept from each down payment, and you receive the rest after the event. You don't pay us anything. If a paid booking is cancelled, no commission is taken: you get everything the customer doesn't get back.</p>

            @if ($owed->isNotEmpty())
            <x-card title="Commission to pay">
                    <p class="mb-2 text-sm text-zinc-600">For bookings made before 21 Dec 2026, when the whole down payment went to you.</p>
                    <ul class="divide-y divide-zinc-200 text-sm">
                        @foreach ($owed as $commission)
                            <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                                <div>
                                    <a href="{{ route('owner.bookings.show', $commission->booking) }}" class="font-semibold underline underline-offset-4">{{ $commission->booking->booking_code }}</a>
                                    <span class="block text-xs {{ $commission->isOverdue() ? 'font-semibold text-red-700' : 'text-zinc-500' }}">
                                        {{ $commission->isOverdue() ? 'Overdue since' : 'Due' }} {{ $commission->due_on->format('j M Y') }}
                                    </span>
                                </div>
                                <form method="POST" action="{{ route('owner.commissions.pay', $commission) }}">
                                    @csrf
                                    <x-button size="sm">Pay {{ taka($commission->amount) }} online</x-button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-3 text-xs text-zinc-500">You can also pay by bank, bKash or Nagad. Contact us, and we record your payment.</p>
            </x-card>
            @endif

            <x-card title="Payouts">
                @if ($payouts->isEmpty())
                    <p class="text-sm text-zinc-600">No payouts yet. For every confirmed booking you get the down payment, less our commission, after the event.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[560px] text-left text-sm">
                            <thead class="bg-zinc-50 text-xs text-zinc-600">
                                <tr>
                                    <th class="px-3 py-2 font-semibold">Booking</th>
                                    <th class="px-3 py-2 font-semibold">Amount</th>
                                    <th class="px-3 py-2 font-semibold">Status</th>
                                    <th class="px-3 py-2 font-semibold">Details</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-200">
                                @foreach ($payouts as $payout)
                                    <tr class="align-top">
                                        <td class="px-3 py-3"><a href="{{ route('owner.bookings.show', $payout->booking) }}" class="font-semibold underline underline-offset-4">{{ $payout->booking->booking_code }}</a></td>
                                        <td class="px-3 py-3">
                                            <span class="{{ $payout->status === PayoutStatus::Cancelled ? 'text-zinc-500 line-through' : 'font-semibold' }}">{{ taka($payout->amount) }}</span>
                                            @if ($payout->status !== PayoutStatus::Cancelled && $payout->booking->commissionWithheld() > 0 && to_paisa($payout->amount) === to_paisa($payout->booking->owner_payout_amount))
                                                <span class="block whitespace-nowrap text-xs text-zinc-500">{{ taka($payout->booking->down_payment_amount) }} − {{ taka($payout->booking->commissionWithheld()) }} commission</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3"><x-badge :variant="$payout->status->badge()">{{ $payout->status->label() }}</x-badge></td>
                                        <td class="px-3 py-3 text-xs text-zinc-600">
                                            @if ($payout->status === PayoutStatus::Paid)
                                                {{ $payout->paid_at->format('j M Y') }}, transaction {{ $payout->transaction_id }}<span class="block">{{ $payout->paid_to }}</span>
                                            @elseif ($payout->status === PayoutStatus::OnHold)
                                                Ready on {{ $payout->release_on->format('j M Y') }}
                                            @elseif ($payout->status === PayoutStatus::Ready)
                                                {{ $account ? 'We will transfer it soon' : 'Add your payout account first' }}
                                            @endif
                                            @if ($payout->note) <span class="block">{{ $payout->note }}</span> @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-4">{{ $payouts->links() }}</div>
                @endif
            </x-card>

            @if ($settled->isNotEmpty())
                <x-card title="Latest settled commission">
                    <ul class="divide-y divide-zinc-200 text-sm">
                        @foreach ($settled as $commission)
                            <li class="flex justify-between gap-4 py-2">
                                <span>{{ $commission->booking->booking_code }}
                                    <span class="block text-xs text-zinc-500">
                                        @if ($commission->status === CommissionStatus::Paid)
                                            Paid {{ $commission->paid_at->format('j M Y') }}, {{ $commission->method === 'stripe' ? 'online' : TransferMethod::from($commission->method)->label() }}
                                        @else
                                            Waived: {{ $commission->note }}
                                        @endif
                                    </span>
                                </span>
                                <span>{{ taka($commission->amount) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif
        </div>

        <aside>
            <x-card title="Your payout account">
                @unless ($account)
                    <p class="mb-3 text-sm text-zinc-600">Tell us where to send your money.</p>
                @endunless
                <form method="POST" action="{{ route('owner.payout-account.update') }}" class="space-y-3">
                    @csrf
                    @method('PUT')
                    <x-select name="method" label="Receive by" :options="TransferMethod::options()" :value="$account?->method->value ?? 'bank'" />
                    <x-input name="account_name" label="Account holder" :value="$account?->account_name" maxlength="255" required />
                    <x-input name="account_number" label="Account or mobile number" :value="$account?->account_number" inputmode="numeric" autocomplete="off" required />
                    <div data-show-when="method=bank" class="space-y-3">
                        <x-input name="bank_name" label="Bank" :value="$account?->bank_name" maxlength="255" required />
                        <x-input name="branch" label="Branch" :value="$account?->branch" maxlength="255" required />
                        <x-input name="routing_number" label="Routing number (optional)" :value="$account?->routing_number" inputmode="numeric" maxlength="9" />
                    </div>
                    <x-button class="w-full">Save account</x-button>
                </form>
            </x-card>
        </aside>
    </div>
</x-layouts.owner>
