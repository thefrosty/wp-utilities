<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\PostMeta;

use Respect\Validation\Exceptions\NestedValidationException;
use Respect\Validation\Exceptions\ValidationException as RespectValidationException;
use Respect\Validation\Rules;
use Respect\Validation\Validatable;
use TheFrosty\WpUtilities\Api\ValidationRules\IsArray;
use TheFrosty\WpUtilities\Api\ValidationRules\IsCallable;
use TheFrosty\WpUtilities\Api\ValidationRules\IsInstanceOf;
use TheFrosty\WpUtilities\Exceptions\ValidationException;
use TheFrosty\WpUtilities\PostMeta\Fields\AbstractField;
use TheFrosty\WpUtilities\PostMeta\Fields\Text;
use function array_walk_recursive;
use function implode;
use function register_post_meta;

/**
 * Class FieldManager
 * @package TheFrosty\WpUtilities\PostMeta
 */
class FieldsRegistrar
{

    /**
     * The meta types register_meta() supports.
     */
    public const array META_TYPES = ['string', 'boolean', 'integer', 'number', 'array', 'object'];

    public static array $fields;

    /**
     * Field registration.
     * @param array $args Data used to describe the meta key when registered. See
     *  {@see register_meta()} for a list of supported arguments.
     * @param string $type if the object type is "post", the post type. If left empty, the meta key will be registered
     *     on the entire object type. Default empty.
     * @type string $type The type of data associated with this meta key.
     * @param string $object_type Type of object metadata is for. Accepts 'blog', 'post', 'comment', 'term',
     *  'user', or any other object type with an associated meta table.
     * @throws ValidationException
     */
    public static function add(array $args, string $type, string $object_type = 'post'): void
    {
        $defaults = [
            'auth_callback' => null,
            'default' => '',
            'description' => '',
            'field' => Text::class,
            'id' => null, // Unique identifier.
            'label' => '',
            'object_type' => $object_type,
            'single' => false,
            'sanitize_callback' => 'sanitize_text_field',
            'show_in_rest' => false,
            'type' => 'string', // See self::META_TYPES.
            'types' => [$type], // Post Types (post, page, user, etc.) this field applies to.
            'revisions_enabled' => false,
        ];
        $args = wp_parse_args($args, $defaults);
        self::validate($args);
        self::register($args);
    }

    public static function all(string $object_type): ?array
    {
        return self::$fields[$object_type] ?? null;
    }

    public static function get(string $id, string $type, string $object_type = 'post'): ?AbstractField
    {
        return self::$fields[$object_type][$type][$id] ?? null;
    }

    /**
     * Internally store and register field data.
     * @param array<string, mixed> $args See {@see register_meta()} for a list of supported arguments.
     */
    protected static function register(array $args): void
    {
        foreach ($args['types'] as $type) {
            if (empty(self::$fields[$args['object_type']])) {
                self::$fields[$args['object_type']] = [];
            }

            if (empty(self::$fields[$args['object_type']][$type])) {
                self::$fields[$args['object_type']][$type] = [];
            }

            $field = $args['field'];
            self::$fields[$args['object_type']][$type][$args['id']] = new $field($args);
            register_post_meta($type, $args['id'], $args);
        }
    }

    /**
     * Validate the field args.
     * @param array $args See {@see register_meta()} for a list of supported arguments.
     * @throws ValidationException
     */
    protected static function validate(array $args): void
    {
        try {
            self::getValidator()->assert($args);
        } catch (RespectValidationException $exception) {
            $messages = [];
            if ($exception instanceof NestedValidationException) {
                // getMessages() is keyed by rule and nested by rule groups.
                $nested = $exception->getMessages();
                array_walk_recursive(
                    $nested,
                    static function (mixed $message) use (&$messages): void {
                        $messages[] = (string)$message;
                    }
                );
            }

            throw new ValidationException(
                implode("\n", $messages !== [] ? $messages : [$exception->getMessage()]),
                0,
                $exception
            );
        }
    }

    /**
     * The rules for the field args.
     * @return Validatable
     */
    protected static function getValidator(): Validatable
    {
        return new Rules\AllOf(
            new Rules\Key('description', new Rules\StringType(), false),
            new Rules\Key('id', new Rules\StringType()),
            new Rules\Key('field', new IsInstanceOf([AbstractField::class])),
            new Rules\Key('sanitize_callback', new Rules\Nullable(new IsCallable()), false),
            new Rules\Key('single', new Rules\BoolType(), false),
            new Rules\Key('type', new Rules\In(self::META_TYPES, true)),
            new Rules\Key('types', new IsArray())
        );
    }
}
