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

    @if ($pendingRequests)
        <div role="status" class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <span>You have <strong>{{ $pendingRequests }}</strong> booking {{ Str::plural('request', $pendingRequests) }} waiting for your answer.</span>
            <x-button :href="route('owner.bookings.index')" size="sm">Answer now</x-button>
        </div>
    @endif

    @if ($newLeads || $followUps)
        <div role="status" class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-zinc-300 bg-white px-4 py-3 text-sm">
            <span>{{ collect([$newLeads ? $newLeads.' new '.Str::plural('lead', $newLeads) : null, $followUps ? $followUps.' to follow up now' : null])->filter()->implode(', ') }}.</span>
            <x-button :href="route('owner.leads.index', $newLeads ? [] : ['tab' => 'due'])" variant="secondary" size="sm">Open leads</x-button>
        </div>
    @endif

    <x-card>
        <p class="text-sm text-zinc-600">Your earnings and reports will appear here (Phase 14).</p>
    </x-card>
</x-layouts.owner>
