<?php

namespace App\Http\Requests;

use App\Enums\BookingMode;
use App\Models\CustomerPreset;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The preset form uses the same field names as the search, so a visitor's preset is just a query string. */
class PresetRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'city' => ['nullable', 'integer', Rule::exists('cities', 'id')->where('is_active', true)],
            'area' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer', Rule::exists('venue_categories', 'id')],
            'guests' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'min_budget' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'max_budget' => ['nullable', 'numeric', 'min:0', 'max:9999999999', Rule::when($this->filled('min_budget'), 'gte:min_budget')],
            'mode' => ['nullable', Rule::enum(BookingMode::class)],
            'event_type' => ['nullable', Rule::in(array_keys(CustomerPreset::EVENT_TYPES))],
            'amenities' => ['nullable', 'array'],
            'amenities.*' => ['integer', Rule::exists('amenities', 'id')],
        ];
    }

    public function messages(): array
    {
        return ['max_budget.gte' => 'The maximum budget must be at least the minimum budget.'];
    }

    public function presetData(): array
    {
        return [
            'city_id' => $this->validated('city'),
            'area' => $this->validated('area'),
            'category_id' => $this->validated('category'),
            'guest_count' => $this->validated('guests'),
            'min_budget' => $this->validated('min_budget'),
            'max_budget' => $this->validated('max_budget'),
            'booking_mode' => $this->validated('mode'),
            'event_type' => $this->validated('event_type'),
            'amenity_ids' => array_map('intval', $this->validated('amenities') ?? []) ?: null,
            'is_active' => true,
        ];
    }
}
