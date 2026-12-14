<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\WpAdmin\Dashboard;

use Respect\Validation\Exceptions\NestedValidationException;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Rules;
use Respect\Validation\Validatable;
use TheFrosty\WpUtilities\Models\BaseModel;
use function _doing_it_wrong;
use function array_walk_recursive;
use function esc_html;
use function implode;
use function in_array;
use function is_string;
use function strtolower;

/**
 * Class Widget
 * @package TheFrosty\WpUtilities\WpAdmin\Dashboard
 */
class Widget extends BaseModel
{

    public const string FEED_URL = 'feed_url';
    public const string TYPE = 'type';
    public const string TYPE_REST = 'rest';
    public const string TYPE_RSS = 'rss';
    public const string WIDGET_ID = 'widget_id';
    public const string WIDGET_NAME = 'widget_name';
    public const array TYPES = [self::TYPE_REST, self::TYPE_RSS];

    /** @var string $feed_url */
    private string $feed_url;

    /** @var string $type */
    private string $type = self::TYPE_REST;

    /** @var string $widget_id */
    private string $widget_id;

    /** @var string $widget_name */
    private string $widget_name;

    /**
     * Widget constructor.
     * Invalid args are reported with `_doing_it_wrong()` (shown when `WP_DEBUG` is on); the widget is still built,
     * with an unknown type falling back to `TYPE_REST`.
     * @param array|null $fields
     */
    public function __construct(?array $fields = null)
    {
        self::reportInvalidArgs($fields ?? []);
        parent::__construct($fields);
    }

    /**
     * The rules for the widget args.
     * @return Validatable
     */
    public static function getValidator(): Validatable
    {
        return new Rules\AllOf(
            new Rules\Key(self::FEED_URL, new Rules\Url()),
            new Rules\Key(self::TYPE, new Rules\In(self::TYPES, true), false),
            new Rules\Key(self::WIDGET_ID, new Rules\AllOf(new Rules\StringType(), new Rules\NotEmpty())),
            new Rules\Key(self::WIDGET_NAME, new Rules\StringType())
        );
    }

    /**
     * Report invalid args with `_doing_it_wrong()`.
     * @param array $fields
     */
    private static function reportInvalidArgs(array $fields): void
    {
        // The type is matched case-insensitively (see setType()).
        if (is_string($fields[self::TYPE] ?? null)) {
            $fields[self::TYPE] = strtolower($fields[self::TYPE]);
        }

        try {
            self::getValidator()->assert($fields);
        } catch (ValidationException $exception) {
            $messages = [];
            if ($exception instanceof NestedValidationException) {
                $nested = $exception->getMessages();
                array_walk_recursive($nested, static function (mixed $message) use (&$messages): void {
                    $messages[] = (string)$message;
                });
            }

            _doing_it_wrong(
                __METHOD__,
                esc_html(implode('; ', $messages !== [] ? $messages : [$exception->getMessage()])),
                '4.6.0'
            );
        }
    }

    /**
     * Set the feed URL.
     * @param string $url
     */
    protected function setFeedUrl(string $url): void
    {
        $this->feed_url = $url;
    }

    /**
     * Get the feed URL.
     * @return string
     */
    public function getFeedUrl(): string
    {
        return $this->feed_url;
    }

    /**
     * Set the widget ID.
     * @param string $widget_id
     */
    protected function setWidgetId(string $widget_id): void
    {
        $this->widget_id = $widget_id;
    }

    /**
     * Get the request type.
     * @return string
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * Set the request type.
     * @param string $type
     */
    protected function setType(string $type): void
    {
        $type = strtolower($type);
        if (!in_array($type, self::TYPES, strict: true)) {
            return;
        }

        $this->type = $type;
    }

    /**
     * Get the widget ID.
     * @return string
     */
    public function getWidgetId(): string
    {
        return $this->widget_id;
    }

    /**
     * Set the widget name.
     * @param string $widget_name
     */
    protected function setWidgetName(string $widget_name): void
    {
        $this->widget_name = $widget_name;
    }

    /**
     * Get the widget name.
     * @return string
     */
    public function getWidgetName(): string
    {
        return $this->widget_name;
    }
}
