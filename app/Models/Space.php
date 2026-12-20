<?php

namespace App\Models;

use App\Enums\BookingMode;
use App\Enums\DownPaymentType;
use App\Support\Occupancy;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

#[Fillable(['name', 'description', 'capacity_min', 'capacity_max', 'booking_mode', 'base_price', 'weekend_price', 'open_time', 'close_time', 'min_hours', 'max_hours', 'down_payment_type', 'down_payment_value', 'is_active', 'sort_order'])]
class Space extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'booking_mode' => BookingMode::class,
            'down_payment_type' => DownPaymentType::class,
            'base_price' => 'decimal:2',
            'weekend_price' => 'decimal:2',
            'down_payment_value' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    public function slots(): HasMany
    {
        return $this->hasMany(SpaceSlot::class)->orderBy('sort_order')->orderBy('start_time');
    }

    public function cheapestTotal(): ?float
    {
        $cheaper = fn ($price, $weekend) => $weekend !== null ? min((float) $price, (float) $weekend) : (float) $price;

        return match ($this->booking_mode) {
            BookingMode::FullDay => $this->base_price !== null ? $cheaper($this->base_price, $this->weekend_price) : null,
            BookingMode::Slot => $this->slots->where('is_active', true)
                ->map(fn (SpaceSlot $slot) => $cheaper($slot->price, $slot->weekend_price))->min(),
            BookingMode::Hourly => $this->base_price !== null && $this->min_hours
                ? $this->min_hours * $cheaper($this->base_price, $this->weekend_price) : null,
        };
    }

    public function priceLabel(bool $weekend = false): string
    {
        if ($this->booking_mode === BookingMode::Slot) {
            $prices = $this->slots->where('is_active', true)
                ->map(fn (SpaceSlot $slot) => $weekend ? ($slot->weekend_price ?? $slot->price) : $slot->price);

            return $prices->isEmpty() ? '—' : 'from '.taka($prices->min()).' / slot';
        }

        $price = $weekend ? ($this->weekend_price ?? $this->base_price) : $this->base_price;
        $unit = $this->booking_mode === BookingMode::Hourly ? 'hour' : 'day';

        return $price === null ? '—' : taka($price).' / '.$unit;
    }

    public function bookedByLabel(): string
    {
        return match ($this->booking_mode) {
            BookingMode::FullDay => 'Full day',
            BookingMode::Slot => 'Slots: '.$this->slots->where('is_active', true)
                ->map(fn (SpaceSlot $s) => $s->name.' '.time_label($s->start_time).'–'.time_label($s->end_time))
                ->implode(', '),
            BookingMode::Hourly => 'Hourly, '.time_label($this->open_time).'–'.time_label($this->close_time)
                .($this->min_hours ? ' (min '.$this->min_hours.' h)' : ''),
        };
    }

    /** As the customer pays it: never less than the commission, which is kept from it (RequestBooking::quote). */
    public function downPaymentLabel(): string
    {
        $rate = $this->venue->commissionRate();
        $percent = fn (float $value) => rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.').'%';

        return $this->down_payment_type === DownPaymentType::Percent
            ? $percent(max((float) $this->down_payment_value, $rate))
            : taka($this->down_payment_value).' fixed'.($rate > 0 ? ', at least '.$percent($rate) : '');
    }

    public function capacityLabel(): string
    {
        return $this->capacity_min.' – '.$this->capacity_max;
    }

    public function availabilityBlocks(): HasMany
    {
        return $this->hasMany(AvailabilityBlock::class);
    }

    public function dayStatus(array $taken): string
    {
        if ($taken === []) {
            return 'free';
        }

        $bookable = match ($this->booking_mode) {
            BookingMode::FullDay => false, // one booking per day needs the whole day
            BookingMode::Slot => $this->freeSlots($taken)->isNotEmpty(),
            BookingMode::Hourly => $this->freeWindows($taken, onlyLongEnough: true) !== [],
        };

        return $bookable ? 'partial' : 'full';
    }

    /** Active slots that don't overlap any taken unit. */
    public function freeSlots(array $taken): Collection
    {
        return $this->slots->where('is_active', true)
            ->filter(fn (SpaceSlot $slot) => array_intersect(Occupancy::units($slot->start_time, $slot->end_time), $taken) === [])
            ->values();
    }

    public function freeWindows(array $taken, bool $onlyLongEnough = false): array
    {
        if ($this->open_time === null || $this->close_time === null) {
            return [];
        }

        $taken = array_flip($taken);
        $unitMinutes = Occupancy::unitMinutes();
        $minUnits = $onlyLongEnough ? (int) ceil(max(1, (int) $this->min_hours) * 60 / $unitMinutes) : 1;
        $windows = [];
        $start = null;

        foreach (Occupancy::units($this->open_time, $this->close_time) as $unit) {
            if (! isset($taken[$unit])) {
                $start ??= $unit;

                continue;
            }
            if ($start !== null && $unit - $start >= $minUnits) {
                $windows[] = [$start, $unit];
            }
            $start = null;
        }
        $end = (int) ceil(Occupancy::minutes($this->close_time) / $unitMinutes);
        if ($start !== null && $end - $start >= $minUnits) {
            $windows[] = [$start, $end];
        }

        return array_map(fn ($w) => [Occupancy::unitStart($w[0]), $w[1] === Occupancy::unitsPerDay() ? '24:00' : Occupancy::unitStart($w[1])], $windows);
    }

    public function availabilityNote(array $taken): string
    {
        $status = $this->dayStatus($taken);

        if ($status === 'free') {
            return 'Available';
        }
        if ($status === 'full') {
            return 'Booked';
        }

        return match ($this->booking_mode) {
            BookingMode::Slot => $this->freeSlots($taken)->pluck('name')->implode(', ').' free',
            default => 'Free '.collect($this->freeWindows($taken, onlyLongEnough: true))
                ->map(fn ($w) => time_label($w[0]).' – '.time_label($w[1]))->implode(', '),
        };
    }
}
