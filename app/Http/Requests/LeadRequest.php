<?php

namespace App\Http\Requests;

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\Prospect;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Status and follow-up date of a lead, for owners and admins. */
class LeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // checked by the route or the controller
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(LeadStatus::class)],
            'lost_reason' => ['nullable', 'required_if:status,lost', 'string', 'max:255'],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d', 'before:+2 years'],
        ];
    }

    public function messages(): array
    {
        return ['lost_reason.required_if' => 'Write why this lead is lost.'];
    }

    public function apply(Lead|Prospect $lead): void
    {
        $lead->follow_up_on = $this->validated('follow_up_on');
        $lead->moveTo(LeadStatus::from($this->validated('status')), $this->validated('lost_reason'));
    }
}
