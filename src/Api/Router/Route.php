<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Api\Router;

use InvalidArgumentException;
use function sprintf;
use function trim;

/**
 * Class Route
 * A front-end URL path, and the action hook it fires and/or the theme template it loads when it's requested.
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
     * Route constructor.
     * @param string $path The URL path, relative to the site's home URL, e.g. `my-plugin/redirect`. It's used as a
     *     rewrite rule regex, so regex characters work but must be escaped to match literally. Leading and trailing
     *     slashes are ignored.
     * @param string|null $hook The action fired on `template_redirect` when the route matches.
     * @param string|null $template The theme template (found with `locate_template()`) loaded when the route matches.
     * @throws InvalidArgumentException When the path is empty, a hook or template is empty, or neither is set.
     */
    public function __construct(string $path, private ?string $hook = null, private ?string $template = null)
    {
        $path = trim($path, self::PATH_DELIMITER);
        if ($path === '') {
            throw new InvalidArgumentException('A route needs a path.');
        }

        if ($hook === '' || $template === '') {
            throw new InvalidArgumentException(sprintf('The route "%s" has an empty hook or template.', $path));
        }

        if ($hook === null && $template === null) {
            throw new InvalidArgumentException(sprintf('The route "%s" needs a hook, a template or both.', $path));
        }

        $this->path = $path;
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
     * Get the theme template loaded when the route matches.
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
}
