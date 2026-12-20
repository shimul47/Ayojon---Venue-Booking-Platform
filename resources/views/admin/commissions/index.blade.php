{{-- Admin: commission owners still owe for bookings made before 21 Dec 2026. Newer ones have it kept from the down payment. --}}
@php
    $tabs = ['overdue' => 'Overdue', 'unpaid' => 'All unpaid', 'settled' => 'Settled'];
@endphp

<x-layouts.admin title="Commission">
    <h1 class="text-2xl font-bold sm:text-3xl">Commission</h1>
    <p class="mb-6 mt-1 text-sm text-zinc-600">Only bookings made before 21 Dec 2026 are here. For newer ones the commission is kept from the down payment, and the owner receives the rest.</p>

    <x-card>
        <nav class="mb-4 flex gap-1 overflow-x-auto border-b border-zinc-200 text-sm" aria-label="Commission status">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('admin.commissions.index', ['tab' => $key]) }}"
                   @if ($tab === $key) aria-current="page" @endif
                   class="-mb-px whitespace-nowrap border-b-2 px-3 py-2 {{ $tab === $key ? 'border-zinc-900 font-semibold' : 'border-transparent text-zinc-600 hover:text-zinc-900' }}">
                    {{ $label }} ({{ $counts[$key] }})
                </a>
            @endforeach
        </nav>

        @if ($commissions->isEmpty())
            <p class="text-sm text-zinc-600">{{ $tab === 'overdue' ? 'No owner is late.' : 'Nothing here.' }}</p>
        @else
            <p class="mb-3 text-sm text-zinc-600">Together {{ taka($totals[$tab]) }}.{{ $tab === 'overdue' ? ' The venues of these owners are hidden until they pay.' : '' }}</p>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-sm">
                    <thead class="bg-zinc-50 text-xs text-zinc-600">
                        <tr>
                            <th class="px-3 py-2 font-semibold">Owner</th>
                            <th class="px-3 py-2 font-semibold">Booking</th>
                            <th class="px-3 py-2 font-semibold">Amount</th>
                            <th class="px-3 py-2 font-semibold">Due</th>
                            <th class="px-3 py-2 font-semibold">Status</th>
                            <th class="px-3 py-2"><span class="sr-only">Open</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200">
                        @foreach ($commissions as $commission)
                            <tr class="align-top">
                                <td class="px-3 py-3 font-semibold">{{ $commission->owner->ownerProfile?->business_name ?? $commission->owner->name }}</td>
                                <td class="px-3 py-3">{{ $commission->booking->booking_code }}<span class="block text-xs text-zinc-500">{{ $commission->booking->venue->name }}</span></td>
                                <td class="px-3 py-3">{{ taka($commission->amount) }}</td>
                                <td class="px-3 py-3 {{ $commission->isOverdue() ? 'font-semibold text-red-700' : '' }}">{{ $commission->due_on->format('j M Y') }}</td>
                                <td class="px-3 py-3"><x-badge :variant="$commission->isOverdue() ? 'danger' : ($commission->status->value === 'unpaid' ? 'warning' : 'success')">{{ $commission->status->label() }}</x-badge></td>
                                <td class="px-3 py-3 text-right"><x-button :href="route('admin.commissions.show', $commission)" variant="secondary" size="sm">Open</x-button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $commissions->links() }}</div>
        @endif
    </x-card>
</x-layouts.admin>
