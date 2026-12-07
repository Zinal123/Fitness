<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A membership freeze broke a rule. The message is written for the person at the front desk.
 */
class FreezeException extends RuntimeException
{
}
