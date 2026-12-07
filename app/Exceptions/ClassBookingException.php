<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A class booking broke a rule. The message is written for the person who clicked.
 */
class ClassBookingException extends RuntimeException
{
}
