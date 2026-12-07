<x-layouts.public title="Saved venues">
    <h1 class="text-2xl font-bold">Saved venues</h1>
    <p class="mt-1 text-sm text-zinc-600">Venues you saved with the heart button.</p>

    @if ($venues->isEmpty())
        <x-card class="mt-6 text-center">
            <p class="font-semibold">You haven't saved any venues yet.</p>
            <x-button :href="route('home')" variant="secondary" class="mt-4">Browse venues</x-button>
        </x-card>
    @else
        <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            @foreach ($venues as $venue)
                <x-venue-card :venue="$venue" :saved="true" />
            @endforeach
        </div>
        <div class="mt-6">{{ $venues->links() }}</div>
    @endif
</x-layouts.public>
