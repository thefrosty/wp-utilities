<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\PostMeta;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use ReflectionProperty;
use TheFrosty\WpUtilities\Api\Validation\ValidatorTrait;
use TheFrosty\WpUtilities\Api\ValidationRules\IsArray;
use TheFrosty\WpUtilities\Api\ValidationRules\IsCallable;
use TheFrosty\WpUtilities\Api\ValidationRules\IsInstanceOf;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestTrait;
use TheFrosty\WpUtilities\PostMeta\AbstractManager;
use TheFrosty\WpUtilities\PostMeta\Fields\Checkbox;
use TheFrosty\WpUtilities\PostMeta\Fields\Text;
use TheFrosty\WpUtilities\PostMeta\FieldsRegistrar;
use TheFrosty\WpUtilities\PostMeta\MetaBoxContext;
use TheFrosty\WpUtilities\PostMeta\MetaBoxPriority;
use TheFrosty\WpUtilities\PostMeta\PostMetaManager;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use WP_Post;

/**
 * Class PostMetaManagerTest
 * @package TheFrosty\WpUtilities\Tests\PostMeta
 */
#[CoversClass(PostMetaManager::class)]
#[UsesClass(Checkbox::class)]
#[UsesClass(FieldsRegistrar::class)]
#[UsesClass(IsArray::class)]
#[UsesClass(IsCallable::class)]
#[UsesClass(IsInstanceOf::class)]
#[UsesClass(Text::class)]
#[UsesTrait(HttpFoundationRequestTrait::class)]
#[UsesTrait(ValidatorTrait::class)]
#[Group('post-meta')]
class PostMetaManagerTest extends TestCase
{
    private PostMetaManager $manager;

    private Text $field;

    private int $postId;

    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('add_meta_box')) {
            require_once ABSPATH . 'wp-admin/includes/template.php';
        }
        $this->field = new Text(['id' => 'subtitle', 'label' => 'Subtitle']);
        $this->manager = new PostMetaManager('details', 'Details', ['subtitle' => $this->field]);
        $this->manager->setRequest();
        $this->field->manager = $this->manager;
        $this->postId = wp_insert_post([
            'post_title' => 'Meta post',
            'post_status' => 'publish',
        ]);
        wp_set_current_user(1);
    }

    protected function tearDown(): void
    {
        $property = new ReflectionProperty(AbstractManager::class, 'request');
        $property->setValue(null, null);
        parent::tearDown();
    }

    public function testAddFieldGetValueAndSave(): void
    {
        $this->manager->addField('missing', 'post');
        $this->assertArrayNotHasKey('missing', $this->fields());

        $post = get_post($this->postId);
        $this->assertInstanceOf(WP_Post::class, $post);
        $this->setPost($post);
        update_post_meta($this->postId, 'subtitle', 'Saved');
        $this->assertSame('Saved', $this->manager->value('subtitle'));

        $this->manager->getRequest()->request->set('subtitle', 'Updated');
        $this->manager->saveField($this->field);
        $this->assertSame('Updated', get_post_meta($this->postId, 'subtitle', true));
        $this->assertTrue($this->manager->authorization($this->field));
    }

    public function testSaveSkipsRevisionsAndRendersTheBox(): void
    {
        $revision = wp_insert_post([
            'post_title' => 'Revision',
            'post_type' => 'revision',
            'post_parent' => $this->postId,
            'post_status' => 'inherit',
        ]);
        $method = new \ReflectionMethod(PostMetaManager::class, 'save');
        $method->invoke($this->manager, $revision, get_post($revision));
        $this->assertSame('', (string)get_post_meta($this->postId, 'subtitle', true));

        $box = new \ReflectionMethod(PostMetaManager::class, 'addMetaBox');
        $box->invoke($this->manager, get_post($this->postId));
        $this->assertNotEmpty($GLOBALS['wp_meta_boxes']['post'] ?? []);
    }

    public function testSaveRequiresAValidNonce(): void
    {
        update_post_meta($this->postId, 'subtitle', 'Original');
        $save = new \ReflectionMethod(PostMetaManager::class, 'save');

        $this->manager->getRequest()->request->replace(['subtitle' => 'Forged']);
        $save->invoke($this->manager, $this->postId, get_post($this->postId));
        $this->assertSame('Original', get_post_meta($this->postId, 'subtitle', true));

        $this->manager->getRequest()->request->replace(['details' => 'bad-nonce', 'subtitle' => 'Forged']);
        $save->invoke($this->manager, $this->postId, get_post($this->postId));
        $this->assertSame('Original', get_post_meta($this->postId, 'subtitle', true));

        $this->manager->getRequest()->request->replace([
            'details' => wp_create_nonce('details'),
            'subtitle' => 'Updated',
        ]);
        $save->invoke($this->manager, $this->postId, get_post($this->postId));
        $this->assertSame('Updated', get_post_meta($this->postId, 'subtitle', true));
    }

    public function testSaveDoesNotWipeFieldsMissingFromTheRequest(): void
    {
        update_post_meta($this->postId, 'subtitle', 'Keep me');
        $this->manager->getRequest()->request->replace(['details' => wp_create_nonce('details')]);

        (new \ReflectionMethod(PostMetaManager::class, 'save'))
            ->invoke($this->manager, $this->postId, get_post($this->postId));

        $this->assertSame('Keep me', get_post_meta($this->postId, 'subtitle', true));
    }

    public function testSaveStoresAnUncheckedBoxMissingFromTheRequest(): void
    {
        $checkbox = new Checkbox(['id' => 'featured', 'label' => 'Featured']);
        $manager = new PostMetaManager('details', 'Details', ['featured' => $checkbox]);
        $checkbox->manager = $manager;
        update_post_meta($this->postId, 'featured', Checkbox::DEFAULT_OPTION_VALUE);
        $manager->getRequest()->request->replace(['details' => wp_create_nonce('details')]);

        (new \ReflectionMethod(PostMetaManager::class, 'save'))
            ->invoke($manager, $this->postId, get_post($this->postId));

        $this->assertSame(Checkbox::UNCHECKED, get_post_meta($this->postId, 'featured', true));
    }

    public function testAddFieldUsesRegisteredFieldsOnce(): void
    {
        FieldsRegistrar::add([
            'id' => 'wpu_registered',
            'label' => 'Registered',
            'field' => Text::class,
            'single' => true,
            'type' => 'string',
            'types' => ['post'],
        ], 'post');

        $this->manager->addField('wpu_registered', ['post', 'page']);
        $field = $this->fields()['wpu_registered'] ?? null;
        $this->assertInstanceOf(Text::class, $field);
        $this->assertSame($this->manager, $field->manager);

        // Already added: the existing instance is kept.
        $this->manager->addField('wpu_registered', 'post');
        $this->assertSame($field, $this->fields()['wpu_registered']);
        FieldsRegistrar::reset();
    }

    public function testSaveFieldRequiresAuthorization(): void
    {
        $this->setPost(get_post($this->postId));
        update_post_meta($this->postId, 'subtitle', 'Original');
        wp_set_current_user(0);
        $this->manager->getRequest()->request->set('subtitle', 'Unauthorized');

        $this->manager->saveField($this->field);

        $this->assertSame('Original', get_post_meta($this->postId, 'subtitle', true));
        wp_set_current_user(1);
    }

    public function testMetaBoxCallbackRendersTheNonceAndFields(): void
    {
        update_post_meta($this->postId, 'subtitle', 'Rendered value');
        (new \ReflectionMethod(PostMetaManager::class, 'addMetaBox'))->invoke($this->manager, get_post($this->postId));
        $box = $GLOBALS['wp_meta_boxes']['post']['advanced']['default']['details'] ?? null;
        $this->assertIsArray($box);

        ob_start();
        $box['callback']();
        $html = ob_get_clean();

        $this->assertStringContainsString('name="details"', $html);
        $this->assertStringContainsString('name="subtitle"', $html);
        $this->assertStringContainsString('value="Rendered value"', $html);
    }

    public function testConstructorFieldsGetTheManager(): void
    {
        $field = new Text(['id' => 'byline', 'label' => 'Byline']);
        $manager = new PostMetaManager('byline_box', 'Byline', ['byline' => $field]);

        $this->assertSame($manager, $field->manager);
    }

    public function testNullFieldsTakeTheFieldsRegisteredForThePostType(): void
    {
        FieldsRegistrar::add([
            'id' => 'wpu_page_field',
            'field' => Text::class,
            'single' => true,
            'type' => 'string',
            'types' => ['page'],
        ], 'page');

        $manager = new PostMetaManager('page_box', 'Page', null, 'page');
        $field = $this->fieldsOf($manager)['wpu_page_field'] ?? null;

        $this->assertInstanceOf(Text::class, $field);
        $this->assertSame($manager, $field->manager);
        $this->assertSame([], $this->fieldsOf(new PostMetaManager('none', 'None', null, 'attachment')));
        unregister_meta_key('post', 'wpu_page_field', 'page');
        FieldsRegistrar::reset();
    }

    public function testAddHooksSetsTheRequest(): void
    {
        (new ReflectionProperty(AbstractManager::class, 'request'))->setValue(null, null);
        $this->manager->addHooks();

        $this->assertNotNull($this->manager->getRequest());
        remove_all_actions('add_meta_boxes_post');
        remove_all_actions('save_post_post');
    }

    public function testMetaBoxUsesTheGivenContextAndPriority(): void
    {
        $manager = new PostMetaManager(
            'sidebar',
            'Sidebar',
            ['subtitle' => $this->field],
            PostMetaManager::OBJECT_TYPE,
            MetaBoxContext::SIDE,
            MetaBoxPriority::LOW
        );
        (new \ReflectionMethod(PostMetaManager::class, 'addMetaBox'))->invoke($manager, get_post($this->postId));

        $this->assertIsArray($GLOBALS['wp_meta_boxes']['post']['side']['low']['sidebar'] ?? null);
    }

    private function fields(): array
    {
        return $this->fieldsOf($this->manager);
    }

    private function fieldsOf(PostMetaManager $manager): array
    {
        return (new ReflectionProperty(PostMetaManager::class, 'fields'))->getValue($manager);
    }

    private function setPost(WP_Post $post): void
    {
        (new ReflectionProperty(PostMetaManager::class, 'post'))->setValue($this->manager, $post);
    }
}
