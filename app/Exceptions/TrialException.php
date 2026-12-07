<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A free trial could not be started. The message is safe to show to the person asking.
 */
class TrialException extends RuntimeException
{
}
