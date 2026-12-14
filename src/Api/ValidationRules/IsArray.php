<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Api\ValidationRules;

use Respect\Validation\Rules\ArrayType;
use Respect\Validation\Rules\Core\Wrapper;

/**
 * Class IsArray
 * Respect\Validation rule: the value is an array.
 * Wraps `ArrayType` (final) with `Core\Wrapper`, so failures use its messages.
 * @package TheFrosty\WpUtilities\Api\ValidationRules
 */
class IsArray extends Wrapper
{

    use LegacyRuleTrait;

    protected const string LEGACY_MESSAGE = 'The %s field must be an array.';

    /**
     * IsArray constructor.
     * @param array $parameters Unused, kept for backwards compatibility.
     */
    public function __construct(protected array $parameters = [])
    {
        parent::__construct(new ArrayType());
    }
}
