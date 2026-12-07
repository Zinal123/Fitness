<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A schedule could not be copied or saved as a template. The message is safe to show to the trainer.
 */
class ScheduleCopyException extends RuntimeException
{
}
