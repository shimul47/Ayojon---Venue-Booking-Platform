<?php

namespace App\Http\Requests\Admin;

use App\Enums\CouponType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CouponRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $code = $this->input('code');
        $this->merge([
            'code' => is_string($code) ? mb_strtoupper(trim($code)) : null,
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('coupons')->ignore($this->route('coupon'))],
            'description' => ['nullable', 'string', 'max:255'],
            'type' => ['required', Rule::enum(CouponType::class)],
            'value' => ['required', 'numeric', 'decimal:0,2', 'gt:0', $this->input('type') === 'percent' ? 'max:100' : 'max:9999999'],
            'max_discount' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999'],
            'min_booking_total' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999'],
            'venue_id' => ['nullable', 'integer', Rule::exists('venues', 'id')],
            'category_id' => ['nullable', 'integer', Rule::exists('venue_categories', 'id')],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', ...($this->filled('starts_on') ? ['after_or_equal:starts_on'] : [])],
            'usage_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'per_customer_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return ['code.regex' => 'Use only letters, numbers, - and _.'];
    }
}
