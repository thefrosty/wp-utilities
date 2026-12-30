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
    case EMAIL = 'ALERT_CHANNEL_EMAIL';
    case SLACK = 'ALERT_CHANNEL_SLACK';

    /**
     * Make the channel.
     * @param string $address The setting's value: an email address, or a Slack incoming webhook's URL.
     * @return ChannelInterface|null Null when the address is empty, or isn't one for this channel.
     */
    public function create(#[SensitiveParameter] string $address): ?ChannelInterface
    {
        // PHPCompatibility doesn't know that an enum's methods have $this.
        // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts.OutsideObjectContext
        return match ($this) {
            self::EMAIL => is_email($address) !== false ? new Email($address) : null,
            self::SLACK => Slack::isWebhook($address) ? new Slack($address) : null,
        };
    }
}
