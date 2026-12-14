<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Api\ValidationRules;

use Respect\Validation\Rules\AbstractRule;
use function array_filter;
use function array_values;
use function implode;
use function is_a;
use function is_object;
use function is_string;

/**
 * Class IsInstanceOf
 * Respect\Validation rule: the value is an object or a class name that is (or extends/implements) one of the given
 * classes. Respect's own `Instance` rule only accepts objects. Failures use `IsInstanceOfException`.
 * @package TheFrosty\WpUtilities\Api\ValidationRules
 */
class IsInstanceOf extends AbstractRule
{

    use LegacyRuleTrait;

    protected const string LEGACY_MESSAGE = 'The %s field must be an instance of %s.';

    /**
     * The accepted class names, for the failure message (`{{expected}}`).
     * @var string $expected
     */
    private string $expected;

    /**
     * IsInstanceOf constructor.
     * @param array $parameters The accepted class (or interface) names.
     */
    public function __construct(protected array $parameters)
    {
        $this->parameters = array_values(array_filter($parameters, is_string(...)));
        $this->expected = implode(' or ', $this->parameters);
    }

    /**
     * Is the value an instance (or the class name of a subclass) of one of the accepted classes?
     * @param mixed $input
     * @return bool
     */
    public function validate($input): bool
    {
        if (!is_object($input) && !is_string($input)) {
            return false;
        }

        foreach ($this->parameters as $class) {
            if (is_a($input, $class, allow_string: true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return string[]
     */
    protected function legacyMessageArgs(): array
    {
        return [$this->expected];
    }
}
