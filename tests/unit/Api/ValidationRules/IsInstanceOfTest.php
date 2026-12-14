<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Api\ValidationRules;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use stdClass;
use TheFrosty\WpUtilities\Api\ValidationRules\IsInstanceOf;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use TheFrosty\WpUtilities\Api\ValidationRules\LegacyRuleTrait;
use TheFrosty\WpUtilities\Api\ValidationRules\IsInstanceOfException;
use Respect\Validation\Rules\Key;
use Respect\Validation\Exceptions\ValidationException;

/**
 * Class IsInstanceOfTest
 * @package TheFrosty\WpUtilities\Tests\Api\ValidationRules
 */
#[CoversClass(IsInstanceOf::class)]
#[UsesClass(IsInstanceOfException::class)]
#[UsesTrait(LegacyRuleTrait::class)]
#[Group('api')]
class IsInstanceOfTest extends TestCase
{
    public function testPassesForAClassNameAndASubclass(): void
    {
        $rule = new IsInstanceOf([stdClass::class]);

        $this->assertTrue($rule->passes('item', stdClass::class, []));
        $this->assertTrue($rule->passes('item', IsInstanceOfChild::class, []));
    }

    public function testFailsWhenTheClassParameterIsMissingOrDoesNotMatch(): void
    {
        $this->assertFalse((new IsInstanceOf([]))->passes('item', stdClass::class, []));
        $this->assertFalse((new IsInstanceOf([self::class]))->passes('item', stdClass::class, []));
    }

    public function testMessageNamesTheFieldAndExpectedClass(): void
    {
        $rule = new IsInstanceOf([stdClass::class]);
        $rule->passes('item', stdClass::class, []);

        $this->assertSame('The item field must be an instance of stdClass.', $rule->message());
    }

    public function testValidatesObjectsAndClassNamesAgainstAnyGivenClass(): void
    {
        $rule = new IsInstanceOf([self::class, stdClass::class]);

        $this->assertTrue($rule->validate(new stdClass()));
        $this->assertTrue($rule->validate(new IsInstanceOfChild()));
        $this->assertTrue($rule->validate(IsInstanceOfChild::class));
        $this->assertFalse($rule->validate(42));
        $this->assertFalse($rule->validate(null));
        $this->assertFalse($rule->validate('NotAClass'));
        // Non-string class parameters are ignored.
        $this->assertFalse(new IsInstanceOf([42, null])->validate(new stdClass()));
    }

    public function testFailureMessageNamesTheExpectedClasses(): void
    {
        try {
            new Key('field', new IsInstanceOf([stdClass::class]))->assert(['field' => 'Nope']);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $exception) {
            $this->assertSame(['field' => 'field must be an instance of "stdClass"'], $exception->getMessages());
        }
    }

}

class IsInstanceOfChild extends stdClass
{
}
