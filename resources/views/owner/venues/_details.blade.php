{{-- Sections 1 (venue details) and 2 (amenities) of wireframe 7. Used inside the create and edit forms. --}}
@php
    $venue ??= null;
    $checkedAmenities = array_map('intval', old('amenities', $venue?->amenities->pluck('id')->all() ?? []));
@endphp

<x-card title="1. Venue details" class="mb-4">
    <div class="space-y-4">
        <x-input name="name" label="Venue name" :value="$venue?->name" required />

        <div class="grid gap-4 sm:grid-cols-2">
            <x-select name="category_id" label="Category" :options="$categories" :value="$venue?->category_id" placeholder="Choose a category" required />
            <x-select name="city_id" label="City" :options="$cities" :value="$venue?->city_id" placeholder="Choose a city" required />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-input name="area" label="Area" :value="$venue?->area" placeholder="e.g. Gulshan 2" />
            <x-input name="address" label="Full address" :value="$venue?->address" placeholder="House, road, area" required />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-input name="contact_phone" type="tel" label="Contact phone" :value="$venue?->contact_phone" placeholder="01XXX-XXXXXX" />
            <x-input name="contact_email" type="email" label="Contact email" :value="$venue?->contact_email" placeholder="Uses your business email if empty" />
        </div>

        <x-textarea name="description" label="Description" rows="4" :value="$venue?->description"
                    placeholder="Describe the venue, decor, food options and how to get there" />
        <x-textarea name="house_rules" label="House rules" :value="$venue?->house_rules"
                    placeholder="e.g. Music until 11 PM, no outside caterers" />
    </div>
</x-card>

<x-card title="2. Amenities" class="mb-4">
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($amenities as $amenity)
            <x-checkbox name="amenities[]" :value="$amenity->id" :label="$amenity->name" :checked="in_array($amenity->id, $checkedAmenities, true)" />
        @endforeach
    </div>
    @error('amenities.*') <p class="mt-2 text-xs text-red-600">{{ $message }}</p> @enderror
</x-card>
