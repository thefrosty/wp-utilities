<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\WpAdmin;

use Composer\InstalledVersions;
use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestInterface;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestTrait;
use TheFrosty\WpUtilities\WpAdmin\Models\OptionValueLabel;
use WP_Query;
use function apply_filters;
use function array_pad;
use function defined;
use function esc_html__;
use function explode;
use function in_array;
use function is_admin;
use function is_array;
use function is_numeric;
use function is_string;
use function preg_match;
use function sanitize_text_field;
use function sprintf;
use function str_starts_with;
use function strlen;
use function strtoupper;
use function substr;
use function trailingslashit;
use function wp_add_inline_style;
use function wp_enqueue_script;
use function wp_enqueue_script_module;
use function wp_enqueue_style;
use function wp_register_script;
use function wp_register_script_module;
use function wp_register_style;
use function wp_script_is;
use function wp_style_is;
use const SCRIPT_DEBUG;

/**
 * Class RestrictManagePosts
 * @package TheFrosty\WpUtilities\WpAdmin
 */
class RestrictManagePosts extends AbstractHookProvider implements HttpFoundationRequestInterface, RestrictPostsInterface
{

    use FormElementsTrait;
    use HttpFoundationRequestTrait;

    /**
     * The jsDelivr URL of this package's `assets/js/` directory, for a version (tag without the "v", or a commit).
     */
    public const string ASSETS_CDN_URL = 'https://cdn.jsdelivr.net/gh/thefrosty/wp-utilities@%s/assets/js/';

    /**
     * The package name, for its installed version.
     */
    public const string PACKAGE = 'thefrosty/wp-utilities';

    /**
     * The jsDelivr URL of Tom Select's `dist/` directory, for a version.
     */
    public const string TOM_SELECT_CDN_URL = 'https://cdn.jsdelivr.net/npm/tom-select@%s/dist/';

    /**
     * CSS added to Tom Select's style so the enhanced selects sit in the posts list's filter row like core's selects.
     * Tom Select's wrapper is a block-level flex box (36px tall), while `.tablenav` selects float left at 32px with a
     * 12.5rem max width, so without this each enhanced select drops to its own line. The script pins each wrapper's
     * width to its select's.
     */
    public const string TOM_SELECT_INLINE_STYLE = <<<'CSS'
.tablenav .actions .ts-wrapper {
    float: left;
    min-height: 0;
    max-width: 12.5rem;
    margin-right: 6px;
}
.tablenav .actions .ts-wrapper.single .ts-control {
    --ts-pr-caret: 24px;
    flex-wrap: nowrap;
    align-items: center;
    height: 32px;
    min-height: 32px;
    padding-top: 0;
    padding-bottom: 0;
    padding-inline-start: 8px;
    overflow: hidden;
    border-color: #8c8f94;
    border-radius: 4px;
    background: #fff;
    box-shadow: none;
    color: #2c3338;
    font-size: 14px;
    line-height: 2.14285714;
}
.tablenav .actions .ts-wrapper.single .ts-control:not(.rtl)::after {
    right: 8px;
}
.tablenav .actions .ts-wrapper.single .ts-control.rtl::after {
    left: 8px;
}
.tablenav .actions .ts-wrapper.single .ts-control > .item {
    margin: 0;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
}
.tablenav .actions .ts-wrapper.single .ts-control > input {
    flex: 1 1 0;
    min-width: 0;
}
.tablenav .actions .ts-wrapper.single.focus .ts-control {
    border-color: #2271b1;
    box-shadow: 0 0 0 1px #2271b1;
}
.tablenav .actions .ts-wrapper .ts-dropdown {
    width: max-content;
    min-width: 100%;
    max-width: 25rem;
}
@media screen and (max-width: 782px) {
    .tablenav .actions .ts-wrapper.single .ts-control {
        height: 40px;
        min-height: 40px;
    }
}
CSS;

    /**
     * The asset version used when the installed version can't be read: the latest 4.x.
     */
    private const string ASSETS_VERSION_FALLBACK = '4';

    /**
     * Get the applied filters for meta tag keys.
     * @param string $post_type
     * @return array
     */
    public static function getFilteredMetaKeys(string $post_type): array
    {
        $meta_keys = apply_filters(self::TAG_FILTER_META_KEYS, [], $post_type);

        return is_array($meta_keys) ? $meta_keys : [];
    }

    /**
     * Get the applied filters for meta tag values.
     * @param string $post_type
     * @return array
     */
    public static function getFilteredMetaValues(string $post_type): array
    {
        $meta_values = apply_filters(self::TAG_FILTER_META_VALUES, [], $post_type);

        return is_array($meta_values) ? $meta_values : [];
    }

    /**
     * Get the meta keys (values of the meta key select options) that may be filtered for a post type.
     * @param string $post_type
     * @return string[]
     */
    public static function getAllowedMetaKeys(string $post_type): array
    {
        $keys = [];
        foreach (self::getFilteredMetaKeys($post_type) as $options) {
            foreach (is_array($options) ? $options : [] as $option) {
                if ($option instanceof OptionValueLabel) {
                    [$keys[]] = explode('|', $option->getValue());
                }
            }
        }

        return $keys;
    }

    /**
     * The installed version of this package, for its asset URLs (see `resolveAssetsVersion()`).
     * @return string
     */
    public static function getAssetsVersion(): string
    {
        $installed = InstalledVersions::isInstalled(self::PACKAGE);

        return self::resolveAssetsVersion(
            $installed ? InstalledVersions::getPrettyVersion(self::PACKAGE) : null,
            $installed ? InstalledVersions::getReference(self::PACKAGE) : null
        );
    }

    /**
     * The asset version for an installed version: "4.5.2" for a tag ("v4.5.2" or "4.5.2"), the commit for anything
     * else (e.g. a branch), or "4" when neither is known.
     * @param string|null $pretty_version Composer's pretty version.
     * @param string|null $reference The installed commit.
     * @return string
     */
    public static function resolveAssetsVersion(?string $pretty_version, ?string $reference): string
    {
        if ($pretty_version !== null && preg_match('/^v?(?P<version>\d+\.\d+\.\d+)$/', $pretty_version, $matches)) {
            return $matches['version'];
        }

        return $reference !== null && preg_match('/^[0-9a-f]{7,40}$/', $reference) ?
            $reference : self::ASSETS_VERSION_FALLBACK;
    }

    /**
     * The URL of this package's `assets/js/` directory. Defaults to jsDelivr, pinned to the installed version.
     * Filter it (`TAG_FILTER_ASSETS_URL`) to serve the assets from the site instead.
     * @return string
     */
    public static function getAssetsUrl(): string
    {
        $default = sprintf(self::ASSETS_CDN_URL, self::getAssetsVersion());
        $url = apply_filters(self::TAG_FILTER_ASSETS_URL, $default);

        return trailingslashit(is_string($url) && $url !== '' ? $url : $default);
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('admin_enqueue_scripts', [$this, 'enqueueScripts'], 19);
        $this->addAction('restrict_manage_posts', [$this, 'addManagePostsHtml']);
        $this->addAction('pre_get_posts', [$this, 'preGetPostsFilterMetaQuery']);
    }

    /**
     * Enqueue Scripts.
     * The filters are script modules (`MODULE`, importing `MODULE_UTILITY_FUNCTIONS`). The classic scripts in
     * `TAG_FILTER_SCRIPT_DEPENDENCIES` (default: Tom Select) are enqueued with them, with their same-handle styles.
     * @param string $hook
     */
    protected function enqueueScripts(string $hook): void
    {
        $enabled = apply_filters(self::TAG_FILTER_ENABLE_SCRIPTS, true);

        if ($hook !== 'edit.php' || $enabled !== true) {
            return;
        }

        $min = defined('SCRIPT_DEBUG') && SCRIPT_DEBUG ? '' : '.min';
        $tom_select = sprintf(self::TOM_SELECT_CDN_URL, self::TOM_SELECT_VERSION);
        if (!wp_style_is(self::HANDLE_TOM_SELECT, 'registered')) {
            wp_register_style(
                self::HANDLE_TOM_SELECT,
                sprintf('%scss/tom-select.default%s.css', $tom_select, $min),
                ver: self::TOM_SELECT_VERSION
            );
        }

        if (!wp_script_is(self::HANDLE_TOM_SELECT, 'registered')) {
            wp_register_script(
                self::HANDLE_TOM_SELECT,
                sprintf('%sjs/tom-select.complete%s.js', $tom_select, $min),
                ver: self::TOM_SELECT_VERSION,
                args: ['in_footer' => true]
            );
        }

        // The URLs are pinned to the installed version, so no `?ver=`.
        $assets = self::getAssetsUrl();
        wp_register_script_module(
            self::MODULE_UTILITY_FUNCTIONS,
            sprintf('%sutilities/functions%s.js', $assets, $min),
            version: null
        );
        wp_register_script_module(
            self::MODULE,
            sprintf('%s%s%s.js', $assets, self::HANDLE, $min),
            [self::MODULE_UTILITY_FUNCTIONS],
            null
        );

        foreach ((array)apply_filters(self::TAG_FILTER_SCRIPT_DEPENDENCIES, [self::HANDLE_TOM_SELECT]) as $handle) {
            if (!is_string($handle)) {
                continue;
            }

            wp_enqueue_script($handle);
            if (wp_style_is($handle, 'registered')) {
                wp_enqueue_style($handle);
            }
        }

        if (wp_style_is(self::HANDLE_TOM_SELECT, 'enqueued')) {
            wp_add_inline_style(self::HANDLE_TOM_SELECT, self::TOM_SELECT_INLINE_STYLE);
        }

        wp_enqueue_script_module(self::MODULE);
    }

    /**
     * Method to add select HTML elements to the `restrict_manage_posts` hook.
     * The first outputs "custom fields" set in the name `RestrictPostsInterface::ADMIN_FILTER_FIELD_NAME`.
     * The second outputs "#1's value" set in the name `RestrictPostsInterface::ADMIN_FILTER_FIELD_VALUE`.
     * The new input search text field is shown when there are more meta keys output than meta values. If this is the
     * case, you could search by any meta text value by selecting the meta key to search in.
     * @param string $post_type The current post type slug.
     */
    protected function addManagePostsHtml(string $post_type): void
    {
        $meta_keys = self::getFilteredMetaKeys($post_type);
        $this->selectHtml(
            self::ADMIN_FILTER_FIELD_NAME,
            esc_html__('Meta Key', 'wp-utilities'),
            $meta_keys
        );
        $meta_values = self::getFilteredMetaValues($post_type);
        $this->selectHtml(
            self::ADMIN_FILTER_FIELD_VALUE,
            esc_html__('Meta Value', 'wp-utilities'),
            $meta_values
        );
        $enabled = apply_filters(self::TAG_FILTER_ADVANCED_SEARCH, true, $post_type);
        if (!empty($meta_keys) && !empty($meta_values) && $enabled === true) {
            $this->inputHtml(self::ADMIN_SEARCH_FIELD_VALUE);
        }

        unset($meta_keys, $meta_values);
    }

    /**
     * Filter the current query based on two GET parameters being present.
     * @param WP_Query $query Query.
     */
    protected function preGetPostsFilterMetaQuery(WP_Query $query): void
    {
        global $pagenow;

        if (!is_admin() || ($pagenow !== 'edit.php') || !$query->is_main_query()) {
            return;
        }

        $meta_key = $this->getQueryArg(self::ADMIN_FILTER_FIELD_NAME);
        $meta_value = $this->getQueryArg(self::ADMIN_FILTER_FIELD_VALUE);
        if ($meta_key === null || $meta_value === null) {
            return;
        }

        // Only allow filtering by the meta keys registered for this post type (not arbitrary/private meta).
        $post_type = is_string($query->get('post_type')) && $query->get('post_type') !== '' ?
            $query->get('post_type') : 'post';
        $allowed_keys = self::getAllowedMetaKeys($post_type);
        if ($meta_key !== '' && !in_array($meta_key, $allowed_keys, true)) {
            return;
        }

        if ($meta_key !== '' && $meta_value !== '') {
            $compare = '';
            // `COMPARE:{operator}:{value}`; the value may contain colons.
            if (str_starts_with($meta_value, self::COMPARE_PREFIX)) {
                [$compare, $meta_value] = array_pad(
                    explode(':', substr($meta_value, strlen(self::COMPARE_PREFIX)), 2),
                    2,
                    ''
                );
            }

            $query->set('meta_query', [
                [
                    'key' => $meta_key,
                    'value' => sanitize_text_field($meta_value),
                    'compare' => $compare !== '' ? $compare : '=',
                ],
            ]);
        }

        // Allow "advanced search" before custom search field value.
        $search = $this->getQueryArg(self::ADMIN_SEARCH_FIELD_VALUE) ?? '';
        if ($this->advancedSearch($search, $query, $allowed_keys) || $search === '' || $meta_key === '') {
            return;
        }

        if (in_array(strtoupper($search), self::SEARCH_MISSING_VALUES, true)) {
            $query->set('meta_query', [
                [
                    'key' => $meta_key,
                    'compare' => 'NOT EXISTS',
                ],
            ]);

            return;
        }

        $query->set('meta_query', [
            [
                'key' => $meta_key,
                'value' => sanitize_text_field($search),
            ],
        ]);
    }

    /**
     * Maybe create a custom query for advanced searching based on passed key value.
     * @param string $value
     * @param WP_Query $query
     * @param string[] $allowed_keys Meta keys allowed for the post type.
     * @return bool|null
     */
    private function advancedSearch(string $value, WP_Query $query, array $allowed_keys = []): ?bool
    {
        if ($value === '') {
            return null;
        }

        preg_match(
            '/meta_key:\"(?P<meta_key>.*)\" post_title:\"(?P<post_title>.*)\" post_type:\"(?P<post_type>.*)\"/',
            sanitize_text_field($value),
            $matches
        );
        if (
            !empty($matches['meta_key']) &&
            in_array(sanitize_text_field($matches['meta_key']), $allowed_keys, true) &&
            !empty($matches['post_title']) &&
            !empty($matches['post_type'])
        ) {
            $search = new WP_Query([
                'fields' => 'ids',
                'post_type' => sanitize_text_field($matches['post_type']),
                's' => sanitize_text_field($matches['post_title']),
                'post_status' => 'publish',
                'orderby' => 'title',
                'order' => 'ASC',
            ]);
            // Use the first matching post: `array_shift()` used to be called twice, which skipped the first match.
            $post_id = $search->posts[0] ?? null;
            if (is_numeric($post_id)) {
                $query->set('meta_query', [
                    [
                        'key' => sanitize_text_field($matches['meta_key']),
                        'value' => (int)$post_id,
                    ],
                ]);

                return true;
            }
        }

        return null;
    }
}
