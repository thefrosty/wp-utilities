<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Api\ValidationRules;

/**
 * Trait LegacyRuleTrait
 * Keeps the `passes()`/`message()` API the rules had as blakvghost/php-validator rules, for code that calls them
 * directly. New code should use Respect\Validation's `validate()`/`assert()`.
 * @package TheFrosty\WpUtilities\Api\ValidationRules
 */
trait LegacyRuleTrait
{

    /**
     * The field name of the last `passes()` call.
     * @var string $field
     */
    protected string $field = '';

    /**
     * Does the value pass the rule?
     * @deprecated 4.6.0 Use validate().
     * @param string $field
     * @param mixed $value
     * @param array $data Unused.
     * @return bool
     */
    public function passes(string $field, mixed $value, array $data = []): bool
    {
        $this->field = $field;

        return $this->validate($value);
    }

    /**
     * The failure message for the field of the last `passes()` call.
     * @deprecated 4.6.0 Use assert(), whose ValidationException carries the message.
     * @return string
     */
    public function message(): string
    {
        return sprintf(static::LEGACY_MESSAGE, $this->field, ...$this->legacyMessageArgs());
    }

    /**
     * Extra `sprintf()` arguments for the legacy message, after the field name.
     * @return string[]
     */
    protected function legacyMessageArgs(): array
    {
        return [];
    }
}
