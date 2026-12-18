<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Docs;

use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use TheFrosty\WpUtilities\PostMeta\Fields\Checkbox;
use TheFrosty\WpUtilities\PostMeta\FieldsRegistrar;
use TheFrosty\WpUtilities\PostMeta\MetaBoxContext;
use TheFrosty\WpUtilities\PostMeta\MetaBoxPriority;
use TheFrosty\WpUtilities\PostMeta\PostMetaManager;

/**
 * Class Featured
 * The "Quick start" post meta box from src/PostMeta/README.md (keep them in sync).
 * @package TheFrosty\WpUtilities\Tests\Docs
 */
class Featured extends AbstractHookProvider
{
    public const string BOX_ID = 'my_plugin_featured';
    public const string META_KEY = '_my_plugin_featured';
    public const string POST_TYPE = 'post';

    public function addHooks(): void
    {
        $this->addAction('init', [$this, 'register']);
    }

    protected function register(): void
    {
        $can_edit = static fn(bool $allowed, string $key, int $id): bool => current_user_can('edit_post', $id);
        FieldsRegistrar::add([
            'auth_callback' => $can_edit,
            'default' => Checkbox::UNCHECKED,
            'field' => Checkbox::class,
            'id' => self::META_KEY,
            'label' => 'Feature this post',
            'show_in_rest' => true,
            'single' => true,
        ], self::POST_TYPE);

        $manager = new PostMetaManager(
            self::BOX_ID,
            'Featured',
            [],
            self::POST_TYPE,
            MetaBoxContext::SIDE,
            MetaBoxPriority::LOW
        );
        $manager->addField(self::META_KEY, self::POST_TYPE);
        $manager->addHooks();
    }
}
