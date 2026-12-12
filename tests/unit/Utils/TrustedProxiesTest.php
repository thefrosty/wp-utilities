<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Utils;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use TheFrosty\WpUtilities\Utils\TrustedProxies;

/**
 * Class TrustedProxiesTest
 * @package TheFrosty\WpUtilities\Tests\Utils
 */
#[CoversClass(TrustedProxies::class)]
#[Group('utils')]
class TrustedProxiesTest extends TestCase
{
    protected function tearDown(): void
    {
        remove_all_filters(TrustedProxies::FILTER_PROXIES);
        remove_all_filters(TrustedProxies::FILTER_HEADER);
        parent::tearDown();
    }

    public function testFilterNamesAreUnchanged(): void
    {
        $this->assertSame('thefrosty/wp_utilities/trusted_proxies', TrustedProxies::FILTER_PROXIES);
        $this->assertSame('thefrosty/wp_utilities/trusted_proxy_header', TrustedProxies::FILTER_HEADER);
    }

    public function testGetProxies(): void
    {
        $this->assertSame([], TrustedProxies::getProxies());

        add_filter(TrustedProxies::FILTER_PROXIES, static fn(): array => ['10.0.0.0/8', 42, '', null, '192.0.2.1']);
        $this->assertSame(['10.0.0.0/8', '192.0.2.1'], TrustedProxies::getProxies());

        add_filter(TrustedProxies::FILTER_PROXIES, static fn(): string => '10.0.0.1', 11);
        $this->assertSame(['10.0.0.1'], TrustedProxies::getProxies());
    }

    public function testGetHeader(): void
    {
        $this->assertSame(TrustedProxies::SERVER_FORWARDED_FOR, TrustedProxies::getHeader());

        add_filter(TrustedProxies::FILTER_HEADER, static fn(): string => 'HTTP_X_REAL_IP');
        $this->assertSame('HTTP_X_REAL_IP', TrustedProxies::getHeader());

        // Anything but a non-empty string falls back to X-Forwarded-For.
        add_filter(TrustedProxies::FILTER_HEADER, '__return_empty_string', 11);
        $this->assertSame(TrustedProxies::SERVER_FORWARDED_FOR, TrustedProxies::getHeader());
        add_filter(TrustedProxies::FILTER_HEADER, '__return_null', 12);
        $this->assertSame(TrustedProxies::SERVER_FORWARDED_FOR, TrustedProxies::getHeader());
    }
}
