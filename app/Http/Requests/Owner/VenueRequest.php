<?php

namespace App\Http\Requests\Owner;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VenueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // ownership is checked in the controller with the VenuePolicy
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['required', Rule::exists('venue_categories', 'id')->where('is_active', true)],
            'city_id' => ['required', Rule::exists('cities', 'id')->where('is_active', true)],
            'area' => ['nullable', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'regex:/^01[3-9]\d{8}$/'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'house_rules' => ['nullable', 'string', 'max:3000'],
            'amenities' => ['nullable', 'array'],
            'amenities.*' => ['integer', Rule::exists('amenities', 'id')->where('is_active', true)],
        ];
    }

    public function attributes(): array
    {
        return ['category_id' => 'category', 'city_id' => 'city'];
    }

    public function messages(): array
    {
        return ['contact_phone.regex' => 'Enter a Bangladeshi mobile number like 01712345678.'];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('contact_phone')) {
            $phone = preg_replace('/\D/', '', (string) $this->input('contact_phone'));
            $this->merge(['contact_phone' => str_starts_with($phone, '880') ? substr($phone, 2) : $phone]);
        }
    }

    /** Venue columns only (amenities are synced separately). */
    public function venueData(): array
    {
        return $this->safe()->except('amenities');
    }
}
