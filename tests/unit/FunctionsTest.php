<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests;

use Closure;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesClass;
use Symfony\Component\HttpFoundation\Request;
use TheFrosty\WpUtilities\Exceptions\TerminationException;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use TheFrosty\WpUtilities\Utils\Cloudflare;
use TheFrosty\WpUtilities\Utils\TrustedProxies;
use function TheFrosty\WpUtilities\exitOrThrow;
use function TheFrosty\WpUtilities\getIpAddress;
use function TheFrosty\WpUtilities\getRequest;
use function TheFrosty\WpUtilities\isPhpunit;
use function TheFrosty\WpUtilities\wpEnqueueScript;
use function TheFrosty\WpUtilities\wpRegisterScript;
use function var_dump;
use function wp_script_is;
use function wp_scripts;

/**
 * Functions Test
 * @package TheFrosty\WpUtilities\Tests
 */
#[CoversFunction('TheFrosty\WpUtilities\exitOrThrow')]
#[CoversFunction('TheFrosty\WpUtilities\getIpAddress')]
#[CoversFunction('TheFrosty\WpUtilities\getRequest')]
#[CoversFunction('TheFrosty\WpUtilities\isPhpunit')]
#[CoversFunction('TheFrosty\WpUtilities\wpEnqueueScript')]
#[CoversFunction('TheFrosty\WpUtilities\wpRegisterScript')]
#[UsesClass(Cloudflare::class)]
#[UsesClass(TrustedProxies::class)]
#[Group('functions')]
class FunctionsTest extends TestCase
{

    public function testExitOrThrow(): void
    {
        $this->expectException(TerminationException::class);
        exitOrThrow();
    }

    public function testExitOrThrowWithACallableAndNoArgs(): void
    {
        // `$args` defaults to null, which used to be unpacked: "Only arrays and Traversables can be unpacked".
        $this->expectException(TerminationException::class);
        $this->expectExceptionMessage('stop');
        exitOrThrow(static fn(): bool => true, 'stop');
    }

    public function testExitOrThrowPassesArgsToTheCallable(): void
    {
        $this->expectException(TerminationException::class);
        exitOrThrow(static fn(string $value): string => $value, args: ['yes']);
    }

    public function testGetIpAddressSame(): void
    {
        $this->assertSame('127.0.0.1', getIpAddress());
    }

    public function testGetIpAddressNull(): void
    {
        $request = Request::createFromGlobals();
        $request->server->set('HTTP_CLIENT_IP', '1999.0991.200.89');
        $request->server->set('REMOTE_ADDR', '1999.0991.200.89');
        $this->assertNull(getIpAddress($request));
    }

    public function testGetIpAddressIgnoresSpoofableHeadersByDefault(): void
    {
        $request = Request::create('/', server: [
            'REMOTE_ADDR' => '203.0.113.10',
            'HTTP_CLIENT_IP' => '1.1.1.1',
            'HTTP_X_FORWARDED_FOR' => '2.2.2.2',
            'HTTP_CF_CONNECTING_IP' => '3.3.3.3',
            'HTTP_FORWARDED' => 'for=4.4.4.4',
        ]);

        $this->assertSame('203.0.113.10', getIpAddress($request));
    }

    public function testGetIpAddressReadsForwardedForFromTrustedProxies(): void
    {
        $request = Request::create('/', server: [
            'REMOTE_ADDR' => '10.0.0.2',
            'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 198.51.100.7, 10.0.0.1',
        ]);

        // The left-most entry is client supplied; the client is the first hop that isn't a trusted proxy.
        $this->assertSame('198.51.100.7', getIpAddress($request, ['10.0.0.0/8']));
        // Untrusted REMOTE_ADDR: the header is ignored.
        $this->assertSame('10.0.0.2', getIpAddress($request, ['192.168.0.0/16']));

        add_filter('thefrosty/wp_utilities/trusted_proxies', static fn(): array => ['10.0.0.0/8']);
        add_filter('thefrosty/wp_utilities/trusted_proxy_header', static fn(): string => 'HTTP_CF_CONNECTING_IP');
        $request->server->set('HTTP_CF_CONNECTING_IP', '198.51.100.99');
        $ip = getIpAddress($request);
        remove_all_filters('thefrosty/wp_utilities/trusted_proxies');
        remove_all_filters('thefrosty/wp_utilities/trusted_proxy_header');
        $this->assertSame('198.51.100.99', $ip);
    }

    public function testGetIpAddressUsesCfConnectingIpFromCloudflare(): void
    {
        $request = Request::create('/', server: [
            'REMOTE_ADDR' => '172.69.134.187', // Cloudflare edge (172.64.0.0/13).
            Cloudflare::HEADER_CONNECTING_IP => '198.51.100.20',
            'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 198.51.100.20',
        ]);
        $this->assertSame('198.51.100.20', getIpAddress($request));

        $request->server->set('REMOTE_ADDR', '2606:4700::6810:84e5'); // IPv6 edge.
        $request->server->set(Cloudflare::HEADER_CONNECTING_IP, '2001:db8::20');
        $this->assertSame('2001:db8::20', getIpAddress($request));
    }

    public function testGetIpAddressKeepsCloudflareWithoutAValidHeader(): void
    {
        $request = Request::create('/', server: ['REMOTE_ADDR' => '172.69.134.187']);
        $this->assertSame('172.69.134.187', getIpAddress($request));

        $request->server->set(Cloudflare::HEADER_CONNECTING_IP, 'not-an-ip');
        $this->assertSame('172.69.134.187', getIpAddress($request));
    }

    public function testGetIpAddressIgnoresCfConnectingIpWhenCloudflareIsNotTrusted(): void
    {
        $request = Request::create('/', server: [
            'REMOTE_ADDR' => '172.69.134.187',
            Cloudflare::HEADER_CONNECTING_IP => '198.51.100.20',
        ]);

        add_filter(Cloudflare::FILTER_TRUST, '__return_false');
        $disabled = getIpAddress($request);
        remove_all_filters(Cloudflare::FILTER_TRUST);

        add_filter(Cloudflare::FILTER_IP_RANGES, '__return_empty_array');
        $no_ranges = getIpAddress($request);
        remove_all_filters(Cloudflare::FILTER_IP_RANGES);

        $this->assertSame('172.69.134.187', $disabled);
        $this->assertSame('172.69.134.187', $no_ranges);
    }

    public function testGetIpAddressSkipsCloudflareHopsBehindATrustedProxy(): void
    {
        // Cloudflare -> load balancer (10.0.0.2) -> WordPress.
        $request = Request::create('/', server: [
            'REMOTE_ADDR' => '10.0.0.2',
            'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 198.51.100.7, 172.69.134.187',
        ]);
        $this->assertSame('198.51.100.7', getIpAddress($request, ['10.0.0.0/8']));

        add_filter(Cloudflare::FILTER_TRUST, '__return_false');
        $ip = getIpAddress($request, ['10.0.0.0/8']);
        remove_all_filters(Cloudflare::FILTER_TRUST);
        $this->assertSame('172.69.134.187', $ip);
    }

    public function testGetIpAddressKeepsTheProxyOnAMalformedChain(): void
    {
        $request = Request::create('/', server: [
            'REMOTE_ADDR' => '10.0.0.2',
            'HTTP_X_FORWARDED_FOR' => 'not-an-ip',
        ]);

        $this->assertSame('10.0.0.2', getIpAddress($request, ['10.0.0.0/8']));
    }

    public function testGetIpAddressIgnoresInvalidTrustedProxies(): void
    {
        $request = Request::create('/', server: [
            TrustedProxies::SERVER_REMOTE_ADDR => '10.0.0.2',
            TrustedProxies::SERVER_FORWARDED_FOR => '198.51.100.7',
        ]);

        // Non-string entries used to reach IpUtils::checkIp() and throw a TypeError.
        $this->assertSame('198.51.100.7', getIpAddress($request, ['10.0.0.0/8', 42, null, '']));

        add_filter(TrustedProxies::FILTER_PROXIES, static fn(): array => [false, '10.0.0.0/8']);
        $ip = getIpAddress($request);
        remove_all_filters(TrustedProxies::FILTER_PROXIES);
        $this->assertSame('198.51.100.7', $ip);
    }

    public function testGetIpAddressReadsTheFilteredHeader(): void
    {
        $request = Request::create('/', server: [
            TrustedProxies::SERVER_REMOTE_ADDR => '10.0.0.2',
            TrustedProxies::SERVER_FORWARDED_FOR => '6.6.6.6',
            'HTTP_X_REAL_IP' => '198.51.100.8',
        ]);

        add_filter(TrustedProxies::FILTER_HEADER, static fn(): string => 'HTTP_X_REAL_IP');
        $ip = getIpAddress($request, ['10.0.0.0/8']);
        remove_all_filters(TrustedProxies::FILTER_HEADER);
        $this->assertSame('198.51.100.8', $ip);
    }

    public function testGetRequest(): void
    {
        $request = Request::createFromGlobals();
        $this->assertSame($request, getRequest($request));
    }

    public function testIsPhpunit(): void
    {
        $request = Request::createFromGlobals();
        $this->assertTrue(isPhpunit($request));
        $this->assertTrue(isPhpunit(), 'PHPUnit\'s constants are defined.');
    }

    public function testIsPhpunitReadsArgV(): void
    {
        foreach (
            [
                [['/usr/bin/phpunit'], true],
                [['vendor/bin/phpunit', '--filter', 'x'], true],
                [['vendor/bin/paratest'], false],
                [[], false],
                [[42], false],
                ['phpunit', false],
            ] as [$argv, $expected]
        ) {
            $request = Request::create('/', server: ['argv' => $argv]);
            $this->assertSame($expected, isPhpunit($request), (string)json_encode($argv));
        }
    }

    public function testIsPhpunitFakeArgV(): void
    {
        $request = Request::createFromGlobals();
        $this->disableArgV($request, function () use ($request): void {
            $this->assertFalse(isPhpunit($request));
        });
    }

    public function testWpRegisterScriptIsDeprecated(): void
    {
        $deprecated = $this->captureDeprecatedFunctions(function (): void {
            $this->assertTrue(wpRegisterScript('wp-utilities-test-a', 'a.js', args: true));
            $this->assertTrue(wpRegisterScript('wp-utilities-test-b', 'b.js', args: ['strategy' => 'defer']));
        });

        $this->assertSame(['TheFrosty\WpUtilities\wpRegisterScript'], array_unique($deprecated));
        // The bool and array forms reach wp_register_script() as-is.
        $this->assertSame(1, wp_scripts()->get_data('wp-utilities-test-a', 'group'));
        $this->assertSame('defer', wp_scripts()->get_data('wp-utilities-test-b', 'strategy'));
    }

    public function testWpEnqueueScriptIsDeprecated(): void
    {
        $deprecated = $this->captureDeprecatedFunctions(function (): void {
            wpEnqueueScript('wp-utilities-test-c', 'c.js', args: false);
        });

        $this->assertSame(['TheFrosty\WpUtilities\wpEnqueueScript'], $deprecated);
        $this->assertTrue(wp_script_is('wp-utilities-test-c'));
    }

    /**
     * Run `$closure` and return the deprecated functions it called (without triggering the notices).
     * @return string[]
     */
    private function captureDeprecatedFunctions(Closure $closure): array
    {
        $deprecated = [];
        add_filter('deprecated_function_trigger_error', '__return_false');
        add_action('deprecated_function_run', static function (string $function) use (&$deprecated): void {
            $deprecated[] = $function;
        });
        $closure();
        remove_all_filters('deprecated_function_trigger_error');
        remove_all_actions('deprecated_function_run');

        return $deprecated;
    }

    private function disableArgV(Request $request, Closure $closure): void
    {
        $argv = $request->server->get('argv');
        $request->server->remove('argv');
        $closure();
        // Reset the correct "argv".
        $request->server->set('argv', $argv);
    }
}
