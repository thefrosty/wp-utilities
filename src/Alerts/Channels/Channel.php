<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Alerts\Channels;

use TheFrosty\WpUtilities\Alerts\Alert;

/**
 * Interface Channel
 * Somewhere alerts go.
 * @package TheFrosty\WpUtilities\Alerts\Channels
 */
interface Channel
{

    /**
     * Send an alert. When that fails, log why or throw: `Alerts` logs what's thrown, and goes on with the next channel.
     * @param Alert $alert
     * @param string $source Who it's from: the site's or plugin's name.
     */
    public function send(Alert $alert, string $source): void;
}
