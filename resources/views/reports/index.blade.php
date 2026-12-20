{{-- Bookings by event date, for an owner ($forAdmin false) or the whole platform. All numbers come from BookingReport. --}}
@use('App\Enums\BookingStatus')
@php
    $prefix = $forAdmin ? 'admin' : 'owner';
    $today = today();
    $presets = [
        'This year' => [$today->copy()->startOfYear(), $today->copy()->endOfYear()],
        'Last year' => [$today->copy()->subYear()->startOfYear(), $today->copy()->subYear()->endOfYear()],
        'This month' => [$today->copy()->startOfMonth(), $today->copy()->endOfMonth()],
        'Last month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
    ];
@endphp

<x-dynamic-component :component="'layouts.'.$prefix" title="Reports">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold sm:text-3xl">Reports</h1>
            <p class="mt-1 text-sm text-zinc-600">Events from {{ $report->period() }}.</p>
        </div>
        <div class="flex gap-2">
            <x-button :href="route($prefix.'.reports.csv', $report->query())" variant="secondary">Download CSV</x-button>
            <x-button :href="route($prefix.'.reports.pdf', $report->query())" variant="secondary">Download PDF</x-button>
        </div>
    </div>

    <form method="GET" class="mb-2 flex flex-wrap items-end gap-3">
        <x-input name="from" type="date" label="From" :value="$report->from->toDateString()" />
        <x-input name="to" type="date" label="Until" :value="$report->to->toDateString()" />
        <div class="w-full sm:w-56"><x-select name="venue" label="Venue" :options="$venueOptions" :value="$report->venueId" placeholder="All venues" /></div>
        <x-button>Show</x-button>
    </form>
    <p class="mb-6 flex flex-wrap gap-x-4 gap-y-1 text-sm">
        @foreach ($presets as $name => [$from, $to])
            <a href="{{ route($prefix.'.reports.index', array_filter(['from' => $from->toDateString(), 'to' => $to->toDateString(), 'venue' => $report->venueId])) }}" class="underline underline-offset-4">{{ $name }}</a>
        @endforeach
        <span class="text-zinc-500">At most {{ App\Queries\BookingReport::MAX_MONTHS }} months at once.</span>
    </p>

    <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Completed events" :value="number_format($totals['completed'])" :hint="$totals['cancelled'] ? $totals['cancelled'].' more cancelled late, with part of the down payment kept' : null" />
        <x-stat label="Booking value" :value="taka($totals['value'])" hint="Total price of the completed events" />
        @if ($forAdmin)
            <x-stat label="Commission earned" :value="taka($totals['commission'])" hint="From the completed events, paid or still to be paid" />
        @else
            <x-stat label="You earned" :value="taka($totals['earned'])" :hint="'After '.taka($totals['commission']).' commission'" />
        @endif
        <x-stat label="Confirmed, still to come" :value="number_format($totals['upcoming'])" :hint="$forAdmin ? taka($totals['upcoming_value']).' booking value' : 'Should bring you '.taka($totals['expected'])" />
    </div>

    @if ($report->from->format('Y-m') !== $report->to->format('Y-m'))
        <div class="mb-4 grid gap-4 xl:grid-cols-2">
            <x-bar-chart title="Bookings per month" hint="Confirmed and completed, by month of the event" :months="$months" value="count" />
            <x-bar-chart :title="$forAdmin ? 'Booking value per month' : 'Your earnings per month'" :hint="$forAdmin ? 'Total price, by month of the event' : 'After commission, with confirmed events still to come'" :months="$months" :value="$forAdmin ? 'value' : 'earned'" money />
        </div>
    @endif

    @if ($venues->count() > 1)
        <x-card :title="$forAdmin ? 'Top venues' : 'Your venues'" class="mb-4">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[520px] text-left text-sm">
                    <thead class="bg-zinc-50 text-xs text-zinc-600">
                        <tr><th class="px-3 py-2 font-semibold">Venue</th><th class="px-3 py-2 text-right font-semibold">Bookings</th><th class="px-3 py-2 text-right font-semibold">Value</th><th class="px-3 py-2 text-right font-semibold">Commission</th><th class="px-3 py-2 text-right font-semibold">{{ $forAdmin ? 'Owner earns' : 'You earn' }}</th></tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 tabular-nums">
                        @foreach ($venues as $venue)
                            <tr><td class="px-3 py-3 font-semibold">{{ $venue->name }}</td><td class="px-3 py-3 text-right">{{ number_format($venue->bookings) }}</td><td class="px-3 py-3 text-right">{{ taka($venue->total_value) }}</td><td class="px-3 py-3 text-right">{{ taka($venue->commission) }}</td><td class="px-3 py-3 text-right">{{ taka($venue->earned) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-xs text-zinc-500">Completed events and confirmed ones still to come{{ $venues->count() === 10 ? '. Only the 10 venues with the highest value' : '' }}.</p>
        </x-card>
    @endif

    <x-card title="Bookings">
        @if ($bookings->isEmpty())
            <p class="text-sm text-zinc-600">No confirmed or completed bookings in this period.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead class="bg-zinc-50 text-xs text-zinc-600">
                        <tr>
                            <th class="px-3 py-2 font-semibold">Booking</th><th class="px-3 py-2 font-semibold">Event</th>
                            @if ($withCustomer) <th class="px-3 py-2 font-semibold">Customer</th> @endif
                            <th class="px-3 py-2 font-semibold">Status</th><th class="px-3 py-2 text-right font-semibold">Total</th><th class="px-3 py-2 text-right font-semibold">Commission</th><th class="px-3 py-2 text-right font-semibold">{{ $forAdmin ? 'Owner earns' : 'You earn' }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200">
                        @foreach ($bookings as $booking)
                            <tr class="align-top">
                                <td class="px-3 py-3">
                                    @if (! $forAdmin || $withCustomer) <a href="{{ route($prefix.'.bookings.show', $booking) }}" class="font-semibold underline underline-offset-4">{{ $booking->booking_code }}</a> @else <span class="font-semibold">{{ $booking->booking_code }}</span> @endif
                                    <span class="block text-xs text-zinc-500">{{ $booking->venue->name }} · {{ $booking->space->name }}</span>
                                </td>
                                <td class="px-3 py-3">{{ $booking->booking_date->format('j M Y') }}</td>
                                @if ($withCustomer) <td class="px-3 py-3">{{ $booking->customer->name }}</td> @endif
                                <td class="px-3 py-3"><x-badge :variant="$booking->status->badge()">{{ $booking->status->label() }}</x-badge></td>
                                <td class="px-3 py-3 text-right tabular-nums {{ $booking->status === BookingStatus::Cancelled ? 'text-zinc-400 line-through' : '' }}">{{ taka($booking->total_price) }}</td>
                                <td class="px-3 py-3 text-right tabular-nums">{{ taka($booking->commission_due) }}</td>
                                <td class="px-3 py-3 text-right tabular-nums">{{ taka($booking->earned) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $bookings->links() }}</div>
        @endif
    </x-card>
</x-dynamic-component>
