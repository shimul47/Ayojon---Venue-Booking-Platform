{{-- Made into a PDF by App\Support\ReportExport. mPDF knows only simple CSS. --}}
<style>
    h1 { font-size: 17pt; margin: 0; }
    p { margin: 2pt 0 8pt; color: #52525b; }
    table { width: 100%; border-collapse: collapse; }
    .totals td { width: 25%; border: 0.5pt solid #d4d4d8; padding: 7pt; }
    .big { font-size: 14pt; color: #18181b; }
    .small { font-size: 8pt; color: #52525b; }
    .list { margin-top: 12pt; }
    .list th { background: #f4f4f5; text-align: left; font-size: 8pt; padding: 5pt; border-bottom: 0.7pt solid #18181b; }
    .list td { padding: 5pt; border-bottom: 0.4pt solid #d4d4d8; vertical-align: top; }
    .list .n { text-align: right; white-space: nowrap; }
</style>
<h1>{{ $title }}</h1>
<p>Events from {{ $report->period() }}. Made on {{ now()->format('j M Y, g:i A') }}.</p>

<table class="totals">
    <tr>
        <td><span class="small">Completed events</span><br><span class="big">{{ number_format($totals['completed']) }}</span></td>
        <td><span class="small">Booking value (completed)</span><br><span class="big">{{ taka($totals['value']) }}</span></td>
        <td><span class="small">Commission (completed)</span><br><span class="big">{{ taka($totals['commission']) }}</span></td>
        <td><span class="small">Owner earned</span><br><span class="big">{{ taka($totals['earned']) }}</span></td>
    </tr>
</table>
<p class="small">{{ $totals['upcoming'] }} confirmed {{ Str::plural('event', $totals['upcoming']) }} still to come, worth {{ taka($totals['upcoming_value']) }}.@if ($totals['cancelled']) {{ $totals['cancelled'] }} cancelled late, with part of the down payment kept.@endif</p>

<table class="list">
    <thead>
        <tr><th>Booking</th><th>Event</th><th>Venue</th>@if ($withCustomer)<th>Customer</th>@endif<th>Status</th><th class="n">Total</th><th class="n">Commission</th><th class="n">Owner earns</th></tr>
    </thead>
    <tbody>
        @forelse ($bookings as $booking)
            <tr>
                <td>{{ $booking->booking_code }}</td><td>{{ $booking->booking_date->format('j M Y') }}</td><td>{{ $booking->venue->name }}, {{ $booking->space->name }}</td>
                @if ($withCustomer)<td>{{ $booking->customer->name }}</td>@endif
                <td>{{ $booking->status->label() }}</td><td class="n">{{ taka($booking->total_price) }}</td><td class="n">{{ taka($booking->commission_due) }}</td><td class="n">{{ taka($booking->earned) }}</td>
            </tr>
        @empty
            <tr><td colspan="{{ $withCustomer ? 8 : 7 }}">No confirmed or completed bookings in this period.</td></tr>
        @endforelse
    </tbody>
</table>
@if ($cut) <p>Only the first {{ $bookings->count() }} bookings are listed here. The totals include all of them, and the CSV file has the complete list.</p> @endif
