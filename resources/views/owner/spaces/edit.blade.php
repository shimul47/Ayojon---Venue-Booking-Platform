<x-layouts.owner :title="'Edit '.$space->name">
    <div class="mb-6">
        <a href="{{ route('owner.venues.edit', $venue) }}" class="text-sm underline underline-offset-4">&larr; {{ $venue->name }}</a>
        <h1 class="mt-2 text-2xl font-bold sm:text-3xl">Edit space: {{ $space->name }}</h1>
    </div>

    <x-card>
        <form method="POST" action="{{ route('owner.venues.spaces.update', [$venue, $space]) }}">
            @csrf @method('PUT')
            @include('owner.spaces._form')

            <div class="mt-6 flex flex-wrap gap-2">
                <x-button>Save space</x-button>
                <x-button :href="route('owner.venues.edit', $venue)" variant="secondary">Cancel</x-button>
            </div>
        </form>
    </x-card>
</x-layouts.owner>
