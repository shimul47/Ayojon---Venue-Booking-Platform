<x-layouts.admin title="Platform overview">
    <h1 class="mb-6 text-2xl font-bold sm:text-3xl">Platform overview</h1>

    @if ($figures)
        @php
            [$this_, $last] = [$figures['this'], $figures['last']];
            $bookings = fn ($totals) => $totals['completed'] + $totals['upcoming'];
            $value = fn ($totals) => $totals['value'] + $totals['upcoming_value'];
        @endphp
        <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat label="Events this month" :value="number_format($bookings($this_))" :hint="'Last month: '.number_format($bookings($last))" />
            <x-stat label="Booking value this month" :value="taka($value($this_))" :hint="'Last month: '.taka($value($last))" />
            <x-stat label="Commission earned this month" :value="taka($this_['commission'])" tone="success" :hint="'From '.$this_['completed'].' completed '.Str::plural('event', $this_['completed']).'. Last month: '.taka($last['commission'])" />
            <x-stat label="Active venues" :value="number_format($figures['venues'])" hint="Customers can find them now" />
        </div>
        <div class="mb-4 grid gap-4 xl:grid-cols-2">
            <x-bar-chart title="Bookings per month" hint="Confirmed and completed, by month of the event" :months="$figures['months']" value="count" />
            <x-bar-chart title="Booking value per month" hint="Total price, by month of the event" :months="$figures['months']" value="value" money />
        </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        <x-card title="Needs your attention">
            <ul class="divide-y divide-zinc-200 text-sm">
                @if ($pendingVenues !== null)
                    <li class="flex items-center justify-between gap-4 py-3">
                        <span><strong @class(['text-red-700' => $pendingVenues > 0])>{{ $pendingVenues }} {{ Str::plural('venue', $pendingVenues) }}</strong> waiting for approval</span>
                        <x-button :href="route('admin.venues.index')" variant="secondary" size="sm">Review</x-button>
                    </li>
                @endif
                @if ($reportedReviews !== null)
                    <li class="flex items-center justify-between gap-4 py-3">
                        <span><strong @class(['text-red-700' => $reportedReviews > 0])>{{ $reportedReviews }} {{ Str::plural('review', $reportedReviews) }}</strong> reported</span>
                        <x-button :href="route('admin.reviews.index')" variant="secondary" size="sm">Open</x-button>
                    </li>
                @endif
                @if ($newProspects !== null)
                    <li class="flex items-center justify-between gap-4 py-3">
                        <span><strong @class(['text-red-700' => $newProspects > 0])>{{ $newProspects }} new {{ Str::plural('lead', $newProspects) }}</strong> without a published venue</span>
                        <x-button :href="route('admin.leads.index')" variant="secondary" size="sm">Open</x-button>
                    </li>
                @endif
                @if ($paymentsToCheck !== null)
                    <li class="flex items-center justify-between gap-4 py-3">
                        <span><strong @class(['text-red-700' => $paymentsToCheck > 0])>{{ $paymentsToCheck }} {{ Str::plural('payment', $paymentsToCheck) }}</strong> to check</span>
                        <x-button :href="route('admin.payments.index')" variant="secondary" size="sm">Open</x-button>
                    </li>
                @endif
                @if ($readyPayouts !== null)
                    <li class="flex items-center justify-between gap-4 py-3">
                        <span><strong @class(['text-red-700' => $readyPayouts > 0])>{{ $readyPayouts }} {{ Str::plural('payout', $readyPayouts) }}</strong> ready to pay</span>
                        <x-button :href="route('admin.payouts.index')" variant="secondary" size="sm">Open</x-button>
                    </li>
                    <li class="flex items-center justify-between gap-4 py-3">
                        <span><strong @class(['text-red-700' => $overdueCommissions > 0])>{{ $overdueCommissions }} {{ Str::plural('commission', $overdueCommissions) }}</strong> overdue</span>
                        <x-button :href="route('admin.commissions.index')" variant="secondary" size="sm">Open</x-button>
                    </li>
                @endif
            </ul>
            @if ($pendingVenues === null && $reportedReviews === null && $newProspects === null && $paymentsToCheck === null && $readyPayouts === null)
                <p class="text-sm text-zinc-600">Nothing for you here yet.</p>
            @endif
        </x-card>

        <x-card title="Your access">
            @if (auth()->user()->isSuperAdmin())
                <p class="text-sm text-zinc-600">You are a super admin and can do everything.</p>
            @elseif ($granted->isEmpty())
                <p class="text-sm text-zinc-600">You don't have any permissions yet. Ask a super admin to grant them.</p>
            @else
                <ul class="list-disc space-y-1 pl-5 text-sm">
                    @foreach ($granted as [$label])
                        <li>{{ $label }}</li>
                    @endforeach
                </ul>
            @endif
        </x-card>
    </div>
</x-layouts.admin>
