<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Api\Validation;

use Respect\Validation\Validatable;

/**
 * Interface ValidatorInterface
 * A class that describes its valid input as a Respect\Validation rule. Use `ValidatorTrait` to check input against
 * it.
 * @package TheFrosty\WpUtilities\Api\Validation
 */
interface ValidatorInterface
{

    /**
     * The rules for the class's input (e.g. an `AllOf` of `Key` rules for an args array).
     * @return Validatable
     */
    public static function getValidator(): Validatable;
}
