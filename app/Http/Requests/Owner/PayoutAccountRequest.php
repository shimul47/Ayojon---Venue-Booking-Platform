<?php

namespace App\Http\Requests\Owner;

use App\Enums\TransferMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PayoutAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route only allows owners, and they edit their own account
    }

    public function rules(): array
    {
        $bank = $this->input('method') === TransferMethod::Bank->value;

        return [
            'method' => ['required', Rule::enum(TransferMethod::class)],
            'account_name' => ['required', 'string', 'max:255'],
            'account_number' => ['required', $bank ? 'regex:/^\d{8,20}$/' : 'regex:/^01[3-9]\d{8}$/'],
            'bank_name' => $bank ? ['required', 'string', 'max:255'] : ['exclude'],
            'branch' => $bank ? ['required', 'string', 'max:255'] : ['exclude'],
            'routing_number' => $bank ? ['nullable', 'digits:9'] : ['exclude'],
        ];
    }

    public function messages(): array
    {
        return ['account_number.regex' => $this->input('method') === TransferMethod::Bank->value
            ? 'Enter the bank account number, 8 to 20 digits.'
            : 'Enter a Bangladeshi mobile number like 01712345678.'];
    }

    protected function prepareForValidation(): void
    {
        $number = is_string($this->input('account_number')) ? preg_replace('/[\s-]/', '', $this->input('account_number')) : null;
        $this->merge(['account_number' => $number]);
    }
}
