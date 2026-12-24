<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\WpAdmin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\WpUtilities\Plugin\Container;
use TheFrosty\WpUtilities\Plugin\Init;
use TheFrosty\WpUtilities\Plugin\Plugin;
use TheFrosty\WpUtilities\Plugin\PluginFactory;
use TheFrosty\WpUtilities\Plugin\TemplateLoader;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use TheFrosty\WpUtilities\WpAdmin\AddPluginIcons;

/**
 * Class AddPluginIconsTest
 * @package TheFrosty\WpUtilities\Tests\WpAdmin
 */
#[CoversClass(AddPluginIcons::class)]
#[UsesClass(Container::class)]
#[UsesClass(Init::class)]
#[UsesClass(Plugin::class)]
#[UsesClass(PluginFactory::class)]
#[UsesClass(TemplateLoader::class)]
#[Group('wp-admin')]
class AddPluginIconsTest extends TestCase
{

    private const array FILTERS = ['all_plugins', 'plugins_api', 'site_transient_update_plugins'];
    private const array ICONS = [
        AddPluginIcons::ICON_SVG => 'https://example.com/icon.svg',
        AddPluginIcons::ICON_1X => 'https://example.com/icon-128x128.png',
    ];
    private const string OTHER_BASENAME = 'other/other.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->removeFilters();
    }

    protected function tearDown(): void
    {
        $this->removeFilters();
        parent::tearDown();
    }

    public function testEmptyIconsDoNotRegisterTheFilters(): void
    {
        new AddPluginIcons([])->addHooks();
        new AddPluginIcons(['ignored' => 'https://example.com/nope.png'])->addHooks();

        foreach (self::FILTERS as $filter) {
            $this->assertFalse(has_filter($filter));
        }
    }

    public function testFilterAddsKnownIconSizes(): void
    {
        $this->addIcons();
        $basename = $this->plugin->getBasename();
        $plugins = apply_filters('all_plugins', [
            $basename => ['Name' => 'Utilities'],
            self::OTHER_BASENAME => ['Name' => 'Other'],
        ]);

        $this->assertSame(self::ICONS, $plugins[$basename][AddPluginIcons::PLUGIN_DATA_ICONS]);
        $this->assertArrayNotHasKey(AddPluginIcons::PLUGIN_DATA_ICONS, $plugins[self::OTHER_BASENAME]);

        $others = [self::OTHER_BASENAME => ['Name' => 'Other']];
        $this->assertSame($others, apply_filters('all_plugins', $others));
    }

    public function testPluginInformationGetsTheIcons(): void
    {
        $this->addIcons();
        $default = ['default' => 'https://example.com/default.png'];
        $result = (object)[AddPluginIcons::PLUGIN_DATA_ICONS => $default];
        $args = (object)['slug' => $this->plugin->getSlug()];

        $result = apply_filters('plugins_api', $result, AddPluginIcons::PLUGINS_API_ACTION, $args);

        $this->assertSame($default + self::ICONS, $result->{AddPluginIcons::PLUGIN_DATA_ICONS});
    }

    public function testOtherPluginInformationIsLeftAlone(): void
    {
        $this->addIcons();
        $action = AddPluginIcons::PLUGINS_API_ACTION;
        $args = (object)['slug' => $this->plugin->getSlug()];

        $this->assertFalse(apply_filters('plugins_api', false, $action, $args));
        $this->assertEquals((object)[], apply_filters('plugins_api', (object)[], $action, (object)['slug' => 'other']));
        $this->assertEquals((object)[], apply_filters('plugins_api', (object)[], 'query_plugins', $args));
    }

    public function testUpdateRowsGetTheIcons(): void
    {
        $this->addIcons();
        $basename = $this->plugin->getBasename();

        foreach (AddPluginIcons::UPDATE_GROUPS as $group) {
            $transient = apply_filters('site_transient_update_plugins', (object)[
                $group => [$basename => (object)[], self::OTHER_BASENAME => (object)[]],
            ]);

            $this->assertSame(self::ICONS, $transient->{$group}[$basename]->{AddPluginIcons::PLUGIN_DATA_ICONS});
            $this->assertEquals((object)[], $transient->{$group}[self::OTHER_BASENAME]);
        }
    }

    public function testUpdateTransientWithoutThePluginIsLeftAlone(): void
    {
        $this->addIcons();

        $this->assertFalse(apply_filters('site_transient_update_plugins', false));
        $this->assertEquals((object)[], apply_filters('site_transient_update_plugins', (object)[]));
    }

    public function testIconsAreAddedAfterTheUpdateChecker(): void
    {
        $this->addIcons();
        $basename = $this->plugin->getBasename();
        // plugin-update-checker's own priorities. Added after the icon filters, so only the priority decides the order.
        add_filter('plugins_api', static fn(): object => (object)[], 20);
        add_filter(
            'site_transient_update_plugins',
            static fn(): object => (object)['response' => [$basename => (object)[]]]
        );

        $args = (object)['slug' => $this->plugin->getSlug()];
        $result = apply_filters('plugins_api', false, AddPluginIcons::PLUGINS_API_ACTION, $args);
        $transient = apply_filters('site_transient_update_plugins', false);

        $this->assertSame(self::ICONS, $result->{AddPluginIcons::PLUGIN_DATA_ICONS});
        $this->assertSame(self::ICONS, $transient->response[$basename]->{AddPluginIcons::PLUGIN_DATA_ICONS});
    }

    private function removeFilters(): void
    {
        foreach (self::FILTERS as $filter) {
            remove_all_filters($filter);
        }
    }

    private function addIcons(): void
    {
        $this->plugin = PluginFactory::create('plugin-icons', __FILE__);
        $icons = new AddPluginIcons(self::ICONS + ['ignored' => 'https://example.com/nope.png']);
        $icons->setPlugin($this->plugin);
        $icons->addHooks();
    }
}
