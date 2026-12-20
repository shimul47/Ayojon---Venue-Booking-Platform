{{--
    Space editor (wireframe 7, "Edit space"). Used by create and edit.
    The booking-mode radios show/hide the matching price fields (data-show-when, see resources/js/ui/conditional.js).
    Slot rows can be added/removed (data-repeater, see resources/js/ui/repeater.js).
--}}
@php
    use App\Enums\BookingMode;
    use App\Support\Settings;

    $num = fn ($v) => $v === null ? null : (float) $v; // "15000.00" => 15000 in inputs
    $mode = old('booking_mode', $space->booking_mode?->value ?? 'full_day');
    $dpType = old('down_payment_type', $space->down_payment_type?->value ?? 'percent');
    $weekend = Settings::weekendLabel();

    $slots = old('slots', $space->exists
        ? $space->slots->map(fn ($s) => [
            'id' => $s->id, 'name' => $s->name,
            'start_time' => time_input($s->start_time), 'end_time' => time_input($s->end_time),
            'price' => $num($s->price), 'weekend_price' => $num($s->weekend_price),
        ])->all()
        : [['id' => null, 'name' => 'Morning', 'start_time' => '09:00', 'end_time' => '13:00', 'price' => null, 'weekend_price' => null]]);
@endphp

<div class="space-y-5">
    <div class="grid gap-4 sm:grid-cols-3">
        <x-input name="name" label="Space name" :value="$space->name" placeholder="e.g. Hall B" required />
        <x-input name="capacity_min" type="number" min="1" label="Minimum guests" :value="$space->capacity_min" required />
        <x-input name="capacity_max" type="number" min="1" label="Maximum guests" :value="$space->capacity_max" required />
    </div>

    <x-textarea name="description" label="Description (optional)" :value="$space->description" rows="2" />

    {{-- How customers book this space --}}
    <fieldset>
        <legend class="mb-1 text-xs font-semibold text-zinc-700">How customers book this space</legend>
        <div class="grid gap-3 sm:grid-cols-3">
            @foreach (BookingMode::cases() as $option)
                <label class="flex cursor-pointer gap-3 rounded-lg border border-zinc-300 p-3 has-checked:border-zinc-900 has-checked:ring-1 has-checked:ring-zinc-900">
                    <input type="radio" name="booking_mode" value="{{ $option->value }}" @checked($mode === $option->value) class="mt-1 h-4 w-4 shrink-0 accent-zinc-900">
                    <span>
                        <span class="block text-sm font-semibold">{{ $option->label() }}</span>
                        <span class="block text-xs text-zinc-600">{{ $option->description() }}</span>
                    </span>
                </label>
            @endforeach
        </div>
        @error('booking_mode') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
    </fieldset>

    {{-- Full day --}}
    <div data-show-when="booking_mode=full_day" class="grid gap-4 sm:grid-cols-2">
        <x-input name="base_price" id="day_price" type="number" min="1" step="any" label="Price per day (৳)" :value="$num($space->base_price)" />
        <x-input name="weekend_price" id="day_weekend_price" type="number" min="1" step="any" label="Weekend price per day (৳, {{ $weekend }})" :value="$num($space->weekend_price)" hint="Leave empty to use the same price." />
    </div>

    {{-- Time slots --}}
    <div data-show-when="booking_mode=slot" data-repeater>
        <div class="overflow-x-auto">
            <div class="min-w-[720px]">
                <div class="grid grid-cols-[1.3fr_1fr_1fr_1.2fr_1.2fr_auto] gap-3 rounded-t-md bg-zinc-50 px-3 py-2 text-xs font-semibold text-zinc-600">
                    <span>Slot name</span><span>Start</span><span>End</span><span>Price (৳)</span><span>Weekend price (৳, {{ $weekend }})</span><span class="w-16"></span>
                </div>
                <div data-repeater-list class="divide-y divide-zinc-200">
                    @foreach ($slots as $i => $slot)
                        @include('owner.spaces._slot-row', ['index' => $i, 'slot' => $slot])
                    @endforeach
                </div>
            </div>
        </div>
        <template data-repeater-template>
            @include('owner.spaces._slot-row', ['index' => '__INDEX__', 'slot' => []])
        </template>

        @error('slots') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        <div class="mt-3 flex flex-wrap items-center gap-3">
            <x-button type="button" variant="secondary" size="sm" data-repeater-add>+ Add slot</x-button>
            <span class="text-xs text-zinc-500">For a slot that ends at midnight, enter 12:00 AM as the end time.</span>
        </div>
    </div>

    {{-- Hourly --}}
    <div data-show-when="booking_mode=hourly" class="space-y-4">
        <div class="grid gap-4 sm:grid-cols-4">
            <x-input name="open_time" type="time" label="Opens at" :value="time_input($space->open_time)" />
            <x-input name="close_time" type="time" label="Closes at" :value="time_input($space->close_time)" hint="12:00 AM = midnight" />
            <x-input name="min_hours" type="number" min="1" max="24" label="Minimum hours" :value="$space->min_hours" />
            <x-input name="max_hours" type="number" min="1" max="24" label="Maximum hours (optional)" :value="$space->max_hours" />
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-input name="base_price" id="hour_price" type="number" min="1" step="any" label="Price per hour (৳)" :value="$num($space->base_price)" />
            <x-input name="weekend_price" id="hour_weekend_price" type="number" min="1" step="any" label="Weekend price per hour (৳, {{ $weekend }})" :value="$num($space->weekend_price)" hint="Leave empty to use the same price." />
        </div>
    </div>

    {{-- Down payment --}}
    <fieldset>
        <legend class="mb-2 text-xs font-semibold text-zinc-700">Down payment the customer pays online</legend>
        <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
            <x-checkbox type="radio" name="down_payment_type" value="percent" label="Percentage of the total" :checked="$dpType === 'percent'" />
            <x-checkbox type="radio" name="down_payment_type" value="fixed" label="Fixed amount (৳)" :checked="$dpType === 'fixed'" />
            <div class="w-40">
                <x-input name="down_payment_value" type="number" min="1" step="any" :value="$num($space->down_payment_value) ?? 20" aria-label="Down payment" required />
            </div>
        </div>
    </fieldset>

    @php([$rate, $fee] = [rtrim(rtrim(number_format($commissionRate, 2), '0'), '.'), 100000 * $commissionRate / 100])
    <div class="rounded-md bg-zinc-100 px-4 py-3 text-sm text-zinc-700">
        {{ config('app.name') }} collects the down payment online, keeps a commission of <strong>{{ $rate }}% of the total booking price</strong>
        and transfers the rest to you after the event. You never pay us anything yourself.
        The down payment is at least the commission: if yours would be less, the customer pays the commission as the down payment and less at the venue.
        If a paid booking is cancelled, no commission is taken.
        <span class="mt-1 block text-xs text-zinc-500">Example: a {{ taka(100000) }} booking with a 20% down payment → down payment {{ taka(max(20000, $fee)) }} − commission {{ taka($fee) }} = you receive {{ taka(max(20000, $fee) - $fee) }}, plus {{ taka(100000 - max(20000, $fee)) }} at the venue.</span>
    </div>

    <x-checkbox name="is_active" label="Space is active and bookable" :checked="(bool) old('is_active', $space->is_active ?? true)" />
</div>
