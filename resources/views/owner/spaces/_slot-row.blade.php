{{-- One time-slot row. $index is a number, or "__INDEX__" inside the <template> for new rows. --}}
<div data-repeater-row class="grid grid-cols-[1.3fr_1fr_1fr_1.2fr_1.2fr_auto] items-start gap-3 px-3 py-3">
    <input type="hidden" name="slots[{{ $index }}][id]" value="{{ $slot['id'] ?? '' }}">
    <x-input name="slots[{{ $index }}][name]" :value="$slot['name'] ?? ''" placeholder="Evening" aria-label="Slot name" />
    <x-input name="slots[{{ $index }}][start_time]" type="time" :value="$slot['start_time'] ?? ''" aria-label="Start" />
    <x-input name="slots[{{ $index }}][end_time]" type="time" :value="$slot['end_time'] ?? ''" aria-label="End" />
    <x-input name="slots[{{ $index }}][price]" type="number" min="1" step="any" :value="$slot['price'] ?? ''" aria-label="Price" />
    <x-input name="slots[{{ $index }}][weekend_price]" type="number" min="1" step="any" :value="$slot['weekend_price'] ?? ''" aria-label="Weekend price" />
    <x-button type="button" variant="secondary" size="sm" class="mt-1 w-16" data-repeater-remove>Remove</x-button>
</div>
