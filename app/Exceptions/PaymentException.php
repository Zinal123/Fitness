<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A payment could not be started or completed. The message is safe to show to the person paying.
 */
class PaymentException extends RuntimeException
{
}
