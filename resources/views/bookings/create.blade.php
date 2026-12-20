{{-- Booking request: 1) space + date, 2) slot / hours + guests, 3) send. The owner then has to approve. --}}
@use('App\Enums\BookingMode')
@use('App\Support\Settings')
@php($mode = $space->booking_mode)

<x-layouts.public :title="'Book '.$venue->name">
    <a href="{{ route('venues.show', $venue) }}" class="text-sm underline underline-offset-4">&larr; {{ $venue->name }}</a>
    <h1 class="mt-2 text-2xl font-bold">Request a booking</h1>
    <p class="mt-1 text-sm text-zinc-600">
        Nothing is charged now. The owner answers within {{ Settings::ownerResponseHours() }} hours;
        after approval you have {{ Settings::paymentWindowHours() }} hours to pay the down payment online.
    </p>

    <div class="mt-6 grid gap-6 lg:grid-cols-[1fr_20rem]">
        <div class="min-w-0 space-y-4">
            {{-- Step 1: space and date (reloads the page) --}}
            <x-card title="1. Space and date">
                <form method="GET" action="{{ route('bookings.create', $venue) }}" class="grid gap-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                    <x-select name="space" label="Space" :value="$space->id" data-autosubmit
                              :options="$venue->spaces->mapWithKeys(fn ($s) => [$s->id => $s->name.' · '.$s->bookedByLabel()])" />
                    <x-input name="date" type="date" label="Event date" :value="$date?->toDateString()" data-autosubmit required
                             :min="today()->addDay()->toDateString()" :max="today()->addYear()->toDateString()" />
                    <x-button variant="secondary">Check</x-button>
                </form>
                <p class="mt-3 text-sm text-zinc-600">
                    {{ $space->name }}: {{ $space->capacityLabel() }} guests · {{ $space->bookedByLabel() }} ·
                    down payment {{ $space->downPaymentLabel() }}.
                    <a href="{{ route('venues.show', ['venue' => $venue, 'space' => $space->id]) }}#availability" class="underline underline-offset-4">See calendar</a>
                </p>
            </x-card>

            @if (! $date)
                <p class="text-sm text-zinc-600">Choose a date to see what is available.</p>
            @elseif ($status === 'full')
                <x-card>
                    <p class="font-semibold">{{ $space->name }} is not available on {{ $date->format('D, j M Y') }}.</p>
                    <p class="mt-1 text-sm text-zinc-600">Try another date or another space.</p>
                </x-card>
            @else
                {{-- Step 2: details and send --}}
                <form method="POST" action="{{ route('bookings.store', $venue) }}" class="space-y-4"
                      @if ($mode === BookingMode::Hourly)
                          data-booking-estimate data-rate="{{ $hourlyRate }}"
                          data-dp-type="{{ $space->down_payment_type->value }}" data-dp-value="{{ $space->down_payment_value }}" data-dp-min-percent="{{ $venue->commissionRate() }}"
                      @endif>
                    @csrf
                    <input type="hidden" name="space_id" value="{{ $space->id }}">
                    <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                    @error('date') <div role="alert" class="rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div> @enderror
                    @error('space_id') <div role="alert" class="rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div> @enderror

                    <x-card :title="'2. '.($mode === BookingMode::Slot ? 'Slot' : ($mode === BookingMode::Hourly ? 'Hours' : 'Price')).' on '.$date->format('D, j M Y')">
                        @if ($status === 'partial')
                            <p class="mb-3 text-sm text-amber-800">Partly booked: {{ $note }}.</p>
                        @endif

                        @if ($mode === BookingMode::FullDay)
                            <p class="text-sm">Full day · <span class="font-semibold">{{ taka($quote['total_price']) }}</span>
                                @if ($quote['is_weekend']) <span class="text-zinc-500">(weekend price)</span> @endif</p>
                            <p class="mt-1 text-sm text-zinc-600">Down payment {{ taka($quote['down_payment_amount']) }} online, {{ taka($quote['balance_due_at_venue']) }} at the venue.</p>

                        @elseif ($mode === BookingMode::Slot)
                            @php($chosen = (int) old('slot_id', $freeSlots->first()?->id))
                            <div class="space-y-2">
                                @foreach ($space->slots as $slot)
                                    @php($free = $freeSlots->contains('id', $slot->id))
                                    @php($q = $slotQuotes[$slot->id])
                                    <label class="flex items-center justify-between gap-3 rounded-md border p-3 text-sm {{ $free ? 'cursor-pointer border-zinc-300 has-checked:border-zinc-900 has-checked:bg-zinc-50' : 'border-zinc-200 bg-zinc-100 text-zinc-400' }}">
                                        <span class="flex items-center gap-3">
                                            <input type="radio" name="slot_id" value="{{ $slot->id }}" class="h-4 w-4 accent-zinc-900"
                                                   @checked($free && $chosen === $slot->id) @disabled(! $free)>
                                            <span><span class="font-semibold">{{ $slot->name }}</span> · {{ time_label($slot->start_time) }} – {{ time_label($slot->end_time) }}</span>
                                        </span>
                                        <span>{{ $free ? taka($q['total_price']) : 'Booked' }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @error('slot_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror

                        @else
                            <p class="text-sm">{{ taka($hourlyRate) }} per hour · {{ $space->min_hours ? 'at least '.$space->min_hours.' h' : '' }}{{ $space->max_hours ? ', at most '.$space->max_hours.' h' : '' }}</p>
                            <p class="mt-1 text-sm text-zinc-600">
                                Free: {{ collect($freeWindows)->map(fn ($w) => time_label($w[0]).' – '.time_label($w[1]))->implode(', ') ?: '—' }}
                            </p>
                            <div class="mt-3 grid grid-cols-2 gap-3">
                                <x-select name="start_time" label="From" placeholder="Start" :options="array_slice($timeOptions, 0, -1, true)" data-estimate-input />
                                <x-select name="end_time" label="To" placeholder="End" :options="array_slice($timeOptions, 1, null, true)" data-estimate-input />
                            </div>
                            <p class="mt-3 hidden text-sm" data-estimate>
                                <span data-estimate-hours></span> h · total <span class="font-semibold" data-estimate-total></span> ·
                                down payment <span data-estimate-dp></span>
                            </p>
                        @endif
                    </x-card>

                    <x-card title="3. Your event">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-input name="guest_count" type="number" label="Guests" required
                                     :min="$space->capacity_min" :max="$space->capacity_max" :hint="$space->capacityLabel().' guests'" />
                            <x-select name="event_type" label="Event type" :options="$eventTypes" placeholder="Choose (optional)" />
                        </div>
                        <div class="mt-4">
                            <x-textarea name="customer_note" label="Message to the owner (optional)" rows="3" maxlength="1000"
                                        placeholder="e.g. Decoration plans, food, arrival time" />
                        </div>
                    </x-card>

                    <x-button size="lg" class="w-full sm:w-auto">Send booking request</x-button>
                </form>
            @endif
        </div>

        <aside class="space-y-4 lg:sticky lg:top-4 lg:self-start">
            <x-card>
                <div class="flex gap-3">
                    <div class="h-16 w-20 shrink-0 overflow-hidden rounded-md bg-zinc-200">
                        @if ($venue->cover) <img src="{{ $venue->cover->url() }}" alt="" class="h-full w-full object-cover"> @endif
                    </div>
                    <div>
                        <p class="font-semibold">{{ $venue->name }}</p>
                        <p class="text-sm text-zinc-600">{{ $space->name }}</p>
                    </div>
                </div>
                <dl class="mt-4 space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-zinc-600">Weekday</dt><dd>{{ $space->priceLabel() }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-zinc-600">Weekend ({{ Settings::weekendLabel() }})</dt><dd>{{ $space->priceLabel(weekend: true) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-zinc-600">Down payment</dt><dd>{{ $space->downPaymentLabel() }}</dd></div>
                </dl>
                <p class="mt-4 text-xs text-zinc-500">You pay the down payment online after the owner approves. The rest is paid at the venue.</p>
            </x-card>
        </aside>
    </div>
</x-layouts.public>
