<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\WpAdmin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use ReflectionMethod;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Request;
use TheFrosty\WpUtilities\Plugin\Container;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestTrait;
use TheFrosty\WpUtilities\Plugin\Init;
use TheFrosty\WpUtilities\Plugin\Plugin;
use TheFrosty\WpUtilities\Plugin\PluginFactory;
use TheFrosty\WpUtilities\Plugin\TemplateLoader;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use TheFrosty\WpUtilities\Utils\Assets;
use TheFrosty\WpUtilities\WpAdmin\Models\OptionValueLabel;
use TheFrosty\WpUtilities\WpAdmin\RestrictManagePosts;
use WP_Query;

/**
 * Class RestrictManagePostsTest
 * @package TheFrosty\WpUtilities\Tests\WpAdmin
 */
#[CoversClass(RestrictManagePosts::class)]
#[UsesTrait(HttpFoundationRequestTrait::class)]
#[UsesClass(Assets::class)]
#[UsesClass(Container::class)]
#[UsesClass(Init::class)]
#[UsesClass(OptionValueLabel::class)]
#[UsesClass(Plugin::class)]
#[UsesClass(PluginFactory::class)]
#[UsesClass(TemplateLoader::class)]
#[Group('wp-admin')]
class RestrictManagePostsTest extends TestCase
{
    private RestrictManagePosts $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->plugin = PluginFactory::create('restrict-posts', __FILE__);
        $this->manager = new RestrictManagePosts();
        $this->resetRequest();
        $this->manager->setPlugin($this->plugin);
        set_current_screen('edit-post');
    }

    protected function tearDown(): void
    {
        $this->resetRequest();
        parent::tearDown();
    }

    private function resetRequest(): void
    {
        $property = new ReflectionProperty(RestrictManagePosts::class, 'request');
        $property->setValue(null, null);
    }

    public function testFilteredMetaHelpers(): void
    {
        add_filter(RestrictManagePosts::TAG_FILTER_META_KEYS, static fn(): array => ['color' => []]);
        add_filter(RestrictManagePosts::TAG_FILTER_META_VALUES, static fn(): string => 'nope');

        $this->assertSame(['color' => []], RestrictManagePosts::getFilteredMetaKeys('post'));
        $this->assertSame([], RestrictManagePosts::getFilteredMetaValues('post'));

    }

    public function testManagePostsHtmlAndMetaQuery(): void
    {
        add_filter(RestrictManagePosts::TAG_FILTER_META_KEYS, static fn(): array => [
            'Keys' => [new OptionValueLabel('color', 'Color')],
        ]);
        add_filter(RestrictManagePosts::TAG_FILTER_META_VALUES, static fn(): array => [
            'Values' => [new OptionValueLabel('COMPARE:LIKE:blue', 'Blue')],
        ]);
        $this->manager->setRequest(Request::create('/wp-admin/edit.php', 'GET', [
            RestrictManagePosts::ADMIN_FILTER_FIELD_NAME => 'color',
            RestrictManagePosts::ADMIN_FILTER_FIELD_VALUE => 'COMPARE:LIKE:blue',
            RestrictManagePosts::ADMIN_SEARCH_FIELD_VALUE => '',
        ]));

        ob_start();
        (new ReflectionMethod(RestrictManagePosts::class, 'addManagePostsHtml'))->invoke($this->manager, 'post');
        $html = ob_get_clean();
        $this->assertStringContainsString('name="_filter_meta_key"', $html);

        global $pagenow, $wp_the_query;
        $pagenow = 'edit.php';
        $query = new WP_Query();
        $wp_the_query = $query;
        (new ReflectionMethod(RestrictManagePosts::class, 'preGetPostsFilterMetaQuery'))->invoke($this->manager, $query);

        $meta = $query->get('meta_query');
        $this->assertSame('color', $meta[0]['key']);
        $this->assertSame('blue', $meta[0]['value']);
        $this->assertSame('LIKE', $meta[0]['compare']);
    }

    public function testEmptySearchUsesNotExists(): void
    {
        $this->resetRequest();
        add_filter(RestrictManagePosts::TAG_FILTER_META_KEYS, static fn(): array => [
            'Keys' => [new OptionValueLabel('color', 'Color')],
        ]);
        $this->manager->setRequest(Request::create('/wp-admin/edit.php', 'GET', [
            RestrictManagePosts::ADMIN_FILTER_FIELD_NAME => 'color',
            RestrictManagePosts::ADMIN_FILTER_FIELD_VALUE => 'red',
            RestrictManagePosts::ADMIN_SEARCH_FIELD_VALUE => 'EMPTY',
        ]));

        global $pagenow, $wp_the_query;
        $pagenow = 'edit.php';
        $query = new WP_Query();
        $wp_the_query = $query;
        (new ReflectionMethod(RestrictManagePosts::class, 'preGetPostsFilterMetaQuery'))->invoke($this->manager, $query);

        $this->assertSame('NOT EXISTS', $query->get('meta_query')[0]['compare']);
    }

    /**
     * Run the meta query filter for the given query args and return the meta query.
     * @param array<string, mixed> $args
     * @return mixed
     */
    private function metaQueryFor(array $args): mixed
    {
        $this->resetRequest();
        $this->manager->setRequest(Request::create('/wp-admin/edit.php', 'GET', $args));
        global $pagenow, $wp_the_query;
        $pagenow = 'edit.php';
        $query = new WP_Query();
        $wp_the_query = $query;
        (new ReflectionMethod(RestrictManagePosts::class, 'preGetPostsFilterMetaQuery'))->invoke($this->manager, $query);

        return $query->get('meta_query');
    }

    public function testArrayQueryArgsDoNotThrow(): void
    {
        add_filter(RestrictManagePosts::TAG_FILTER_META_KEYS, static fn(): array => [
            'Keys' => [new OptionValueLabel('color', 'Color')],
        ]);

        // InputBag::get() used to throw a BadRequestException for these.
        $this->assertEmpty($this->metaQueryFor([
            RestrictManagePosts::ADMIN_FILTER_FIELD_NAME => ['color'],
            RestrictManagePosts::ADMIN_FILTER_FIELD_VALUE => ['red'],
        ]));
        $this->assertEmpty($this->metaQueryFor([
            RestrictManagePosts::ADMIN_FILTER_FIELD_NAME => 'color',
            RestrictManagePosts::ADMIN_FILTER_FIELD_VALUE => '',
            RestrictManagePosts::ADMIN_SEARCH_FIELD_VALUE => ['x'],
        ]));
        remove_all_filters(RestrictManagePosts::TAG_FILTER_META_KEYS);
    }

    public function testCompareValues(): void
    {
        add_filter(RestrictManagePosts::TAG_FILTER_META_KEYS, static fn(): array => [
            'Keys' => [new OptionValueLabel('time', 'Time')],
        ]);
        $meta = static fn(string $value): array => [
            RestrictManagePosts::ADMIN_FILTER_FIELD_NAME => 'time',
            RestrictManagePosts::ADMIN_FILTER_FIELD_VALUE => $value,
        ];

        // A value containing colons is kept whole (it used to be cut at the next colon).
        $this->assertSame(
            ['key' => 'time', 'value' => '10:30:00', 'compare' => '>='],
            $this->metaQueryFor($meta('COMPARE:>=:10:30:00'))[0]
        );
        // The prefix only counts at the start of the value.
        $this->assertSame('=', $this->metaQueryFor($meta('at COMPARE:LIKE:x'))[0]['compare']);
        // An empty operator falls back to `=`.
        $this->assertSame('=', $this->metaQueryFor($meta('COMPARE::10'))[0]['compare']);

        // NULL / EMPTY are case-insensitive.
        $search = $this->metaQueryFor([
            RestrictManagePosts::ADMIN_FILTER_FIELD_NAME => 'time',
            RestrictManagePosts::ADMIN_FILTER_FIELD_VALUE => '',
            RestrictManagePosts::ADMIN_SEARCH_FIELD_VALUE => 'null',
        ]);
        $this->assertSame('NOT EXISTS', $search[0]['compare']);
        remove_all_filters(RestrictManagePosts::TAG_FILTER_META_KEYS);
    }

    public function testOnlyRegisteredMetaKeysCanBeFiltered(): void
    {
        remove_all_filters(RestrictManagePosts::TAG_FILTER_META_KEYS);
        add_filter(RestrictManagePosts::TAG_FILTER_META_KEYS, static fn(): array => [
            'Keys' => [new OptionValueLabel('color|extra', 'Color')],
        ]);
        $this->assertSame(['color'], RestrictManagePosts::getAllowedMetaKeys('post'));

        global $pagenow, $wp_the_query;
        $pagenow = 'edit.php';
        foreach (['_private_secret', 'color'] as $key) {
            $this->resetRequest();
            $this->manager->setRequest(Request::create('/wp-admin/edit.php', 'GET', [
                RestrictManagePosts::ADMIN_FILTER_FIELD_NAME => $key,
                RestrictManagePosts::ADMIN_FILTER_FIELD_VALUE => 'COMPARE:REGEXP:^a',
            ]));
            $query = new WP_Query();
            $wp_the_query = $query;
            (new ReflectionMethod(RestrictManagePosts::class, 'preGetPostsFilterMetaQuery'))
                ->invoke($this->manager, $query);

            if ($key === 'color') {
                $this->assertSame('color', $query->get('meta_query')[0]['key']);
                continue;
            }
            $this->assertEmpty($query->get('meta_query'), 'Unregistered meta keys must be ignored.');
        }
        remove_all_filters(RestrictManagePosts::TAG_FILTER_META_KEYS);
    }

    public function testAdvancedSearchUsesTheFirstMatchingPostId(): void
    {
        $this->resetRequest();
        $first = wp_insert_post(['post_title' => 'Aardvark Advanced Lookup', 'post_status' => 'publish']);
        $second = wp_insert_post(['post_title' => 'Zebra Advanced Lookup', 'post_status' => 'publish']);
        add_filter(RestrictManagePosts::TAG_FILTER_META_KEYS, static fn(): array => [
            'Keys' => [new OptionValueLabel('related_post', 'Related')],
        ]);

        global $pagenow, $wp_the_query;
        $pagenow = 'edit.php';
        $meta_values = [];
        foreach (['Advanced Lookup' => $first, 'Zebra Advanced Lookup' => $second] as $title => $expected) {
            $this->resetRequest();
            $this->manager->setRequest(Request::create('/wp-admin/edit.php', 'GET', [
                RestrictManagePosts::ADMIN_FILTER_FIELD_NAME => 'related_post',
                RestrictManagePosts::ADMIN_FILTER_FIELD_VALUE => '',
                RestrictManagePosts::ADMIN_SEARCH_FIELD_VALUE =>
                    sprintf('meta_key:"related_post" post_title:"%s" post_type:"post"', $title),
            ]));
            $query = new WP_Query();
            $wp_the_query = $query;
            (new ReflectionMethod(RestrictManagePosts::class, 'preGetPostsFilterMetaQuery'))
                ->invoke($this->manager, $query);
            $meta_values[$title] = [$expected, $query->get('meta_query')[0]['value'] ?? null];
        }
        remove_all_filters(RestrictManagePosts::TAG_FILTER_META_KEYS);
        wp_delete_post($first, true);
        wp_delete_post($second, true);

        // Two matches (ordered by title): the first is used, not the second.
        $this->assertSame($first, $meta_values['Advanced Lookup'][1]);
        // A single match: previously `null`.
        $this->assertSame($second, $meta_values['Zebra Advanced Lookup'][1]);
    }

    public function testAddHooks(): void
    {
        $this->manager->addHooks();

        $this->assertNotFalse(has_action('admin_enqueue_scripts'));
        $this->assertFalse(has_filter('script_loader_tag'), 'Script modules need no script tag rewrite.');
        $this->assertNotFalse(has_action('restrict_manage_posts'));
        $this->assertNotFalse(has_action('pre_get_posts'));
    }

    public function testEnqueueScriptsOnlyOnTheEditScreenWhenEnabled(): void
    {
        $enqueue = new ReflectionMethod(RestrictManagePosts::class, 'enqueueScripts');
        wp_dequeue_script(RestrictManagePosts::HANDLE_TOM_SELECT);

        $enqueue->invoke($this->manager, 'index.php');
        $this->assertFalse(wp_script_is(RestrictManagePosts::HANDLE_TOM_SELECT, 'enqueued'));

        add_filter(RestrictManagePosts::TAG_FILTER_ENABLE_SCRIPTS, '__return_false');
        $enqueue->invoke($this->manager, 'edit.php');
        remove_all_filters(RestrictManagePosts::TAG_FILTER_ENABLE_SCRIPTS);
        $this->assertFalse(wp_script_is(RestrictManagePosts::HANDLE_TOM_SELECT, 'enqueued'));

        $enqueue->invoke($this->manager, 'edit.php');
        $this->assertTrue(wp_script_is(RestrictManagePosts::HANDLE_TOM_SELECT, 'enqueued'));
        $this->assertTrue(wp_style_is(RestrictManagePosts::HANDLE_TOM_SELECT, 'enqueued'));
        $this->assertContains(
            RestrictManagePosts::TOM_SELECT_INLINE_STYLE,
            (array)wp_styles()->get_data(RestrictManagePosts::HANDLE_TOM_SELECT, 'after')
        );
        $this->assertStringContainsString(
            'tom-select@' . RestrictManagePosts::TOM_SELECT_VERSION . '/dist/js/tom-select.complete',
            wp_scripts()->registered[RestrictManagePosts::HANDLE_TOM_SELECT]->src
        );

        ob_start();
        wp_script_modules()->print_import_map();
        wp_script_modules()->print_enqueued_script_modules();
        // The import map is JSON, which may escape slashes.
        $modules = str_replace('\\/', '/', (string)ob_get_clean());
        $assets = RestrictManagePosts::getAssetsUrl();
        $this->assertStringContainsString($assets . RestrictManagePosts::HANDLE, $modules);
        $this->assertStringContainsString(RestrictManagePosts::MODULE, $modules);
        // The functions module is in the import map, for `import { isNumeric } from '…/functions'`.
        $this->assertStringContainsString('"' . RestrictManagePosts::MODULE_UTILITY_FUNCTIONS . '"', $modules);
        $this->assertStringContainsString($assets . 'utilities/functions', $modules);
    }

    public function testScriptDependenciesFilter(): void
    {
        $enqueue = new ReflectionMethod(RestrictManagePosts::class, 'enqueueScripts');
        wp_dequeue_script(RestrictManagePosts::HANDLE_TOM_SELECT);
        wp_dequeue_style(RestrictManagePosts::HANDLE_TOM_SELECT);

        // No Tom Select: the filters stay plain selects.
        add_filter(RestrictManagePosts::TAG_FILTER_SCRIPT_DEPENDENCIES, '__return_empty_array');
        $enqueue->invoke($this->manager, 'edit.php');
        remove_all_filters(RestrictManagePosts::TAG_FILTER_SCRIPT_DEPENDENCIES);

        $this->assertFalse(wp_script_is(RestrictManagePosts::HANDLE_TOM_SELECT, 'enqueued'));
        $this->assertFalse(wp_style_is(RestrictManagePosts::HANDLE_TOM_SELECT, 'enqueued'));

        // Non-string handles are skipped.
        add_filter(
            RestrictManagePosts::TAG_FILTER_SCRIPT_DEPENDENCIES,
            static fn(): array => [42, null, RestrictManagePosts::HANDLE_TOM_SELECT]
        );
        $enqueue->invoke($this->manager, 'edit.php');
        remove_all_filters(RestrictManagePosts::TAG_FILTER_SCRIPT_DEPENDENCIES);
        $this->assertTrue(wp_script_is(RestrictManagePosts::HANDLE_TOM_SELECT, 'enqueued'));
    }

    public function testDeprecatedAssetsMethodsUseAssets(): void
    {
        $commit = 'a1b2c3d4e5f60718293a4b5c6d7e8f9012345678';
        $this->assertSame('4.5.2', RestrictManagePosts::resolveAssetsVersion('v4.5.2', $commit));
        $this->assertSame(Assets::getVersion(), RestrictManagePosts::getAssetsVersion());
        $this->assertSame(Assets::CDN_URL, RestrictManagePosts::ASSETS_CDN_URL);
        $this->assertSame(Assets::PACKAGE, RestrictManagePosts::PACKAGE);
    }

    public function testAssetsVersionAndUrl(): void
    {
        $version = Assets::getVersion();
        $this->assertSame(Assets::getUrl(), RestrictManagePosts::getAssetsUrl());

        // The shared filter changes this URL too.
        add_filter(Assets::TAG_FILTER_URL, static fn(): string => 'https://example.com/shared');
        $this->assertSame('https://example.com/shared/', RestrictManagePosts::getAssetsUrl());
        remove_all_filters(Assets::TAG_FILTER_URL);

        add_filter(RestrictManagePosts::TAG_FILTER_ASSETS_URL, static fn(): string => 'https://example.com/js');
        $this->assertSame('https://example.com/js/', RestrictManagePosts::getAssetsUrl());
        remove_all_filters(RestrictManagePosts::TAG_FILTER_ASSETS_URL);

        // Anything but a non-empty string falls back to the CDN.
        add_filter(RestrictManagePosts::TAG_FILTER_ASSETS_URL, '__return_false');
        $this->assertSame(sprintf(RestrictManagePosts::ASSETS_CDN_URL, $version), RestrictManagePosts::getAssetsUrl());
        remove_all_filters(RestrictManagePosts::TAG_FILTER_ASSETS_URL);
    }

    public function testMetaQueryIsSkippedOutsideTheEditScreen(): void
    {
        $this->resetRequest();
        $this->manager->setRequest(Request::create('/wp-admin/index.php', 'GET', [
            RestrictManagePosts::ADMIN_FILTER_FIELD_NAME => 'color',
            RestrictManagePosts::ADMIN_FILTER_FIELD_VALUE => 'red',
        ]));

        global $pagenow, $wp_the_query;
        $pagenow = 'index.php';
        $query = new WP_Query();
        $wp_the_query = $query;
        (new ReflectionMethod(RestrictManagePosts::class, 'preGetPostsFilterMetaQuery'))->invoke($this->manager, $query);

        $this->assertEmpty($query->get('meta_query'));
    }

    public function testSearchValueFiltersByTheSelectedMetaKey(): void
    {
        $this->resetRequest();
        add_filter(RestrictManagePosts::TAG_FILTER_META_KEYS, static fn(): array => [
            'Keys' => [new OptionValueLabel('color', 'Color')],
        ]);
        $this->manager->setRequest(Request::create('/wp-admin/edit.php', 'GET', [
            RestrictManagePosts::ADMIN_FILTER_FIELD_NAME => 'color',
            RestrictManagePosts::ADMIN_FILTER_FIELD_VALUE => '',
            RestrictManagePosts::ADMIN_SEARCH_FIELD_VALUE => '<b>teal</b>',
        ]));

        global $pagenow, $wp_the_query;
        $pagenow = 'edit.php';
        $query = new WP_Query();
        $wp_the_query = $query;
        (new ReflectionMethod(RestrictManagePosts::class, 'preGetPostsFilterMetaQuery'))->invoke($this->manager, $query);
        remove_all_filters(RestrictManagePosts::TAG_FILTER_META_KEYS);

        $this->assertSame([['key' => 'color', 'value' => 'teal']], $query->get('meta_query'));
    }

    public function testAdvancedSearchFiltersByAPostFoundByTitle(): void
    {
        $this->resetRequest();
        $post_id = wp_insert_post(['post_title' => 'Advanced Search Target', 'post_status' => 'publish']);
        add_filter(RestrictManagePosts::TAG_FILTER_META_KEYS, static fn(): array => [
            'Keys' => [new OptionValueLabel('related_post', 'Related')],
        ]);
        $this->manager->setRequest(Request::create('/wp-admin/edit.php', 'GET', [
            RestrictManagePosts::ADMIN_FILTER_FIELD_NAME => 'related_post',
            RestrictManagePosts::ADMIN_FILTER_FIELD_VALUE => '',
            RestrictManagePosts::ADMIN_SEARCH_FIELD_VALUE =>
                'meta_key:"related_post" post_title:"Advanced Search Target" post_type:"post"',
        ]));

        global $pagenow, $wp_the_query;
        $pagenow = 'edit.php';
        $query = new WP_Query();
        $wp_the_query = $query;
        (new ReflectionMethod(RestrictManagePosts::class, 'preGetPostsFilterMetaQuery'))->invoke($this->manager, $query);
        remove_all_filters(RestrictManagePosts::TAG_FILTER_META_KEYS);
        wp_delete_post($post_id, true);

        $meta_query = $query->get('meta_query');
        $this->assertSame('related_post', $meta_query[0]['key']);
        $this->assertSame($post_id, $meta_query[0]['value']);
    }
}
