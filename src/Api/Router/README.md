# Router

`TheFrosty\WpUtilities\Api\Router` maps front-end URL paths, like `/my-plugin/redirect/`, to an action hook and/or a
theme template, using WordPress' rewrite API. There are no post types or pages behind the paths.

It has three classes:

| Class | Purpose |
|---|---|
| `Route` | A path, plus the action fired and/or the template loaded when the path is requested. |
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
    // GET /my-plugin/ loads the plugin's templates/my-plugin.php, unless the theme has a my-plugin.php.
    ->addRoute('my_plugin_index', new Route('my-plugin', templatePath: __DIR__ . '/templates/my-plugin.php'))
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
new Route(string $path, ?string $hook = null, ?string $template = null, ?string $templatePath = null);
```

| Argument | Description |
|---|---|
| `$path` | The path, relative to the home URL. Leading and trailing slashes are ignored, and a trailing slash is optional in the request. |
| `$hook` | The action fired on `template_redirect` when the route matches. It receives the `Route`. |
| `$template` | The template's name in the theme, loaded on `template_include` when the route matches, e.g. `my-plugin.php` or `my-plugin/index.php`. Defaults to the file name of `$templatePath`. |
| `$templatePath` | The absolute path of your plugin's own template, loaded when the theme has no `$template`. |

A route needs a hook, a template (a `$template`, a `$templatePath` or both) or both. The constructor throws
`InvalidArgumentException` for an empty path, an empty hook, template or template path, or a route with no hook and
no template.

The path becomes the rewrite rule regex `^{path}/?$`, so regex characters work, e.g. `my-plugin/(?:a|b)`. Escape them
to match them literally. A route only matches whole paths: `my-plugin` doesn't match `/my-plugin/other/`.

| Method | Returns |
|---|---|
| `getPath()` | The path, without leading or trailing slashes. |
| `getRegex()` | The rewrite rule regex, e.g. `^my-plugin/redirect/?$`. |
| `getHook()` / `hasHook()` | The action, or `null`, and whether there is one. |
| `getTemplate()` / `hasTemplate()` | The template's name in the theme, or `null`, and whether there is one. |
| `getTemplatePath()` / `hasTemplatePath()` | The plugin template's path, or `null`, and whether there is one. |

### Templates and theme overrides

The template is looked up in this order, and the first that exists loads:

1. The child theme's `$template`.
2. The parent theme's `$template`.
3. Your plugin's `$templatePath`.
4. WordPress' own template for the request.

So ship a template with your plugin and themes can still override it, the way WooCommerce templates work. To keep
theme overrides in a folder, name it in `$template`:

```php
// The theme overrides it with my-plugin/archive.php.
new Route(
    'my-plugin/archive',
    template: 'my-plugin/archive.php',
    templatePath: __DIR__ . '/templates/archive.php'
);
```

Leave out `$templatePath` to only load a theme template, and leave out `$template` to use the plugin template's file
name in the theme.

### Hook and template routes

- **Hook only:** the action runs on `template_redirect`, before any template loads. Redirect, or send a response and
  `exit`, e.g. with `wp_send_json()`. If the action returns without exiting, WordPress carries on and loads the
  template it would for the request (usually the blog index).
- **Template only:** the route's template replaces the one WordPress picked (see
  [Templates and theme overrides](#templates-and-theme-overrides)). If neither the theme nor your plugin has it,
  WordPress' template is kept.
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
| `template_include` | Loads the matched route's template: the theme's copy, else your plugin's. |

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
