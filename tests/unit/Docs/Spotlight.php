<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Docs;

use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use TheFrosty\WpUtilities\PostMeta\Fields\Checkbox;
use TheFrosty\WpUtilities\PostMeta\FieldsRegistrar;
use TheFrosty\WpUtilities\PostMeta\TermMetaManager;

/**
 * Class Spotlight
 * The "Quick start" term field from src/PostMeta/README.md (keep them in sync).
 * @package TheFrosty\WpUtilities\Tests\Docs
 */
class Spotlight extends AbstractHookProvider
{
    public const string BOX_ID = 'my_plugin_spotlight';
    public const string META_KEY = '_my_plugin_spotlight';
    public const string TAXONOMY = 'category';

    public function addHooks(): void
    {
        $this->addAction('init', [$this, 'register']);
    }

    protected function register(): void
    {
        $can_edit = static fn(bool $allowed, string $key, int $id): bool => current_user_can('edit_term', $id);
        FieldsRegistrar::add([
            'auth_callback' => $can_edit,
            'field' => Checkbox::class,
            'id' => self::META_KEY,
            'label' => 'Spotlight this category',
            'single' => true,
        ], self::TAXONOMY, TermMetaManager::OBJECT_TYPE);

        $manager = new TermMetaManager(self::BOX_ID, 'Spotlight', [], self::TAXONOMY);
        $manager->addField(self::META_KEY);
        $manager->setRequest();
        $manager->addHooks();
    }
}
