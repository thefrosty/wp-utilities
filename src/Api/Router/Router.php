<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Api\Router;

use InvalidArgumentException;
use function add_rewrite_rule;
use function add_rewrite_tag;
use function array_map;
use function hash;
use function is_string;
use function preg_match;
use function sprintf;
use function wp_json_encode;

/**
 * Class Router
 * Holds named routes and turns them into WordPress rewrite rules: each route's path rewrites to
 * `index.php?{route variable}={route name}`, so a request can be matched back to its route.
 * @package TheFrosty\WpUtilities\Api\Router
 */
class Router
{

    /**
     * The default query variable that carries the matched route's name.
     */
    public const string ROUTE_VARIABLE = 'wp_utilities_route';

    /**
     * Allowed characters in a route variable (a query variable) and a route name (its value in the rewrite).
     */
    private const string NAME_PATTERN = '/^[a-z0-9_-]+$/';

    /**
     * The rewrite tag format: the route variable between percent signs.
     */
    private const string TAG_FORMAT = '%%%s%%';

    /**
     * The regex the rewrite tag matches.
     */
    private const string TAG_REGEX = '([a-z0-9_-]+)';

    /**
     * The rewrite rule's query: the route variable set to the route's name.
     */
    private const string QUERY_FORMAT = 'index.php?%s=%s';

    /**
     * Where the rewrite rules go: before WordPress' own rules, so a route wins over a page with the same path.
     */
    private const string RULE_POSITION = 'top';

    /**
     * The hash algorithm for {@see self::getHash()}.
     */
    private const string HASH_ALGORITHM = 'sha256';

    /**
     * The routes, by name.
     * @var array<string, Route>
     */
    private array $routes = [];

    /**
     * Router constructor.
     * @param string $routeVariable The query variable that carries the matched route's name. Use your own (e.g. your
     *     plugin's prefix) when more than one router runs on a site.
     * @throws InvalidArgumentException When the route variable has characters other than a-z, 0-9, `_` and `-`.
     */
    public function __construct(private readonly string $routeVariable = self::ROUTE_VARIABLE)
    {
        $this->assertName($routeVariable);
    }

    /**
     * Add a route. A route with the same name replaces the earlier one.
     * @param string $name The route's name: a-z, 0-9, `_` and `-`.
     * @param Route $route
     * @return static
     * @throws InvalidArgumentException When the name has other characters.
     */
    public function addRoute(string $name, Route $route): static
    {
        $this->assertName($name);
        $this->routes[$name] = $route;

        return $this;
    }

    /**
     * Add routes, by name.
     * @param array<string, Route> $routes
     * @return static
     * @throws InvalidArgumentException When a name has characters other than a-z, 0-9, `_` and `-`.
     */
    public function addRoutes(array $routes): static
    {
        foreach ($routes as $name => $route) {
            $this->addRoute((string)$name, $route);
        }

        return $this;
    }

    /**
     * Get the routes, by name.
     * @return array<string, Route>
     */
    public function getRoutes(): array
    {
        return $this->routes;
    }

    /**
     * Get the query variable that carries the matched route's name.
     * @return string
     */
    public function getRouteVariable(): string
    {
        return $this->routeVariable;
    }

    /**
     * Add the rewrite tag (which registers the route variable as a public query variable) and a rewrite rule for
     * each route. Call it on `init`; the rules only take effect after the rewrite rules are flushed.
     */
    public function compile(): void
    {
        add_rewrite_tag(sprintf(self::TAG_FORMAT, $this->routeVariable), self::TAG_REGEX);

        foreach ($this->routes as $name => $route) {
            add_rewrite_rule(
                $route->getRegex(),
                sprintf(self::QUERY_FORMAT, $this->routeVariable, $name),
                self::RULE_POSITION
            );
        }
    }

    /**
     * Find the route a request's query variables point to.
     * @param array<string, mixed> $queryVars The request's query variables, e.g. `WP::$query_vars`.
     * @return Route|null The route, or null when the request isn't for one of this router's routes.
     */
    public function match(array $queryVars): ?Route
    {
        $name = $queryVars[$this->routeVariable] ?? null;
        if (!is_string($name)) {
            return null;
        }

        return $this->routes[$name] ?? null;
    }

    /**
     * Get a hash of the route variable and every route, which changes when the rewrite rules need flushing.
     * @return string
     */
    public function getHash(): string
    {
        $routes = array_map(
            static fn(Route $route): array => [$route->getPath(), $route->getHook(), $route->getTemplate()],
            $this->routes
        );

        return hash(self::HASH_ALGORITHM, (string)wp_json_encode([$this->routeVariable, $routes]));
    }

    /**
     * Check a route variable or route name only has a-z, 0-9, `_` and `-`.
     * @param string $name
     * @throws InvalidArgumentException
     */
    private function assertName(string $name): void
    {
        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw new InvalidArgumentException(
                sprintf('"%s" may only use lowercase letters, numbers, underscores and hyphens.', $name)
            );
        }
    }
}
