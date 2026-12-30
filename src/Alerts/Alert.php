<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Alerts;

use const HOUR_IN_SECONDS;

/**
 * Class Alert
 * Something the people running a site should know now: what happened, what to do, and where. Leave out keys, passwords
 * and personal information, because channels keep what they're sent.
 * @package TheFrosty\WpUtilities\Alerts
 */
readonly class Alert
{

    /**
     * Alert constructor.
     * @param string $id What it's about. Another alert with the same ID isn't sent within `$interval`.
     * @param string $title What happened, in a few words.
     * @param string $body The details, and what to do about it. Plain text.
     * @param string $url Optional. The screen that shows more.
     * @param int $interval Optional. Seconds before an alert with this ID can be sent again. Default
     *  `HOUR_IN_SECONDS`; 0 sends it every time.
     * @param LogLevel $level Optional. How bad it is. Default `LogLevel::ERROR`; use `LogLevel::INFO` for good news.
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $body,
        public string $url = '',
        public int $interval = HOUR_IN_SECONDS,
        public LogLevel $level = LogLevel::ERROR
    ) {
    }
}
