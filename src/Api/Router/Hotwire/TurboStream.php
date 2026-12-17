<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Api\Router\Hotwire;

use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;
use function array_map;
use function esc_attr;
use function implode;
use function in_array;
use function sprintf;
use function TheFrosty\WpUtilities\exitOrThrow;

/**
 * Class TurboStream
 * A Turbo Stream action (https://turbo.hotwired.dev/reference/streams): appends, replaces, removes… the element(s) it
 * targets on the page. Send one or more as a response to a Turbo form submission or link.
 * The HTML is sent as given: escape anything in it that came from the request or the database.
 * @package TheFrosty\WpUtilities\Api\Router\Hotwire
 */
readonly class TurboStream
{

    public const string ACTION_AFTER = 'after';
    public const string ACTION_APPEND = 'append';
    public const string ACTION_BEFORE = 'before';
    public const string ACTION_PREPEND = 'prepend';
    public const string ACTION_REFRESH = 'refresh';
    public const string ACTION_REMOVE = 'remove';
    public const string ACTION_REPLACE = 'replace';
    public const string ACTION_UPDATE = 'update';

    /**
     * The content type of a Turbo Stream response.
     */
    public const string CONTENT_TYPE = 'text/vnd.turbo-stream.html';

    /**
     * Every action.
     */
    public const array ACTIONS = [
        self::ACTION_AFTER,
        self::ACTION_APPEND,
        self::ACTION_BEFORE,
        self::ACTION_PREPEND,
        self::ACTION_REFRESH,
        self::ACTION_REMOVE,
        self::ACTION_REPLACE,
        self::ACTION_UPDATE,
    ];

    /**
     * The actions that take no `<template>`.
     */
    public const array ACTIONS_WITHOUT_TEMPLATE = [self::ACTION_REFRESH, self::ACTION_REMOVE];

    /**
     * The attribute for one element's id.
     */
    public const string ATTRIBUTE_TARGET = 'target';

    /**
     * The attribute for a CSS selector matching any number of elements.
     */
    public const string ATTRIBUTE_TARGETS = 'targets';

    private const string ELEMENT_FORMAT = '<turbo-stream action="%s"%s>%s</turbo-stream>';
    private const string TARGET_FORMAT = ' %s="%s"';
    private const string TEMPLATE_FORMAT = '<template>%s</template>';
    private const string HEADER_CONTENT_TYPE = 'Content-Type';
    private const string CONTENT_TYPE_FORMAT = '%s; charset=%s';
    private const string CHARSET = 'utf-8';

    /**
     * TurboStream constructor.
     * @param string $action One of the `ACTION_*` constants.
     * @param string $target The element's id, or a CSS selector when $multiple is true. Empty for `refresh`.
     * @param string $html The HTML for the `<template>`. Ignored by `remove` and `refresh`.
     * @param bool $multiple Whether $target is a CSS selector for any number of elements (the `targets` attribute).
     * @throws InvalidArgumentException When the action is unknown, or there's no target for an action that needs one.
     */
    public function __construct(
        private string $action,
        private string $target = '',
        private string $html = '',
        private bool $multiple = false
    ) {
        if (!in_array($action, self::ACTIONS, true)) {
            throw new InvalidArgumentException(sprintf('"%s" is not a Turbo Stream action.', $action));
        }

        if ($target === '' && $action !== self::ACTION_REFRESH) {
            throw new InvalidArgumentException(sprintf('The "%s" Turbo Stream action needs a target.', $action));
        }
    }

    /**
     * Insert the HTML after the target element.
     * @param string $target
     * @param string $html
     * @return self
     */
    public static function after(string $target, string $html): self
    {
        return new self(self::ACTION_AFTER, $target, $html);
    }

    /**
     * Append the HTML to the target element's children.
     * @param string $target
     * @param string $html
     * @return self
     */
    public static function append(string $target, string $html): self
    {
        return new self(self::ACTION_APPEND, $target, $html);
    }

    /**
     * Insert the HTML before the target element.
     * @param string $target
     * @param string $html
     * @return self
     */
    public static function before(string $target, string $html): self
    {
        return new self(self::ACTION_BEFORE, $target, $html);
    }

    /**
     * Prepend the HTML to the target element's children.
     * @param string $target
     * @param string $html
     * @return self
     */
    public static function prepend(string $target, string $html): self
    {
        return new self(self::ACTION_PREPEND, $target, $html);
    }

    /**
     * Reload the current page (Turbo 8).
     * @return self
     */
    public static function refresh(): self
    {
        return new self(self::ACTION_REFRESH);
    }

    /**
     * Remove the target element.
     * @param string $target
     * @return self
     */
    public static function remove(string $target): self
    {
        return new self(self::ACTION_REMOVE, $target);
    }

    /**
     * Replace the target element with the HTML.
     * @param string $target
     * @param string $html
     * @return self
     */
    public static function replace(string $target, string $html): self
    {
        return new self(self::ACTION_REPLACE, $target, $html);
    }

    /**
     * Replace the target element's content with the HTML.
     * @param string $target
     * @param string $html
     * @return self
     */
    public static function update(string $target, string $html): self
    {
        return new self(self::ACTION_UPDATE, $target, $html);
    }

    /**
     * Render streams, one after another.
     * @param self ...$streams
     * @return string
     */
    public static function renderAll(self ...$streams): string
    {
        return implode('', array_map(static fn(self $stream): string => $stream->render(), $streams));
    }

    /**
     * Build the response for streams: a 200 with the Turbo Stream content type.
     * @param self ...$streams
     * @return Response
     */
    public static function toResponse(self ...$streams): Response
    {
        return new Response(
            self::renderAll(...$streams),
            Response::HTTP_OK,
            [self::HEADER_CONTENT_TYPE => sprintf(self::CONTENT_TYPE_FORMAT, self::CONTENT_TYPE, self::CHARSET)]
        );
    }

    /**
     * Send streams as the response and exit (throws a `TerminationException` instead under PHPUnit). The headers are
     * skipped when output has already started.
     * @param self ...$streams
     * @return never
     */
    public static function send(self ...$streams): never
    {
        self::toResponse(...$streams)->sendHeaders()->sendContent();
        exitOrThrow();
    }

    /**
     * Get the action.
     * @return string
     */
    public function getAction(): string
    {
        return $this->action;
    }

    /**
     * Get the target id, or CSS selector when it targets multiple elements.
     * @return string
     */
    public function getTarget(): string
    {
        return $this->target;
    }

    /**
     * Get the HTML.
     * @return string
     */
    public function getHtml(): string
    {
        return $this->html;
    }

    /**
     * Whether the target is a CSS selector for any number of elements.
     * @return bool
     */
    public function isMultiple(): bool
    {
        return $this->multiple;
    }

    /**
     * Render the `<turbo-stream>` element.
     * @return string
     */
    public function render(): string
    {
        $target = $this->target === '' ? '' : sprintf(
            self::TARGET_FORMAT,
            $this->multiple ? self::ATTRIBUTE_TARGETS : self::ATTRIBUTE_TARGET,
            esc_attr($this->target)
        );
        $template = in_array($this->action, self::ACTIONS_WITHOUT_TEMPLATE, true) ? '' : sprintf(
            self::TEMPLATE_FORMAT,
            $this->html
        );

        return sprintf(self::ELEMENT_FORMAT, esc_attr($this->action), $target, $template);
    }
}
