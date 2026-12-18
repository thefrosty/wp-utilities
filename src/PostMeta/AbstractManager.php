<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\PostMeta;

use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestInterface;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestTrait;
use WP_Post;

/**
 * Class AbstractManager
 * @package TheFrosty\WpUtilities\PostMeta
 */
abstract class AbstractManager extends AbstractHookProvider implements HttpFoundationRequestInterface
{

    use HttpFoundationRequestTrait;

    public const string OBJECT_TYPE = 'post';

    protected WP_Post $post;

    /**
     * AbstractManager constructor.
     * @param array<string, \TheFrosty\WpUtilities\PostMeta\Fields\AbstractField>|null $fields Keyed by field ID.
     *     Null takes every field registered for the post type.
     * @param string $type The post type.
     */
    public function __construct(protected ?array $fields = null, protected string $type = self::OBJECT_TYPE)
    {
        $this->fields ??= FieldsRegistrar::all(self::OBJECT_TYPE)[$type] ?? [];
    }

    public function addHooks(): void
    {
        if (empty($this->fields)) {
            return;
        }

        // Plugins set the request for the providers they add; a manager created later (on init, say) sets its own.
        $this->setRequest();
        $this->addAction("add_meta_boxes_$this->type", [$this, 'addMetaBox']);
        $this->addAction("save_post_$this->type", [$this, 'save'], 10, 2);
    }

    abstract protected function addMetaBox(WP_Post $post): void;

    abstract protected function save(int $post_id, WP_Post $post): void;
}
