{{-- Admin: money to transfer to owners. --}}
@use('App\Enums\PayoutStatus')
@php
    $tabs = [PayoutStatus::Ready, PayoutStatus::OnHold, PayoutStatus::Paid, PayoutStatus::Cancelled];
@endphp

<x-layouts.admin title="Owner payouts">
    <h1 class="mb-6 text-2xl font-bold sm:text-3xl">Owner payouts</h1>

    <x-card>
        <nav class="mb-4 flex gap-1 overflow-x-auto border-b border-zinc-200 text-sm" aria-label="Payout status">
            @foreach ($tabs as $status)
                <a href="{{ route('admin.payouts.index', ['tab' => $status->value]) }}"
                   @if ($tab === $status) aria-current="page" @endif
                   class="-mb-px whitespace-nowrap border-b-2 px-3 py-2 {{ $tab === $status ? 'border-zinc-900 font-semibold' : 'border-transparent text-zinc-600 hover:text-zinc-900' }}">
                    {{ $status->label() }} ({{ $counts[$status->value]->total ?? 0 }})
                </a>
            @endforeach
        </nav>

        @if ($payouts->isEmpty())
            <p class="text-sm text-zinc-600">{{ $tab === PayoutStatus::Ready ? 'Nothing to pay right now.' : 'Nothing here.' }}</p>
        @else
            <p class="mb-3 text-sm text-zinc-600">Together {{ taka($counts[$tab->value]->amount ?? 0) }}</p>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-sm">
                    <thead class="bg-zinc-50 text-xs text-zinc-600">
                        <tr>
                            <th class="px-3 py-2 font-semibold">Owner</th>
                            <th class="px-3 py-2 font-semibold">Booking</th>
                            <th class="px-3 py-2 font-semibold">Amount</th>
                            <th class="px-3 py-2 font-semibold">{{ $tab === PayoutStatus::Paid ? 'Paid' : 'Ready on' }}</th>
                            <th class="px-3 py-2"><span class="sr-only">Open</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200">
                        @foreach ($payouts as $payout)
                            <tr class="align-top">
                                <td class="px-3 py-3">
                                    <span class="font-semibold">{{ $payout->owner->ownerProfile?->business_name ?? $payout->owner->name }}</span>
                                    @if (! $payout->status->isDone() && ! $payout->owner->payoutAccount) <span class="block text-xs font-semibold text-red-700">No payout account yet</span> @endif
                                    @if ($payout->note) <span class="block text-xs text-zinc-500">{{ $payout->note }}</span> @endif
                                </td>
                                <td class="px-3 py-3">{{ $payout->booking->booking_code }}<span class="block text-xs text-zinc-500">{{ $payout->booking->venue->name }}</span></td>
                                <td class="px-3 py-3">{{ taka($payout->amount) }}</td>
                                <td class="px-3 py-3">{{ ($payout->paid_at ?? $payout->release_on)->format('j M Y') }}</td>
                                <td class="px-3 py-3 text-right"><x-button :href="route('admin.payouts.show', $payout)" variant="secondary" size="sm">Open</x-button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $payouts->links() }}</div>
        @endif
    </x-card>
</x-layouts.admin>
