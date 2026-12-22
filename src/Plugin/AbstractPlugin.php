<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Plugin;

use InvalidArgumentException;
use function add_action;
use function call_user_func;
use function filemtime;
use function is_a;
use function is_admin;
use function ltrim;
use function rtrim;
use function sprintf;

/**
 * Base plugin class.
 * phpcs:disable Squiz.Commenting.FunctionComment.MissingParamTag
 * @package TheFrosty\WpUtilities\Plugin
 * @see \TheFrosty\WpUtilities\Tests\Plugin\AbstractPluginTest
 */
abstract class AbstractPlugin implements PluginInterface
{

    /**
     * Plugin basename.
     * Ex: plugin-name/plugin-name.php
     * @var string|null $basename
     */
    private ?string $basename = null;

    /**
     * Absolute path to the main plugin directory.
     * @var string|null $directory
     */
    private ?string $directory = null;

    /**
     * TemplateLoaderInterface object.
     * @var TemplateLoaderInterface $template_loader
     */
    private TemplateLoaderInterface $template_loader;

    /**
     * Init object.
     * @var Init $init
     */
    private Init $init;

    /**
     * Absolute path to the main plugin file.
     * @var string|null $file
     */
    private ?string $file = null;

    /**
     * Plugin identifier.
     * @var string|null $slug
     */
    private ?string $slug = null;

    /**
     * URL to the main plugin directory.
     * @var string|null $url
     */
    private ?string $url = null;

    /**
     * Retrieve the absolute path for the main plugin file.
     * {@inheritdoc}
     */
    public function getBasename(): string
    {
        return $this->basename;
    }

    /**
     * Set the plugin basename.
     * {@inheritdoc}
     * @return $this
     */
    public function setBasename(string $basename): self
    {
        $this->basename = $basename;

        return $this;
    }

    /**
     * Retrieve the plugin directory.
     * {@inheritdoc}
     */
    public function getDirectory(): string
    {
        return $this->directory;
    }

    /**
     * Set the plugin's directory.
     * {@inheritdoc}
     * @return $this
     */
    public function setDirectory(string $directory): self
    {
        $this->directory = rtrim($directory, '/') . '/';

        return $this;
    }

    /**
     * Retrieve the path to a file in the plugin.
     * {@inheritdoc}
     * @return string
     */
    public function getPath(string $path = ''): string
    {
        return $this->directory . ltrim($path, '/');
    }

    /**
     * Retrieve the TemplateLoaderInterface object.
     * {@inheritdoc}
     * @return TemplateLoaderInterface
     */
    public function getTemplateLoader(): TemplateLoaderInterface
    {
        return $this->template_loader;
    }

    /**
     * Set the TemplateLoaderInterface object.
     * {@inheritdoc}
     * @return $this
     */
    public function setTemplateLoader(TemplateLoaderInterface $template_loader): self
    {
        $this->template_loader = $template_loader;

        return $this;
    }

    /**
     * Return the Init object.
     * {@inheritdoc}
     */
    public function getInit(): Init
    {
        return $this->init;
    }

    /**
     * {@inheritdoc}
     * @return $this
     */
    public function setInit(Init $init): self
    {
        $this->init = $init;

        return $this;
    }

    /**
     * Retrieve the absolute path for the main plugin file.
     * @return string
     */
    public function getFile(): string
    {
        return $this->file;
    }

    /**
     * Returns the time the file was last modified, or FALSE on failure.
     * The time is returned as a Unix timestamp, which is suitable for the date() function.
     * @param string $path Optional. Path relative to the plugin root.
     * @return string|null
     */
    public function getFileTime(string $path = ''): ?string
    {
        $file_time = filemtime($this->getPath($path));

        return $file_time ? (string)$file_time : null;
    }

    /**
     * Set the path to the main plugin file.
     * {@inheritdoc}
     * @return $this
     */
    public function setFile(string $file): self
    {
        $this->file = $file;

        return $this;
    }

    /**
     * Retrieve the plugin identifier.
     * {@inheritdoc}
     */
    public function getSlug(): string
    {
        return $this->slug;
    }

    /**
     * Set the plugin identifier.
     * {@inheritdoc}
     * @return $this
     */
    public function setSlug(string $slug): self
    {
        $this->slug = $slug;

        return $this;
    }

    /**
     * Retrieve the URL for a file in the plugin.
     * {@inheritdoc}
     */
    public function getUrl(string $path = ''): string
    {
        return $this->url . ltrim($path, '/');
    }

    /**
     * Set the URL for plugin directory root.
     * {@inheritdoc}
     * @return $this
     */
    public function setUrl(string $url): self
    {
        $this->url = rtrim($url, '/') . '/';

        return $this;
    }

    /**
     * Register a hook provider.
     * {@inheritdoc}
     * @return $this
     */
    public function add(WpHooksInterface $wp_hooks): self
    {
        $this->getInit()->register($wp_hooks, $this);

        return $this;
    }

    /**
     * Register a hook provider when a specific condition is met.
     * {@inheritdoc}
     * @return $this
     * @throws InvalidArgumentException
     */
    public function addIfCondition(string $wp_hook, bool $condition): self
    {
        if ($condition && $this->classImplementsWpHooks($wp_hook)) {
            $this->getInit()->register($this->getWpHook($wp_hook), $this);
        }

        return $this;
    }

    /**
     * Register a hook provider when a specific condition is met after a deferred action is met on a custom hook.
     * Useful when a function might not be loaded until after `plugins_loaded` or `init`.
     * {@inheritdoc}
     * @return $this
     * @throws InvalidArgumentException
     */
    public function addIfConditionDeferred(
        string $wp_hook,
        bool $condition,
        string $deferred_tag = 'plugins_loaded'
    ): self {
        add_action($deferred_tag, function () use ($wp_hook, $condition): void {
            $this->addIfCondition($wp_hook, $condition);
        });

        return $this;
    }

    /**
     * Register a hook provider when a specific condition is met on a custom hook.
     * {@inheritdoc}
     * @return $this
     * @throws InvalidArgumentException
     */
    public function addOnCondition(
        string $wp_hook,
        callable $function,
        ?array $func_args = null,
        ?string $tag = null,
        ?int $priority = null,
        ?bool $admin_only = null,
        array $args = []
    ): self {
        $condition = empty($func_args) ? $function() : $function(...$func_args);
        if ($condition && $this->classImplementsWpHooks($wp_hook)) {
            return $this->addOnHook($wp_hook, $tag, $priority, $admin_only, $args);
        }

        return $this;
    }

    /**
     * Register a hook provider when a specific condition after a deferred action is met on a custom hook.
     * Useful when a function might not be loaded until after `plugins_loaded` or `init`.
     * {@inheritdoc}
     * @return $this
     * @throws InvalidArgumentException
     */
    public function addOnConditionDeferred(
        string $wp_hook,
        callable $function,
        ?array $func_args = null,
        string $deferred_tag = 'plugins_loaded',
        ?string $tag = null,
        ?int $priority = null,
        ?bool $admin_only = null,
        array $args = []
    ): self {
        add_action(
            $deferred_tag,
            function () use ($wp_hook, $function, $func_args, $tag, $priority, $admin_only, $args): void {
                $this->addOnCondition($wp_hook, $function, $func_args, $tag, $priority, $admin_only, $args);
            }
        );

        return $this;
    }

    /**
     * Register a hook provider on a specific action.
     * {@inheritdoc}
     * @return $this
     * @throws InvalidArgumentException
     */
    public function addOnHook(
        string $wp_hook,
        ?string $tag = null,
        ?int $priority = null,
        ?bool $admin_only = null,
        array $args = []
    ): self {
        $tag ??= PluginInterface::DEFAULT_TAG;
        add_action($tag, function () use ($wp_hook, $admin_only, $priority, $args, $tag): void {
            $priority = ($priority ?? PluginInterface::DEFAULT_PRIORITY) + 2;
            if ($admin_only === true && is_admin()) {
                $this->initiateWpHooks($wp_hook, $priority, $args, $tag);
            } elseif ($admin_only === false && !is_admin()) {
                $this->initiateWpHooks($wp_hook, $priority, $args, $tag);
            } elseif ($admin_only === null) {
                $this->initiateWpHooks($wp_hook, $priority, $args, $tag);
            }
        }, ($priority ?? PluginInterface::DEFAULT_PRIORITY) - 2);

        return $this;
    }

    /**
     * Register a hook provider after a deferred action is met on a custom hook.
     * Useful when a function might not be loaded until after `init`.
     * {@inheritdoc}
     * @return $this
     * @throws InvalidArgumentException
     */
    public function addOnHookDeferred(
        string $wp_hook,
        string $deferred_tag = 'init',
        ?string $tag = null,
        ?int $priority = null,
        ?bool $admin_only = null,
        array $args = [],
        ?int $deferred_priority = null,
    ): self {
        add_action($deferred_tag, function () use ($wp_hook, $tag, $admin_only, $priority, $args): void {
            $this->addOnHook($wp_hook, $tag, $priority, $admin_only, $args);
        }, $deferred_priority ?? 2);

        return $this;
    }

    /**
     * Initialize the Init `WpHooksInterface` objects.
     */
    public function initialize(): void
    {
        $this->getInit()->initialize();
    }

    /**
     * Initialize the late hook provider when it's been registered on an action hook.
     * @param string $wp_hook String value of the WpHooksInterface hook provider.
     * @param int|null $priority Optional. Used to specify the order in which the functions
     *                                  associated with a particular action are executed. Default 10.
     * @param array $args Argument unpacking via `...`.
     * @param string|null $tag The name of the action passed in from `addOnHook()`.
     */
    private function initiateWpHooks(
        string $wp_hook,
        ?int $priority = null,
        array $args = [],
        ?string $tag = null
    ): void {
        $this->getInit()->register($this->getWpHook($wp_hook, $args), $this);
        $this->initializeOnHook($tag ?? PluginInterface::DEFAULT_TAG, $priority ?? PluginInterface::DEFAULT_PRIORITY);
    }

    /**
     * Get the WpHook object.
     * @param string $wp_hook
     * @param array $args
     * @return WpHooksInterface
     * @throws InvalidArgumentException
     */
    private function getWpHook(string $wp_hook, array $args = []): WpHooksInterface
    {
        if (!$this->classImplementsWpHooks($wp_hook)) {
            throw new InvalidArgumentException(
                sprintf('Expected a class implementing %s, but got %s', WpHooksInterface::class, $wp_hook)
            );
        }

        return empty($args) ? new $wp_hook() : new $wp_hook(...$args);
    }

    /**
     * Iterate over all registered tag's and re-initialize the WpHooksInterface objects to
     * initiate their hooks on the appropriate registered action (tag).
     * @param string $tag The name of the action to which the $function_to_add is hooked.
     * @param int $priority Optional. Used to specify the order in which the functions
     *                                  associated with a particular action are executed. Default 10.
     */
    private function initializeOnHook(string $tag, int $priority): void
    {
        call_user_func(function ($tag) use ($priority): void {
            add_action($tag, function (): void {
                $this->getInit()->initialize();
            }, $priority + 2);
        }, $tag);
    }

    /**
     * Does the class implement the required `WpHooksInterface` class interface?
     * is_a() returns false for a class that doesn't exist.
     * Don't use the `IsInstanceOf` rule here: when several plugins bundle this package, that class can be loaded from
     * an older copy (before 4.6) that has no isValid() method.
     * @param string $wp_hook
     * @return bool
     */
    private function classImplementsWpHooks(string $wp_hook): bool
    {
        return is_a($wp_hook, WpHooksInterface::class, allow_string: true);
    }
}
