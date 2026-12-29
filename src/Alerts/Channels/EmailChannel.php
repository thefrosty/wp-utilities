<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Alerts\Channels;

use TheFrosty\WpUtilities\Alerts\Alert;
use function rtrim;
use function sprintf;
use function wp_mail;

/**
 * Class EmailChannel
 * Emails alerts to an address, as plain text.
 * @package TheFrosty\WpUtilities\Alerts\Channels
 */
readonly class EmailChannel implements Channel
{

    /**
     * EmailChannel constructor.
     * @param string $to
     */
    public function __construct(private string $to)
    {
    }

    /**
     * Email an alert. When that fails, WordPress fires `wp_mail_failed`.
     * @param Alert $alert
     * @param string $source
     */
    public function send(Alert $alert, string $source): void
    {
        wp_mail(
            $this->to,
            sprintf('[%1$s] %2$s', $source, $alert->title),
            rtrim(sprintf("%1\$s\n\n%2\$s", $alert->body, $alert->url)) . "\n"
        );
    }
}
