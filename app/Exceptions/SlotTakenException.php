<?php

namespace App\Exceptions;

use RuntimeException;

/** Another booking or block already holds part of the requested time. */
class SlotTakenException extends RuntimeException
{
    public function __construct(string $message = 'This time was just taken. Please choose another time.')
    {
        parent::__construct($message);
    }
}
