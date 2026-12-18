<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\PostMeta\Fields;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesClass;
use ReflectionProperty;
use TheFrosty\WpUtilities\Models\BaseModel;
use TheFrosty\WpUtilities\PostMeta\Fields\AbstractField;
use TheFrosty\WpUtilities\PostMeta\Fields\Select;
use TheFrosty\WpUtilities\PostMeta\PostMetaManager;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;

/**
 * Class SelectTest
 * @package TheFrosty\WpUtilities\Tests\PostMeta\Fields
 */
#[CoversClass(Select::class)]
#[UsesClass(AbstractField::class)]
#[UsesClass(BaseModel::class)]
#[UsesClass(PostMetaManager::class)]
#[Group('post-meta')]
class SelectTest extends TestCase
{
    private const array OPTIONS = ['follow' => 'Follow its categories', 'always' => 'Always', 'never' => 'Never'];

    public function testOptionsComeFromTheArgs(): void
    {
        $this->assertSame([], new Select(['id' => 'mode'])->getOptions());
        $this->assertSame(self::OPTIONS, $this->field()->getOptions());
    }

    public function testRenderSelectsTheStoredOptionAndEscapes(): void
    {
        $post_id = wp_insert_post(['post_title' => 'Select field', 'post_status' => 'publish']);
        $field = new Select(['id' => 'mode', 'label' => '<i>Mode</i>', 'options' => [
            ...self::OPTIONS,
            '"><b>' => '<script>alert(1)</script>',
        ]]);
        $manager = new PostMetaManager('details', 'Details', ['mode' => $field]);
        (new ReflectionProperty(PostMetaManager::class, 'post'))->setValue($manager, get_post($post_id));
        update_post_meta($post_id, 'mode', 'always');

        ob_start();
        $field->render();
        $html = (string)ob_get_clean();

        $this->assertStringContainsString('<select name="mode">', $html);
        $this->assertMatchesRegularExpression('/value="always"\s+selected=\'selected\'>Always</', $html);
        $this->assertSame(1, substr_count($html, "selected='selected'"));
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringNotContainsString('<i>', $html);
        wp_delete_post($post_id, true);
    }

    public function testOptgroupsRenderAndTheirOptionsAreChoices(): void
    {
        $post_id = wp_insert_post(['post_title' => 'Select optgroups', 'post_status' => 'publish']);
        $field = new Select(['id' => 'size', 'default' => 'm', 'options' => [
            'none' => 'None',
            'Small "sizes"' => ['xs' => 'Extra small', 's' => 'Small'],
            'Large' => ['l' => 'Large', 'xl' => '<b>Extra large</b>'],
        ]]);
        $manager = new PostMetaManager('details', 'Details', ['size' => $field]);
        (new ReflectionProperty(PostMetaManager::class, 'post'))->setValue($manager, get_post($post_id));
        update_post_meta($post_id, 'size', 'l');

        ob_start();
        $field->render();
        $html = (string)ob_get_clean();

        $this->assertStringContainsString('<option value="none">None</option>', $html);
        $this->assertStringContainsString(
            '<optgroup label="Small &quot;sizes&quot;"><option value="xs">Extra small</option>',
            $html
        );
        $this->assertStringContainsString('<optgroup label="Large"><option value="l" selected=\'selected\'>Large', $html);
        $this->assertSame(2, substr_count($html, '</optgroup>'));
        $this->assertStringNotContainsString('<b>', $html);

        $this->assertSame(
            ['none' => 'None', 'xs' => 'Extra small', 's' => 'Small', 'l' => 'Large', 'xl' => '<b>Extra large</b>'],
            $field->getChoices()
        );
        $this->assertSame('xl', $field->sanitize('xl'), 'An option inside a group.');
        $this->assertSame('m', $field->sanitize('Large'), "A group's label isn't an option.");
        wp_delete_post($post_id, true);
    }

    public function testSanitizeKeepsOnlyAnOptionOrTheDefault(): void
    {
        $field = $this->field();

        $this->assertSame('never', $field->sanitize('never'));
        $this->assertSame('follow', $field->sanitize('sometimes'), 'Not an option: the default.');
        $this->assertSame('follow', $field->sanitize(['always']));
        $this->assertSame('', new Select(['id' => 'mode', 'options' => self::OPTIONS])->sanitize('nope'));
    }

    private function field(): Select
    {
        return new Select(['id' => 'mode', 'default' => 'follow', 'options' => self::OPTIONS]);
    }
}
