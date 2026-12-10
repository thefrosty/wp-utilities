<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Api;

use TheFrosty\WpUtilities\Plugin\Plugin;
use WP_Error;
use WP_Http;
use function add_query_arg;
use function apply_filters;
use function apply_filters_deprecated;
use function array_merge;
use function esc_attr;
use function esc_url_raw;
use function get_bloginfo;
use function in_array;
use function is_array;
use function is_numeric;
use function is_object;
use function json_decode;
use function max;
use function random_int;
use function sprintf;
use function strtolower;
use function ucfirst;
use function urlencode_deep;
use function wp_remote_get;
use function wp_remote_head;
use function wp_remote_post;
use function wp_remote_retrieve_body;
use function wp_remote_retrieve_header;
use function wp_remote_retrieve_response_code;
use const DAY_IN_SECONDS;

/**
 * Trait WpRemote
 * @package TheFrosty\WpUtilities\Api
 */
trait WpRemote
{

    use TransientsTrait;

    /**
     * The REST API response header with the collection's total number of items (lowercase, as WP_Http stores it).
     */
    public const string REST_HEADER_TOTAL = 'x-wp-total';

    /**
     * REST API collection query parameters.
     */
    public const string REST_PARAM_FIELDS = '_fields';
    public const string REST_PARAM_PAGE = 'page';
    public const string REST_PARAM_PER_PAGE = 'per_page';

    /**
     * Filter: the request timeout in seconds. Default 2.
     */
    public const string FILTER_TIMEOUT = Plugin::TAG . '/wp_remote_timeout';

    /**
     * The timeout filter's previous (misspelled) name, still applied for back-compat.
     * @deprecated 4.4.1 Use FILTER_TIMEOUT.
     */
    public const string FILTER_TIMEOUT_DEPRECATED = Plugin::TAG . 'wp_remote_timeout';

    /**
     * Get the remote GET request body.
     * @param string $url The URL to make a remote request too.
     * @param array $args Additional request args.
     * @param string $method The method type (supports GET & POST only).
     * @return mixed
     */
    public function retrieveBody(string $url, array $args = [], string $method = 'GET'): mixed
    {
        if (!in_array($method, ['GET', 'POST'], strict: true)) {
            return false;
        }

        $function = sprintf('wpRemote%1$s', ucfirst(strtolower($method)));
        $response = $this->$function(esc_url_raw($url), $this->buildRequestArgs($args));

        // Only successful (2xx) responses: an error body (e.g. a REST API 404 `{"code": "rest_no_route", …}`)
        // must not be returned as data, nor cached by `retrieveBodyCached()`.
        $code = (int)wp_remote_retrieve_response_code($response);
        if ($code < WP_Http::OK || $code >= WP_Http::MULTIPLE_CHOICES) {
            return false;
        }

        $body = wp_remote_retrieve_body($response);
        if ($body === '') {
            return false;
        }

        return json_decode($body) ?? false;
    }

    /**
     * Get the remote GET request body cached.
     * @param string $url
     * @param int|null $expiration Seconds until the cached body expires. Default (null) `DAY_IN_SECONDS`; 0 never
     *  expires.
     * @param string|null $user_agent
     * @param string|null $version
     * @return false|mixed
     */
    public function retrieveBodyCached(
        string $url,
        ?int $expiration = null,
        ?string $user_agent = null,
        ?string $version = null
    ): mixed {
        $transient = $this->getTransientKey($url);
        $body = $this->getTransient($transient);
        if (empty($body)) {
            if ($user_agent !== null) {
                $args = [
                    'user-agent' => esc_attr(
                        sprintf(
                            '%s/%s; %s',
                            $user_agent,
                            $version ?? $GLOBALS['wp_version'], // phpcs:ignore
                            get_bloginfo('url')
                        )
                    ),
                ];
            }

            $body = $this->retrieveBody($url, $args ?? []);
            if (!empty($body)) {
                $this->setTransient($transient, $body, $expiration ?? DAY_IN_SECONDS);
            }

            return $body;
        }

        return $body;
    }

    /**
     * Get a random item (e.g. a post) from a REST API collection, in three requests:
     * 1. the collection's total (`X-WP-Total`) from a lightweight request, see `retrieveRestTotal()`;
     * 2. a random page number between 1 and the total;
     * 3. that page with one item per page.
     *
     * ```php
     * $post = $this->retrieveRandomPost('https://example.com/wp-json/wp/v2/posts');
     * $book = $this->retrieveRandomPost(rest_url('wp/v2/books'), ['genre' => 3, '_fields' => 'id,link,title']);
     * ```
     * @param string $collection_url The collection endpoint, e.g. `https://example.com/wp-json/wp/v2/posts`. The
     *  route uses the post type's `rest_base`, which can differ from its name.
     * @param array $query Collection query args (e.g. `status`, `categories`, `search`, `_fields`) used for both the
     *  count and the item, so the random page is picked from the same set. `page` and `per_page` are set here.
     * @param array $args Additional request args.
     * @return object|false The item, or false when the collection is empty or a request fails (including when items
     *  were removed between the count and the fetch, making the page out of range).
     */
    public function retrieveRandomPost(string $collection_url, array $query = [], array $args = []): object|false
    {
        $total = $this->retrieveRestTotal($collection_url, $query, $args);
        if ($total < 1) {
            return false;
        }

        $url = add_query_arg(
            array_merge(urlencode_deep($query), [
                self::REST_PARAM_PER_PAGE => 1,
                self::REST_PARAM_PAGE => random_int(1, $total),
            ]),
            $collection_url
        );
        $items = $this->retrieveBody($url, $args);

        return is_array($items) && isset($items[0]) && is_object($items[0]) ? $items[0] : false;
    }

    /**
     * Get the total number of items in a REST API collection from its `X-WP-Total` header, requesting one item with
     * only its `id`. Tries a HEAD request first and falls back to GET, for servers or proxies that don't allow HEAD.
     * @param string $collection_url The collection endpoint, e.g. `https://example.com/wp-json/wp/v2/posts`.
     * @param array $query Collection query args (e.g. `status`, `categories`).
     * @param array $args Additional request args.
     * @return int The total, or 0 when it can't be determined.
     */
    public function retrieveRestTotal(string $collection_url, array $query = [], array $args = []): int
    {
        $url = add_query_arg(
            array_merge(urlencode_deep($query), [
                self::REST_PARAM_PER_PAGE => 1,
                self::REST_PARAM_FIELDS => 'id',
            ]),
            $collection_url
        );

        foreach ([$this->wpRemoteHead(...), $this->wpRemoteGet(...)] as $request) {
            $response = $request($url, $args);
            $code = (int)wp_remote_retrieve_response_code($response);
            $total = wp_remote_retrieve_header($response, self::REST_HEADER_TOTAL);
            if ($code >= WP_Http::OK && $code < WP_Http::MULTIPLE_CHOICES && is_numeric($total)) {
                return max(0, (int)$total);
            }
        }

        return 0;
    }

    /**
     * Return a remote HEAD request.
     * @param string $url
     * @param array $args
     * @return array|WP_Error
     */
    public function wpRemoteHead(string $url, array $args = []): WP_Error|array
    {
        return wp_remote_head(esc_url_raw($url), $this->buildRequestArgs($args));
    }

    /**
     * Return a remote GET request.
     * @param string $url
     * @param array $args
     * @return array|WP_Error
     */
    public function wpRemoteGet(string $url, array $args = []): WP_Error|array
    {
        return wp_remote_get(esc_url_raw($url), $this->buildRequestArgs($args));
    }

    /**
     * Return a remote POST request.
     * @param string $url
     * @param array $args
     * @return array|WP_Error
     */
    public function wpRemotePost(string $url, array $args = []): WP_Error|array
    {
        return wp_remote_post(esc_url_raw($url), $this->buildRequestArgs($args));
    }

    /**
     * Build Request args.
     * @param array $args
     * @return array
     */
    private function buildRequestArgs(array $args): array
    {
        $defaults = [
            'timeout' => apply_filters_deprecated(
                self::FILTER_TIMEOUT_DEPRECATED,
                [apply_filters(self::FILTER_TIMEOUT, 2)],
                '4.4.1',
                self::FILTER_TIMEOUT
            ),
        ];

        // Keep falsy args: `blocking => false`, `redirection => 0`, `sslverify => false`, `body => ''` are meaningful.
        return array_merge($defaults, $args);
    }
}
