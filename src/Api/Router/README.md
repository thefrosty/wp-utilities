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

## Hotwire (Turbo)

The router works with [Hotwire's Turbo](https://turbo.hotwired.dev/), which updates parts of a page from HTML the
server sends, with no custom JavaScript. The `Hotwire` namespace is optional; nothing in the router needs it.

| Class | Purpose |
|---|---|
| `Hotwire\HotwireAssets` | Hook provider: loads Turbo on the front end as a script module and registers Stimulus. |
| `Hotwire\TurboRequest` | What Turbo asked for: a Turbo Frame (`getFrameId()`) or a Turbo Stream response (`acceptsStream()`). |
| `Hotwire\TurboStream` | Builds `<turbo-stream>` actions and sends them as the response. |

```php
use TheFrosty\WpUtilities\Api\Router\Hotwire\HotwireAssets;
use TheFrosty\WpUtilities\Api\Router\Hotwire\TurboRequest;

PluginFactory::create('my-plugin')
    ->add(new HotwireAssets())
    // With a TurboRequest, Turbo Frame requests load frame templates (see below).
    ->add(new Processor($router, TurboRequest::fromGlobals()))
    ->initialize();
```

### Loading Turbo

`HotwireAssets` loads [Turbo](https://turbo.hotwired.dev/) 8 (`HotwireAssets::TURBO_VERSION`) from jsDelivr as the
`@hotwired/turbo` script module, on every front-end page. Its own small module, `assets/js/hotwire.js`, imports Turbo
and applies the Drive setting.

**Turbo Drive is off by default.** Drive turns every link and form into a fetch that swaps the page's `<body>`, and
many plugins and themes break silently under it: inline scripts, `jQuery(document).ready()` and `wp_footer` scripts
that expect a full page load. Turbo Frames work without it, and a link or form outside a frame opts in to Turbo with
`data-turbo="true"`. Turn Drive on for the whole site with `new HotwireAssets(drive: true)`, or per request:

```php
$processor = new Processor($router, TurboRequest::fromGlobals());

// Drive only on the plugin's routes.
add_filter(HotwireAssets::TAG_FILTER_DRIVE, static fn(): bool => $processor->getMatchedRoute() !== null);
```

`HotwireAssets::TAG_FILTER_ENQUEUE` (default `true`) decides whether Turbo loads on a request at all. Return `false` to
load it only where you use it.

[Stimulus](https://stimulus.hotwired.dev/) is registered as the `@hotwired/stimulus` module but isn't loaded unless one
of your modules depends on it:

```php
wp_enqueue_script_module(
    'my-plugin/controllers',
    plugins_url('assets/js/controllers.js', __FILE__),
    [HotwireAssets::MODULE_STIMULUS]
);
```

```js
// assets/js/controllers.js
import { Application, Controller } from '@hotwired/stimulus'

const application = Application.start()
application.register('cart', class extends Controller {
  static targets = ['count']
})
```

### Turbo Frames

A link or form inside `<turbo-frame id="cart">` loads its URL with a `Turbo-Frame: cart` header, and Turbo swaps in
the `<turbo-frame id="cart">` from the response. Give `Processor` a `TurboRequest`, and a frame request for a template
route loads the route's **frame template** when there is one: the template name with `-frame` before its extension
(`Processor::getFrameTemplate()`). It's looked up like the page template: child theme, parent theme, then next to the
plugin template.

| Route | Page request | Frame request |
|---|---|---|
| `template: 'cart.php'` | `cart.php` | `cart-frame.php`, else `cart.php` |
| `templatePath: __DIR__ . '/templates/cart.php'` | theme `cart.php`, else `templates/cart.php` | theme `cart-frame.php`, else `templates/cart-frame.php`, else the page template |

The frame template only needs the frame, so it skips `get_header()` and `get_footer()`:

```php
<?php // templates/cart-frame.php ?>
<turbo-frame id="cart">
    <?php echo esc_html(sprintf('%d items', my_plugin_cart_count())); ?>
</turbo-frame>
```

Without a frame template, the full page renders and Turbo picks the frame out of it, which still works but costs a
whole page render.

### Turbo Streams

A Turbo Stream response changes any elements on the page: `append`, `prepend`, `replace`, `update`, `remove`,
`before`, `after` and `refresh`. Turbo asks for one when a form is submitted (`TurboRequest::acceptsStream()`). It's a
natural fit for a hook route:

```php
use TheFrosty\WpUtilities\Api\Router\Hotwire\TurboRequest;
use TheFrosty\WpUtilities\Api\Router\Hotwire\TurboStream;

$router->addRoute('my_plugin_add_to_cart', new Route('my-plugin/cart/add', 'my_plugin_add_to_cart'));

add_action('my_plugin_add_to_cart', static function (): void {
    check_admin_referer('my_plugin_add_to_cart');
    $count = my_plugin_add_to_cart(absint($_POST['product_id'] ?? 0));

    if (!TurboRequest::fromGlobals()->acceptsStream()) {
        wp_safe_redirect(wp_get_referer() ?: home_url('/'), 303);
        exit;
    }

    TurboStream::send(
        TurboStream::update('cart-count', esc_html((string)$count)),
        TurboStream::append('notices', '<p class="notice">' . esc_html__('Added to your cart.', 'my-plugin') . '</p>')
    );
});
```

```php
<?php // data-turbo="true" opts the form in to Turbo while Drive is off. ?>
<form action="<?php echo esc_url(home_url('/my-plugin/cart/add/')); ?>" method="post" data-turbo="true">
    <?php wp_nonce_field('my_plugin_add_to_cart'); ?>
    <input type="hidden" name="product_id" value="42">
    <button>Add to cart</button>
</form>
<span id="cart-count">2</span>
<div id="notices"></div>
```

- `TurboStream::send()` sets the `text/vnd.turbo-stream.html` content type, prints the streams and exits. Use
  `TurboStream::toResponse()` for a Symfony `Response` instead, or `TurboStream::renderAll()` for the markup only.
- The HTML is sent as you give it: escape whatever came from the request or the database.
- `new TurboStream(TurboStream::ACTION_REMOVE, '.notice', multiple: true)` targets a CSS selector (`targets`)
  instead of one id.
- A form Turbo submits must answer with a stream, a redirect (303) or an error status (e.g. 422 with the form's
  errors). A plain 200 page is ignored. Keep the redirect for browsers without JavaScript, as above.

Streams over WebSockets or server-sent events (broadcasting changes to every open page) need a long-lived connection
that PHP and WordPress don't keep, so they need a service such as Mercure or Pusher. Streams in response to a form or
link don't.
