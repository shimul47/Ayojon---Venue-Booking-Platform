<?php

namespace App\Enums;

/** How customers book a space. */
enum BookingMode: string
{
    case FullDay = 'full_day';
    case Slot = 'slot';
    case Hourly = 'hourly';

    public function label(): string
    {
        return match ($this) {
            self::FullDay => 'Full day',
            self::Slot => 'Time slots',
            self::Hourly => 'Hourly',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::FullDay => 'One booking per day',
            self::Slot => 'Fixed slots you define',
            self::Hourly => 'Any hours within opening time',
        };
    }
}
