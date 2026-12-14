<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Api\ValidationRules;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesTrait;
use TheFrosty\WpUtilities\Api\ValidationRules\IsCallable;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use TheFrosty\WpUtilities\Api\ValidationRules\LegacyRuleTrait;
use Respect\Validation\Rules\Key;
use Respect\Validation\Exceptions\ValidationException;

/**
 * Class IsCallableTest
 * @package TheFrosty\WpUtilities\Tests\Api\ValidationRules
 */
#[CoversClass(IsCallable::class)]
#[UsesTrait(LegacyRuleTrait::class)]
#[Group('api')]
class IsCallableTest extends TestCase
{
    public function testPassesOnlyForCallablesAndNamesTheField(): void
    {
        $rule = new IsCallable(['unused']);

        $this->assertTrue($rule->passes('sanitize_callback', 'sanitize_text_field', []));
        $this->assertTrue($rule->passes('sanitize_callback', static fn(): bool => true, []));
        $this->assertFalse($rule->passes('sanitize_callback', 'not_a_real_function_name', []));
        $this->assertFalse($rule->passes('sanitize_callback', 42, []));
        $this->assertSame('The sanitize_callback field must be callable.', $rule->message());
    }

    public function testIsARespectRuleWithCallableTypeMessages(): void
    {
        $this->assertTrue(new IsCallable()->validate('sanitize_text_field'));
        $this->assertFalse(new IsCallable()->validate(42));

        try {
            new Key('sanitize_callback', new IsCallable())->assert(['sanitize_callback' => 42]);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $exception) {
            $this->assertSame(['sanitize_callback' => 'sanitize_callback must be callable'], $exception->getMessages());
        }
    }

}
