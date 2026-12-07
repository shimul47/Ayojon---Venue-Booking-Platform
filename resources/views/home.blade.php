{{-- Home = venue search (wireframe 1): hero search, preset bar, filters sidebar, results. --}}
<x-layouts.public title="Find a venue">
    <x-card class="sm:p-8">
        <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">Find a venue for your event</h1>
        <p class="mt-1 text-sm text-zinc-600">Convention halls, rooftops, restaurants and resorts across Bangladesh</p>

        <form method="GET" action="{{ route('home') }}"
              class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-[1.2fr_1.5fr_1.2fr_0.9fr_auto] lg:items-end">
            <input type="hidden" name="filtered" value="1">
            <x-select name="city" label="City" :options="$cities" :value="$filters['city'] ?? null" placeholder="Any city" />
            <x-input name="area" label="Area or venue name" :value="$filters['area'] ?? null" placeholder="e.g. Gulshan" />
            <x-input name="date" type="date" label="Event date" :value="$filters['date'] ?? null"
                     :min="today()->toDateString()" :max="today()->addYear()->toDateString()" />
            <x-input name="guests" type="number" min="1" label="Guests" :value="$filters['guests'] ?? null" placeholder="300" />
            <x-button class="sm:col-span-2 lg:col-span-1">Search venues</x-button>
        </form>
    </x-card>

    @include('home._preset-bar')

    <div class="mt-6 grid gap-6 lg:grid-cols-[16rem_1fr]">
        {{-- Filters --}}
        <aside>
            @php($activeCount = count(array_diff_key($filters, array_flip(['city', 'area', 'date']))))
            <button type="button" data-toggle="#filters" aria-expanded="false" aria-controls="filters"
                    class="flex w-full items-center justify-between rounded-md border border-zinc-300 bg-white px-4 py-2.5 text-sm font-semibold lg:hidden">
                Filters{{ $activeCount ? " ($activeCount)" : '' }}
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9l6 6 6-6"/></svg>
            </button>

            <form id="filters" method="GET" action="{{ route('home') }}"
                  class="mt-3 hidden space-y-5 rounded-lg border border-zinc-200 bg-white p-5 lg:mt-0 lg:block">
                <input type="hidden" name="filtered" value="1">
                @isset($filters['city']) <input type="hidden" name="city" value="{{ $filters['city'] }}"> @endisset
                @isset($filters['area']) <input type="hidden" name="area" value="{{ $filters['area'] }}"> @endisset
                @isset($filters['date']) <input type="hidden" name="date" value="{{ $filters['date'] }}"> @endisset

                <fieldset>
                    <legend class="mb-2 text-xs font-semibold text-zinc-700">Venue type</legend>
                    <div class="space-y-1.5">
                        @foreach ($categories as $id => $name)
                            <x-checkbox name="categories[]" :value="$id" :label="$name" :checked="in_array($id, $filters['categories'] ?? [])" />
                        @endforeach
                    </div>
                </fieldset>

                <x-input name="guests" type="number" min="1" label="Guests" :value="$filters['guests'] ?? null" placeholder="Any" id="filter-guests" />

                <fieldset>
                    <legend class="mb-2 text-xs font-semibold text-zinc-700">Budget (৳)</legend>
                    <div class="grid grid-cols-2 gap-2">
                        <x-input name="min_budget" type="number" min="0" step="1000" :value="$filters['min_budget'] ?? null" placeholder="Min" aria-label="Minimum budget" />
                        <x-input name="max_budget" type="number" min="0" step="1000" :value="$filters['max_budget'] ?? null" placeholder="Max" aria-label="Maximum budget" />
                    </div>
                    <p class="mt-1 text-xs text-zinc-500">Price of one booking (hourly: minimum hours).</p>
                </fieldset>

                <fieldset>
                    <legend class="mb-2 text-xs font-semibold text-zinc-700">Booking type</legend>
                    <div class="space-y-1.5">
                        @foreach ($modes as $value => $label)
                            <x-checkbox name="modes[]" :value="$value" :label="$label" :checked="in_array($value, $filters['modes'] ?? [])" />
                        @endforeach
                    </div>
                </fieldset>

                <fieldset>
                    <legend class="mb-2 text-xs font-semibold text-zinc-700">Amenities</legend>
                    <div class="space-y-1.5">
                        @foreach ($amenities as $id => $name)
                            <x-checkbox name="amenities[]" :value="$id" :label="$name" :checked="in_array($id, $filters['amenities'] ?? [])" />
                        @endforeach
                    </div>
                </fieldset>

                <fieldset>
                    <legend class="mb-2 text-xs font-semibold text-zinc-700">Rating</legend>
                    <div class="space-y-1.5">
                        <x-checkbox type="radio" name="rating" value="" label="Any" :checked="! isset($filters['rating'])" />
                        @foreach (App\Queries\VenueSearch::RATINGS as $value => $label)
                            <x-checkbox type="radio" name="rating" :value="$value" :label="'★ '.$label"
                                        :checked="isset($filters['rating']) && (float) $value === $filters['rating']" />
                        @endforeach
                    </div>
                </fieldset>

                <div class="flex items-center justify-between gap-3 border-t border-zinc-200 pt-4">
                    <a href="{{ route('home', ['filtered' => 1]) }}" class="text-sm underline underline-offset-4">Clear all</a>
                    <x-button>Apply filters</x-button>
                </div>
            </form>
        </aside>

        {{-- Results --}}
        <section class="min-w-0">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-zinc-600">
                    <span class="font-semibold text-zinc-900">{{ number_format($venues->total()) }}</span>
                    {{ Str::plural('venue', $venues->total()) }} found
                </p>
                <div class="flex items-center gap-2">
                    <label for="sort" class="text-sm text-zinc-600">Sort by</label>
                    <select id="sort" name="sort" form="filters" data-autosubmit
                            class="rounded-md border border-zinc-300 bg-white px-3 py-2 text-sm focus:border-zinc-900 focus:outline-none focus:ring-1 focus:ring-zinc-900">
                        @foreach (App\Queries\VenueSearch::SORTS as $value => $label)
                            <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            @if ($venues->isEmpty())
                <x-card class="text-center">
                    <p class="font-semibold">No venues match your search.</p>
                    <p class="mt-1 text-sm text-zinc-600">Try fewer filters, a bigger budget or another area.</p>
                    <x-button :href="route('home', ['filtered' => 1])" variant="secondary" class="mt-4">Show all venues</x-button>
                </x-card>
            @else
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($venues as $venue)
                        <x-venue-card :venue="$venue" :saved="in_array($venue->id, $savedIds)" :date="$filters['date'] ?? null" />
                    @endforeach
                </div>

                <div class="mt-6">{{ $venues->links() }}</div>
            @endif
        </section>
    </div>
</x-layouts.public>
