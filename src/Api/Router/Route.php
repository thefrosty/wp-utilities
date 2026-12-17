<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Api\Router;

use InvalidArgumentException;
use function basename;
use function sprintf;
use function trim;

/**
 * Class Route
 * A front-end URL path, and the action hook it fires and/or the template it loads when it's requested. A template can
 * ship with the plugin ($templatePath) and still be overridden by a theme file of the same name.
 * @package TheFrosty\WpUtilities\Api\Router
 */
readonly class Route
{

    /**
     * The format of the rewrite rule regex for a path: the path, with an optional trailing slash.
     */
    private const string REGEX_FORMAT = '^%s/?$';

    /**
     * The path delimiter trimmed from both ends of a path.
     */
    private const string PATH_DELIMITER = '/';

    /**
     * The path, without leading or trailing slashes.
     * @var string $path
     */
    private string $path;

    /**
     * The template's name in the theme, e.g. `my-plugin.php`.
     * @var string|null $template
     */
    private ?string $template;

    /**
     * Route constructor.
     * @param string $path The URL path, relative to the site's home URL, e.g. `my-plugin/redirect`. It's used as a
     *     rewrite rule regex, so regex characters work but must be escaped to match literally. Leading and trailing
     *     slashes are ignored.
     * @param string|null $hook The action fired on `template_redirect` when the route matches.
     * @param string|null $template The template loaded when the route matches, looked up in the child theme then the
     *     parent theme with `locate_template()`, e.g. `my-plugin.php` or `my-plugin/index.php`. Defaults to the file
     *     name of $templatePath.
     * @param string|null $templatePath The absolute path of the plugin's own template file, loaded when the theme has
     *     no $template. A theme overrides it by adding a file named $template.
     * @throws InvalidArgumentException When the path is empty, a hook, template or template path is empty, or there's
     *     neither a hook nor a template.
     */
    public function __construct(
        string $path,
        private ?string $hook = null,
        ?string $template = null,
        private ?string $templatePath = null
    ) {
        $path = trim($path, self::PATH_DELIMITER);
        if ($path === '') {
            throw new InvalidArgumentException('A route needs a path.');
        }

        if ($hook === '' || $template === '' || $templatePath === '') {
            throw new InvalidArgumentException(
                sprintf('The route "%s" has an empty hook, template or template path.', $path)
            );
        }

        $template ??= $templatePath !== null ? basename($templatePath) : null;
        if ($hook === null && $template === null) {
            throw new InvalidArgumentException(sprintf('The route "%s" needs a hook, a template or both.', $path));
        }

        $this->path = $path;
        $this->template = $template;
    }

    /**
     * Get the path, without leading or trailing slashes.
     * @return string
     */
    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * Get the rewrite rule regex for the path, e.g. `^my-plugin/redirect/?$`.
     * @return string
     */
    public function getRegex(): string
    {
        return sprintf(self::REGEX_FORMAT, $this->path);
    }

    /**
     * Get the action fired on `template_redirect` when the route matches.
     * @return string|null
     */
    public function getHook(): ?string
    {
        return $this->hook;
    }

    /**
     * Get the template's name in the theme.
     * @return string|null
     */
    public function getTemplate(): ?string
    {
        return $this->template;
    }

    /**
     * Whether the route fires an action.
     * @return bool
     */
    public function hasHook(): bool
    {
        return $this->hook !== null;
    }

    /**
     * Whether the route loads a template.
     * @return bool
     */
    public function hasTemplate(): bool
    {
        return $this->template !== null;
    }

    /**
     * Get the absolute path of the plugin's own template, used when the theme doesn't have one.
     * @return string|null
     */
    public function getTemplatePath(): ?string
    {
        return $this->templatePath;
    }

    /**
     * Whether the route has a plugin template to fall back to.
     * @return bool
     */
    public function hasTemplatePath(): bool
    {
        return $this->templatePath !== null;
    }
}
