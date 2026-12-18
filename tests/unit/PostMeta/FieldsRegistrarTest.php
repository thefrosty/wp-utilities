<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\PostMeta;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\WpUtilities\Api\Validation\ValidatorTrait;
use TheFrosty\WpUtilities\Api\ValidationRules\IsArray;
use TheFrosty\WpUtilities\Api\ValidationRules\IsCallable;
use TheFrosty\WpUtilities\Api\ValidationRules\IsInstanceOf;
use TheFrosty\WpUtilities\Api\ValidationRules\IsInstanceOfException;
use TheFrosty\WpUtilities\Exceptions\ValidationException;
use TheFrosty\WpUtilities\PostMeta\Fields\Checkbox;
use TheFrosty\WpUtilities\PostMeta\Fields\Text;
use TheFrosty\WpUtilities\PostMeta\FieldsRegistrar;
use TheFrosty\WpUtilities\PostMeta\TermMetaManager;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;

/**
 * Class FieldsRegistrarTest
 * @package TheFrosty\WpUtilities\Tests\PostMeta
 */
#[CoversClass(FieldsRegistrar::class)]
#[UsesClass(IsArray::class)]
#[UsesClass(IsCallable::class)]
#[UsesClass(IsInstanceOf::class)]
#[UsesClass(IsInstanceOfException::class)]
#[UsesClass(Checkbox::class)]
#[UsesClass(Text::class)]
#[UsesTrait(ValidatorTrait::class)]
#[Group('post-meta')]
class FieldsRegistrarTest extends TestCase
{
    protected function tearDown(): void
    {
        FieldsRegistrar::$fields = [];
        parent::tearDown();
    }

    public function testAddGetAndAll(): void
    {
        FieldsRegistrar::add([
            'id' => 'subtitle',
            'label' => 'Subtitle',
            'description' => 'A subtitle',
            'field' => Text::class,
            'single' => true,
            'type' => 'string',
            'types' => ['post'],
        ], 'post');

        $field = FieldsRegistrar::get('subtitle', 'post');
        $this->assertInstanceOf(Text::class, $field);
        $this->assertSame('subtitle', $field->getId());
        $this->assertSame('post', $field->getObjectType());
        $this->assertSame('string', $field->getType(), 'The data type no longer overwrites the object type.');
        $this->assertArrayHasKey('subtitle', FieldsRegistrar::all('post')['post']);
        $this->assertTrue(registered_meta_key_exists('post', 'subtitle', 'post'));
    }

    public function testAddRejectsInvalidFieldArgs(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('id must be of type string');
        FieldsRegistrar::add(['label' => 'Missing id'], 'post');
    }

    public function testAddReportsEveryInvalidArg(): void
    {
        try {
            FieldsRegistrar::add([
                'description' => 5,
                'field' => 'NotAField',
                'id' => 'x',
                'sanitize_callback' => 'not_a_real_function_name',
                'single' => 'yes',
                'type' => 'nope',
                'types' => 'post',
            ], 'post');
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $exception) {
            $messages = explode("\n", $exception->getMessage());
            $this->assertCount(6, $messages);
            $this->assertContains('description must be of type string', $messages);
            $this->assertContains('sanitize_callback must be callable', $messages);
            $this->assertContains('single must be of type boolean', $messages);
            $this->assertContains('types must be of type array', $messages);
            $this->assertStringStartsWith('field must be an instance of', $messages[1]);
            $this->assertStringStartsWith('type must be in', $messages[4]);
            $this->assertInstanceOf(\Respect\Validation\Exceptions\NestedValidationException::class, $exception->getPrevious());
            $this->assertSame([], FieldsRegistrar::$fields ?? [], 'Nothing is registered.');
        }
    }

    public function testAddRegistersTermMetaForATaxonomy(): void
    {
        FieldsRegistrar::add([
            'id' => 'wpu_term_flag',
            'field' => Checkbox::class,
            'single' => true,
            'type' => 'string',
            'types' => ['category'],
        ], 'category', TermMetaManager::OBJECT_TYPE);

        $this->assertInstanceOf(Checkbox::class, FieldsRegistrar::get('wpu_term_flag', 'category', 'term'));
        $this->assertTrue(registered_meta_key_exists('term', 'wpu_term_flag', 'category'));
        $this->assertFalse(registered_meta_key_exists('post', 'wpu_term_flag', 'category'));
        unregister_meta_key('term', 'wpu_term_flag', 'category');
    }

    public function testNullSanitizeCallbackIsAllowed(): void
    {
        FieldsRegistrar::add(['id' => 'nullable_cb', 'sanitize_callback' => null], 'post');
        $this->assertInstanceOf(Text::class, FieldsRegistrar::get('nullable_cb', 'post'));
    }
}
