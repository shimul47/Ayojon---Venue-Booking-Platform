<?php

namespace App\Http\Requests;

use App\Enums\BookingMode;
use App\Models\CustomerPreset;
use App\Models\Space;
use App\Models\SpaceSlot;
use App\Models\Venue;
use App\Support\Occupancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A customer's booking request for one space of the venue in the URL.
 * Full day: date only. Slot: date + slot. Hourly: date + start/end on the half hour, inside opening hours.
 */
class BookingRequest extends FormRequest
{
    private ?Space $space = null;

    public function rules(): array
    {
        return [
            'space_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d', 'after:today', 'before_or_equal:'.today()->addYear()->toDateString()],
            'slot_id' => ['nullable', 'integer'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'regex:/^([01]\d|2[0-4]):[0-5]\d$/'],
            'guest_count' => ['required', 'integer', 'min:1', 'max:100000'],
            'event_type' => ['nullable', Rule::in(array_keys(CustomerPreset::EVENT_TYPES))],
            'customer_note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.after' => 'Requests must be for tomorrow or later, so the owner has time to answer.',
            'end_time.regex' => 'Choose an end time.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $space = $this->space();
            if (! $space) {
                $validator->errors()->add('space_id', 'Choose one of this venue\'s spaces.');

                return;
            }

            $guests = $this->integer('guest_count');
            if ($guests && ($guests < $space->capacity_min || $guests > $space->capacity_max)) {
                $validator->errors()->add('guest_count', "{$space->name} takes {$space->capacity_min} to {$space->capacity_max} guests.");
            }

            if ($space->booking_mode === BookingMode::Slot && ! $this->slot()) {
                $validator->errors()->add('slot_id', 'Choose a slot.');
            }

            if ($space->booking_mode === BookingMode::Hourly) {
                $this->validateHours($validator, $space);
            }
        }];
    }

    private function validateHours(Validator $validator, Space $space): void
    {
        if (! $this->filled('start_time') || ! $this->filled('end_time')) {
            $validator->errors()->add('start_time', 'Choose a start and end time.');

            return;
        }

        $start = Occupancy::minutes($this->input('start_time'));
        $end = Occupancy::minutes($this->input('end_time'));
        $hours = ($end - $start) / 60;

        if ($start % Occupancy::unitMinutes() || $end % Occupancy::unitMinutes()) {
            $validator->errors()->add('start_time', 'Times must be on the hour or half hour.');
        } elseif ($start < Occupancy::minutes($space->open_time) || $end > Occupancy::minutes($space->close_time) || $end <= $start) {
            $validator->errors()->add('start_time', 'Choose times between '.time_label($space->open_time).' and '.time_label($space->close_time).'.');
        } elseif ($space->min_hours && $hours < $space->min_hours) {
            $validator->errors()->add('end_time', "Book at least {$space->min_hours} hours.");
        } elseif ($space->max_hours && $hours > $space->max_hours) {
            $validator->errors()->add('end_time', "Book at most {$space->max_hours} hours.");
        }
    }

    public function space(): ?Space
    {
        /** @var Venue $venue */
        $venue = $this->route('venue');

        return $this->space ??= $venue->spaces()->where('is_active', true)->with('venue')->find($this->integer('space_id'));
    }

    public function slot(): ?SpaceSlot
    {
        return $this->space()?->slots()->where('is_active', true)->find($this->integer('slot_id'));
    }

    /** Data for RequestBooking::handle(). */
    public function bookingData(): array
    {
        $hourly = $this->space()->booking_mode === BookingMode::Hourly;

        return [
            'date' => Carbon::createFromFormat('!Y-m-d', $this->input('date')),
            'slot' => $this->space()->booking_mode === BookingMode::Slot ? $this->slot() : null,
            'start' => $hourly ? $this->input('start_time') : null,
            'end' => $hourly ? $this->input('end_time') : null,
            'guest_count' => $this->integer('guest_count'),
            'event_type' => $this->input('event_type'),
            'customer_note' => $this->input('customer_note'),
        ];
    }
}
