# Router

`TheFrosty\WpUtilities\Api\Router` maps front-end URL paths, like `/my-plugin/redirect/`, to an action hook and/or a
theme template, using WordPress' rewrite API. There are no post types or pages behind the paths.

It has three classes:

| Class | Purpose |
|---|---|
| `Route` | A path, plus the action fired and/or the theme template loaded when the path is requested. |
| `Router` | Holds the named routes, turns them into rewrite rules and matches a request back to its route. |
| `Processor` | The hook provider: it connects a `Router` to WordPress. |

The design follows Carl Alexander's
[WordPress router](https://gist.github.com/carlalexander/ea15aea001f5cfc611d8), rewritten for PHP 8.4 and this
package's conventions.

## Quick start

```php
use TheFrosty\WpUtilities\Api\Router\Processor;
use TheFrosty\WpUtilities\Api\Router\Route;
use TheFrosty\WpUtilities\Api\Router\Router;
use TheFrosty\WpUtilities\Plugin\PluginFactory;

$router = new Router('my_plugin_route')
    // GET /my-plugin/ loads my-plugin.php from the (child) theme.
    ->addRoute('my_plugin_index', new Route('my-plugin', template: 'my-plugin.php'))
    // GET /my-plugin/redirect/ fires the my_plugin_redirect action.
    ->addRoute('my_plugin_redirect', new Route('my-plugin/redirect', 'my_plugin_redirect'));

PluginFactory::create('my-plugin')
    ->add(new Processor($router))
    ->initialize();

add_action('my_plugin_redirect', static function (Route $route): void {
    $location = isset($_GET['location']) ? esc_url_raw(wp_unslash($_GET['location'])) : home_url('/');
    wp_safe_redirect($location);
    exit;
});
```

Use `wp_safe_redirect()` when the location comes from the request. It only redirects to your own host (and hosts you
add with the `allowed_redirect_hosts` filter), so the route can't be used as an open redirect.

The rewrite rules are flushed for you the first time the routes load and again whenever they change (see
[Flushing](#flushing-rewrite-rules)). Pretty permalinks must be on (Settings → Permalinks); with plain permalinks
WordPress doesn't use rewrite rules at all.

## Route

```php
new Route(string $path, ?string $hook = null, ?string $template = null);
```

| Argument | Description |
|---|---|
| `$path` | The path, relative to the home URL. Leading and trailing slashes are ignored, and a trailing slash is optional in the request. |
| `$hook` | The action fired on `template_redirect` when the route matches. It receives the `Route`. |
| `$template` | The theme template loaded on `template_include` when the route matches, found with `locate_template()` (child theme first, then parent). |

A route needs a hook, a template or both. The constructor throws `InvalidArgumentException` for an empty path, an
empty hook or template, or a route with neither.

The path becomes the rewrite rule regex `^{path}/?$`, so regex characters work, e.g. `my-plugin/(?:a|b)`. Escape them
to match them literally. A route only matches whole paths: `my-plugin` doesn't match `/my-plugin/other/`.

| Method | Returns |
|---|---|
| `getPath()` | The path, without leading or trailing slashes. |
| `getRegex()` | The rewrite rule regex, e.g. `^my-plugin/redirect/?$`. |
| `getHook()` / `hasHook()` | The action, or `null`, and whether there is one. |
| `getTemplate()` / `hasTemplate()` | The template, or `null`, and whether there is one. |

### Hook and template routes

- **Hook only:** the action runs on `template_redirect`, before any template loads. Redirect, or send a response and
  `exit`, e.g. with `wp_send_json()`. If the action returns without exiting, WordPress carries on and loads the
  template it would for the request (usually the blog index).
- **Template only:** the theme template replaces the one WordPress picked. If the theme has no such file, WordPress'
  template is kept.
- **Both:** the action runs first, so it can set things up (e.g. `set_query_var()`) for the template.

## Router

```php
new Router(string $routeVariable = Router::ROUTE_VARIABLE);
```

| Method | Description |
|---|---|
| `addRoute(string $name, Route $route)` | Adds a route. A route with the same name replaces the earlier one. Returns the router, so calls chain. |
| `addRoutes(array $routes)` | Adds routes keyed by name. |
| `getRoutes()` | The routes, by name. |
| `getRouteVariable()` | The query variable that carries the matched route's name. |
| `compile()` | Adds the rewrite tag and a rewrite rule per route. `Processor` calls it on `init`. |
| `match(array $queryVars)` | The route the query variables point to, or `null`. |
| `getHash()` | A hash of the route variable and routes, used to know when to flush. |

Route names and the route variable may only use lowercase letters, numbers, `_` and `-`. Anything else throws
`InvalidArgumentException`.

Each route's path rewrites to `index.php?{route variable}={route name}`. The rules go at the top, so a route wins
over a page or post with the same path. `compile()` also registers the route variable as a public query variable,
which is how `match()` reads it from `WP::$query_vars`.

The default route variable is `wp_utilities_route`. Give each router its own, usually prefixed with your plugin's
slug, when more than one router runs on a site: routers with the same variable see each other's route names.

## Processor

```php
new Processor(Router $router);
```

`Processor` extends `AbstractHookProvider`, so add it to your plugin like any other hook provider. It hooks into:

| Hook | What happens |
|---|---|
| `init` | Compiles the router's rewrite rules, and flushes the rewrite rules when the routes changed. |
| `parse_request` | Matches the request's query variables to a route. |
| `template_redirect` | Fires the matched route's action, with the `Route`. |
| `template_include` | Loads the matched route's template, if the theme has it. |

`getMatchedRoute()` returns the route the current request matched, or `null`. `getRouter()` returns the router.

### Flushing rewrite rules

On `init`, `Processor` compares the router's hash with the one it stored in the
`wp_utilities_router_{route variable}_hash` option (`getHashOptionName()`). When they differ, it runs
`flush_rewrite_rules(false)` and saves the new hash. So adding, removing or changing a route flushes the rules once,
and other requests don't flush at all. The flush is soft: it doesn't rewrite `.htaccess`.

Add your routes before `init`, or on `init` before priority 10, so they're in the router when `Processor` compiles
it.

When your plugin is deactivated, delete the option so the next activation flushes again, and delete the stored
rewrite rules so WordPress rebuilds them without your routes on the next request. Flushing here wouldn't work: the
plugin is still loaded during deactivation, so its routes would be added straight back.

```php
$processor = new Processor($router);

register_deactivation_hook(__FILE__, static function () use ($processor): void {
    delete_option($processor->getHashOptionName());
    delete_option('rewrite_rules');
});
```
