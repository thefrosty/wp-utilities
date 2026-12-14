<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Api\ValidationRules;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesTrait;
use TheFrosty\WpUtilities\Api\ValidationRules\IsArray;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use TheFrosty\WpUtilities\Api\ValidationRules\LegacyRuleTrait;
use Respect\Validation\Rules\Key;
use Respect\Validation\Exceptions\ValidationException;

/**
 * Class IsArrayTest
 * @package TheFrosty\WpUtilities\Tests\Api\ValidationRules
 */
#[CoversClass(IsArray::class)]
#[UsesTrait(LegacyRuleTrait::class)]
#[Group('api')]
class IsArrayTest extends TestCase
{
    public function testPassesOnlyForArraysAndNamesTheField(): void
    {
        $rule = new IsArray();

        $this->assertTrue($rule->passes('types', ['post'], []));
        $this->assertTrue($rule->passes('types', [], []));
        $this->assertFalse($rule->passes('types', 'post', []));
        $this->assertFalse($rule->passes('types', null, []));
        $this->assertSame('The types field must be an array.', $rule->message());
    }

    public function testIsARespectRuleWithArrayTypeMessages(): void
    {
        $this->assertTrue(new IsArray()->validate([]));
        $this->assertFalse(new IsArray()->validate('post'));

        try {
            new Key('types', new IsArray())->assert(['types' => 'post']);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $exception) {
            $this->assertSame(['types' => 'types must be of type array'], $exception->getMessages());
        }
    }

}
