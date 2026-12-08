<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Utils;

use TheFrosty\WpUtilities\Plugin\PluginInterface;
use function is_readable;
use function trailingslashit;

/**
 * Class Composer
 * How a plugin was installed: with Composer (`composer require vendor/plugin`), or from a release zip (WordPress.org,
 * GitHub) that bundles its dependencies.
 *
 * Release zips ship their own `vendor/autoload.php`. A Composer package excludes `/vendor` (`/vendor export-ignore`
 * in `.gitattributes`), so the site's own Composer autoloader loads its dependencies instead. Use it to turn off
 * WordPress.org updates for Composer installs, since Composer updates them:
 *
 * ```php
 * $isComposerInstall = Composer::isComposerInstall($plugin);
 * $plugin
 *     ->addIfCondition(DisablePluginUpdateCheck::class, $isComposerInstall)
 *     ->addIfCondition(DisablePluginAutoUpdates::class, $isComposerInstall);
 * ```
 * @package TheFrosty\WpUtilities\Utils
 */
final class Composer
{

    /**
     * The autoloader a release zip bundles, relative to the plugin's directory.
     */
    public const string BUNDLED_AUTOLOADER = 'vendor/autoload.php';

    /**
     * Whether the plugin was installed with Composer rather than from a release zip: true when its directory has no
     * readable bundled autoloader (`vendor/autoload.php`).
     * @param PluginInterface|string $plugin The plugin, or its directory.
     * @return bool
     */
    public static function isComposerInstall(PluginInterface|string $plugin): bool
    {
        $directory = $plugin instanceof PluginInterface ? $plugin->getDirectory() : $plugin;

        return !is_readable(trailingslashit($directory) . self::BUNDLED_AUTOLOADER);
    }
}
