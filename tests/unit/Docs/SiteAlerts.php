<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Docs;

use TheFrosty\WpUtilities\Alerts\Alert;
use TheFrosty\WpUtilities\Alerts\Alerts;
use WP_Error;

/**
 * Class SiteAlerts
 * The "Quick start" alerts from src/Alerts/README.md (keep them in sync).
 * @package TheFrosty\WpUtilities\Tests\Docs
 */
class SiteAlerts extends Alerts
{
    public const string ID_MAIL = 'mail';

    protected function addAlerts(): void
    {
        $this->addAction('wp_mail_failed', [$this, 'mailFailed']);
    }

    protected function mailFailed(WP_Error $error): void
    {
        $this->send(new Alert(
            self::ID_MAIL,
            'The site can\'t send email',
            sprintf(
                '%s Check the email plugin\'s settings.',
                self::withoutAddresses($error->get_error_message())
            ),
            admin_url('options-general.php')
        ));
    }
}
