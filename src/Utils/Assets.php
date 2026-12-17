<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Utils;

use Composer\InstalledVersions;
use TheFrosty\WpUtilities\Plugin\Plugin;
use function apply_filters;
use function is_string;
use function preg_match;
use function sprintf;
use function trailingslashit;

/**
 * Class Assets
 * The URL of this package's `assets/js/` directory, for the classes that load its scripts and script modules. It
 * defaults to jsDelivr, pinned to the installed version, so the files don't have to be copied into a plugin or theme.
 * @package TheFrosty\WpUtilities\Utils
 */
final class Assets
{

    /**
     * The jsDelivr URL of this package's `assets/js/` directory, for a version (tag without the "v", or a commit).
     */
    public const string CDN_URL = 'https://cdn.jsdelivr.net/gh/thefrosty/wp-utilities@%s/assets/js/';

    /**
     * The package name, for its installed version.
     */
    public const string PACKAGE = 'thefrosty/wp-utilities';

    /**
     * Filters the `assets/js/` URL, e.g. to serve the files from the site instead of jsDelivr.
     */
    public const string TAG_FILTER_URL = Plugin::TAG . '/assets_url';

    /**
     * The version used when the installed version can't be read: the latest 4.x.
     */
    private const string VERSION_FALLBACK = '4';

    /**
     * A tagged version, with or without a leading "v".
     */
    private const string PATTERN_TAG = '/^v?(?P<version>\d+\.\d+\.\d+)$/';

    /**
     * A full or short commit hash.
     */
    private const string PATTERN_COMMIT = '/^[0-9a-f]{7,40}$/';

    /**
     * The URL of this package's `assets/js/` directory, with a trailing slash. Defaults to jsDelivr, pinned to the
     * installed version. Filter it (`TAG_FILTER_URL`) to serve the assets from the site instead.
     * @return string
     */
    public static function getUrl(): string
    {
        $default = sprintf(self::CDN_URL, self::getVersion());
        $url = apply_filters(self::TAG_FILTER_URL, $default);

        return trailingslashit(is_string($url) && $url !== '' ? $url : $default);
    }

    /**
     * The installed version of this package, for the asset URL (see `resolveVersion()`).
     * @return string
     */
    public static function getVersion(): string
    {
        $installed = InstalledVersions::isInstalled(self::PACKAGE);

        return self::resolveVersion(
            $installed ? InstalledVersions::getPrettyVersion(self::PACKAGE) : null,
            $installed ? InstalledVersions::getReference(self::PACKAGE) : null
        );
    }

    /**
     * The asset version for an installed version: "4.5.2" for a tag ("v4.5.2" or "4.5.2"), the commit for anything
     * else (e.g. a branch), or "4" when neither is known.
     * @param string|null $prettyVersion Composer's pretty version.
     * @param string|null $reference The installed commit.
     * @return string
     */
    public static function resolveVersion(?string $prettyVersion, ?string $reference): string
    {
        if ($prettyVersion !== null && preg_match(self::PATTERN_TAG, $prettyVersion, $matches) === 1) {
            return $matches['version'];
        }

        return $reference !== null && preg_match(self::PATTERN_COMMIT, $reference) === 1 ?
            $reference : self::VERSION_FALLBACK;
    }
}
