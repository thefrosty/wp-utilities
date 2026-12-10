<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Api;

use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use TheFrosty\WpUtilities\Api\Hash;
use TheFrosty\WpUtilities\Api\TransientsTrait;
use TheFrosty\WpUtilities\Api\WpCacheTrait;
use TheFrosty\WpUtilities\Api\WpRemote;
use TheFrosty\WpUtilities\Plugin\Plugin;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use WP_Error;
use WP_Http;

/**
 * Class WpRemoteTest
 * @package TheFrosty\WpUtilities\Tests\Api
 */
#[CoversTrait(WpRemote::class)]
#[UsesTrait(Hash::class)]
#[UsesTrait(TransientsTrait::class)]
#[UsesTrait(WpCacheTrait::class)]
#[UsesClass(Plugin::class)]
#[Group('api')]
class WpRemoteTest extends TestCase
{
    private const string COLLECTION = 'https://example.com/wp-json/wp/v2/books';

    private object $remote;

    protected function setUp(): void
    {
        parent::setUp();
        $this->remote = new WpRemoteTestDouble();
    }

    protected function tearDown(): void
    {
        remove_all_filters('pre_http_request');
        parent::tearDown();
    }

    public function testRetrieveBodyRejectsUnsupportedMethods(): void
    {
        $this->assertFalse($this->remote->retrieveBody('https://example.com', [], 'PUT'));
    }

    public function testRetrieveBodyDecodesJsonAndRejectsInvalidJson(): void
    {
        $this->fakeHttp('{"ok":true}');
        $body = $this->remote->retrieveBody('https://example.com/ok');
        $this->assertTrue($body->ok);

        $this->fakeHttp('not-json');
        $this->assertFalse($this->remote->retrieveBody('https://example.com/bad'));
    }

    public function testRetrieveBodyCachedStoresTheDecodedBody(): void
    {
        $this->fakeHttp('{"cached":true}');
        $body = $this->remote->retrieveBodyCached('https://example.com/cached', 60, 'WpUtilities', '1.0');

        $this->assertTrue($body->cached);
        $this->assertEquals($body, $this->remote->retrieveBodyCached('https://example.com/cached', 60));
    }

    public function testRemoteGetAndPostReturnTheHttpResponse(): void
    {
        $this->fakeHttp('{"method":"ok"}');

        $this->assertSame('{"method":"ok"}', $this->remote->wpRemoteGet('https://example.com/get')['body']);
        $this->assertSame('{"method":"ok"}', $this->remote->wpRemotePost('https://example.com/post')['body']);
    }

    public function testNon2xxResponsesAreNotReturnedOrCached(): void
    {
        $url = 'https://example.com/wp-json/wp/v2/missing-' . wp_generate_password(6, false);
        $this->fakeHttp('{"code":"rest_no_route","data":{"status":404}}', WP_Http::NOT_FOUND);

        $this->assertFalse($this->remote->retrieveBody($url));
        $this->assertFalse($this->remote->retrieveBodyCached($url, MINUTE_IN_SECONDS));
        $this->assertFalse(get_transient($this->remote->getTransientKey($url)), 'Error bodies are not cached.');

        // A redirect / server error is treated the same way.
        $this->fakeHttp('{"ok":true}', WP_Http::MULTIPLE_CHOICES);
        $this->assertFalse($this->remote->retrieveBody($url));
        $this->fakeHttp('{"ok":true}', WP_Http::INTERNAL_SERVER_ERROR);
        $this->assertFalse($this->remote->retrieveBody($url));

        // An empty 2xx body.
        $this->fakeHttp('', WP_Http::OK);
        $this->assertFalse($this->remote->retrieveBody($url));
    }

    public function testRetrieveBodyReturnsFalseForATransportError(): void
    {
        remove_all_filters('pre_http_request');
        add_filter('pre_http_request', static fn(): WP_Error => new WP_Error('http_request_failed', 'timeout'));

        $this->assertFalse($this->remote->retrieveBody('https://example.com/timeout'));
    }

    public function testRequestsKeepTheirQueryStringUnescaped(): void
    {
        $urls = $this->routeHttp(static fn(): array => [WP_Http::OK, [], '{"ok":true}']);

        $this->remote->retrieveBody('https://example.com/wp-json/wp/v2/posts?per_page=1&page=2');
        $this->remote->wpRemoteHead('https://example.com/wp-json/wp/v2/posts?per_page=1&page=2');

        $this->assertSame([
            'GET https://example.com/wp-json/wp/v2/posts?per_page=1&page=2',
            'HEAD https://example.com/wp-json/wp/v2/posts?per_page=1&page=2',
        ], $urls->getArrayCopy(), 'A URL is sent as-is, not HTML-escaped (`&#038;`).');
    }

    public function testRetrieveRestTotalReadsTheTotalHeaderFromAHeadRequest(): void
    {
        $urls = $this->routeHttp(
            static fn(): array => [WP_Http::OK, [WpRemoteTestDouble::REST_HEADER_TOTAL => '42'], '']
        );

        $this->assertSame(42, $this->remote->retrieveRestTotal(self::COLLECTION, ['status' => 'publish']));
        $this->assertSame(
            ['HEAD ' . self::COLLECTION . '?status=publish&per_page=1&_fields=id'],
            $urls->getArrayCopy()
        );
    }

    public function testRetrieveRestTotalFallsBackToGet(): void
    {
        // A server/proxy that rejects HEAD.
        $urls = $this->routeHttp(static fn(string $method): array => $method === 'HEAD'
            ? [WP_Http::METHOD_NOT_ALLOWED, [], '']
            : [WP_Http::OK, [WpRemoteTestDouble::REST_HEADER_TOTAL => '7'], '[{"id":1}]']);

        $this->assertSame(7, $this->remote->retrieveRestTotal(self::COLLECTION));
        $this->assertSame([
            'HEAD ' . self::COLLECTION . '?per_page=1&_fields=id',
            'GET ' . self::COLLECTION . '?per_page=1&_fields=id',
        ], $urls->getArrayCopy());
    }

    public function testRetrieveRestTotalIsZeroWithoutAUsableHeader(): void
    {
        $this->routeHttp(static fn(): array => [WP_Http::OK, [], '[]']);
        $this->assertSame(0, $this->remote->retrieveRestTotal(self::COLLECTION));

        $this->routeHttp(static fn(): array => [WP_Http::NOT_FOUND, [WpRemoteTestDouble::REST_HEADER_TOTAL => '5'], '']);
        $this->assertSame(0, $this->remote->retrieveRestTotal(self::COLLECTION));

        $this->routeHttp(static fn(): array => [WP_Http::OK, [WpRemoteTestDouble::REST_HEADER_TOTAL => 'abc'], '']);
        $this->assertSame(0, $this->remote->retrieveRestTotal(self::COLLECTION));
    }

    public function testRetrieveRandomPostFetchesARandomPageWithinTheTotal(): void
    {
        $total = 5;
        $urls = $this->routeHttp(static function (string $method, string $url) use ($total): array {
            if ($method === 'HEAD') {
                return [WP_Http::OK, [WpRemoteTestDouble::REST_HEADER_TOTAL => (string)$total], ''];
            }
            parse_str((string)parse_url($url, PHP_URL_QUERY), $query);

            return [WP_Http::OK, [], sprintf('[{"id":%d,"page":%d}]', 100 + (int)$query['page'], $query['page'])];
        });

        $seen = [];
        for ($i = 0; $i < 25; $i++) {
            $post = $this->remote->retrieveRandomPost(self::COLLECTION, ['categories' => [3, 4]]);
            $this->assertIsObject($post);
            $this->assertGreaterThanOrEqual(1, $post->page);
            $this->assertLessThanOrEqual($total, $post->page);
            $this->assertSame(100 + $post->page, $post->id);
            $seen[$post->page] = true;
        }
        $this->assertGreaterThan(1, count($seen), 'Different pages are picked.');

        // The item request keeps the query args and asks for one item on the random page.
        $this->assertMatchesRegularExpression(
            '#^GET ' . preg_quote(self::COLLECTION, '#') .
            '\?categories%5B0%5D=3&categories%5B1%5D=4&per_page=1&page=[1-5]$#',
            $urls->getArrayCopy()[1]
        );
    }

    public function testRetrieveRandomPostReturnsFalse(): void
    {
        // An empty collection: no item request is made.
        $urls = $this->routeHttp(static fn(): array => [WP_Http::OK, [WpRemoteTestDouble::REST_HEADER_TOTAL => '0'], '']);
        $this->assertFalse($this->remote->retrieveRandomPost(self::COLLECTION));
        $this->assertCount(1, $urls);

        // The page went out of range between the count and the fetch (`rest_post_invalid_page_number`).
        $this->routeHttp(static fn(string $method): array => $method === 'HEAD'
            ? [WP_Http::OK, [WpRemoteTestDouble::REST_HEADER_TOTAL => '3'], '']
            : [WP_Http::BAD_REQUEST, [], '{"code":"rest_post_invalid_page_number"}']);
        $this->assertFalse($this->remote->retrieveRandomPost(self::COLLECTION));

        // An unexpected body.
        $this->routeHttp(static fn(string $method): array => $method === 'HEAD'
            ? [WP_Http::OK, [WpRemoteTestDouble::REST_HEADER_TOTAL => '3'], '']
            : [WP_Http::OK, [], '{"id":1}']);
        $this->assertFalse($this->remote->retrieveRandomPost(self::COLLECTION));
    }

    public function testFalsyRequestArgsAreKept(): void
    {
        $sent = $this->captureRequestArgs();

        $this->remote->wpRemoteGet('https://example.com/get', [
            'blocking' => false,
            'redirection' => 0,
            'sslverify' => false,
            'body' => '',
        ]);

        $this->assertFalse($sent['args']['blocking']);
        $this->assertSame(0, $sent['args']['redirection']);
        $this->assertFalse($sent['args']['sslverify']);
        $this->assertSame('', $sent['args']['body']);
        $this->assertSame(2, $sent['args']['timeout']);
    }

    public function testTimeoutFilters(): void
    {
        $sent = $this->captureRequestArgs();

        add_filter(WpRemoteTestDouble::FILTER_TIMEOUT, static fn(): int => 7);
        $this->remote->wpRemoteGet('https://example.com/get');
        remove_all_filters(WpRemoteTestDouble::FILTER_TIMEOUT);
        $this->assertSame(7, $sent['args']['timeout']);

        // The old (misspelled) name still works, and is reported as deprecated.
        $deprecated = [];
        add_filter('deprecated_hook_trigger_error', '__return_false');
        add_action('deprecated_hook_run', static function (string $hook) use (&$deprecated): void {
            $deprecated[] = $hook;
        });
        add_filter(WpRemoteTestDouble::FILTER_TIMEOUT_DEPRECATED, static fn(): int => 9);
        $this->remote->wpRemoteGet('https://example.com/get');
        remove_all_filters(WpRemoteTestDouble::FILTER_TIMEOUT_DEPRECATED);
        remove_all_filters('deprecated_hook_trigger_error');
        remove_all_actions('deprecated_hook_run');

        $this->assertSame(9, $sent['args']['timeout']);
        $this->assertSame([WpRemoteTestDouble::FILTER_TIMEOUT_DEPRECATED], $deprecated);
        $this->assertSame('thefrosty/wp_utilities/wp_remote_timeout', WpRemoteTestDouble::FILTER_TIMEOUT);
    }

    public function testRetrieveBodyCachedExpiresAfterADayByDefault(): void
    {
        $url = 'https://example.com/default-expiration-' . wp_generate_password(6, false);
        $this->fakeHttp('{"ok":true}');

        $before = time();
        $this->remote->retrieveBodyCached($url);
        $timeout = $this->remote->getTransientTimeout($this->remote->getTransientKey($url));

        $this->assertNotNull($timeout, 'The cached body expires (it used to be stored with no expiration).');
        $this->assertGreaterThanOrEqual($before + DAY_IN_SECONDS, $timeout);
        $this->assertLessThanOrEqual(time() + DAY_IN_SECONDS, $timeout);
    }

    /**
     * Capture the args of the last HTTP request (and answer it with an empty 200).
     * @return \ArrayObject<string, array> `['args' => …]`
     */
    private function captureRequestArgs(): \ArrayObject
    {
        $sent = new \ArrayObject();
        remove_all_filters('pre_http_request');
        add_filter('pre_http_request', static function ($pre, array $args) use ($sent): array {
            $sent['args'] = $args;

            return [
                'headers' => [],
                'body' => '',
                'response' => ['code' => WP_Http::OK, 'message' => ''],
                'cookies' => [],
                'filename' => null,
            ];
        }, 10, 2);

        return $sent;
    }

    /**
     * Answer HTTP requests with `$responder($method, $url)`, which returns `[code, headers, body]`.
     * @return \ArrayObject<int, string> The requests made, as "METHOD url".
     */
    private function routeHttp(callable $responder): \ArrayObject
    {
        $requests = new \ArrayObject();
        remove_all_filters('pre_http_request');
        add_filter(
            'pre_http_request',
            static function ($pre, array $args, string $url) use ($responder, $requests): array {
                $requests[] = $args['method'] . ' ' . $url;
                [$code, $headers, $body] = $responder($args['method'], $url);

                return [
                    'headers' => $headers,
                    'body' => $body,
                    'response' => ['code' => $code, 'message' => ''],
                    'cookies' => [],
                    'filename' => null,
                ];
            },
            10,
            3
        );

        return $requests;
    }

    private function fakeHttp(string $body, int $code = WP_Http::OK): void
    {
        remove_all_filters('pre_http_request');
        add_filter('pre_http_request', static function () use ($body, $code): array|WP_Error {
            return [
                'headers' => [],
                'body' => $body,
                'response' => ['code' => $code, 'message' => ''],
                'cookies' => [],
                'filename' => null,
            ];
        });
    }
}

/**
 * Class WpRemoteTestDouble
 * Uses the trait, so its constants can be read (`WpRemoteTestDouble::REST_HEADER_TOTAL`).
 * @package TheFrosty\WpUtilities\Tests\Api
 */
class WpRemoteTestDouble
{
    use WpRemote;
}
