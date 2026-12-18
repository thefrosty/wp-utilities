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
use TheFrosty\WpUtilities\PostMeta\MetaBoxContext;
use TheFrosty\WpUtilities\PostMeta\MetaBoxPriority;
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
    private const array HOOKS = [
        'add_meta_boxes_post',
        'category_add_form_fields',
        'category_edit_form_fields',
        'created_category',
        'edited_category',
        'save_post_post',
    ];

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
        // This TestCase doesn't restore hooks between tests: remove the examples' managers, and leave the managers an
        // empty request rather than none, so a later save_post or edited_category can't reach a null one.
        foreach (self::HOOKS as $hook) {
            remove_all_actions($hook);
        }
        (new ReflectionProperty(AbstractManager::class, 'request'))->setValue(null, new Request());
        (new ReflectionProperty(TermMetaManager::class, 'request'))->setValue(null, new Request());
        unregister_meta_key('post', Featured::META_KEY, Featured::POST_TYPE);
        unregister_meta_key('term', Spotlight::META_KEY, Spotlight::TAXONOMY);
        FieldsRegistrar::reset();
        wp_set_current_user(0);
        parent::tearDown();
    }

    public function testPostMetaBoxQuickStartMatchesTheReadme(): void
    {
        $this->register(new Featured());
        $this->assertTrue(registered_meta_key_exists('post', Featured::META_KEY, Featured::POST_TYPE));

        $post_id = wp_insert_post(['post_title' => __FUNCTION__, 'post_status' => 'publish']);
        $this->assertSame(Checkbox::UNCHECKED, get_post_meta($post_id, Featured::META_KEY, true));

        // In the post editor's sidebar, low down.
        do_action('add_meta_boxes_' . Featured::POST_TYPE, get_post($post_id));
        $boxes = $GLOBALS['wp_meta_boxes'][Featured::POST_TYPE] ?? [];
        $this->assertIsArray($boxes[MetaBoxContext::SIDE->value][MetaBoxPriority::LOW->value][Featured::BOX_ID] ?? null);

        // Checked, then unchecked (left out of the form).
        $this->submit(AbstractManager::class, Featured::BOX_ID, [Featured::META_KEY => 'yes']);
        wp_update_post(['ID' => $post_id]);
        $this->assertSame(Checkbox::DEFAULT_OPTION_VALUE, get_post_meta($post_id, Featured::META_KEY, true));

        $this->submit(AbstractManager::class, Featured::BOX_ID, []);
        wp_update_post(['ID' => $post_id]);
        $this->assertSame(Checkbox::UNCHECKED, get_post_meta($post_id, Featured::META_KEY, true));
        wp_delete_post($post_id, true);
    }

    public function testTermFieldQuickStartMatchesTheReadme(): void
    {
        $this->register(new Spotlight());
        $this->assertTrue(registered_meta_key_exists('term', Spotlight::META_KEY, Spotlight::TAXONOMY));

        $term_id = (int)wp_insert_term(__FUNCTION__, Spotlight::TAXONOMY)['term_id'];
        $this->submit(TermMetaManager::class, Spotlight::BOX_ID, [Spotlight::META_KEY => 'yes']);
        wp_update_term($term_id, Spotlight::TAXONOMY);

        $this->assertSame(Checkbox::DEFAULT_OPTION_VALUE, get_term_meta($term_id, Spotlight::META_KEY, true));
        wp_delete_term($term_id, Spotlight::TAXONOMY);
    }

    /**
     * Run the example's init callback. Not through addHooks(): this TestCase doesn't restore hooks, and a later test
     * that fires init would register the example's managers again.
     * @param Featured|Spotlight $example
     */
    private function register(Featured|Spotlight $example): void
    {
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
