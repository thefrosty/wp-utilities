<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\PostMeta;

use Respect\Validation\Rules;
use Respect\Validation\Validatable;
use TheFrosty\WpUtilities\Api\Validation\ValidatorInterface;
use TheFrosty\WpUtilities\Api\Validation\ValidatorTrait;
use TheFrosty\WpUtilities\Api\ValidationRules\IsArray;
use TheFrosty\WpUtilities\Api\ValidationRules\IsCallable;
use TheFrosty\WpUtilities\Api\ValidationRules\IsInstanceOf;
use TheFrosty\WpUtilities\PostMeta\Fields\AbstractField;
use TheFrosty\WpUtilities\PostMeta\Fields\Text;
use function current_user_can;
use function is_protected_meta;
use function register_meta;

/**
 * Class FieldManager
 * @package TheFrosty\WpUtilities\PostMeta
 */
class FieldsRegistrar implements ValidatorInterface
{

    use ValidatorTrait;

    /**
     * The meta types register_meta() supports.
     */
    public const array META_TYPES = ['string', 'boolean', 'integer', 'number', 'array', 'object'];

    /**
     * The capability a protected meta key's default `auth_callback` checks, by object type, against the object.
     */
    public const array AUTH_CAPABILITIES = [
        'comment' => 'edit_comment',
        'post' => 'edit_post',
        'term' => 'edit_term',
        'user' => 'edit_user',
    ];

    public const string DEFAULT_META_TYPE = 'string';

    public const string DEFAULT_SANITIZE_CALLBACK = 'sanitize_text_field';

    /**
     * Fields by object type, then post type or taxonomy, then ID. Use get(), all() and reset() rather than this.
     * @var array<string, array<string, array<string, AbstractField>>>
     */
    public static array $fields = [];

    /**
     * Field registration.
     * @param array $args Data used to describe the meta key when registered. See
     *  {@see register_meta()} for a list of supported arguments.
     * @param string $type The post type, or the taxonomy when the object type is "term". If left empty, the meta key
     *     will be registered on the entire object type. Default empty.
     * @type string $type The type of data associated with this meta key.
     * @param string $object_type Type of object metadata is for. Accepts 'blog', 'post', 'comment', 'term',
     *  'user', or any other object type with an associated meta table.
     * @throws \TheFrosty\WpUtilities\Exceptions\ValidationException
     */
    public static function add(
        array $args,
        string $type,
        string $object_type = AbstractManager::OBJECT_TYPE
    ): void {
        $defaults = [
            'auth_callback' => null,
            'default' => '',
            'description' => '',
            'field' => Text::class,
            'id' => null, // Unique identifier.
            'label' => '',
            'object_type' => $object_type,
            'single' => false,
            'sanitize_callback' => self::DEFAULT_SANITIZE_CALLBACK,
            'show_in_rest' => false,
            'type' => self::DEFAULT_META_TYPE, // See self::META_TYPES.
            'types' => [$type], // Post Types (post, page, user, etc.) this field applies to.
            'revisions_enabled' => false,
        ];
        $args = wp_parse_args($args, $defaults);
        self::validate($args);
        $args['auth_callback'] ??= self::defaultAuthCallback($args['id'], $object_type);
        self::register($args);
    }

    /**
     * Every field for an object type, keyed by post type or taxonomy, then ID.
     * @param string $object_type
     * @return array<string, array<string, AbstractField>>|null
     */
    public static function all(string $object_type): ?array
    {
        return self::$fields[$object_type] ?? null;
    }

    public static function get(
        string $id,
        string $type,
        string $object_type = AbstractManager::OBJECT_TYPE
    ): ?AbstractField {
        return self::$fields[$object_type][$type][$id] ?? null;
    }

    /**
     * Forget every field (the registered meta keys stay registered with WordPress).
     */
    public static function reset(): void
    {
        self::$fields = [];
    }

    /**
     * The rules for the field args.
     * @return Validatable
     */
    public static function getValidator(): Validatable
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

    /**
     * A protected key (starting with "_") with no `auth_callback` can't be edited at all: WordPress denies it. Give it
     * one that checks the object's own capability ({@see self::AUTH_CAPABILITIES}), so the managers can save it.
     * @param string $meta_key
     * @param string $object_type
     * @return callable|null Null for an unprotected key, or an object type without a known capability.
     */
    protected static function defaultAuthCallback(string $meta_key, string $object_type): ?callable
    {
        $capability = self::AUTH_CAPABILITIES[$object_type] ?? null;
        if ($capability === null || !is_protected_meta($meta_key, $object_type)) {
            return null;
        }

        return static fn(bool $allowed, string $key, int $object_id): bool => current_user_can($capability, $object_id);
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
            // The post type or taxonomy, as register_post_meta() and register_term_meta() pass it.
            register_meta($args['object_type'], $args['id'], [...$args, 'object_subtype' => $type]);
        }
    }

    /**
     * Validate the field args.
     * @param array $args See {@see register_meta()} for a list of supported arguments.
     * @throws \TheFrosty\WpUtilities\Exceptions\ValidationException
     */
    protected static function validate(array $args): void
    {
        self::assertValid($args);
    }
}
