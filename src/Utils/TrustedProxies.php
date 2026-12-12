<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Utils;

use function apply_filters;
use function array_filter;
use function array_values;
use function is_string;

/**
 * Class TrustedProxies
 * The proxies (e.g. a load balancer) whose forwarded-for header `getIpAddress()` trusts.
 * @see \TheFrosty\WpUtilities\getIpAddress()
 * @package TheFrosty\WpUtilities\Utils
 */
final class TrustedProxies
{

    /**
     * Filter: the trusted proxies, as IPs or CIDR ranges. Default none.
     */
    public const string FILTER_PROXIES = 'thefrosty/wp_utilities/trusted_proxies';

    /**
     * Filter: the `$_SERVER` key of the header a trusted proxy sets to the client's IP.
     * Default `self::SERVER_FORWARDED_FOR`.
     */
    public const string FILTER_HEADER = 'thefrosty/wp_utilities/trusted_proxy_header';

    /**
     * The `$_SERVER` key of the address that connected to the server.
     */
    public const string SERVER_REMOTE_ADDR = 'REMOTE_ADDR';

    /**
     * The `$_SERVER` key of the `X-Forwarded-For` header.
     */
    public const string SERVER_FORWARDED_FOR = 'HTTP_X_FORWARDED_FOR';

    /**
     * Get the (filtered) trusted proxies.
     * @return string[]
     */
    public static function getProxies(): array
    {
        return self::sanitize((array)apply_filters(self::FILTER_PROXIES, []));
    }

    /**
     * Get the (filtered) `$_SERVER` key of the forwarded-for header.
     * @return string
     */
    public static function getHeader(): string
    {
        $header = apply_filters(self::FILTER_HEADER, self::SERVER_FORWARDED_FOR);

        return is_string($header) && $header !== '' ? $header : self::SERVER_FORWARDED_FOR;
    }

    /**
     * Keep the non-empty strings (IPs or CIDR ranges) of a list of proxies.
     * @param array $proxies
     * @return string[]
     */
    public static function sanitize(array $proxies): array
    {
        return array_values(array_filter(
            $proxies,
            static fn(mixed $proxy): bool => is_string($proxy) && $proxy !== ''
        ));
    }
}
