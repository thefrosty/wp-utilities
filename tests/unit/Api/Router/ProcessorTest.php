<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Api\Router;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesClass;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\Request;
use TheFrosty\WpUtilities\Api\Router\Hotwire\TurboRequest;
use TheFrosty\WpUtilities\Api\Router\Processor;
use TheFrosty\WpUtilities\Api\Router\Route;
use TheFrosty\WpUtilities\Api\Router\Router;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use WP;

/**
 * Class ProcessorTest
 * @package TheFrosty\WpUtilities\Tests\Api\Router
 */
#[CoversClass(Processor::class)]
#[UsesClass(Route::class)]
#[UsesClass(Router::class)]
#[UsesClass(TurboRequest::class)]
#[Group('api')]
class ProcessorTest extends TestCase
{
    public const string PERMALINK_STRUCTURE = '/%postname%/';
    public const string ROUTE_REDIRECT = 'my_plugin_redirect';

    /**
     * The hooks `Processor::addHooks()` adds, and their methods.
     */
    public const array HOOKS = [
        'init' => 'registerRoutes',
        'parse_request' => 'matchRequest',
        'template_redirect' => 'doRouteHook',
        'template_include' => 'includeRouteTemplate',
    ];

    private Processor $processor;
    private Router $router;
    private string $permalinkStructure;
    private ?string $requestUri;

    protected function setUp(): void
    {
        parent::setUp();
        $this->router = new Router(RouterTest::ROUTE_VARIABLE)
            ->addRoute(RouterTest::ROUTE_NAME, new Route('my-plugin', template: RouteTest::TEMPLATE))
            ->addRoute(self::ROUTE_REDIRECT, new Route('my-plugin/redirect', RouteTest::HOOK));
        $this->processor = new Processor($this->router);
        $this->permalinkStructure = (string)get_option('permalink_structure');
        $this->requestUri = $_SERVER['REQUEST_URI'] ?? null;
        delete_option($this->processor->getHashOptionName());
    }

    protected function tearDown(): void
    {
        global $wp_rewrite;
        // Remove the processor's hooks, so later tests that fire them don't run it.
        $remove = new ReflectionMethod(Processor::class, 'removeFilter');
        foreach (self::HOOKS as $hook => $method) {
            $remove->invoke($this->processor, $hook, [$this->processor, $method]);
        }
        delete_option($this->processor->getHashOptionName());
        $wp_rewrite->set_permalink_structure($this->permalinkStructure);
        $wp_rewrite->flush_rules(false);
        if ($this->requestUri === null) {
            unset($_SERVER['REQUEST_URI']);
        } else {
            $_SERVER['REQUEST_URI'] = $this->requestUri;
        }
        remove_all_actions(RouteTest::HOOK);
        parent::tearDown();
    }

    public function testAddHooks(): void
    {
        $this->processor->addHooks();

        $this->assertNotFalse(has_action('init'));
        $this->assertNotFalse(has_action('parse_request'));
        $this->assertNotFalse(has_action('template_redirect'));
        $this->assertNotFalse(has_filter('template_include'));
        $this->assertSame($this->router, $this->processor->getRouter());
        $this->assertSame(
            'wp_utilities_router_' . RouterTest::ROUTE_VARIABLE . '_hash',
            $this->processor->getHashOptionName()
        );
    }

    public function testRegisterRoutesFlushesOnlyWhenTheRoutesChange(): void
    {
        global $wp_rewrite;
        $wp_rewrite->set_permalink_structure(self::PERMALINK_STRUCTURE);
        $flushes = 0;
        $counter = static function () use (&$flushes): void {
            $flushes++;
        };
        add_action('generate_rewrite_rules', $counter);

        $this->registerRoutes();
        $this->assertSame(1, $flushes);
        $this->assertSame($this->router->getHash(), get_option($this->processor->getHashOptionName()));
        $rules = (array)get_option('rewrite_rules');
        $this->assertSame(
            'index.php?' . RouterTest::ROUTE_VARIABLE . '=' . RouterTest::ROUTE_NAME,
            $rules['^my-plugin/?$']
        );

        // Same routes: no flush.
        $this->registerRoutes();
        $this->assertSame(1, $flushes);

        // A new route: flush.
        $this->router->addRoute('my_plugin_about', new Route('my-plugin/about', template: RouteTest::TEMPLATE));
        $this->registerRoutes();
        $this->assertSame(2, $flushes);
        remove_action('generate_rewrite_rules', $counter);
    }

    public function testARequestMatchesItsRouteAndFiresItsHook(): void
    {
        global $wp, $wp_rewrite;
        $wp_rewrite->set_permalink_structure(self::PERMALINK_STRUCTURE);
        $this->processor->addHooks();
        $this->registerRoutes();

        $fired = null;
        add_action(RouteTest::HOOK, static function (Route $route) use (&$fired): void {
            $fired = $route;
        });

        $_SERVER['REQUEST_URI'] = '/my-plugin/redirect/';
        $this->assertInstanceOf(WP::class, $wp);
        $wp->parse_request();

        $route = $this->router->getRoutes()[self::ROUTE_REDIRECT];
        $this->assertSame(self::ROUTE_REDIRECT, $wp->query_vars[RouterTest::ROUTE_VARIABLE]);
        $this->assertSame($route, $this->processor->getMatchedRoute());

        do_action('template_redirect');
        $this->assertSame($route, $fired);
        // A hook-only route leaves the template alone.
        $include = new ReflectionMethod(Processor::class, 'includeRouteTemplate');
        $this->assertSame('index.php', $include->invoke($this->processor, 'index.php'));
    }

    public function testATemplateRouteLoadsItsThemeTemplate(): void
    {
        $this->matchRequest([RouterTest::ROUTE_VARIABLE => RouterTest::ROUTE_NAME]);
        $include = new ReflectionMethod(Processor::class, 'includeRouteTemplate');

        // Not in the theme: the original template stays.
        $this->assertSame('index.php', $include->invoke($this->processor, 'index.php'));

        // locate_template() looks in the theme paths WordPress set when it loaded (the `$wp_stylesheet_path` global),
        // which can differ from get_stylesheet_directory() in the test suite.
        $directory = (string)($GLOBALS['wp_stylesheet_path'] ?? get_stylesheet_directory());
        $created = !is_dir($directory) && mkdir($directory, 0777, true);
        $file = $directory . '/' . RouteTest::TEMPLATE;
        file_put_contents($file, '<?php // route template');
        try {
            $this->assertSame($file, $include->invoke($this->processor, 'index.php'));
        } finally {
            unlink($file);
            if ($created) {
                rmdir($directory);
            }
        }

        // A template-only route fires no hook.
        $fired = false;
        add_action(RouteTest::HOOK, static function () use (&$fired): void {
            $fired = true;
        });
        new ReflectionMethod(Processor::class, 'doRouteHook')->invoke($this->processor);
        $this->assertFalse($fired);
    }

    public function testAPluginTemplateLoadsUnlessTheThemeOverridesIt(): void
    {
        $pluginTemplate = sys_get_temp_dir() . '/wp-utilities-router-' . RouteTest::TEMPLATE;
        file_put_contents($pluginTemplate, '<?php // plugin template');
        $this->router->addRoute('my_plugin_bundled', new Route('my-plugin/bundled', templatePath: $pluginTemplate));
        $this->matchRequest([RouterTest::ROUTE_VARIABLE => 'my_plugin_bundled']);
        $include = new ReflectionMethod(Processor::class, 'includeRouteTemplate');

        // No theme copy: the plugin's template.
        $this->assertSame($pluginTemplate, $include->invoke($this->processor, 'index.php'));

        // A theme copy named after the plugin template's file overrides it.
        $directory = (string)($GLOBALS['wp_stylesheet_path'] ?? get_stylesheet_directory());
        $created = !is_dir($directory) && mkdir($directory, 0777, true);
        $themeTemplate = $directory . '/' . basename($pluginTemplate);
        file_put_contents($themeTemplate, '<?php // theme override');
        try {
            $this->assertSame($themeTemplate, $include->invoke($this->processor, 'index.php'));
        } finally {
            unlink($themeTemplate);
            if ($created) {
                rmdir($directory);
            }
        }

        // Neither exists: WordPress' template stays.
        unlink($pluginTemplate);
        $this->assertSame('index.php', $include->invoke($this->processor, 'index.php'));
    }

    public function testGetFrameTemplate(): void
    {
        $this->assertSame('cart-frame.php', Processor::getFrameTemplate('cart.php'));
        $this->assertSame('my-plugin/index-frame.php', Processor::getFrameTemplate('my-plugin/index.php'));
        $this->assertSame('/plugin.dir/templates/cart-frame', Processor::getFrameTemplate('/plugin.dir/templates/cart'));
    }

    public function testATurboFrameRequestLoadsTheFrameTemplate(): void
    {
        $pluginTemplate = sys_get_temp_dir() . '/wp-utilities-router-cart.php';
        $frameTemplate = Processor::getFrameTemplate($pluginTemplate);
        file_put_contents($pluginTemplate, '<?php // page');
        file_put_contents($frameTemplate, '<?php // frame');
        $this->router->addRoute('my_plugin_cart', new Route('my-plugin/cart', templatePath: $pluginTemplate));
        $include = new ReflectionMethod(Processor::class, 'includeRouteTemplate');
        $frame = new TurboRequest(Request::create('/my-plugin/cart/', server: ['HTTP_TURBO_FRAME' => 'cart']));

        try {
            // A frame request gets the frame template.
            $processor = new Processor($this->router, $frame);
            $this->matchRequest([RouterTest::ROUTE_VARIABLE => 'my_plugin_cart'], $processor);
            $this->assertSame($frameTemplate, $include->invoke($processor, 'index.php'));

            // A full page request, or a processor without a TurboRequest, gets the page template.
            $page = new Processor($this->router, new TurboRequest(Request::create('/my-plugin/cart/')));
            $this->matchRequest([RouterTest::ROUTE_VARIABLE => 'my_plugin_cart'], $page);
            $this->assertSame($pluginTemplate, $include->invoke($page, 'index.php'));
            $this->matchRequest([RouterTest::ROUTE_VARIABLE => 'my_plugin_cart']);
            $this->assertSame($pluginTemplate, $include->invoke($this->processor, 'index.php'));

            // No frame template: the frame request falls back to the page template.
            unlink($frameTemplate);
            $this->assertSame($pluginTemplate, $include->invoke($processor, 'index.php'));
        } finally {
            @unlink($frameTemplate); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            unlink($pluginTemplate);
        }
    }

    public function testOtherRequestsAreLeftAlone(): void
    {
        $this->matchRequest(['pagename' => 'my-plugin']);
        $this->assertNull($this->processor->getMatchedRoute());

        $include = new ReflectionMethod(Processor::class, 'includeRouteTemplate');
        $this->assertSame('index.php', $include->invoke($this->processor, 'index.php'));
    }

    /**
     * Call the protected `registerRoutes()`.
     */
    private function registerRoutes(): void
    {
        new ReflectionMethod(Processor::class, 'registerRoutes')->invoke($this->processor);
    }

    /**
     * Call the protected `matchRequest()` with these query variables.
     * @param array<string, mixed> $queryVars
     * @param Processor|null $processor Defaults to the test's processor.
     */
    private function matchRequest(array $queryVars, ?Processor $processor = null): void
    {
        $wp = new WP();
        $wp->query_vars = $queryVars;
        new ReflectionMethod(Processor::class, 'matchRequest')->invoke($processor ?? $this->processor, $wp);
    }
}
