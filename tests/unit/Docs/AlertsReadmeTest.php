<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Docs;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use TheFrosty\WpUtilities\Alerts\Alert;
use TheFrosty\WpUtilities\Alerts\Alerts;
use TheFrosty\WpUtilities\Alerts\Channels\ChannelType;
use TheFrosty\WpUtilities\Alerts\Channels\Slack;
use TheFrosty\WpUtilities\Alerts\LogLevel;
use TheFrosty\WpUtilities\Api\Hash;
use TheFrosty\WpUtilities\Api\TransientsTrait;
use TheFrosty\WpUtilities\Api\WpCacheTrait;
use TheFrosty\WpUtilities\Api\WpRemote;
use TheFrosty\WpUtilities\Plugin\HooksTrait;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use WP_Error;
use function add_filter;
use function delete_transient;
use function do_action;
use function json_decode;
use function putenv;
use function remove_all_actions;
use function remove_all_filters;

/**
 * Class AlertsReadmeTest
 * Runs the "Quick start" example from src/Alerts/README.md, so the docs can't drift from the code.
 * @package TheFrosty\WpUtilities\Tests\Docs
 */
#[CoversClass(Alerts::class)]
#[UsesClass(Alert::class)]
#[UsesClass(ChannelType::class)]
#[UsesClass(LogLevel::class)]
#[UsesClass(Slack::class)]
#[UsesTrait(Hash::class)]
#[UsesTrait(HooksTrait::class)]
#[UsesTrait(TransientsTrait::class)]
#[UsesTrait(WpCacheTrait::class)]
#[UsesTrait(WpRemote::class)]
#[Group('docs')]
class AlertsReadmeTest extends TestCase
{
    private const string SLACK = 'https://hooks.slack.com/services/T0/B0/x';

    protected function tearDown(): void
    {
        putenv('ALERT_CHANNEL_SLACK');
        remove_all_actions('wp_mail_failed');
        remove_all_filters('pre_http_request');
        delete_transient(SiteAlerts::fromEnvironment('My Plugin')->getSentKey(SiteAlerts::ID_MAIL));
        parent::tearDown();
    }

    public function testQuickStartMatchesTheReadme(): void
    {
        $texts = [];
        add_filter('pre_http_request', static function (mixed $pre, array $args) use (&$texts): array {
            $texts[] = json_decode($args['body'], true)['text'];

            return ['response' => ['code' => 200], 'body' => 'ok'];
        }, 10, 2);
        putenv('ALERT_CHANNEL_SLACK=' . self::SLACK);

        SiteAlerts::fromEnvironment('My Plugin')->addHooks();
        do_action('wp_mail_failed', new WP_Error('wp_mail_failed', 'Refused: jane@example.com.'));
        do_action('wp_mail_failed', new WP_Error('wp_mail_failed', 'Refused again.'));

        $this->assertCount(1, $texts, 'Once an hour.');
        $this->assertStringContainsString(
            "*[My Plugin] The site can't send email*\nRefused: [address]. Check the email plugin's settings.\n<",
            $texts[0]
        );
        $this->assertStringContainsString('options-general.php|See more>', $texts[0]);
    }
}
