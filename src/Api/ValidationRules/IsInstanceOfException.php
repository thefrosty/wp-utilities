<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Api\ValidationRules;

use Respect\Validation\Exceptions\ValidationException;

/**
 * Class IsInstanceOfException
 * The messages for `IsInstanceOf`. Respect\Validation's Factory finds it by name, in the rule's namespace.
 * @package TheFrosty\WpUtilities\Api\ValidationRules
 */
class IsInstanceOfException extends ValidationException
{

    /**
     * Untyped, like the parent property it overrides (a subclass can't add a type to it).
     * @var array<string, array<string, string>>
     */
    // phpcs:ignore SlevomatCodingStandard.TypeHints.PropertyTypeHint.MissingNativeTypeHint
    protected $defaultTemplates = [
        self::MODE_DEFAULT => [
            self::STANDARD => '{{name}} must be an instance of {{expected}}',
        ],
        self::MODE_NEGATIVE => [
            self::STANDARD => '{{name}} must not be an instance of {{expected}}',
        ],
    ];
}
