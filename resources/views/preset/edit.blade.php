{{--
    "My preset" form. Customers save it to their account.
    Visitors: preset.js saves it in this browser (data-guest-preset) and fills the form from it.
--}}
<x-layouts.public title="My preset">
    <div class="mx-auto max-w-2xl">
        <a href="{{ route('home') }}" class="text-sm underline underline-offset-4">&larr; Back to search</a>
        <h1 class="mt-2 text-2xl font-bold">My preset</h1>
        <p class="mt-1 text-sm text-zinc-600">
            Save the kind of venue you usually look for. While the preset is on, the home page shows only venues that match it.
            @guest You are not logged in, so it is saved in this browser only. @endguest
        </p>

        <x-card class="mt-6">
            <form method="POST" action="{{ auth()->check() ? route('preset.update') : '#' }}" class="space-y-5"
                  @guest data-guest-preset data-home="{{ route('home') }}" @endguest>
                @auth @csrf @method('PUT') @endauth

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-select name="city" label="City" :options="$cities" :value="$preset?->city_id" placeholder="Any city" />
                    <x-input name="area" label="Area" :value="$preset?->area" placeholder="e.g. Gulshan" />
                    <x-select name="category" label="Venue type" :options="$categories" :value="$preset?->category_id" placeholder="Any type" />
                    <x-select name="event_type" label="Event type" :options="$eventTypes" :value="$preset?->event_type" placeholder="Any event" />
                    <x-input name="guests" type="number" min="1" label="Guests" :value="$preset?->guest_count" placeholder="300" />
                    <x-select name="mode" label="Booking type" :options="$modes" :value="$preset?->booking_mode?->value" placeholder="Any" />
                    <x-input name="min_budget" type="number" min="0" step="1000" label="Minimum budget (৳)" :value="$preset?->min_budget !== null ? (int) $preset->min_budget : null" />
                    <x-input name="max_budget" type="number" min="0" step="1000" label="Maximum budget (৳)" :value="$preset?->max_budget !== null ? (int) $preset->max_budget : null" />
                </div>

                <fieldset>
                    <legend class="mb-2 text-xs font-semibold text-zinc-700">Must have</legend>
                    @php($chosen = array_map('intval', old('amenities', $preset?->amenity_ids ?? [])))
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        @foreach ($amenities as $id => $name)
                            <x-checkbox name="amenities[]" :value="$id" :label="$name" :checked="in_array($id, $chosen)" />
                        @endforeach
                    </div>
                    @error('amenities.*') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </fieldset>

                <div class="flex flex-wrap items-center justify-end gap-3 border-t border-zinc-200 pt-4">
                    <x-button>Save and show matching venues</x-button>
                </div>
            </form>

            @if ($preset)
                <form method="POST" action="{{ route('preset.destroy') }}" class="mt-3 text-right"
                      data-confirm="Delete your preset?">
                    @csrf @method('DELETE')
                    <x-button variant="link" class="text-red-700">Delete preset</x-button>
                </form>
            @endif
            @guest
                <div class="mt-3 hidden text-right" data-guest-preset-delete-wrap>
                    <x-button type="button" variant="link" class="text-red-700" data-preset-delete>Delete preset</x-button>
                </div>
            @endguest
        </x-card>
    </div>
</x-layouts.public>
