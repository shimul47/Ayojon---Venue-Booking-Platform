<?php

namespace App\Enums;

enum CommissionStatus: string
{
    case Unpaid = 'unpaid';
    case Paid = 'paid';
    case Waived = 'waived'; // an admin decided the owner doesn't have to pay it

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'To pay',
            self::Paid => 'Paid',
            self::Waived => 'Waived',
        };
    }
}
