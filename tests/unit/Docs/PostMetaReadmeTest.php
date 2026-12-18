<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Docs;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use ReflectionMethod;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Request;
use TheFrosty\WpUtilities\Api\Validation\ValidatorTrait;
use TheFrosty\WpUtilities\Api\ValidationRules\IsArray;
use TheFrosty\WpUtilities\Api\ValidationRules\IsCallable;
use TheFrosty\WpUtilities\Api\ValidationRules\IsInstanceOf;
use TheFrosty\WpUtilities\Models\BaseModel;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestTrait;
use TheFrosty\WpUtilities\PostMeta\AbstractManager;
use TheFrosty\WpUtilities\PostMeta\Fields\AbstractField;
use TheFrosty\WpUtilities\PostMeta\Fields\Checkbox;
use TheFrosty\WpUtilities\PostMeta\FieldsRegistrar;
use TheFrosty\WpUtilities\PostMeta\PostMetaManager;
use TheFrosty\WpUtilities\PostMeta\TermMetaManager;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;

/**
 * Class PostMetaReadmeTest
 * Registers the "Quick start" examples from src/PostMeta/README.md and checks what that README documents, so the
 * docs can't drift from the code.
 * @package TheFrosty\WpUtilities\Tests\Docs
 */
#[CoversClass(PostMetaManager::class)]
#[CoversClass(TermMetaManager::class)]
#[UsesClass(AbstractField::class)]
#[UsesClass(AbstractManager::class)]
#[UsesClass(BaseModel::class)]
#[UsesClass(Checkbox::class)]
#[UsesClass(FieldsRegistrar::class)]
#[UsesClass(IsArray::class)]
#[UsesClass(IsCallable::class)]
#[UsesClass(IsInstanceOf::class)]
#[UsesTrait(HttpFoundationRequestTrait::class)]
#[UsesTrait(ValidatorTrait::class)]
#[Group('docs')]
class PostMetaReadmeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('add_meta_box')) {
            require_once ABSPATH . 'wp-admin/includes/template.php';
        }
        wp_set_current_user(1);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(AbstractManager::class, 'request'))->setValue(null, null);
        (new ReflectionProperty(TermMetaManager::class, 'request'))->setValue(null, null);
        unregister_meta_key('post', Featured::META_KEY, Featured::POST_TYPE);
        unregister_meta_key('term', Spotlight::META_KEY, Spotlight::TAXONOMY);
        FieldsRegistrar::$fields = [];
        wp_set_current_user(0);
        parent::tearDown();
    }

    public function testPostMetaBoxQuickStartMatchesTheReadme(): void
    {
        $this->register(new Featured());
        $this->assertTrue(registered_meta_key_exists('post', Featured::META_KEY, Featured::POST_TYPE));

        $post_id = self::factory()->post->create();
        $this->assertSame(Checkbox::UNCHECKED, get_post_meta($post_id, Featured::META_KEY, true));

        // In the post editor's sidebar, low down.
        do_action('add_meta_boxes_' . Featured::POST_TYPE, get_post($post_id));
        $boxes = $GLOBALS['wp_meta_boxes'][Featured::POST_TYPE] ?? [];
        $this->assertIsArray($boxes['side']['low'][Featured::BOX_ID] ?? null);

        // Checked, then unchecked (left out of the form).
        $this->submit(AbstractManager::class, Featured::BOX_ID, [Featured::META_KEY => 'yes']);
        wp_update_post(['ID' => $post_id]);
        $this->assertSame(Checkbox::DEFAULT_OPTION_VALUE, get_post_meta($post_id, Featured::META_KEY, true));

        $this->submit(AbstractManager::class, Featured::BOX_ID, []);
        wp_update_post(['ID' => $post_id]);
        $this->assertSame(Checkbox::UNCHECKED, get_post_meta($post_id, Featured::META_KEY, true));
    }

    public function testTermFieldQuickStartMatchesTheReadme(): void
    {
        $this->register(new Spotlight());
        $this->assertTrue(registered_meta_key_exists('term', Spotlight::META_KEY, Spotlight::TAXONOMY));

        $term_id = self::factory()->category->create();
        $this->submit(TermMetaManager::class, Spotlight::BOX_ID, [Spotlight::META_KEY => 'yes']);
        wp_update_term($term_id, Spotlight::TAXONOMY);

        $this->assertSame(Checkbox::DEFAULT_OPTION_VALUE, get_term_meta($term_id, Spotlight::META_KEY, true));
    }

    /**
     * Run the example's addHooks(), then its init callback.
     * @param Featured|Spotlight $example
     */
    private function register(Featured|Spotlight $example): void
    {
        $example->addHooks();
        $this->assertNotFalse(has_action('init'));
        (new ReflectionMethod($example, 'register'))->invoke($example);
    }

    /**
     * Submit a manager's form: its nonce, plus the given fields.
     * @param string $manager_class The class holding the manager's static Request.
     * @param string $box_id
     * @param array $fields
     */
    private function submit(string $manager_class, string $box_id, array $fields): void
    {
        (new ReflectionProperty($manager_class, 'request'))->setValue(
            null,
            new Request(request: [$box_id => wp_create_nonce($box_id), ...$fields])
        );
    }
}
