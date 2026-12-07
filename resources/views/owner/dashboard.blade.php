<x-layouts.owner title="Dashboard">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold sm:text-3xl">Welcome back, {{ Str::before(auth()->user()->name, ' ') }}</h1>
            <p class="text-sm text-zinc-600">{{ $profile?->business_name }}</p>
        </div>
        <x-button :href="route('owner.venues.create')">Add a venue</x-button>
    </div>

    @if ($pendingRequests)
        <div role="status" class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <span>You have <strong>{{ $pendingRequests }}</strong> booking {{ Str::plural('request', $pendingRequests) }} waiting for your answer.</span>
            <x-button :href="route('owner.bookings.index')" size="sm">Answer now</x-button>
        </div>
    @endif

    <x-card>
        <p class="text-sm text-zinc-600">Your earnings and reports will appear here (Phase 14).</p>
    </x-card>
</x-layouts.owner>
