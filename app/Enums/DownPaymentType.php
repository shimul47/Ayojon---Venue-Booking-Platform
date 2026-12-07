<?php

namespace App\Enums;

enum DownPaymentType: string
{
    case Percent = 'percent';
    case Fixed = 'fixed';

    public function label(): string
    {
        return match ($this) {
            self::Percent => 'Percentage of the total',
            self::Fixed => 'Fixed amount',
        };
    }
}
