<?php

namespace App\Enums;

enum ExpiryReason: string
{
    case OwnerNoResponse = 'owner_no_response';
    case PaymentTimeout = 'payment_timeout';

    public function label(): string
    {
        return match ($this) {
            self::OwnerNoResponse => 'The owner did not answer in time',
            self::PaymentTimeout => 'The down payment was not paid in time',
        };
    }
}
