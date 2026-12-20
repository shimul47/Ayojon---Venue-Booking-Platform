<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Initiated = 'initiated';  // the customer was sent to the payment page; they may or may not have paid
    case Completed = 'completed';
    case Failed = 'failed';
    case Review = 'review';        // paid, but the booking can't take it: an admin must refund or fix it

    /** Nothing more to do: the money arrived and was recorded. */
    public function isSettled(): bool
    {
        return in_array($this, [self::Completed, self::Review], true);
    }
}
