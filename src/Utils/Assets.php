<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Utils;

use Composer\InstalledVersions;
use TheFrosty\WpUtilities\Plugin\Plugin;
use function apply_filters;
use function defined;
use function is_string;
use function preg_match;
use function sprintf;
use function str_starts_with;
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
     * The suffix of a minified file. jsDelivr minifies any `.js` file requested as `.min.js`.
     */
    public const string SUFFIX_MIN = '.min';

    /**
     * The extension of the script files.
     */
    public const string EXTENSION_JS = '.js';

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
     * The URL of a script in `assets/js/`, without its extension, e.g. `hotwire` → `…/hotwire.min.js`.
     * The minified file is only used from jsDelivr (which minifies on request) with `SCRIPT_DEBUG` off: the package
     * only ships unminified files, so a filtered URL, e.g. to the site's copy, gets `hotwire.js`.
     * @param string $file The file's path in `assets/js/`, without `.js`, e.g. `utilities/functions`.
     * @param string|null $baseUrl The `assets/js/` URL. Defaults to `getUrl()`.
     * @return string
     */
    public static function getFileUrl(string $file, ?string $baseUrl = null): string
    {
        $baseUrl ??= self::getUrl();

        return $baseUrl . $file . self::getMinSuffix($baseUrl) . self::EXTENSION_JS;
    }

    /**
     * The suffix for a script at an `assets/js/` URL: `.min` for jsDelivr with `SCRIPT_DEBUG` off, else nothing.
     * @param string $baseUrl The `assets/js/` URL.
     * @return string
     */
    public static function getMinSuffix(string $baseUrl): string
    {
        $scriptDebug = defined('SCRIPT_DEBUG') && SCRIPT_DEBUG;
        $cdn = str_starts_with($baseUrl, sprintf(self::CDN_URL, self::getVersion()));

        return $cdn && !$scriptDebug ? self::SUFFIX_MIN : '';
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
