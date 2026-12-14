<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Api\ValidationRules;

use Respect\Validation\Rules\CallableType;
use Respect\Validation\Rules\Core\Wrapper;

/**
 * Class IsCallable
 * Respect\Validation rule: the value is callable.
 * Wraps `CallableType` (final) with `Core\Wrapper`, so failures use its messages.
 * @package TheFrosty\WpUtilities\Api\ValidationRules
 */
class IsCallable extends Wrapper
{

    use LegacyRuleTrait;

    protected const string LEGACY_MESSAGE = 'The %s field must be callable.';

    /**
     * IsCallable constructor.
     * @param array $parameters Unused, kept for backwards compatibility.
     */
    public function __construct(protected array $parameters = [])
    {
        parent::__construct(new CallableType());
    }
}
