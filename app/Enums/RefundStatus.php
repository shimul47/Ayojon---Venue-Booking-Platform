<?php

namespace App\Enums;

enum RefundStatus: string
{
    case Pending = 'pending';      // not sent to Stripe yet, or Stripe is still working on it
    case Succeeded = 'succeeded';
    case Failed = 'failed';        // the money did not go back: an admin must look at it

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'On its way',
            self::Succeeded => 'Refunded',
            self::Failed => 'Failed',
        };
    }
}
