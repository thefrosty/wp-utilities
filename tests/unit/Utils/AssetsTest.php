<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Utils;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use TheFrosty\WpUtilities\Utils\Assets;
use function defined;
use function sprintf;

/**
 * Class AssetsTest
 * @package TheFrosty\WpUtilities\Tests\Utils
 */
#[CoversClass(Assets::class)]
#[Group('utils')]
class AssetsTest extends TestCase
{
    protected function tearDown(): void
    {
        remove_all_filters(Assets::TAG_FILTER_URL);
        parent::tearDown();
    }

    public function testResolveVersion(): void
    {
        $commit = 'a1b2c3d4e5f60718293a4b5c6d7e8f9012345678';
        $this->assertSame('4.5.2', Assets::resolveVersion('v4.5.2', $commit));
        $this->assertSame('4.5.2', Assets::resolveVersion('4.5.2', $commit));
        // A branch uses its commit.
        $this->assertSame($commit, Assets::resolveVersion('dev-develop', $commit));
        $this->assertSame('4', Assets::resolveVersion('dev-develop', 'not-a-commit'));
        $this->assertSame('4', Assets::resolveVersion(null, null));
    }

    public function testFileUrlIsMinifiedOnlyFromJsDelivr(): void
    {
        $min = defined('SCRIPT_DEBUG') && SCRIPT_DEBUG ? '' : Assets::SUFFIX_MIN;
        $cdn = sprintf(Assets::CDN_URL, Assets::getVersion());

        $this->assertSame($min, Assets::getMinSuffix($cdn));
        $this->assertSame($cdn . 'hotwire' . $min . '.js', Assets::getFileUrl('hotwire'));
        $this->assertSame(
            $cdn . 'utilities/functions' . $min . '.js',
            Assets::getFileUrl('utilities/functions', $cdn)
        );

        // A local copy has no .min.js files.
        $local = 'https://example.com/wp-content/plugins/my-plugin/vendor/thefrosty/wp-utilities/assets/js/';
        $this->assertSame('', Assets::getMinSuffix($local));
        $this->assertSame($local . 'hotwire.js', Assets::getFileUrl('hotwire', $local));

        add_filter(Assets::TAG_FILTER_URL, static fn(): string => $local);
        $this->assertSame($local . 'hotwire.js', Assets::getFileUrl('hotwire'));
    }

    public function testVersionAndUrl(): void
    {
        $version = Assets::getVersion();
        $this->assertMatchesRegularExpression('/^(\d+\.\d+\.\d+|[0-9a-f]{7,40}|4)$/', $version);
        $this->assertSame(sprintf(Assets::CDN_URL, $version), Assets::getUrl());

        add_filter(Assets::TAG_FILTER_URL, static fn(): string => 'https://example.com/js');
        $this->assertSame('https://example.com/js/', Assets::getUrl());
        remove_all_filters(Assets::TAG_FILTER_URL);

        // Anything but a non-empty string falls back to the CDN.
        add_filter(Assets::TAG_FILTER_URL, '__return_false');
        $this->assertSame(sprintf(Assets::CDN_URL, $version), Assets::getUrl());
    }
}
