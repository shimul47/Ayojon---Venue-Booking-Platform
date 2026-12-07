{{-- Owner availability calendar: month view per space, block dates/times, list of upcoming blocks. --}}
<x-layouts.owner title="Availability calendar">
    <h1 class="text-2xl font-bold sm:text-3xl">Availability calendar</h1>
    <p class="mt-1 text-sm text-zinc-600">Block dates you have booked offline or need for maintenance. Customers can't request blocked times.</p>

    @if (! $space)
        <x-card class="mt-6">
            <p class="text-sm text-zinc-600">Add a venue with at least one space first.</p>
            <x-button :href="route('owner.venues.index')" class="mt-4">Venues and spaces</x-button>
        </x-card>
    @else
        @php($link = fn (array $params = []) => route('owner.calendar', array_merge(['venue' => $venue->id, 'space' => $space->id, 'month' => $calendar['month']->format('Y-m')], $params)))

        {{-- Choose venue and space --}}
        <form method="GET" action="{{ route('owner.calendar') }}" class="mt-6 flex flex-wrap items-end gap-3">
            @if ($venues->count() > 1)
                <div>
                    <label for="venue" class="mb-1 block text-xs font-semibold text-zinc-700">Venue</label>
                    <select id="venue" name="venue" data-autosubmit class="rounded-md border border-zinc-300 bg-white px-3 py-2 text-sm">
                        @foreach ($venues as $option)
                            <option value="{{ $option->id }}" @selected($option->id === $venue->id)>{{ $option->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="flex flex-wrap gap-2">
                @foreach ($venue->spaces as $option)
                    <a href="{{ route('owner.calendar', ['venue' => $venue->id, 'space' => $option->id, 'month' => $calendar['month']->format('Y-m')]) }}"
                       class="rounded-full border px-3 py-1.5 text-sm {{ $option->id === $space->id ? 'border-zinc-900 bg-zinc-900 text-white' : 'border-zinc-300 bg-white hover:bg-zinc-100' }}">
                        {{ $option->name }} @unless ($option->is_active) (inactive) @endunless
                    </a>
                @endforeach
            </div>
            <noscript><x-button size="sm" variant="secondary">Show</x-button></noscript>
        </form>

        <div class="mt-4 grid gap-4 xl:grid-cols-[1fr_22rem]">
            <x-card>
                <p class="mb-3 text-sm text-zinc-600">
                    <span class="font-semibold text-zinc-900">{{ $space->name }}</span> · {{ $space->bookedByLabel() }}.
                    Click a day to block it.
                </p>
                @include('partials.availability-calendar', [
                    'monthUrl' => fn ($month) => $link(['month' => $month]),
                    'dayUrl' => fn ($date) => $link(['date' => $date->toDateString()]).'#block-form',
                ])
            </x-card>

            <div class="space-y-4">
                <x-card title="Block a date" id="block-form">
                    @php($kind = old('kind', 'day'))
                    <form method="POST" action="{{ route('owner.blocks.store') }}" class="space-y-4">
                        @csrf
                        <input type="hidden" name="space_id" value="{{ $space->id }}">

                        <x-input name="date" type="date" label="Date" :value="$selectedDate" :min="today()->toDateString()" required />

                        <fieldset>
                            <legend class="mb-2 text-xs font-semibold text-zinc-700">What to block</legend>
                            <div class="space-y-1.5">
                                <x-checkbox type="radio" name="kind" value="day" label="The whole day" :checked="$kind === 'day'" />
                                @if ($space->booking_mode === App\Enums\BookingMode::Slot && $space->slots->where('is_active', true)->isNotEmpty())
                                    <x-checkbox type="radio" name="kind" value="slot" label="One slot" :checked="$kind === 'slot'" />
                                @endif
                                <x-checkbox type="radio" name="kind" value="time" label="A time range" :checked="$kind === 'time'" />
                            </div>
                            @error('kind') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </fieldset>

                        @if ($space->booking_mode === App\Enums\BookingMode::Slot)
                            <div data-show-when="kind=slot">
                                <x-select name="slot_id" label="Slot" placeholder="Choose a slot"
                                          :options="$space->slots->where('is_active', true)->mapWithKeys(fn ($s) => [$s->id => $s->name.' ('.time_label($s->start_time).' – '.time_label($s->end_time).')'])" />
                            </div>
                        @endif

                        <div data-show-when="kind=time">
                            <div class="grid grid-cols-2 gap-3">
                                <x-input name="start_time" type="time" step="1800" label="From" />
                                <x-input name="end_time" type="time" step="1800" label="To" hint="00:00 = midnight" />
                            </div>
                        </div>

                        <x-input name="reason" label="Note (only you see it)" placeholder="e.g. Offline booking, maintenance" maxlength="255" />

                        <x-button class="w-full">Block</x-button>
                    </form>
                </x-card>

                <x-card title="Upcoming blocks">
                    <ul class="divide-y divide-zinc-200 text-sm">
                        @forelse ($blocks as $block)
                            <li class="flex items-start justify-between gap-3 py-2.5">
                                <div>
                                    <p class="font-semibold">{{ $block->block_date->format('D, j M Y') }}</p>
                                    <p class="text-zinc-600">{{ $block->timeLabel() }}@if ($block->reason) · {{ $block->reason }}@endif</p>
                                </div>
                                <form method="POST" action="{{ route('owner.blocks.destroy', $block) }}" data-confirm="Remove this block? Customers will be able to request this time again.">
                                    @csrf @method('DELETE')
                                    <x-button variant="link" class="text-red-700">Remove</x-button>
                                </form>
                            </li>
                        @empty
                            <li class="py-2 text-zinc-600">No upcoming blocks for this space.</li>
                        @endforelse
                    </ul>
                </x-card>
            </div>
        </div>
    @endif
</x-layouts.owner>
