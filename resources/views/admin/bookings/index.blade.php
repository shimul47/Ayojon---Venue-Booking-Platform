{{-- Admin: every booking. --}}
<x-layouts.admin title="All bookings">
    <h1 class="mb-6 text-2xl font-bold sm:text-3xl">All bookings</h1>

    <x-card>
        <form method="GET" class="mb-4 flex flex-wrap items-end gap-3">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="w-full sm:w-72"><x-input name="q" label="Code, customer or venue" :value="$filters['q'] ?? ''" placeholder="AJ-2026-000123" /></div>
            <x-input name="from" type="date" label="Event from" :value="$filters['from'] ?? ''" />
            <x-input name="to" type="date" label="Event until" :value="$filters['to'] ?? ''" />
            <x-button variant="secondary">Search</x-button>
            @if ($filters) <x-button :href="route('admin.bookings.index', ['tab' => $tab])" variant="link" class="py-2.5">Clear</x-button> @endif
        </form>
        <x-tabs :tabs="['all' => 'All', 'requests' => 'Requests', 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'closed' => 'Rejected, expired, cancelled']" :counts="$counts" :current="$tab"
                :url="fn ($key) => route('admin.bookings.index', ['tab' => $key, ...$filters])" label="Bookings" />

        @if ($bookings->isEmpty())
            <p class="text-sm text-zinc-600">No bookings found.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead class="bg-zinc-50 text-xs text-zinc-600">
                        <tr>
                            <th class="px-3 py-2 font-semibold">Booking</th>
                            <th class="px-3 py-2 font-semibold">Customer</th>
                            <th class="px-3 py-2 font-semibold">When</th>
                            <th class="px-3 py-2 font-semibold">Total</th>
                            <th class="px-3 py-2 font-semibold">Status</th>
                            <th class="px-3 py-2"><span class="sr-only">Open</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200">
                        @foreach ($bookings as $booking)
                            <tr class="align-top">
                                <td class="px-3 py-3"><span class="font-semibold">{{ $booking->booking_code }}</span><span class="block text-xs text-zinc-500">{{ $booking->venue->name }} · {{ $booking->space->name }}</span></td>
                                <td class="px-3 py-3">{{ $booking->customer->name }}</td>
                                <td class="px-3 py-3">{{ $booking->whenLabel() }}</td>
                                <td class="px-3 py-3">{{ taka($booking->total_price) }}</td>
                                <td class="px-3 py-3"><x-badge :variant="$booking->status->badge()">{{ $booking->status === App\Enums\BookingStatus::Pending ? 'Waiting for owner' : $booking->status->ownerLabel() }}</x-badge></td>
                                <td class="px-3 py-3 text-right"><x-button :href="route('admin.bookings.show', $booking)" variant="secondary" size="sm">Open</x-button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $bookings->links() }}</div>
        @endif
    </x-card>
</x-layouts.admin>
