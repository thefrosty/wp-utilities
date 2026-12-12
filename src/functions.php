<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities;

use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use TheFrosty\WpUtilities\Exceptions\TerminationException;
use TheFrosty\WpUtilities\Utils\Cloudflare;
use TheFrosty\WpUtilities\Utils\TrustedProxies;
use function _deprecated_function;
use function array_filter;
use function array_map;
use function array_merge;
use function array_reverse;
use function defined;
use function explode;
use function filter_var;
use function is_array;
use function is_callable;
use function is_string;
use function str_contains;
use function trim;
use function wp_enqueue_script;
use function wp_register_script;
use const FILTER_VALIDATE_BOOLEAN;
use const FILTER_VALIDATE_IP;
use const PHP_SAPI;

const CIPHER = 'AES-256-CBC';
const ENCRYPTION_KEY_OPTION = '_wp_utilities_encryption_key';

/**
 * Exit or throw an exception.
 * @param bool|callable|null $throw Should an exception be thrown? A callable decides (its return value is read as a
 *  boolean); null throws only under PHPUnit.
 * @param string $message The Throwable message.
 * @param string|int $status The exit status.
 * @param array|null $args Arguments for the `$throw` callable (null for none).
 * @return never
 * @throws TerminationException
 */
function exitOrThrow(
    bool|callable|null $throw = null,
    string $message = '',
    string|int $status = 0,
    ?array $args = null
): never {
    $throw ??= isPhpunit();
    if ($throw === true || (is_callable($throw) && filter_var($throw(...($args ?? [])), FILTER_VALIDATE_BOOLEAN))) {
        throw new TerminationException($message);
    }

    exit($status);
}

/**
 * Get the client's IP.
 * Uses `REMOTE_ADDR`, which can't be spoofed by the client, with two exceptions:
 * - Cloudflare: when `REMOTE_ADDR` is one of Cloudflare's edge ranges, the `CF-Connecting-IP` header (set by
 *   Cloudflare) is used. Disable with the `thefrosty/wp_utilities/trust_cloudflare` filter; the ranges can be
 *   changed with `thefrosty/wp_utilities/cloudflare_ip_ranges`. See `Utils\Cloudflare`.
 * - Trusted proxies: proxy headers (`X-Forwarded-For` by default) are read when `REMOTE_ADDR` is a trusted proxy,
 *   configured via the `thefrosty/wp_utilities/trusted_proxies` filter (IPs or CIDR ranges, e.g. your load
 *   balancer). The header can be changed with the `thefrosty/wp_utilities/trusted_proxy_header` filter (see
 *   `Utils\TrustedProxies`). When
 *   Cloudflare is trusted, its ranges are skipped as proxy hops too (Cloudflare in front of a load balancer).
 * @param Request|null $request
 * @param string[]|null $trusted_proxies Optional trusted proxies, overrides the filter.
 * @return string|null
 */
function getIpAddress(?Request $request = null, ?array $trusted_proxies = null): ?string
{
    $request = getRequest($request);

    $ip = $request->server->get(TrustedProxies::SERVER_REMOTE_ADDR);
    $trusted_proxies = $trusted_proxies === null ?
        TrustedProxies::getProxies() :
        TrustedProxies::sanitize($trusted_proxies);
    $trust_cloudflare = Cloudflare::isTrusted();
    if ($trust_cloudflare && is_string($ip) && Cloudflare::isCloudflareIp($ip)) {
        // Cloudflare connected directly: it sets (and overwrites any client value of) `CF-Connecting-IP`.
        $connecting_ip = $request->server->get(Cloudflare::HEADER_CONNECTING_IP);
        if (is_string($connecting_ip) && filter_var($connecting_ip, FILTER_VALIDATE_IP)) {
            $ip = $connecting_ip;
        }
    } elseif (is_string($ip) && $trusted_proxies !== [] && IpUtils::checkIp($ip, $trusted_proxies)) {
        if ($trust_cloudflare) {
            $trusted_proxies = array_merge($trusted_proxies, Cloudflare::getIpRanges());
        }
        $forwarded = (string)$request->server->get(TrustedProxies::getHeader(), '');
        $hops = array_reverse(array_filter(array_map(trim(...), explode(',', $forwarded))));
        // Walk from the closest hop: the client is the first address that isn't one of our proxies.
        foreach ($hops as $hop) {
            if (!filter_var($hop, FILTER_VALIDATE_IP)) {
                break; // Malformed chain, keep the last trusted address.
            }

            $ip = $hop;
            if (!IpUtils::checkIp($hop, $trusted_proxies)) {
                break;
            }
        }
    }

    return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
}

/**
 * Get the current HTTP Request.
 * @param Request|null $request
 * @return Request
 */
function getRequest(?Request $request = null): Request
{
    return $request ?? Request::createFromGlobals();
}

/**
 * Is the current request PHPUnit (in the CLI)?
 * Without a `$request`, PHPUnit's own constants (`PHPUNIT_COMPOSER_INSTALL`, or `__PHPUNIT_PHAR__` for the PHAR)
 * answer first, which also covers runners that don't name the process "phpunit" (e.g. ParaTest). Otherwise, the
 * request's `argv[0]` must contain "phpunit".
 * @param Request|null $request
 * @return bool
 * @access private
 */
function isPhpunit(?Request $request = null): bool
{
    if (PHP_SAPI !== 'cli') {
        return false;
    }

    if ($request === null && (defined('PHPUNIT_COMPOSER_INSTALL') || defined('__PHPUNIT_PHAR__'))) {
        return true;
    }

    $argv = getRequest($request)->server->get('argv');

    return is_array($argv) && is_string($argv[0] ?? null) && str_contains($argv[0], 'phpunit');
}

/**
 * Registers a script.
 * @deprecated 4.6.0 Use wp_register_script(): since WordPress 6.3 it accepts `$args` as an array or a bool
 *  (in footer) itself, and wp-utilities requires WordPress 6.9+.
 * @param string $handle Name of the script. Should be unique.
 * @param string|false $src Full URL of the script, or path of the script relative to the WordPress root directory.
 * @param string[] $deps Registered script handles this script depends on.
 * @param string|bool|int|null $ver Script version, see wp_register_script().
 * @param array|bool $args Loading strategy args, or whether to print the script in the footer.
 * @return bool Whether the script has been registered.
 */
function wpRegisterScript(
    string $handle,
    string|false $src,
    array $deps = [],
    mixed $ver = false,
    bool|array $args = []
): bool {
    _deprecated_function(__FUNCTION__, '4.6.0', 'wp_register_script()');

    return wp_register_script($handle, $src, $deps, $ver, $args);
}

/**
 * Enqueues a script.
 * @deprecated 4.6.0 Use wp_enqueue_script(): since WordPress 6.3 it accepts `$args` as an array or a bool
 *  (in footer) itself, and wp-utilities requires WordPress 6.9+.
 * @param string $handle Name of the script. Should be unique.
 * @param string|false $src Full URL of the script, or path of the script relative to the WordPress root directory.
 * @param string[] $deps Registered script handles this script depends on.
 * @param string|bool|int|null $ver Script version, see wp_enqueue_script().
 * @param array|bool $args Loading strategy args, or whether to print the script in the footer.
 */
function wpEnqueueScript(
    string $handle,
    string|false $src = '',
    array $deps = [],
    mixed $ver = false,
    bool|array $args = []
): void {
    _deprecated_function(__FUNCTION__, '4.6.0', 'wp_enqueue_script()');

    wp_enqueue_script($handle, $src, $deps, $ver, $args);
}
