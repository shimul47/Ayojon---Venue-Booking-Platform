<x-layouts.owner title="Dashboard">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold sm:text-3xl">Welcome back, {{ Str::before(auth()->user()->name, ' ') }}</h1>
            <p class="text-sm text-zinc-600">{{ $profile?->business_name }}</p>
        </div>
        <x-button :href="route('owner.venues.create')">Add a venue</x-button>
    </div>

    @if ($overdue > 0)
        <div role="alert" class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            <span>{{ taka($overdue) }} commission is overdue. Your venues are hidden from customers until it is paid.</span>
            <x-button :href="route('owner.money.index')" size="sm">Pay now</x-button>
        </div>
    @endif
    @if ($needsAccount)
        <div role="status" class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <span>Tell us where to send your payouts.</span>
            <x-button :href="route('owner.money.index')" size="sm">Add account</x-button>
        </div>
    @endif

    @if ($newLeads || $followUps)
        <div role="status" class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-blue-300 bg-blue-50 px-4 py-3 text-sm text-blue-900">
            <span>{{ collect([$newLeads ? $newLeads.' new '.Str::plural('lead', $newLeads) : null, $followUps ? $followUps.' to follow up now' : null])->filter()->implode(', ') }}.</span>
            <x-button :href="route('owner.leads.index', $newLeads ? [] : ['tab' => 'due'])" variant="secondary" size="sm">Open leads</x-button>
        </div>
    @endif

    <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Requests waiting for you" :value="$pendingCount" :tone="$pendingCount ? 'warning' : null" :hint="$pending->isNotEmpty() ? 'Answer the first by '.$pending->first()->respond_by->format('j M, g:i A') : null" />
        <x-stat label="Upcoming bookings" :value="$upcomingCount" :hint="$upcoming->isNotEmpty() ? 'Next: '.$upcoming->first()->booking_date->format('j M Y') : null" />
        <x-stat :label="'Earned in '.now()->year" :value="taka($year['earned'])" tone="success" :hint="'After commission. '.taka($year['expected']).' more from confirmed events this year'" />
        <x-stat label="Rating" :value="$rating !== null ? number_format($rating, 1).' of 5' : '–'" :hint="$reviewCount ? $reviewCount.' '.Str::plural('review', $reviewCount) : 'No reviews yet'" />
    </div>

    <div class="mb-4 grid items-start gap-4 xl:grid-cols-2">
        <x-card title="Requests waiting for your answer">
            <ul class="divide-y divide-zinc-200 text-sm">
                @forelse ($pending as $booking)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <span class="min-w-0">
                            <span class="font-semibold">{{ $booking->customer->name }}</span>, {{ $booking->guest_count }} guests, {{ taka($booking->total_price) }}
                            <span class="block text-zinc-600">{{ $booking->venue->name }} · {{ $booking->space->name }}, {{ $booking->whenLabel() }}</span>
                            <span class="block text-xs text-zinc-500">Answer by {{ $booking->respond_by->format('j M, g:i A') }}</span>
                        </span>
                        <span class="flex gap-2">
                            <form method="POST" action="{{ route('owner.bookings.approve', $booking) }}">@csrf <x-button variant="success" size="sm">Approve</x-button></form>
                            <x-button :href="route('owner.bookings.show', $booking)" variant="secondary" size="sm">Details or reject</x-button>
                        </span>
                    </li>
                @empty
                    <li class="text-zinc-600">No open requests.</li>
                @endforelse
            </ul>
            @if ($pendingCount > $pending->count()) <x-button :href="route('owner.bookings.index')" variant="link">All {{ $pendingCount }} requests</x-button> @endif
        </x-card>

        <x-card title="Upcoming bookings">
            <ul class="divide-y divide-zinc-200 text-sm">
                @forelse ($upcoming as $booking)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <span class="min-w-0">
                            <span class="font-semibold">{{ $booking->whenLabel() }}</span>
                            <span class="block text-zinc-600">{{ $booking->customer->name }}, {{ $booking->venue->name }} · {{ $booking->space->name }}</span>
                        </span>
                        <x-button :href="route('owner.bookings.show', $booking)" variant="secondary" size="sm">Open</x-button>
                    </li>
                @empty
                    <li class="text-zinc-600">No confirmed bookings ahead.</li>
                @endforelse
            </ul>
            @if ($upcomingCount > $upcoming->count()) <x-button :href="route('owner.bookings.index', ['tab' => 'upcoming'])" variant="link">All {{ $upcomingCount }} bookings</x-button> @endif
        </x-card>
    </div>

    <x-bar-chart title="Bookings per month" hint="Confirmed and completed, by month of the event" :months="$months" value="count" />
    <p class="mt-3 text-sm"><a href="{{ route('owner.reports.index') }}" class="underline underline-offset-4">More figures, CSV and PDF</a></p>
</x-layouts.owner>
