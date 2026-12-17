<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Api\Router;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use TheFrosty\WpUtilities\Api\Router\Route;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;

/**
 * Class RouteTest
 * @package TheFrosty\WpUtilities\Tests\Api\Router
 */
#[CoversClass(Route::class)]
#[Group('api')]
class RouteTest extends TestCase
{
    public const string HOOK = 'my_plugin_redirect';
    public const string TEMPLATE = 'my-plugin.php';

    /**
     * Invalid constructor arguments.
     * @return array<string, array{0: string, 1: string|null, 2: string|null, 3?: string|null}>
     */
    public static function invalidRoutes(): array
    {
        return [
            'empty path' => ['', self::HOOK, null],
            'slashes only' => ['//', null, self::TEMPLATE],
            'empty hook' => ['my-plugin', '', null],
            'empty template' => ['my-plugin', null, ''],
            'empty template path' => ['my-plugin', null, self::TEMPLATE, ''],
            'no hook or template' => ['my-plugin', null, null],
        ];
    }

    public function testHookRoute(): void
    {
        $route = new Route('/my-plugin/redirect/', self::HOOK);

        $this->assertSame('my-plugin/redirect', $route->getPath());
        $this->assertSame('^my-plugin/redirect/?$', $route->getRegex());
        $this->assertTrue($route->hasHook());
        $this->assertSame(self::HOOK, $route->getHook());
        $this->assertFalse($route->hasTemplate());
        $this->assertNull($route->getTemplate());
    }

    public function testTemplateRoute(): void
    {
        $route = new Route('my-plugin', template: self::TEMPLATE);

        $this->assertSame('my-plugin', $route->getPath());
        $this->assertFalse($route->hasHook());
        $this->assertNull($route->getHook());
        $this->assertTrue($route->hasTemplate());
        $this->assertSame(self::TEMPLATE, $route->getTemplate());
        $this->assertFalse($route->hasTemplatePath());
        $this->assertNull($route->getTemplatePath());
    }

    public function testPluginTemplateRoute(): void
    {
        $path = '/plugins/my-plugin/templates/' . self::TEMPLATE;
        $route = new Route('my-plugin', templatePath: $path);

        // The theme override defaults to the plugin template's file name.
        $this->assertSame(self::TEMPLATE, $route->getTemplate());
        $this->assertTrue($route->hasTemplatePath());
        $this->assertSame($path, $route->getTemplatePath());

        $route = new Route('my-plugin', template: 'my-plugin/index.php', templatePath: $path);
        $this->assertSame('my-plugin/index.php', $route->getTemplate());
    }

    public function testRouteWithAHookAndATemplate(): void
    {
        $route = new Route('my-plugin', self::HOOK, self::TEMPLATE);

        $this->assertTrue($route->hasHook());
        $this->assertTrue($route->hasTemplate());
    }

    #[DataProvider('invalidRoutes')]
    public function testInvalidRoutesThrow(
        string $path,
        ?string $hook,
        ?string $template,
        ?string $templatePath = null
    ): void {
        $this->expectException(InvalidArgumentException::class);
        new Route($path, $hook, $template, $templatePath);
    }
}
