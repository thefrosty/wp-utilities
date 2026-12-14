<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Exceptions;

use InvalidArgumentException;

/**
 * Class ValidationException
 * Thrown when arguments fail validation. The validator's own exception is the previous exception, so callers don't
 * depend on the validation library.
 * @package TheFrosty\WpUtilities\Exceptions
 */
class ValidationException extends InvalidArgumentException
{

}
