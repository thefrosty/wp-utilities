<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\PostMeta;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use ReflectionMethod;
use ReflectionProperty;
use TheFrosty\WpUtilities\Api\Validation\ValidatorTrait;
use TheFrosty\WpUtilities\Api\ValidationRules\IsArray;
use TheFrosty\WpUtilities\Api\ValidationRules\IsCallable;
use TheFrosty\WpUtilities\Api\ValidationRules\IsInstanceOf;
use TheFrosty\WpUtilities\Models\BaseModel;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestTrait;
use TheFrosty\WpUtilities\PostMeta\Fields\AbstractField;
use TheFrosty\WpUtilities\PostMeta\Fields\Checkbox;
use TheFrosty\WpUtilities\PostMeta\Fields\Text;
use TheFrosty\WpUtilities\PostMeta\FieldsRegistrar;
use TheFrosty\WpUtilities\PostMeta\TermMetaManager;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;

/**
 * Class TermMetaManagerTest
 * @package TheFrosty\WpUtilities\Tests\PostMeta
 */
#[CoversClass(TermMetaManager::class)]
#[UsesClass(AbstractField::class)]
#[UsesClass(BaseModel::class)]
#[UsesClass(Checkbox::class)]
#[UsesClass(FieldsRegistrar::class)]
#[UsesClass(IsArray::class)]
#[UsesClass(IsCallable::class)]
#[UsesClass(IsInstanceOf::class)]
#[UsesClass(Text::class)]
#[UsesTrait(HttpFoundationRequestTrait::class)]
#[UsesTrait(ValidatorTrait::class)]
#[Group('post-meta')]
class TermMetaManagerTest extends TestCase
{
    private const string ID = 'wpu_term_box';
    private const string TAXONOMY = 'category';

    private Checkbox $checkbox;

    private TermMetaManager $manager;

    private int $termId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->checkbox = new Checkbox(['id' => 'hidden', 'label' => 'Hide this category']);
        $this->manager = new TermMetaManager(self::ID, 'Settings', ['hidden' => $this->checkbox], self::TAXONOMY);
        $this->manager->setRequest();
        $this->manager->addHooks();
        $this->termId = (int)wp_insert_term('Term meta', self::TAXONOMY)['term_id'];
        wp_set_current_user(1);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(TermMetaManager::class, 'request'))->setValue(null, null);
        wp_delete_term($this->termId, self::TAXONOMY);
        wp_set_current_user(0);
        parent::tearDown();
    }

    public function testAddHooksRegistersTheFormAndSaveHooks(): void
    {
        $this->assertNotFalse(has_action('category_add_form_fields'));
        $this->assertNotFalse(has_action('category_edit_form_fields'));
        $this->assertNotFalse(has_action('created_category'));
        $this->assertNotFalse(has_action('edited_category'));
        $this->assertSame($this->manager, $this->checkbox->manager);
    }

    public function testAddHooksSetsTheRequest(): void
    {
        (new ReflectionProperty(TermMetaManager::class, 'request'))->setValue(null, null);
        (new TermMetaManager('request', 'Request', ['hidden' => $this->checkbox], 'post_tag'))->addHooks();

        $this->assertNotNull($this->manager->getRequest());
        remove_all_actions('post_tag_add_form_fields');
        remove_all_actions('post_tag_edit_form_fields');
        remove_all_actions('created_post_tag');
        remove_all_actions('edited_post_tag');
    }

    public function testAddHooksBailsWithoutFields(): void
    {
        (new TermMetaManager('empty', 'Empty', [], 'post_tag'))->addHooks();
        $this->assertFalse(has_action('post_tag_add_form_fields'));
    }

    public function testRenderAddFormShowsTheNonceAndAnUncheckedBox(): void
    {
        ob_start();
        (new ReflectionMethod(TermMetaManager::class, 'renderAddForm'))->invoke($this->manager);
        $html = (string)ob_get_clean();

        $this->assertStringContainsString('<div class="form-field term-wpu_term_box-wrap">', $html);
        $this->assertStringContainsString('name="' . self::ID . '"', $html);
        $this->assertStringContainsString('name="hidden"', $html);
        $this->assertStringNotContainsString("checked='checked'", $html);
    }

    public function testRenderAddFormShowsTheFieldsDefault(): void
    {
        $this->checkbox->setDefault(Checkbox::DEFAULT_OPTION_VALUE);

        ob_start();
        (new ReflectionMethod(TermMetaManager::class, 'renderAddForm'))->invoke($this->manager);
        $html = (string)ob_get_clean();

        $this->assertStringContainsString("checked='checked'", $html);
        $this->assertSame(Checkbox::DEFAULT_OPTION_VALUE, $this->manager->value('hidden'));
        $this->assertSame('', $this->manager->value('unknown'));
    }

    public function testRenderEditFormShowsTheStoredValue(): void
    {
        update_term_meta($this->termId, 'hidden', Checkbox::DEFAULT_OPTION_VALUE);

        ob_start();
        (new ReflectionMethod(TermMetaManager::class, 'renderEditForm'))
            ->invoke($this->manager, get_term($this->termId));
        $html = (string)ob_get_clean();

        $this->assertStringContainsString('<th scope="row">Settings</th>', $html);
        $this->assertStringContainsString("checked='checked'", $html);
    }

    public function testSaveNeedsAValidNonce(): void
    {
        $this->manager->getRequest()->request->replace(['hidden' => Checkbox::DEFAULT_OPTION_VALUE]);
        $this->save();
        $this->assertSame('', get_term_meta($this->termId, 'hidden', true));

        $this->manager->getRequest()->request->replace([self::ID => 'bad-nonce', 'hidden' => 'yes']);
        $this->save();
        $this->assertSame('', get_term_meta($this->termId, 'hidden', true));
    }

    public function testSaveStoresCheckedAndUncheckedBoxes(): void
    {
        $this->manager->getRequest()->request->replace([
            self::ID => wp_create_nonce(self::ID),
            'hidden' => Checkbox::DEFAULT_OPTION_VALUE,
        ]);
        $this->save();
        $this->assertSame(Checkbox::DEFAULT_OPTION_VALUE, get_term_meta($this->termId, 'hidden', true));

        // An unchecked box isn't in the form at all.
        $this->manager->getRequest()->request->replace([self::ID => wp_create_nonce(self::ID)]);
        $this->save();
        $this->assertSame(Checkbox::UNCHECKED, get_term_meta($this->termId, 'hidden', true));
    }

    public function testSaveKeepsAMissingFieldWithoutAValueForThat(): void
    {
        $text = new Text(['id' => 'subtitle', 'label' => 'Subtitle']);
        $manager = new TermMetaManager(self::ID, 'Settings', ['subtitle' => $text], self::TAXONOMY);
        $text->manager = $manager;
        update_term_meta($this->termId, 'subtitle', 'Keep me');
        $manager->getRequest()->request->replace([self::ID => wp_create_nonce(self::ID)]);

        (new ReflectionMethod(TermMetaManager::class, 'save'))->invoke($manager, $this->termId);

        $this->assertSame('Keep me', get_term_meta($this->termId, 'subtitle', true));
    }

    public function testSaveFieldRequiresATermAndAuthorization(): void
    {
        $this->manager->getRequest()->request->replace(['hidden' => Checkbox::DEFAULT_OPTION_VALUE]);
        $this->manager->saveField($this->checkbox);
        $this->assertSame('', $this->manager->value('hidden'), 'No term yet: nothing is saved or read.');

        (new ReflectionProperty(TermMetaManager::class, 'term_id'))->setValue($this->manager, $this->termId);
        wp_set_current_user(0);
        $this->assertFalse($this->manager->authorization($this->checkbox));
        $this->manager->saveField($this->checkbox);
        $this->assertSame('', get_term_meta($this->termId, 'hidden', true));
    }

    public function testAddFieldUsesRegisteredTermFieldsOnce(): void
    {
        FieldsRegistrar::add([
            'id' => 'wpu_registered_term',
            'field' => Checkbox::class,
            'single' => true,
            'type' => 'string',
            'types' => [self::TAXONOMY],
        ], self::TAXONOMY, TermMetaManager::OBJECT_TYPE);

        $this->manager->addField('missing');
        $this->manager->addField('wpu_registered_term');
        $fields = (new ReflectionProperty(TermMetaManager::class, 'fields'))->getValue($this->manager);
        $this->assertArrayNotHasKey('missing', $fields);
        $this->assertInstanceOf(Checkbox::class, $fields['wpu_registered_term']);
        $this->assertSame($this->manager, $fields['wpu_registered_term']->manager);

        $this->manager->addField('wpu_registered_term');
        $this->assertSame(
            $fields['wpu_registered_term'],
            (new ReflectionProperty(TermMetaManager::class, 'fields'))->getValue($this->manager)['wpu_registered_term']
        );
        unregister_meta_key('term', 'wpu_registered_term', self::TAXONOMY);
        FieldsRegistrar::reset();
    }

    private function save(): void
    {
        (new ReflectionMethod(TermMetaManager::class, 'save'))->invoke($this->manager, $this->termId);
    }
}
