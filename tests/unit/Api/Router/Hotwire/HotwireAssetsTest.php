<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Api\Router\Hotwire;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesClass;
use ReflectionMethod;
use TheFrosty\WpUtilities\Api\Router\Hotwire\HotwireAssets;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use TheFrosty\WpUtilities\WpAdmin\RestrictManagePosts;
use function str_replace;

/**
 * Class HotwireAssetsTest
 * @package TheFrosty\WpUtilities\Tests\Api\Router\Hotwire
 */
#[CoversClass(HotwireAssets::class)]
#[UsesClass(RestrictManagePosts::class)]
#[Group('api')]
class HotwireAssetsTest extends TestCase
{
    protected function tearDown(): void
    {
        wp_dequeue_script_module(HotwireAssets::MODULE);
        remove_all_filters(HotwireAssets::TAG_FILTER_ENQUEUE);
        remove_all_filters(HotwireAssets::TAG_FILTER_DRIVE);
        parent::tearDown();
    }

    public function testAddHooks(): void
    {
        $assets = new HotwireAssets();
        $assets->addHooks();

        $this->assertNotFalse(has_action('wp_enqueue_scripts'));
        $this->assertNotFalse(has_filter('script_module_data_' . HotwireAssets::MODULE));

        // Remove them, so later tests that fire the hooks don't run this class.
        $remove = new ReflectionMethod(HotwireAssets::class, 'removeFilter');
        $remove->invoke($assets, 'wp_enqueue_scripts', [$assets, 'enqueueScripts']);
        $remove->invoke($assets, 'script_module_data_' . HotwireAssets::MODULE, [$assets, 'addModuleData']);
    }

    public function testTheModuleAndTurboAreEnqueued(): void
    {
        $this->enqueue(new HotwireAssets());
        $modules = $this->printModules();

        $this->assertStringContainsString(RestrictManagePosts::getAssetsUrl() . 'hotwire', $modules);
        // Turbo is in the import map, for the module's `import * as Turbo from '@hotwired/turbo'`.
        $this->assertStringContainsString('"' . HotwireAssets::MODULE_TURBO . '"', $modules);
        $this->assertStringContainsString('@hotwired/turbo@' . HotwireAssets::TURBO_VERSION . '/dist/', $modules);
    }

    public function testTheEnqueueFilterSkipsTheModule(): void
    {
        add_filter(HotwireAssets::TAG_FILTER_ENQUEUE, '__return_false');
        $this->enqueue(new HotwireAssets());

        $this->assertStringNotContainsString(RestrictManagePosts::getAssetsUrl() . 'hotwire', $this->printModules());
    }

    public function testDriveIsOffUnlessTurnedOn(): void
    {
        $data = new ReflectionMethod(HotwireAssets::class, 'addModuleData');

        $this->assertSame([HotwireAssets::DATA_DRIVE => false], $data->invoke(new HotwireAssets(), []));
        $this->assertSame([HotwireAssets::DATA_DRIVE => true], $data->invoke(new HotwireAssets(true), []));
        $this->assertSame(
            ['other' => 1, HotwireAssets::DATA_DRIVE => false],
            $data->invoke(new HotwireAssets(), ['other' => 1])
        );

        add_filter(HotwireAssets::TAG_FILTER_DRIVE, '__return_true');
        $this->assertSame([HotwireAssets::DATA_DRIVE => true], $data->invoke(new HotwireAssets(), []));
    }

    /**
     * Call the protected `enqueueScripts()`.
     * @param HotwireAssets $assets
     */
    private function enqueue(HotwireAssets $assets): void
    {
        new ReflectionMethod(HotwireAssets::class, 'enqueueScripts')->invoke($assets);
    }

    /**
     * Print the import map and the enqueued modules.
     * @return string
     */
    private function printModules(): string
    {
        ob_start();
        wp_script_modules()->print_import_map();
        wp_script_modules()->print_enqueued_script_modules();

        // The import map is JSON, which may escape slashes.
        return str_replace('\\/', '/', (string)ob_get_clean());
    }
}
