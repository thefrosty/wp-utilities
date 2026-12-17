<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Api\Router;

use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use WP;
use function do_action;
use function flush_rewrite_rules;
use function get_option;
use function is_readable;
use function locate_template;
use function sprintf;
use function update_option;

/**
 * Class Processor
 * Hooks a {@see Router} into WordPress: registers its rewrite rules on `init` (flushing them when the routes change),
 * matches the request on `parse_request`, fires the route's action on `template_redirect` and loads its template on
 * `template_include`: the theme's copy if it has one, otherwise the plugin's.
 * @package TheFrosty\WpUtilities\Api\Router
 */
class Processor extends AbstractHookProvider
{

    /**
     * The option that stores the router's hash, so the rewrite rules are only flushed when the routes change. The
     * route variable fills the placeholder, so each router has its own option.
     */
    public const string OPTION_HASH_FORMAT = 'wp_utilities_router_%s_hash';

    /**
     * The route the current request matched, if any.
     * @var Route|null $matchedRoute
     */
    private ?Route $matchedRoute = null;

    /**
     * Processor constructor.
     * @param Router $router
     */
    public function __construct(private readonly Router $router)
    {
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('init', [$this, 'registerRoutes']);
        $this->addAction('parse_request', [$this, 'matchRequest']);
        $this->addAction('template_redirect', [$this, 'doRouteHook']);
        $this->addFilter('template_include', [$this, 'includeRouteTemplate']);
    }

    /**
     * Get the router.
     * @return Router
     */
    public function getRouter(): Router
    {
        return $this->router;
    }

    /**
     * Get the route the current request matched, or null.
     * @return Route|null
     */
    public function getMatchedRoute(): ?Route
    {
        return $this->matchedRoute;
    }

    /**
     * Get the name of the option that stores the router's hash.
     * @return string
     */
    public function getHashOptionName(): string
    {
        return sprintf(self::OPTION_HASH_FORMAT, $this->router->getRouteVariable());
    }

    /**
     * Add the router's rewrite rules, and flush the rewrite rules when the routes changed since the last flush.
     */
    protected function registerRoutes(): void
    {
        $this->router->compile();

        $hash = $this->router->getHash();
        $option = $this->getHashOptionName();
        if (get_option($option) === $hash) {
            return;
        }

        flush_rewrite_rules(false);
        update_option($option, $hash, false);
    }

    /**
     * Match the request to a route.
     * @param WP $wp
     */
    protected function matchRequest(WP $wp): void
    {
        $this->matchedRoute = $this->router->match($wp->query_vars);
    }

    /**
     * Fire the matched route's action, with the route. The action runs before the template loads, so it can redirect,
     * output a response and exit, or set things up for the template.
     */
    protected function doRouteHook(): void
    {
        $hook = $this->matchedRoute?->getHook();
        if ($hook === null) {
            return;
        }

        do_action($hook, $this->matchedRoute);
    }

    /**
     * Load the matched route's template: the child theme's, else the parent theme's, else the plugin's template path.
     * WordPress' own template stays when none of them exist.
     * @param string $template
     * @return string
     */
    protected function includeRouteTemplate(string $template): string
    {
        $routeTemplate = $this->matchedRoute?->getTemplate();
        if ($routeTemplate === null) {
            return $template;
        }

        $themeTemplate = locate_template($routeTemplate);
        if ($themeTemplate !== '') {
            return $themeTemplate;
        }

        $pluginTemplate = $this->matchedRoute->getTemplatePath();

        return $pluginTemplate !== null && is_readable($pluginTemplate) ? $pluginTemplate : $template;
    }
}
