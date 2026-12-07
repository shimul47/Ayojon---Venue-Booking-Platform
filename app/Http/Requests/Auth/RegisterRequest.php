<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'role' => ['required', 'in:customer,owner'],
            'name' => ['required', 'string', 'max:255'],
            // Bangladeshi mobile number: 01 + operator digit 3-9 + 8 digits, e.g. 01712345678
            'phone' => ['required', 'regex:/^01[3-9]\d{8}$/'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'business_name' => ['nullable', 'required_if:role,owner', 'string', 'max:255'],
            'terms' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a Bangladeshi mobile number like 01712345678.',
            'business_name.required_if' => 'Venue owners need a business name.',
            'terms.accepted' => 'Please agree to the Terms and Refund policy.',
        ];
    }

    protected function prepareForValidation(): void
    {
        // Accept "01712-345678" or "+8801712345678" and store "01712345678".
        $phone = preg_replace('/\D/', '', (string) $this->input('phone'));
        if (str_starts_with($phone, '880')) {
            $phone = substr($phone, 2);
        }

        $this->merge(['phone' => $phone, 'email' => strtolower(trim((string) $this->input('email')))]);
    }
}
