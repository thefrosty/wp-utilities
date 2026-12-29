<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Alerts\Channels;

use SensitiveParameter;
use function is_email;

/**
 * Enum ChannelType
 * The channels a site can turn on in its settings. Each value is the name of the constant or environment variable with
 * the channel's address.
 * @package TheFrosty\WpUtilities\Alerts\Channels
 */
enum ChannelType: string
{
    case EMAIL = 'ALERT_EMAIL';
    case SLACK = 'SLACK_WEBHOOK_URL';

    /**
     * Make the channel.
     * @param string $address The setting's value: an email address, or a Slack incoming webhook's URL.
     * @return Channel|null Null when the address is empty, or isn't one for this channel.
     */
    public function create(#[SensitiveParameter] string $address): ?Channel
    {
        // PHPCompatibility doesn't know that an enum's methods have $this.
        // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts.OutsideObjectContext
        return match ($this) {
            self::EMAIL => is_email($address) !== false ? new EmailChannel($address) : null,
            self::SLACK => SlackChannel::isWebhook($address) ? new SlackChannel($address) : null,
        };
    }
}
