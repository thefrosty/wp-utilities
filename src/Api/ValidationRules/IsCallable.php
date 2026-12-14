<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Api\ValidationRules;

use Respect\Validation\Rules\AbstractWrapper;
use Respect\Validation\Rules\CallableType;

/**
 * Class IsCallable
 * Respect\Validation rule: the value is callable. Wraps `CallableType` (final), so failures use its messages.
 * @package TheFrosty\WpUtilities\Api\ValidationRules
 */
class IsCallable extends AbstractWrapper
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
