<?php

namespace App\Http\Requests\Owner;

use App\Enums\BookingMode;
use App\Enums\DownPaymentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Space editor (wireframe 7, "Edit space").
 * Times come from <input type="time"> as "HH:MM". An END time of 00:00 means midnight at the
 * end of the day and is stored as 24:00:00, so "4 PM – 12 AM" is a valid range.
 */
class SpaceRequest extends FormRequest
{
    private const TIME = 'regex:/^([01]\d|2[0-3]):[0-5]\d$/';

    public function authorize(): bool
    {
        return true; // ownership is checked in the controller with the VenuePolicy
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['is_active' => $this->boolean('is_active')]);
    }

    public function rules(): array
    {
        $mode = $this->input('booking_mode');

        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'capacity_min' => ['required', 'integer', 'min:1'],
            'capacity_max' => ['required', 'integer', 'gte:capacity_min', 'max:100000'],
            'booking_mode' => ['required', Rule::enum(BookingMode::class)],

            // Full day: price per day. Hourly: price per hour.
            'base_price' => [Rule::requiredIf(in_array($mode, ['full_day', 'hourly'], true)), 'nullable', 'numeric', 'min:1'],
            'weekend_price' => ['nullable', 'numeric', 'min:1'],

            // Hourly only
            'open_time' => [Rule::requiredIf($mode === 'hourly'), 'nullable', self::TIME],
            'close_time' => [Rule::requiredIf($mode === 'hourly'), 'nullable', self::TIME],
            'min_hours' => [Rule::requiredIf($mode === 'hourly'), 'nullable', 'integer', 'between:1,24'],
            'max_hours' => ['nullable', 'integer', 'between:1,24', 'gte:min_hours'],

            // Slots only
            'slots' => [Rule::requiredIf($mode === 'slot'), 'nullable', 'array', 'max:10'],
            'slots.*.id' => ['nullable', 'integer'],
            'slots.*.name' => ['required', 'string', 'max:50', 'distinct:ignore_case'],
            'slots.*.start_time' => ['required', self::TIME],
            'slots.*.end_time' => ['required', self::TIME],
            'slots.*.price' => ['required', 'numeric', 'min:1'],
            'slots.*.weekend_price' => ['nullable', 'numeric', 'min:1'],

            'down_payment_type' => ['required', Rule::enum(DownPaymentType::class)],
            'down_payment_value' => ['required', 'numeric', 'min:1', $this->input('down_payment_type') === 'percent' ? 'max:100' : 'max:10000000'],
            'is_active' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'base_price' => $this->input('booking_mode') === 'hourly' ? 'price per hour' : 'price per day',
            'slots' => 'time slots',
            'slots.*.name' => 'slot name',
            'slots.*.start_time' => 'start time',
            'slots.*.end_time' => 'end time',
            'slots.*.price' => 'price',
            'slots.*.weekend_price' => 'weekend price',
            'down_payment_value' => 'down payment',
        ];
    }

    public function messages(): array
    {
        return [
            'slots.required' => 'Add at least one time slot.',
            'capacity_max.gte' => 'Maximum guests must be at least the minimum.',
            'max_hours.gte' => 'Maximum hours must be at least the minimum hours.',
        ];
    }

    /** Checks that need several fields at once. */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $mode = BookingMode::from($this->input('booking_mode'));

            if ($mode === BookingMode::Slot) {
                foreach ($this->input('slots', []) as $i => $slot) {
                    if (self::minutes($slot['end_time'], true) <= self::minutes($slot['start_time'])) {
                        $validator->errors()->add("slots.$i.end_time", 'The slot must end after it starts.');
                    }
                }
            }

            if ($mode === BookingMode::Hourly) {
                $openMinutes = self::minutes($this->input('close_time'), true) - self::minutes($this->input('open_time'));
                if ($openMinutes <= 0) {
                    $validator->errors()->add('close_time', 'Closing time must be after opening time.');
                } elseif ($openMinutes < $this->integer('min_hours') * 60) {
                    $validator->errors()->add('min_hours', 'The minimum booking is longer than the opening hours.');
                }
            }

            // A fixed down payment can't be more than the cheapest possible booking.
            if ($this->input('down_payment_type') === 'fixed') {
                $cheapest = $this->cheapestTotal($mode);
                if ($cheapest !== null && (float) $this->input('down_payment_value') > $cheapest) {
                    $validator->errors()->add('down_payment_value', 'A fixed down payment can\'t be more than the cheapest booking ('.taka($cheapest).').');
                }
            }
        }];
    }

    /** Columns for the spaces table; fields that don't belong to the chosen booking mode are cleared. */
    public function spaceData(): array
    {
        $mode = $this->input('booking_mode');
        $hourly = $mode === 'hourly';

        return [
            'name' => $this->input('name'),
            'description' => $this->input('description'),
            'capacity_min' => $this->integer('capacity_min'),
            'capacity_max' => $this->integer('capacity_max'),
            'booking_mode' => $mode,
            'base_price' => $mode === 'slot' ? null : $this->input('base_price'),
            'weekend_price' => $mode === 'slot' ? null : $this->input('weekend_price'),
            'open_time' => $hourly ? self::toDbTime($this->input('open_time')) : null,
            'close_time' => $hourly ? self::toDbTime($this->input('close_time'), true) : null,
            'min_hours' => $hourly ? $this->integer('min_hours') : null,
            'max_hours' => $hourly && $this->filled('max_hours') ? $this->integer('max_hours') : null,
            'down_payment_type' => $this->input('down_payment_type'),
            'down_payment_value' => $this->input('down_payment_value'),
            'is_active' => $this->boolean('is_active'),
        ];
    }

    /** Slot rows ready to save (empty when the space isn't booked by slots). */
    public function slotsData(): array
    {
        if ($this->input('booking_mode') !== 'slot') {
            return [];
        }

        return collect($this->input('slots', []))->values()->map(fn (array $slot, int $i) => [
            'id' => $slot['id'] ?? null,
            'name' => trim($slot['name']),
            'start_time' => self::toDbTime($slot['start_time']),
            'end_time' => self::toDbTime($slot['end_time'], true),
            'price' => $slot['price'],
            'weekend_price' => ($slot['weekend_price'] ?? '') !== '' ? $slot['weekend_price'] : null,
            'sort_order' => $i + 1,
        ])->all();
    }

    private function cheapestTotal(BookingMode $mode): ?float
    {
        $cheaper = fn ($price, $weekend) => ($weekend ?? '') !== '' ? min((float) $price, (float) $weekend) : (float) $price;

        return match ($mode) {
            BookingMode::FullDay => $cheaper($this->input('base_price'), $this->input('weekend_price')),
            BookingMode::Hourly => $this->integer('min_hours') * $cheaper($this->input('base_price'), $this->input('weekend_price')),
            BookingMode::Slot => collect($this->input('slots', []))
                ->map(fn ($slot) => $cheaper($slot['price'], $slot['weekend_price'] ?? null))->min(),
        };
    }

    /** "17:30" => minutes since midnight; an end time of "00:00" counts as 24:00 (1440). */
    private static function minutes(string $time, bool $isEnd = false): int
    {
        [$h, $m] = array_map('intval', explode(':', $time));
        $minutes = $h * 60 + $m;

        return $isEnd && $minutes === 0 ? 1440 : $minutes;
    }

    private static function toDbTime(string $time, bool $isEnd = false): string
    {
        return $isEnd && $time === '00:00' ? '24:00:00' : $time.':00';
    }
}
