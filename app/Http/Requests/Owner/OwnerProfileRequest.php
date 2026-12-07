<?php

namespace App\Http\Requests\Owner;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OwnerProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route only allows owners, and they edit their own profile
    }

    public function rules(): array
    {
        return [
            'business_name' => ['required', 'string', 'max:255'],
            'business_phone' => ['nullable', 'regex:/^01[3-9]\d{8}$/'],
            'business_email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'city_id' => ['nullable', Rule::exists('cities', 'id')->where('is_active', true)],
            'bio' => ['nullable', 'string', 'max:2000'],
            'trade_license_no' => ['nullable', 'string', 'max:50'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    public function attributes(): array
    {
        return ['city_id' => 'city', 'trade_license_no' => 'trade license number'];
    }

    public function messages(): array
    {
        return ['business_phone.regex' => 'Enter a Bangladeshi mobile number like 01712345678.'];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('business_phone')) {
            $phone = preg_replace('/\D/', '', (string) $this->input('business_phone'));
            $this->merge(['business_phone' => str_starts_with($phone, '880') ? substr($phone, 2) : $phone]);
        }
    }
}
