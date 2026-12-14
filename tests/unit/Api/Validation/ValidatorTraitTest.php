<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Api\Validation;

use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\Group;
use Respect\Validation\Exceptions\NestedValidationException;
use Respect\Validation\Rules;
use Respect\Validation\Validatable;
use TheFrosty\WpUtilities\Api\Validation\ValidatorInterface;
use TheFrosty\WpUtilities\Api\Validation\ValidatorTrait;
use TheFrosty\WpUtilities\Exceptions\ValidationException;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;

/**
 * Class ValidatorTraitTest
 * @package TheFrosty\WpUtilities\Tests\Api\Validation
 */
#[CoversTrait(ValidatorTrait::class)]
#[Group('api')]
class ValidatorTraitTest extends TestCase
{
    public function testGetValidationErrors(): void
    {
        $this->assertSame([], ValidatesArgs::errors(['id' => 'x', 'count' => 1]));
        $this->assertSame(
            ['id must be of type string', 'count must be of type integer'],
            ValidatesArgs::errors(['id' => 5, 'count' => 'one'])
        );
        // A single rule throws a non-nested exception.
        $this->assertSame(['5 must be of type string'], ValidatesString::errors(5));
    }

    public function testAssertValid(): void
    {
        ValidatesArgs::check(['id' => 'x', 'count' => 1]);

        try {
            ValidatesArgs::check(['count' => 1]);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $exception) {
            $this->assertSame('id must be present', $exception->getMessage());
            $this->assertInstanceOf(NestedValidationException::class, $exception->getPrevious());
        }
    }
}

/**
 * An args array with an `id` string and an optional `count` integer.
 */
class ValidatesArgs implements ValidatorInterface
{
    use ValidatorTrait;

    public static function getValidator(): Validatable
    {
        return new Rules\AllOf(
            new Rules\Key('id', new Rules\StringType()),
            new Rules\Key('count', new Rules\IntType(), false)
        );
    }

    public static function errors(mixed $input): array
    {
        return self::getValidationErrors($input);
    }

    public static function check(mixed $input): void
    {
        self::assertValid($input);
    }
}

/**
 * A single (non-nested) rule.
 */
class ValidatesString implements ValidatorInterface
{
    use ValidatorTrait;

    public static function getValidator(): Validatable
    {
        return new Rules\StringType();
    }

    public static function errors(mixed $input): array
    {
        return self::getValidationErrors($input);
    }
}
