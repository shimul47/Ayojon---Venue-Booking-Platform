<x-layouts.owner title="Add a venue">
    <div class="mb-6">
        <a href="{{ route('owner.venues.index') }}" class="text-sm underline underline-offset-4">&larr; Venues and spaces</a>
        <h1 class="mt-2 text-2xl font-bold sm:text-3xl">Add a venue</h1>
        <p class="text-sm text-zinc-600">Start with the details. You'll add photos and spaces on the next page.</p>
    </div>

    <form method="POST" action="{{ route('owner.venues.store') }}">
        @csrf
        @include('owner.venues._details')

        <div class="flex justify-end">
            <x-button>Save and continue</x-button>
        </div>
    </form>
</x-layouts.owner>
