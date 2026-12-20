{{-- One row of the refund policy. --}}
<div data-repeater-row class="flex items-start gap-2">
    <div class="flex-1"><x-input name="rules[{{ $index }}][days]" type="number" label="Days before the event" :value="$days" min="0" max="365" required /></div>
    <div class="flex-1"><x-input name="rules[{{ $index }}][percent]" type="number" label="Refund (%)" :value="$percent" min="0" max="100" step="0.01" required /></div>
    <x-button type="button" variant="secondary" data-repeater-remove class="mt-5" aria-label="Remove this rule">&times;</x-button>
</div>
