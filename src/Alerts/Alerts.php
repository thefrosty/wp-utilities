<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Alerts;

use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;
use ReflectionClass;
use Stringable;
use TheFrosty\WpUtilities\Alerts\Channels\ChannelInterface;
use TheFrosty\WpUtilities\Alerts\Channels\ChannelType;
use TheFrosty\WpUtilities\Api\TransientsTrait;
use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use Throwable;
use function array_values;
use function constant;
use function defined;
use function did_action;
use function Env\env;
use function error_log;
use function function_exists;
use function get_bloginfo;
use function implode;
use function is_int;
use function is_scalar;
use function is_string;
use function preg_replace;
use function session_write_close;
use function sprintf;
use function strtr;
use function wp_doing_cron;
use function wp_specialchars_decode;
use const ENT_QUOTES;
use const HOUR_IN_SECONDS;
use const PHP_INT_MAX;
use const PHP_SAPI;

/**
 * Class Alerts
 * Tells the people running a site about problems, without them having to look: in Slack, by email, or in any other
 * `ChannelInterface`. The same problem is sent at most once an hour (see `Alert::$interval`), so a run of failures is
 * one message.
 *
 * Extend it and hook the plugin's alerts in `addAlerts()`, or call `send()` from anywhere. It's a PSR-3 logger too, so
 * code that logs to one can send alerts. See src/Alerts/README.md.
 * @package TheFrosty\WpUtilities\Alerts
 * @phpstan-consistent-constructor
 */
class Alerts extends AbstractHookProvider implements LoggerInterface
{

    use LoggerTrait;
    use TransientsTrait;

    /**
     * What `log()` reads from its context, besides the message's placeholders.
     */
    public const string CONTEXT_BODY = 'body';
    public const string CONTEXT_EXCEPTION = 'exception';
    public const string CONTEXT_ID = 'id';
    public const string CONTEXT_INTERVAL = 'interval';
    public const string CONTEXT_URL = 'url';

    /**
     * Prefix of the transients that remember which alerts were sent.
     */
    public const string TRANSIENT_PREFIX = '_wp_utilities_alert_';

    /**
     * The alerts to send once the visitor has their page.
     * @var Alert[]
     */
    private array $queue = [];

    /**
     * The alerts being sent right now, by ID.
     * @var array<string, true>
     */
    private array $sending = [];

    /**
     * Alerts constructor.
     * @param ChannelInterface[] $channels Where alerts go. Without one, nothing is hooked or sent.
     * @param string $source Optional. Who the alerts are from, such as the plugin's name. Default: the site's name.
     */
    public function __construct(private readonly array $channels, private readonly string $source = '')
    {
    }

    /**
     * Alerts that go to the channels in the site's settings (see `ChannelType`), and to any others given.
     * @param string $source Optional. Who the alerts are from, such as the plugin's name. Default: the site's name.
     * @param ChannelInterface ...$channels Optional. More channels.
     * @return static
     */
    public static function fromEnvironment(string $source = '', ChannelInterface ...$channels): static
    {
        foreach (ChannelType::cases() as $type) {
            $channel = $type->create(static::getSetting($type->value));
            if ($channel !== null) {
                $channels[] = $channel;
            }
        }

        return new static(array_values($channels), $source);
    }

    /**
     * Hook the alerts, when there's a channel to send them to.
     */
    public function addHooks(): void
    {
        if ($this->hasChannels()) {
            $this->addAlerts();
        }
    }

    /**
     * Whether alerts go anywhere.
     * @return bool
     */
    public function hasChannels(): bool
    {
        return $this->channels !== [];
    }

    /**
     * Send an alert to every channel, unless one with its ID was sent within its interval. When a visitor is waiting
     * for a page, it goes out once they have it.
     * @param Alert $alert
     * @return bool Whether it's sent, now or in a moment.
     */
    public function send(Alert $alert): bool
    {
        // One that's being sent now started itself: see deliver().
        if (!$this->hasChannels() || isset($this->sending[$alert->id])) {
            return false;
        }

        if ($alert->interval > 0) {
            $key = $this->getSentKey($alert->id);
            if ($this->getTransient($key) !== false) {
                return false;
            }

            $this->setTransient($key, $alert->id, $alert->interval);
        }

        if (!$this->isVisitorWaiting()) {
            $this->deliver($alert);

            return true;
        }

        if ($this->queue === []) {
            // Last, because the visitor gets nothing after it.
            $this->addAction('shutdown', [$this, 'deliverQueue'], PHP_INT_MAX);
        }
        $this->queue[] = $alert;

        return true;
    }

    /**
     * Send what's logged as an alert, when it's at least as bad as `getMinimumLevel()`.
     *
     * The message is the alert's title, with its `{placeholders}` filled in from the context. Without an `id` in the
     * context the message itself is the ID, before they're filled in, so the same problem with other details is still
     * the same problem. An `exception` is the body, unless there's a `body`. Email addresses are taken out.
     * @param mixed $level One of `Psr\Log\LogLevel`'s constants, or a `LogLevel`.
     * @param string|Stringable $message
     * @param array<string, mixed> $context See the `CONTEXT_` constants.
     * @throws \Psr\Log\InvalidArgumentException When the level isn't one of PSR-3's.
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $level = LogLevel::fromPsr($level);
        if (!$level->isAtLeast($this->getMinimumLevel())) {
            return;
        }

        $exception = $context[self::CONTEXT_EXCEPTION] ?? null;
        $error = $exception instanceof Throwable ?
            sprintf('%1$s: %2$s', $exception::class, $exception->getMessage()) : '';
        $id = self::toText($context[self::CONTEXT_ID] ?? '');
        $interval = $context[self::CONTEXT_INTERVAL] ?? null;

        $this->send(new Alert(
            $id !== '' ? $id : (string)$message,
            static::withoutAddresses(self::interpolate((string)$message, $context)),
            static::withoutAddresses(self::toText($context[self::CONTEXT_BODY] ?? $error)),
            self::toText($context[self::CONTEXT_URL] ?? ''),
            is_int($interval) ? $interval : HOUR_IN_SECONDS,
            $level
        ));
    }

    /**
     * The transient that remembers an alert was sent. Other classes and sources have their own, so two plugins on a
     * site can use the same ID.
     * @param string $id
     * @return string
     */
    public function getSentKey(string $id): string
    {
        return $this->getTransientKey(implode('|', [static::class, $this->source, $id]), self::TRANSIENT_PREFIX);
    }

    /**
     * A setting's value: a constant (such as in wp-config.php), or else an environment variable. Override it to read
     * settings from somewhere else, such as an option.
     * @param string $name
     * @return string
     */
    protected static function getSetting(string $name): string
    {
        $value = defined($name) ? constant($name) : env($name);

        return is_string($value) ? $value : '';
    }

    /**
     * Take email addresses out of text that comes from elsewhere, such as an error, before it's in an alert.
     * @param string $text
     * @return string
     */
    protected static function withoutAddresses(string $text): string
    {
        return (string)preg_replace('/[^\s<>()"\',;:]+@[^\s<>()"\',;:]*[^\s<>()"\',;:.]/', '[address]', $text);
    }

    /**
     * Hook the actions that send an alert. Only called when there's a channel.
     */
    protected function addAlerts(): void
    {
    }

    /**
     * Add an alert to the Simple History plugin's log, whether it was sent or not. Without the plugin, nothing happens.
     * Override it to log somewhere else, or not at all.
     * @param Alert $alert
     * @param ChannelInterface $channel
     * @param string|null $error Why it wasn't sent, or null when it was.
     */
    protected function record(Alert $alert, ChannelInterface $channel, ?string $error): void
    {
        $context = [
            // WordPress sent it, and not whoever's request it was, such as a customer's.
            '_initiator' => 'wp',
            'channel' => new ReflectionClass($channel)->getShortName(),
            'title' => $alert->title,
        ];
        if ($error === null) {
            $this->doAction(
                'simple_history_log',
                'Sent an alert to {channel}: {title}',
                $context,
                LogLevel::INFO->value
            );

            return;
        }

        $this->doAction(
            'simple_history_log',
            'Couldn\'t send an alert to {channel}: {title}. The reason: {error}',
            $context + ['error' => static::withoutAddresses($error)],
            LogLevel::ERROR->value
        );
    }

    /**
     * Give the visitor their page, and then send the alerts that waited for it.
     */
    protected function deliverQueue(): void
    {
        self::finishRequest();
        $queue = $this->queue;
        $this->queue = [];
        foreach ($queue as $alert) {
            $this->deliver($alert);
        }
    }

    /**
     * Whether someone is waiting for this request, so an alert has to wait for them. Nobody is on the command line, in
     * WordPress's cron, or once the page is done.
     * @return bool
     */
    protected function isVisitorWaiting(): bool
    {
        return PHP_SAPI !== 'cli' && !wp_doing_cron() && did_action('shutdown') === 0;
    }

    /**
     * The least bad level that `log()` sends. Override it to hear about more, or less. `send()` always sends.
     * @return LogLevel
     */
    protected function getMinimumLevel(): LogLevel
    {
        return LogLevel::ERROR;
    }

    /**
     * Close the visitor's connection, and go on without them. PHP-FPM and LiteSpeed can do that. On another server the
     * page has been sent by now too, but the connection stays open until the alerts are out.
     */
    private static function finishRequest(): void
    {
        // Or their next page waits for this one's session, if there is one.
        session_write_close();

        foreach (['fastcgi_finish_request', 'litespeed_finish_request'] as $finish) {
            if (function_exists($finish)) {
                $finish();
                break;
            }
        }
    }

    /**
     * Fill in a PSR-3 message's `{placeholders}`. One without a value that can be text stays as it is.
     * @param string $message
     * @param array<string, mixed> $context
     * @return string
     */
    private static function interpolate(string $message, array $context): string
    {
        $values = [];
        foreach ($context as $key => $value) {
            if (is_scalar($value) || $value instanceof Stringable) {
                $values[sprintf('{%s}', $key)] = (string)$value;
            }
        }

        return strtr($message, $values);
    }

    /**
     * A context can hold anything, and PSR-3 doesn't want a logger to fail over it.
     * @param mixed $value
     * @return string
     */
    private static function toText(mixed $value): string
    {
        return is_scalar($value) || $value instanceof Stringable ? (string)$value : '';
    }

    /**
     * Send an alert to every channel, now.
     * @param Alert $alert
     */
    private function deliver(Alert $alert): void
    {
        // An alert about email that can't be sent fails too, and must not start itself again.
        if (isset($this->sending[$alert->id])) {
            return;
        }

        $this->sending[$alert->id] = true;
        $source = $this->getSource();
        foreach ($this->channels as $channel) {
            $error = null;
            try {
                $channel->send($alert, $source);
            } catch (Throwable $exception) {
                // An alert never breaks what it's about, or keeps the other channels from sending it.
                $error = $exception->getMessage();
                error_log(sprintf('%1$s couldn\'t send an alert: %2$s', $channel::class, $error));
            }
            $this->record($alert, $channel, $error);
        }
        unset($this->sending[$alert->id]);
    }

    /**
     * Who the alerts are from. The site's name is read when it's needed, since options can change it.
     * @return string
     */
    private function getSource(): string
    {
        return $this->source !== '' ? $this->source : wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
    }
}
