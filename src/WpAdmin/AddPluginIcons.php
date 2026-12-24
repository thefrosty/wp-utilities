<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\WpAdmin;

use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use function array_flip;
use function array_intersect_key;
use function array_key_exists;
use function array_merge;
use function is_object;

/**
 * Class AddPluginIcon
 * Adds the plugin's icons wherever WordPress shows plugin icons: plugin data, the plugin information API and update
 * rows. Plugins using `GitHubUpdateChecker` don't need it when their icons are in a folder named `assets/`: the update
 * checker finds those by itself.
 * @package TheFrosty\WpUtilities\WpAdmin
 */
class AddPluginIcons extends AbstractHookProvider
{

    /** Icon key for the 128x128 image. */
    final public const string ICON_1X = '1x';

    /** Icon key for the 256x256 image. */
    final public const string ICON_2X = '2x';

    /** Icon key for the SVG image. */
    final public const string ICON_SVG = 'svg';

    /** The `plugins_api` action that requests a plugin's details. */
    final public const string PLUGINS_API_ACTION = 'plugin_information';

    /** Plugin data key that holds the icons. */
    final public const string PLUGIN_DATA_ICONS = 'icons';

    /** Update transient groups that can hold the plugin's row. */
    final public const array UPDATE_GROUPS = ['response', 'no_update'];

    /**
     * AddPluginIcon constructor.
     * @param array<string, string> $icons
     */
    public function __construct(
        /**
         * Icon URLs keyed by size. Often using `plugin_dir_url`.
         * @ref https://developer.wordpress.org/plugins/wordpress-org/plugin-assets/
         * Example: [
         *  'svg' => '<url>/icon.svg',
         *  '1x' => '<url>/icon-128x128.png|jpg',
         *  '2x' => '<url>/icon-256x256.png|jpg'
         * ]
         */
        private readonly array $icons
    ) {
    }

    /**
     * Add class hooks
     */
    public function addHooks(): void
    {
        if (empty($this->getIcons())) {
            return;
        }

        $this->addFilter('all_plugins', [$this, 'filterAllPlugins']);
        // After the update checker builds its plugin information (priority 20).
        $this->addFilter('plugins_api', [$this, 'filterPluginsApi'], 30, 3);
        // After the update checker injects its update (priority 10).
        $this->addFilter('site_transient_update_plugins', [$this, 'filterUpdatePlugins'], 20);
    }

    /**
     * Add the icons to the plugin's data.
     * @link https://gist.github.com/robincornett/1fe6045b1acc64a329460e5c6023853e
     * @param array<string, mixed> $plugins
     * @return array
     */
    protected function filterAllPlugins(array $plugins): array
    {
        $basename = $this->getPlugin()->getBasename();

        if (array_key_exists($basename, $plugins)) {
            $plugins[$basename][self::PLUGIN_DATA_ICONS] = $this->mergeIcons(
                $plugins[$basename][self::PLUGIN_DATA_ICONS] ?? []
            );
        }

        return $plugins;
    }

    /**
     * Add the icons to the plugin's information.
     * @param mixed $result The result object, array or false.
     * @param mixed $action The type of information being requested.
     * @param mixed $args Plugin API arguments.
     * @return mixed
     */
    protected function filterPluginsApi(mixed $result, mixed $action, mixed $args): mixed
    {
        if (
            $action !== self::PLUGINS_API_ACTION ||
            !is_object($result) ||
            ($args->slug ?? '') !== $this->getPlugin()->getSlug()
        ) {
            return $result;
        }

        $result->{self::PLUGIN_DATA_ICONS} = $this->mergeIcons($result->{self::PLUGIN_DATA_ICONS} ?? []);

        return $result;
    }

    /**
     * Add the icons to the plugin's row in the plugin update transient.
     * @param mixed $transient Value of the `update_plugins` site transient.
     * @return mixed
     */
    protected function filterUpdatePlugins(mixed $transient): mixed
    {
        if (!is_object($transient)) {
            return $transient;
        }

        $basename = $this->getPlugin()->getBasename();

        foreach (self::UPDATE_GROUPS as $group) {
            $item = $transient->{$group}[$basename] ?? null;

            if (is_object($item)) {
                $item->{self::PLUGIN_DATA_ICONS} = $this->mergeIcons($item->{self::PLUGIN_DATA_ICONS} ?? []);
            }
        }

        return $transient;
    }

    /**
     * The configured icons, limited to the sizes WordPress supports.
     * @return array<string, string>
     */
    private function getIcons(): array
    {
        return array_intersect_key($this->icons, array_flip([self::ICON_SVG, self::ICON_1X, self::ICON_2X]));
    }

    /**
     * Merge the icons into an existing icons array. The configured icons win.
     * @param mixed $icons Existing icons.
     * @return array<string, string>
     */
    private function mergeIcons(mixed $icons): array
    {
        return array_merge((array)$icons, $this->getIcons());
    }
}
