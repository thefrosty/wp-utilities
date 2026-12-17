<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Api\Router;

use TheFrosty\WpUtilities\Api\Router\Hotwire\TurboRequest;
use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use WP;
use function do_action;
use function flush_rewrite_rules;
use function get_option;
use function is_readable;
use function locate_template;
use function preg_replace;
use function sprintf;
use function update_option;

/**
 * Class Processor
 * Hooks a {@see Router} into WordPress: registers its rewrite rules on `init` (flushing them when the routes change),
 * matches the request on `parse_request`, fires the route's action on `template_redirect` and loads its template on
 * `template_include`: the theme's copy if it has one, otherwise the plugin's. With a {@see TurboRequest}, a Turbo Frame
 * request loads the route's frame template (`{template}-frame.php`) when there is one.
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
     * Inserted before a template's extension for its Turbo Frame template: `cart.php` → `cart-frame.php`.
     */
    public const string FRAME_TEMPLATE_SUFFIX = '-frame';

    /**
     * Matches the end of a template name, before its extension if it has one.
     */
    private const string FRAME_TEMPLATE_PATTERN = '/(\.[^.\/]+)?$/';

    /**
     * The route the current request matched, if any.
     * @var Route|null $matchedRoute
     */
    private ?Route $matchedRoute = null;

    /**
     * Processor constructor.
     * @param Router $router
     * @param TurboRequest|null $turboRequest Pass `TurboRequest::fromGlobals()` to load frame templates for Turbo Frame
     *     requests.
     */
    public function __construct(private readonly Router $router, private readonly ?TurboRequest $turboRequest = null)
    {
    }

    /**
     * Get the Turbo Frame template name for a template name or path: `cart.php` → `cart-frame.php`.
     * @param string $template
     * @return string
     */
    public static function getFrameTemplate(string $template): string
    {
        return (string)preg_replace(self::FRAME_TEMPLATE_PATTERN, self::FRAME_TEMPLATE_SUFFIX . '$1', $template, 1);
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
     * For a Turbo Frame request, the frame template is tried first, in the same order. WordPress' own template stays
     * when none of them exist.
     * @param string $template
     * @return string
     */
    protected function includeRouteTemplate(string $template): string
    {
        $routeTemplate = $this->matchedRoute?->getTemplate();
        if ($routeTemplate === null) {
            return $template;
        }

        $pluginTemplate = $this->matchedRoute->getTemplatePath();
        if ($this->turboRequest?->isFrameRequest() === true) {
            $frameTemplate = $this->locateRouteTemplate(
                self::getFrameTemplate($routeTemplate),
                $pluginTemplate !== null ? self::getFrameTemplate($pluginTemplate) : null
            );
            if ($frameTemplate !== null) {
                return $frameTemplate;
            }
        }

        return $this->locateRouteTemplate($routeTemplate, $pluginTemplate) ?? $template;
    }

    /**
     * Find a template in the child theme, then the parent theme, then at the plugin's path.
     * @param string $themeTemplate The template's name in the theme.
     * @param string|null $pluginTemplate The plugin template's absolute path.
     * @return string|null
     */
    private function locateRouteTemplate(string $themeTemplate, ?string $pluginTemplate): ?string
    {
        $located = locate_template($themeTemplate);
        if ($located !== '') {
            return $located;
        }

        return $pluginTemplate !== null && is_readable($pluginTemplate) ? $pluginTemplate : null;
    }
}
