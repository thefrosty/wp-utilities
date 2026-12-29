<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Alerts;

use TheFrosty\WpUtilities\Alerts\Channels\Channel;
use TheFrosty\WpUtilities\Alerts\Channels\ChannelType;
use TheFrosty\WpUtilities\Api\TransientsTrait;
use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use Throwable;
use function array_values;
use function constant;
use function defined;
use function Env\env;
use function error_log;
use function get_bloginfo;
use function implode;
use function is_string;
use function preg_replace;
use function sprintf;
use function wp_specialchars_decode;
use const ENT_QUOTES;

/**
 * Class Alerts
 * Tells the people running a site about problems, without them having to look: in Slack, by email, or in any other
 * `Channel`. The same problem is sent at most once an hour (see `Alert::$interval`), so a run of failures is one
 * message.
 *
 * Extend it and hook the plugin's alerts in `addAlerts()`, or call `send()` from anywhere. See src/Alerts/README.md.
 * @package TheFrosty\WpUtilities\Alerts
 * @phpstan-consistent-constructor
 */
class Alerts extends AbstractHookProvider
{

    use TransientsTrait;

    /**
     * Prefix of the transients that remember which alerts were sent.
     */
    public const string TRANSIENT_PREFIX = '_wp_utilities_alert_';

    /**
     * The alerts being sent right now, by ID.
     * @var array<string, true>
     */
    private array $sending = [];

    /**
     * Alerts constructor.
     * @param Channel[] $channels Where alerts go. Without one, nothing is hooked or sent.
     * @param string $source Optional. Who the alerts are from, such as the plugin's name. Default: the site's name.
     */
    public function __construct(private readonly array $channels, private readonly string $source = '')
    {
    }

    /**
     * Alerts that go to the channels in the site's settings (see `ChannelType`), and to any others given.
     * @param string $source Optional. Who the alerts are from, such as the plugin's name. Default: the site's name.
     * @param Channel ...$channels Optional. More channels.
     * @return static
     */
    public static function fromEnvironment(string $source = '', Channel ...$channels): static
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
     * Send an alert to every channel, unless one with its ID was sent within its interval.
     * @param Alert $alert
     * @return bool Whether it was sent.
     */
    public function send(Alert $alert): bool
    {
        // An alert about email that can't be sent fails too, and must not start itself again.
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

        $this->sending[$alert->id] = true;
        $source = $this->getSource();
        foreach ($this->channels as $channel) {
            try {
                $channel->send($alert, $source);
            } catch (Throwable $exception) {
                // An alert never breaks what it's about, or keeps the other channels from sending it.
                error_log(sprintf('%1$s couldn\'t send an alert: %2$s', $channel::class, $exception->getMessage()));
            }
        }
        unset($this->sending[$alert->id]);

        return true;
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
        return (string)preg_replace('/[^\s<>()"\',;:]+@[^\s<>()"\',;:]+/', '[address]', $text);
    }

    /**
     * Hook the actions that send an alert. Only called when there's a channel.
     */
    protected function addAlerts(): void
    {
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
