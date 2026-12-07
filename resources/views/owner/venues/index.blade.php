<x-layouts.owner title="Venues and spaces">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-bold sm:text-3xl">Venues and spaces</h1>
        <x-button :href="route('owner.venues.create')">Add a venue</x-button>
    </div>

    @forelse ($venues as $venue)
        <x-card class="mb-4">
            <div class="flex flex-col gap-4 sm:flex-row">
                <div class="aspect-video w-full shrink-0 overflow-hidden rounded-md bg-zinc-200 sm:w-48">
                    @if ($venue->cover)
                        <img src="{{ $venue->cover->url() }}" alt="" class="h-full w-full object-cover">
                    @else
                        <div class="flex h-full items-center justify-center text-xs text-zinc-500">No photo yet</div>
                    @endif
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-lg font-semibold">{{ $venue->name }}</h2>
                        <x-badge :variant="$venue->status->badge()">{{ $venue->status->label() }}</x-badge>
                    </div>
                    <p class="mt-1 text-sm text-zinc-600">
                        {{ collect([$venue->area, $venue->city->name])->filter()->implode(', ') }} · {{ $venue->category->name }} ·
                        {{ $venue->spaces_count }} {{ Str::plural('space', $venue->spaces_count) }}
                    </p>
                    @if ($venue->rejection_reason)
                        <p class="mt-2 text-sm text-red-700">{{ $venue->status->label() }}: {{ $venue->rejection_reason }}</p>
                    @endif

                    <div class="mt-3 flex flex-wrap gap-2">
                        <x-button :href="route('owner.venues.edit', $venue)" variant="secondary" size="sm">Edit</x-button>
                        @if ($venue->spaces_count)
                            <x-button :href="route('owner.calendar', ['venue' => $venue->id])" variant="secondary" size="sm">Calendar</x-button>
                        @endif
                        @if ($venue->status === App\Enums\VenueStatus::Approved)
                            <x-button :href="route('venues.show', $venue)" variant="secondary" size="sm">View public page</x-button>
                        @endif
                        @can('delete', $venue)
                            <form method="POST" action="{{ route('owner.venues.destroy', $venue) }}" data-confirm="Delete {{ $venue->name }}? This cannot be undone.">
                                @csrf @method('DELETE')
                                <x-button variant="secondary" size="sm">Delete</x-button>
                            </form>
                        @endcan
                    </div>
                </div>
            </div>
        </x-card>
    @empty
        <x-card>
            <p class="text-sm text-zinc-600">You haven't added a venue yet.</p>
            <x-button :href="route('owner.venues.create')" class="mt-4">Add your first venue</x-button>
        </x-card>
    @endforelse
</x-layouts.owner>
