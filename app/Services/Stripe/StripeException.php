<?php

namespace App\Services\Stripe;

use RuntimeException;

class StripeException extends RuntimeException
{
    /** @param  ?int  $status  HTTP status of Stripe's refusal; null when Stripe could not be reached */
    public function __construct(string $message, public readonly ?int $status = null)
    {
        parent::__construct($message);
    }

    /** Stripe understood the request and said no, so trying again won't help. */
    public function isRefusal(): bool
    {
        return in_array($this->status, [400, 402, 403, 404, 409], true);
    }
}
