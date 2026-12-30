<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Alerts\Channels;

use RuntimeException;
use SensitiveParameter;
use TheFrosty\WpUtilities\Alerts\Alert;
use TheFrosty\WpUtilities\Alerts\LogLevel;
use TheFrosty\WpUtilities\Api\WpRemote;
use function is_wp_error;
use function sprintf;
use function str_replace;
use function str_starts_with;
use function wp_json_encode;
use function wp_remote_retrieve_body;

/**
 * Class Slack
 * Posts alerts to a Slack channel, through an incoming webhook.
 * @see https://docs.slack.dev/messaging/sending-messages-using-incoming-webhooks
 * @package TheFrosty\WpUtilities\Alerts\Channels
 */
class Slack implements ChannelInterface
{

    use WpRemote;

    /**
     * What every incoming webhook's URL starts with.
     */
    public const string HOST = 'https://hooks.slack.com/';

    private const string FORMAT_LINK = "\n<%s|See more>";
    private const string FORMAT_TEXT = "*[%1\$s] %2\$s*\n%3\$s";

    private const string ICON_ERROR = ':rotating_light: ';
    private const string ICON_WARNING = ':warning: ';

    /**
     * What Slack answers when it took a message; otherwise it answers with the reason, such as `no_service`.
     */
    private const string OK = 'ok';

    /**
     * Seconds to wait for Slack: WordPress's own default. `WpRemote` has a shorter one, for when a visitor is waiting.
     */
    private const int TIMEOUT = 5;

    /**
     * Slack constructor.
     * @param string $webhook The incoming webhook's URL. Whoever has it can post to the channel.
     */
    public function __construct(#[SensitiveParameter] private readonly string $webhook)
    {
    }

    /**
     * Whether a URL is a Slack incoming webhook.
     * @param string $url
     * @return bool
     */
    public static function isWebhook(#[SensitiveParameter] string $url): bool
    {
        return str_starts_with($url, self::HOST);
    }

    /**
     * Post an alert.
     * @param Alert $alert
     * @param string $source
     * @throws RuntimeException When Slack can't be reached, or refuses it.
     */
    public function send(Alert $alert, string $source): void
    {
        $text = self::getIcon($alert->level) . sprintf(
            self::FORMAT_TEXT,
            self::escape($source),
            self::escape($alert->title),
            self::escape($alert->body)
        );
        if ($alert->url !== '') {
            // The | ends a link's URL.
            $text .= sprintf(self::FORMAT_LINK, str_replace('|', '%7C', self::escape($alert->url)));
        }

        $response = $this->wpRemotePost($this->webhook, [
            'body' => (string)wp_json_encode(['text' => $text]),
            'headers' => ['Content-Type' => 'application/json'],
            'timeout' => self::TIMEOUT,
        ]);
        $answer = is_wp_error($response) ? $response->get_error_message() : wp_remote_retrieve_body($response);
        if ($answer !== self::OK) {
            throw new RuntimeException(sprintf('Slack answered "%s".', $answer));
        }
    }

    /**
     * An emoji that sets problems apart from news.
     * @param LogLevel $level
     * @return string
     */
    private static function getIcon(LogLevel $level): string
    {
        return match (true) {
            $level->isAtLeast(LogLevel::ERROR) => self::ICON_ERROR,
            $level->isAtLeast(LogLevel::WARNING) => self::ICON_WARNING,
            default => '',
        };
    }

    /**
     * Escape the three characters Slack reads as markup, so text can't mention a channel or fake a link.
     * @param string $text
     * @return string
     */
    private static function escape(string $text): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }
}
