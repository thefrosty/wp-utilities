<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Alerts;

use RuntimeException;
use TheFrosty\WpUtilities\Alerts\Alert;
use TheFrosty\WpUtilities\Alerts\Channels\ChannelInterface;

/**
 * Class RecordingChannel
 * A channel that keeps the alerts it's sent, for the tests.
 * @package TheFrosty\WpUtilities\Tests\Alerts
 */
class RecordingChannel implements ChannelInterface
{

    /** @var Alert[] */
    public array $alerts = [];

    /** @var string[] */
    public array $sources = [];

    public function __construct(private readonly string $error = '')
    {
    }

    public function send(Alert $alert, string $source): void
    {
        if ($this->error !== '') {
            throw new RuntimeException($this->error);
        }

        $this->alerts[] = $alert;
        $this->sources[] = $source;
    }
}
