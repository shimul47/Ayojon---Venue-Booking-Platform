<?php

namespace App\Enums;

enum PayoutStatus: string
{
    case OnHold = 'on_hold';      // until the release date, after the event
    case Ready = 'ready';         // an admin can transfer the money
    case Paid = 'paid';
    case Cancelled = 'cancelled'; // the customer got everything back

    public function label(): string
    {
        return match ($this) {
            self::OnHold => 'On hold',
            self::Ready => 'Ready to pay',
            self::Paid => 'Paid',
            self::Cancelled => 'Cancelled',
        };
    }

    public function isDone(): bool
    {
        return in_array($this, [self::Paid, self::Cancelled], true);
    }

    public function badge(): string
    {
        return match ($this) {
            self::Paid => 'solid',
            self::OnHold => 'dashed',
            self::Ready => 'outline',
            self::Cancelled => 'muted',
        };
    }
}
