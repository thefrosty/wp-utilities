<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Api\Router\Hotwire;

use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use TheFrosty\WpUtilities\Plugin\Plugin;
use TheFrosty\WpUtilities\WpAdmin\RestrictManagePosts;
use function apply_filters;
use function defined;
use function sprintf;
use function wp_enqueue_script_module;
use function wp_register_script_module;

/**
 * Class HotwireAssets
 * Loads Turbo (https://turbo.hotwired.dev/) on the front end as a script module, with Turbo Drive off unless you turn
 * it on, and registers Stimulus (https://stimulus.hotwired.dev/) for your own modules to import.
 * Turbo Frames and Streams work with Drive off. Drive (every link and form as a fetch) breaks the many plugins and
 * themes that expect full page loads, so it's opt-in.
 * @package TheFrosty\WpUtilities\Api\Router\Hotwire
 */
class HotwireAssets extends AbstractHookProvider
{

    /**
     * This package's module: imports Turbo and applies the Drive setting.
     */
    public const string MODULE = '@thefrosty/wp-utilities/hotwire';

    /**
     * Turbo's module id, for `import * as Turbo from '@hotwired/turbo'`.
     */
    public const string MODULE_TURBO = '@hotwired/turbo';

    /**
     * Stimulus' module id, for `import { Application, Controller } from '@hotwired/stimulus'`. It's only in the import
     * map when an enqueued module depends on it.
     */
    public const string MODULE_STIMULUS = '@hotwired/stimulus';

    public const string TURBO_VERSION = '8.0.23';
    public const string STIMULUS_VERSION = '3.2.2';

    /**
     * Turbo's ES module on jsDelivr, for a version and the minified suffix.
     */
    public const string TURBO_CDN_URL = 'https://cdn.jsdelivr.net/npm/@hotwired/turbo@%s/dist/turbo.es2017-esm%s.js';

    /**
     * Stimulus' ES module on jsDelivr, for a version and the minified suffix.
     */
    public const string STIMULUS_CDN_URL = 'https://cdn.jsdelivr.net/npm/@hotwired/stimulus@%s/dist/stimulus%s.js';

    /**
     * Filters whether to load Turbo on the current request (default true).
     */
    public const string TAG_FILTER_ENQUEUE = Plugin::TAG . '/hotwire/enqueue';

    /**
     * Filters whether Turbo Drive is on for the current request (default: the constructor's $drive).
     */
    public const string TAG_FILTER_DRIVE = Plugin::TAG . '/hotwire/drive';

    /**
     * The key of the Drive setting in the module's data.
     */
    public const string DATA_DRIVE = 'drive';

    /**
     * The minified file suffix, dropped when `SCRIPT_DEBUG` is on.
     */
    private const string SUFFIX_MIN = '.min';

    /**
     * WordPress' filter for a script module's data, for the module id.
     */
    private const string FILTER_MODULE_DATA = 'script_module_data_%s';

    /**
     * The `assets/js/` file of this package's module, for the minified suffix.
     */
    private const string MODULE_FILE = 'hotwire%s.js';

    /**
     * HotwireAssets constructor.
     * @param bool $drive Whether Turbo Drive is on (default off). Filter it per request with `TAG_FILTER_DRIVE`.
     */
    public function __construct(private readonly bool $drive = false)
    {
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('wp_enqueue_scripts', [$this, 'enqueueScripts']);
        $this->addFilter(sprintf(self::FILTER_MODULE_DATA, self::MODULE), [$this, 'addModuleData']);
    }

    /**
     * Register Turbo, Stimulus and this package's module, and enqueue the module (which imports Turbo).
     */
    protected function enqueueScripts(): void
    {
        $min = defined('SCRIPT_DEBUG') && SCRIPT_DEBUG ? '' : self::SUFFIX_MIN;

        // The URLs are pinned to a version, so no `?ver=`.
        wp_register_script_module(
            self::MODULE_TURBO,
            sprintf(self::TURBO_CDN_URL, self::TURBO_VERSION, $min),
            version: null
        );
        wp_register_script_module(
            self::MODULE_STIMULUS,
            sprintf(self::STIMULUS_CDN_URL, self::STIMULUS_VERSION, $min),
            version: null
        );
        wp_register_script_module(
            self::MODULE,
            RestrictManagePosts::getAssetsUrl() . sprintf(self::MODULE_FILE, $min),
            [self::MODULE_TURBO],
            null
        );

        if (apply_filters(self::TAG_FILTER_ENQUEUE, true) !== true) {
            return;
        }

        wp_enqueue_script_module(self::MODULE);
    }

    /**
     * Pass the Drive setting to the module.
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function addModuleData(array $data): array
    {
        $data[self::DATA_DRIVE] = apply_filters(self::TAG_FILTER_DRIVE, $this->drive) === true;

        return $data;
    }
}
