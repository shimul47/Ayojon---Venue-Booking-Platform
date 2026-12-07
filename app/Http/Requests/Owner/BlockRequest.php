<?php

namespace App\Http\Requests\Owner;

use App\Enums\BookingMode;
use App\Models\Space;
use App\Support\Occupancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Owner blocks a date for one space: the whole day, a time range, or (slot spaces) one slot.
 */
class BlockRequest extends FormRequest
{
    private ?Space $space = null;

    /** Only the venue's owner may block its spaces. */
    public function authorize(): bool
    {
        $space = $this->space();

        return $space === null || $space->venue->owner_id === $this->user()->id;
    }

    public function rules(): array
    {
        return [
            'space_id' => ['required', 'integer', Rule::exists('spaces', 'id')->whereNull('deleted_at')],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.now()->addYears(2)->toDateString()],
            'kind' => ['required', Rule::in(['day', 'time', 'slot'])],
            'start_time' => ['exclude_unless:kind,time', 'required', 'date_format:H:i'],
            'end_time' => ['exclude_unless:kind,time', 'required', 'date_format:H:i'],
            'slot_id' => ['exclude_unless:kind,slot', 'required', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.after_or_equal' => 'You can only block today or a future date.',
            'slot_id.required' => 'Choose the slot to block.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || ! $this->space()) {
                return;
            }

            if ($this->input('kind') === 'time') {
                $unit = Occupancy::unitMinutes();
                $start = Occupancy::minutes($this->input('start_time'));
                $end = Occupancy::minutes($this->endTime());

                if ($end <= $start) {
                    $validator->errors()->add('end_time', 'The end time must be after the start time.');
                } elseif ($start % $unit || $end % $unit) {
                    $validator->errors()->add('start_time', "Times must be on the hour or half hour (every {$unit} minutes).");
                }
            }

            if ($this->input('kind') === 'slot') {
                if ($this->space()->booking_mode !== BookingMode::Slot) {
                    $validator->errors()->add('kind', 'This space is not booked by slots.');
                } elseif (! $this->slot()) {
                    $validator->errors()->add('slot_id', 'Choose one of this space\'s slots.');
                }
            }
        }];
    }

    public function space(): ?Space
    {
        return $this->space ??= Space::with('venue')->find($this->integer('space_id'));
    }

    /** Values for availability_blocks. Whole day = no times. */
    public function blockData(): array
    {
        [$start, $end] = match ($this->input('kind')) {
            'time' => [$this->input('start_time').':00', $this->endTime().':00'],
            'slot' => [$this->slot()->start_time, $this->slot()->end_time],
            default => [null, null],
        };

        return [
            'space_id' => $this->space()->id,
            'block_date' => $this->input('date'),
            'start_time' => $start,
            'end_time' => $end,
            'reason' => $this->input('reason'),
            'created_by' => $this->user()->id,
        ];
    }

    /** An end time of 00:00 means midnight at the end of the day. */
    private function endTime(): string
    {
        return $this->input('end_time') === '00:00' ? '24:00' : $this->input('end_time');
    }

    private function slot()
    {
        return $this->space()->slots()->where('is_active', true)->find($this->integer('slot_id'));
    }
}
