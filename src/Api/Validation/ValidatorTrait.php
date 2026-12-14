<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Api\Validation;

use Respect\Validation\Exceptions\NestedValidationException;
use Respect\Validation\Exceptions\ValidationException as RespectValidationException;
use Respect\Validation\Validatable;
use TheFrosty\WpUtilities\Exceptions\ValidationException;
use function array_walk_recursive;
use function implode;

/**
 * Trait ValidatorTrait
 * Checks input against the class's `getValidator()` rules (see `ValidatorInterface`).
 * @package TheFrosty\WpUtilities\Api\Validation
 */
trait ValidatorTrait
{

    /**
     * The rules for the class's input.
     * @return Validatable
     */
    abstract public static function getValidator(): Validatable;

    /**
     * Throw when the input fails the rules.
     * @param mixed $input
     * @throws ValidationException With one line per failed rule; Respect's exception is the previous exception.
     */
    protected static function assertValid(mixed $input): void
    {
        try {
            static::getValidator()->assert($input);
        } catch (RespectValidationException $exception) {
            throw new ValidationException(implode("\n", self::getValidationMessages($exception)), 0, $exception);
        }
    }

    /**
     * The failure messages for the input, one per failed rule.
     * @param mixed $input
     * @return string[] Empty when the input is valid.
     */
    protected static function getValidationErrors(mixed $input): array
    {
        try {
            static::getValidator()->assert($input);
        } catch (RespectValidationException $exception) {
            return self::getValidationMessages($exception);
        }

        return [];
    }

    /**
     * Flatten a Respect exception's messages: getMessages() is keyed by rule and nested by rule groups.
     * @param RespectValidationException $exception
     * @return string[]
     */
    private static function getValidationMessages(RespectValidationException $exception): array
    {
        if (!$exception instanceof NestedValidationException) {
            return [$exception->getMessage()];
        }

        $messages = [];
        $nested = $exception->getMessages();
        array_walk_recursive($nested, static function (mixed $message) use (&$messages): void {
            $messages[] = (string)$message;
        });

        return $messages;
    }
}
