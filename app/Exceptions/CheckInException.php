<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A check-in was refused. The message is written for the person at the front desk.
 */
class CheckInException extends RuntimeException
{
    /** True when the desk could admit the person anyway with an override (and a reason). */
    public function __construct(string $message, public readonly bool $overridable = false)
    {
        parent::__construct($message);
    }
}
