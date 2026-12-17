<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Api\Router;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\WpUtilities\Api\Router\Route;
use TheFrosty\WpUtilities\Api\Router\Router;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use WP_Rewrite;

/**
 * Class RouterTest
 * @package TheFrosty\WpUtilities\Tests\Api\Router
 */
#[CoversClass(Router::class)]
#[UsesClass(Route::class)]
#[Group('api')]
class RouterTest extends TestCase
{
    public const string ROUTE_NAME = 'my_plugin_index';
    public const string ROUTE_VARIABLE = 'my_plugin_route';

    public function testRoutesAreAddedByName(): void
    {
        $index = new Route('my-plugin', template: RouteTest::TEMPLATE);
        $redirect = new Route('my-plugin/redirect', RouteTest::HOOK);
        $router = new Router()
            ->addRoute(self::ROUTE_NAME, $index)
            ->addRoutes(['my_plugin_redirect' => $redirect]);

        $this->assertSame(Router::ROUTE_VARIABLE, $router->getRouteVariable());
        $this->assertSame([self::ROUTE_NAME => $index, 'my_plugin_redirect' => $redirect], $router->getRoutes());

        $replacement = new Route('my-plugin/home', template: RouteTest::TEMPLATE);
        $router->addRoute(self::ROUTE_NAME, $replacement);
        $this->assertSame($replacement, $router->getRoutes()[self::ROUTE_NAME]);
    }

    public function testInvalidRouteVariableThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Router('my plugin');
    }

    public function testInvalidRouteNameThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Router()->addRoute('My Route', new Route('my-plugin', RouteTest::HOOK));
    }

    public function testCompileAddsTheTagAndARulePerRoute(): void
    {
        global $wp, $wp_rewrite;
        $this->assertInstanceOf(WP_Rewrite::class, $wp_rewrite);

        $router = new Router(self::ROUTE_VARIABLE)
            ->addRoute(self::ROUTE_NAME, new Route('my-plugin', template: RouteTest::TEMPLATE))
            ->addRoute('my_plugin_redirect', new Route('my-plugin/redirect', RouteTest::HOOK));
        $router->compile();

        $this->assertContains(self::ROUTE_VARIABLE, $wp->public_query_vars);
        $this->assertContains('%' . self::ROUTE_VARIABLE . '%', $wp_rewrite->rewritecode);
        $this->assertSame(
            'index.php?' . self::ROUTE_VARIABLE . '=' . self::ROUTE_NAME,
            $wp_rewrite->extra_rules_top['^my-plugin/?$']
        );
        $this->assertSame(
            'index.php?' . self::ROUTE_VARIABLE . '=my_plugin_redirect',
            $wp_rewrite->extra_rules_top['^my-plugin/redirect/?$']
        );
    }

    public function testMatch(): void
    {
        $route = new Route('my-plugin', template: RouteTest::TEMPLATE);
        $router = new Router(self::ROUTE_VARIABLE)->addRoute(self::ROUTE_NAME, $route);

        $this->assertSame($route, $router->match([self::ROUTE_VARIABLE => self::ROUTE_NAME]));
        $this->assertNull($router->match([self::ROUTE_VARIABLE => 'unknown']));
        $this->assertNull($router->match([self::ROUTE_VARIABLE => [self::ROUTE_NAME]]));
        $this->assertNull($router->match([Router::ROUTE_VARIABLE => self::ROUTE_NAME]));
        $this->assertNull($router->match([]));
    }

    public function testHashChangesWithTheRoutes(): void
    {
        $router = new Router(self::ROUTE_VARIABLE);
        $empty = $router->getHash();

        $router->addRoute(self::ROUTE_NAME, new Route('my-plugin', template: RouteTest::TEMPLATE));
        $hash = $router->getHash();
        $this->assertNotSame($empty, $hash);
        $this->assertSame($hash, $router->getHash());

        $router->addRoute(self::ROUTE_NAME, new Route('my-plugin', RouteTest::HOOK));
        $this->assertNotSame($hash, $router->getHash());

        $same = new Router(self::ROUTE_VARIABLE)->addRoute(self::ROUTE_NAME, new Route('my-plugin', RouteTest::HOOK));
        $this->assertSame($router->getHash(), $same->getHash());
        $other = new Router()->addRoute(self::ROUTE_NAME, new Route('my-plugin', RouteTest::HOOK));
        $this->assertNotSame($router->getHash(), $other->getHash());
    }
}
