{{-- Admin: payments that need a decision, refunds, and everything that was paid. --}}
@php
    $tabs = ['attention' => 'Needs attention', 'refunds' => 'Refunds', 'all' => 'All payments'];
@endphp

<x-layouts.admin title="Payments and refunds">
    <h1 class="mb-6 text-2xl font-bold sm:text-3xl">Payments and refunds</h1>

    <x-card>
        <nav class="flex gap-1 overflow-x-auto border-b border-zinc-200 text-sm" aria-label="Payments">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('admin.payments.index', ['tab' => $key]) }}"
                   @if ($tab === $key) aria-current="page" @endif
                   class="-mb-px whitespace-nowrap border-b-2 px-3 py-2 {{ $tab === $key ? 'border-zinc-900 font-semibold' : 'border-transparent text-zinc-600 hover:text-zinc-900' }}">
                    {{ $label }} ({{ $counts[$key] }})
                </a>
            @endforeach
        </nav>

        <form method="GET" class="my-4 flex max-w-md items-end gap-2">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="flex-1"><x-input name="q" label="Booking code or Stripe payment" :value="$search" placeholder="AJ-2026-000123" /></div>
            <x-button variant="secondary">Search</x-button>
        </form>

        @if ($payments->isEmpty())
            <p class="text-sm text-zinc-600">{{ $search !== '' ? 'Nothing found.' : ($tab === 'attention' ? 'Nothing needs your attention.' : 'Nothing here yet.') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-sm">
                    <thead class="bg-zinc-50 text-xs text-zinc-600">
                        <tr>
                            <th class="px-3 py-2 font-semibold">Booking</th>
                            <th class="px-3 py-2 font-semibold">Customer</th>
                            <th class="px-3 py-2 font-semibold">Paid</th>
                            <th class="px-3 py-2 font-semibold">Refunds</th>
                            <th class="px-3 py-2"><span class="sr-only">Open</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200">
                        @foreach ($payments as $payment)
                            <tr class="align-top">
                                <td class="px-3 py-3">
                                    <span class="font-semibold">{{ $payment->booking->booking_code }}</span>
                                    <x-badge :variant="$payment->booking->status->badge()">{{ $payment->booking->status->ownerLabel() }}</x-badge>
                                    <span class="block text-xs text-zinc-500">{{ $payment->booking->venue->name }}</span>
                                    @if ($payment->needs_attention)
                                        <span class="block text-xs font-semibold text-red-700">{{ $payment->attentionReason() }}</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3">{{ $payment->booking->customer->name }}</td>
                                <td class="px-3 py-3">{{ taka($payment->amount) }}<span class="block text-xs text-zinc-500">{{ $payment->paid_at?->format('j M Y, g:i A') }}</span></td>
                                <td class="px-3 py-3">
                                    @forelse ($payment->refunds as $refund)
                                        <span class="block">{{ taka($refund->amount) }} <span class="text-xs text-zinc-500">{{ $refund->status->label() }}</span></span>
                                    @empty
                                        <span class="text-zinc-500">–</span>
                                    @endforelse
                                </td>
                                <td class="px-3 py-3 text-right"><x-button :href="route('admin.payments.show', $payment)" variant="secondary" size="sm">Open</x-button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $payments->links() }}</div>
        @endif
    </x-card>
</x-layouts.admin>
