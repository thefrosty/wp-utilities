<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\PostMeta\Fields;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesClass;
use ReflectionProperty;
use TheFrosty\WpUtilities\Models\BaseModel;
use TheFrosty\WpUtilities\PostMeta\Fields\AbstractField;
use TheFrosty\WpUtilities\PostMeta\Fields\Checkbox;
use TheFrosty\WpUtilities\PostMeta\PostMetaManager;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;

/**
 * Class CheckboxTest
 * @package TheFrosty\WpUtilities\Tests\PostMeta\Fields
 */
#[CoversClass(Checkbox::class)]
#[UsesClass(AbstractField::class)]
#[UsesClass(BaseModel::class)]
#[UsesClass(PostMetaManager::class)]
#[Group('post-meta')]
class CheckboxTest extends TestCase
{
    private const string OPTION_VALUE = 'on';

    public function testOptionValueDefaultsToYesAndCanBeSet(): void
    {
        $this->assertSame(Checkbox::DEFAULT_OPTION_VALUE, (new Checkbox(['id' => 'a']))->getOptionValue());
        $this->assertSame(
            self::OPTION_VALUE,
            (new Checkbox(['id' => 'b', 'option_value' => self::OPTION_VALUE]))->getOptionValue()
        );
    }

    public function testRenderChecksTheBoxOnlyForTheOptionValue(): void
    {
        $post_id = wp_insert_post(['post_title' => 'Checkbox field', 'post_status' => 'publish']);
        $field = new Checkbox(['id' => 'featured', 'label' => '<i>Featured</i>']);
        $manager = new PostMetaManager('details', 'Details', ['featured' => $field]);
        (new ReflectionProperty(PostMetaManager::class, 'post'))->setValue($manager, get_post($post_id));
        $field->manager = $manager;

        update_post_meta($post_id, 'featured', Checkbox::DEFAULT_OPTION_VALUE);
        $checked = $this->render($field);
        $this->assertStringContainsString('type="checkbox"', $checked);
        $this->assertStringContainsString('name="featured"', $checked);
        $this->assertStringContainsString('value="yes"', $checked);
        $this->assertStringContainsString("checked='checked'", $checked);
        $this->assertStringNotContainsString('<i>', $checked);

        update_post_meta($post_id, 'featured', Checkbox::UNCHECKED);
        $this->assertStringNotContainsString("checked='checked'", $this->render($field));
        wp_delete_post($post_id, true);
    }

    public function testSanitizeKeepsOnlyTheOptionValue(): void
    {
        $field = new Checkbox(['id' => 'featured', 'option_value' => self::OPTION_VALUE]);

        $this->assertSame(self::OPTION_VALUE, $field->sanitize(self::OPTION_VALUE));
        $this->assertSame(Checkbox::UNCHECKED, $field->sanitize(Checkbox::DEFAULT_OPTION_VALUE));
        $this->assertSame(Checkbox::UNCHECKED, $field->sanitize(['on']));
        $this->assertSame(Checkbox::UNCHECKED, $field->sanitize(null));
    }

    public function testAMissingBoxIsUnchecked(): void
    {
        $this->assertSame(Checkbox::UNCHECKED, (new Checkbox(['id' => 'featured']))->valueWhenMissing());
    }

    private function render(Checkbox $field): string
    {
        ob_start();
        $field->render();
        return (string)ob_get_clean();
    }
}
