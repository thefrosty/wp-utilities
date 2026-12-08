<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Utils;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\WpUtilities\Plugin\AbstractPlugin;
use TheFrosty\WpUtilities\Plugin\Plugin;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use TheFrosty\WpUtilities\Utils\Composer;

/**
 * Class ComposerTest
 * @package TheFrosty\WpUtilities\Tests\Utils
 */
#[CoversClass(Composer::class)]
#[UsesClass(AbstractPlugin::class)]
#[UsesClass(Plugin::class)]
#[Group('utils')]
class ComposerTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = trailingslashit(sys_get_temp_dir()) . 'wp-utilities-composer-' . uniqid();
        wp_mkdir_p($this->directory . '/vendor');
    }

    protected function tearDown(): void
    {
        $autoloader = trailingslashit($this->directory) . Composer::BUNDLED_AUTOLOADER;
        if (is_file($autoloader)) {
            unlink($autoloader);
        }
        rmdir($this->directory . '/vendor');
        rmdir($this->directory);
        parent::tearDown();
    }

    /**
     * Release zips bundle `vendor/autoload.php`; Composer installs don't.
     */
    public function testIsComposerInstallWithADirectory(): void
    {
        $this->assertTrue(Composer::isComposerInstall($this->directory));
        $this->assertTrue(Composer::isComposerInstall($this->directory . '/'));

        file_put_contents(trailingslashit($this->directory) . Composer::BUNDLED_AUTOLOADER, '<?php');
        $this->assertFalse(Composer::isComposerInstall($this->directory));
        $this->assertFalse(Composer::isComposerInstall($this->directory . '/'));
    }

    /**
     * A plugin is checked by its directory.
     */
    public function testIsComposerInstallWithAPlugin(): void
    {
        $plugin = new Plugin()->setDirectory($this->directory);
        $this->assertTrue(Composer::isComposerInstall($plugin));

        file_put_contents(trailingslashit($this->directory) . Composer::BUNDLED_AUTOLOADER, '<?php');
        $this->assertFalse(Composer::isComposerInstall($plugin));
    }
}
