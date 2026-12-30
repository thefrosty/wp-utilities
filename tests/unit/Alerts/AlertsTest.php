<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Alerts;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use ReflectionMethod;
use TheFrosty\WpUtilities\Alerts\Alert;
use TheFrosty\WpUtilities\Alerts\Alerts;
use TheFrosty\WpUtilities\Alerts\Channels\ChannelType;
use TheFrosty\WpUtilities\Alerts\Channels\Email;
use TheFrosty\WpUtilities\Alerts\Channels\Slack;
use TheFrosty\WpUtilities\Alerts\LogLevel;
use TheFrosty\WpUtilities\Api\Hash;
use TheFrosty\WpUtilities\Api\TransientsTrait;
use TheFrosty\WpUtilities\Api\WpCacheTrait;
use TheFrosty\WpUtilities\Api\WpRemote;
use TheFrosty\WpUtilities\Plugin\HooksTrait;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use WP_Error;
use function add_action;
use function add_filter;
use function array_column;
use function array_key_last;
use function count;
use function delete_transient;
use function do_action;
use function file_get_contents;
use function get_option;
use function has_action;
use function ini_set;
use function putenv;
use function remove_all_actions;
use function remove_all_filters;
use function sprintf;
use function strlen;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;
use function update_option;
use function wp_mail;
use const HOUR_IN_SECONDS;
use const PHP_INT_MAX;

/**
 * Class AlertsTest
 * @package TheFrosty\WpUtilities\Tests\Alerts
 */
#[CoversClass(Alerts::class)]
#[CoversClass(Alert::class)]
#[UsesClass(ChannelType::class)]
#[UsesClass(Email::class)]
#[UsesClass(LogLevel::class)]
#[UsesClass(Slack::class)]
#[UsesTrait(Hash::class)]
#[UsesTrait(HooksTrait::class)]
#[UsesTrait(TransientsTrait::class)]
#[UsesTrait(WpCacheTrait::class)]
#[UsesTrait(WpRemote::class)]
#[Group('alerts')]
class AlertsTest extends TestCase
{
    private const string EMAIL = 'ops@example.com';
    private const string ID = 'broken';
    private const string SLACK = 'https://hooks.slack.com/services/T0/B0/x';
    private const string SOURCE = 'My Plugin';

    protected function tearDown(): void
    {
        foreach (ChannelType::cases() as $type) {
            putenv($type->value);
        }
        foreach ([new Alerts([]), new Alerts([], self::SOURCE), new Alerts([], 'Another Plugin')] as $alerts) {
            delete_transient($alerts->getSentKey(self::ID));
        }
        remove_all_actions('wp_mail_failed');
        remove_all_filters('pre_http_request');
        remove_all_filters('pre_wp_mail');
        parent::tearDown();
    }

    public function testAnAlertGoesToEveryChannelOnceWithinItsInterval(): void
    {
        $channels = [new RecordingChannel(), new RecordingChannel()];
        $alerts = new Alerts($channels, self::SOURCE);

        $this->assertTrue($alerts->send(self::alert()));
        $this->assertFalse($alerts->send(self::alert()));
        foreach ($channels as $channel) {
            $this->assertCount(1, $channel->alerts);
            $this->assertSame([self::SOURCE], $channel->sources);
        }

        delete_transient($alerts->getSentKey(self::ID));
        $this->assertTrue($alerts->send(self::alert()), 'After its interval.');
    }

    public function testAnAlertWithoutAnIntervalIsSentEveryTime(): void
    {
        $channel = new RecordingChannel();
        $alerts = new Alerts([$channel], self::SOURCE);
        // Without alerts of its own, it works in a plugin all the same.
        $alerts->addHooks();

        $this->assertTrue($alerts->send(self::alert(0)));
        $this->assertTrue($alerts->send(self::alert(0)));
        $this->assertCount(2, $channel->alerts);
    }

    public function testAnotherSourceOrClassSendsTheSameIdItself(): void
    {
        $ours = new Alerts([new RecordingChannel()], self::SOURCE);
        $theirs = new Alerts([new RecordingChannel()], 'Another Plugin');
        $extended = new class ([], self::SOURCE) extends Alerts {
        };

        $this->assertTrue($ours->send(self::alert()));
        $this->assertTrue($theirs->send(self::alert()));
        $this->assertNotSame($ours->getSentKey(self::ID), $extended->getSentKey(self::ID));
        $this->assertLessThanOrEqual(172, strlen($ours->getSentKey(self::ID)), 'A transient name can\'t be longer.');
    }

    public function testTheSourceIsTheSiteNameByDefault(): void
    {
        $name = get_option('blogname');
        $channel = new RecordingChannel();
        $alerts = new Alerts([$channel]);
        update_option('blogname', 'Ann & Bob\'s');

        $alerts->send(self::alert());
        update_option('blogname', $name);

        $this->assertSame(['Ann & Bob\'s'], $channel->sources);
    }

    public function testAChannelThatFailsIsLoggedAndTheOthersStillSend(): void
    {
        $log = (string)tempnam(sys_get_temp_dir(), 'alerts');
        $previous = (string)ini_set('error_log', $log);
        $channel = new RecordingChannel();

        $sent = new Alerts([new RecordingChannel('Out of order.'), $channel], self::SOURCE)->send(self::alert());
        ini_set('error_log', $previous);

        $this->assertTrue($sent);
        $this->assertCount(1, $channel->alerts);
        $this->assertStringContainsString(
            sprintf('%s couldn\'t send an alert: Out of order.', RecordingChannel::class),
            (string)file_get_contents($log)
        );
        unlink($log);
    }

    public function testSimpleHistoryHearsAboutEveryAlert(): void
    {
        $previous = (string)ini_set('error_log', '/dev/null');
        $events = [];
        add_action('simple_history_log', static function (mixed ...$event) use (&$events): void {
            $events[] = $event;
        }, 10, 3);
        $error = 'Out of order. Ask ann@example.com.';

        new Alerts([new RecordingChannel(), new RecordingChannel($error)], self::SOURCE)->send(self::alert());
        remove_all_actions('simple_history_log');
        ini_set('error_log', $previous);

        $context = ['_initiator' => 'wp', 'channel' => 'RecordingChannel', 'title' => self::alert()->title];
        $this->assertSame([
            ['Sent an alert to {channel}: {title}', $context, 'info'],
            [
                'Couldn\'t send an alert to {channel}: {title}. The reason: {error}',
                $context + ['error' => 'Out of order. Ask [address].'],
                'error',
            ],
        ], $events);
    }

    public function testTheChannelsComeFromTheSettings(): void
    {
        $this->assertFalse(Alerts::fromEnvironment(self::SOURCE)->hasChannels());

        putenv(ChannelType::EMAIL->value . '=not an address');
        putenv(ChannelType::SLACK->value . '=https://example.com/not-slack');
        $this->assertFalse(Alerts::fromEnvironment(self::SOURCE)->hasChannels());

        $sent = $this->capture();
        putenv(ChannelType::EMAIL->value . '=' . self::EMAIL);
        putenv(ChannelType::SLACK->value . '=' . self::SLACK);
        $channel = new RecordingChannel();
        $this->assertTrue(Alerts::fromEnvironment(self::SOURCE, $channel)->send(self::alert()));

        $this->assertSame([self::EMAIL], array_column($sent->requests, 'to'));
        $this->assertSame([self::SLACK], array_column($sent->requests, 'url'));
        $this->assertCount(1, $channel->alerts, 'A channel of our own.');
    }

    public function testASubclassCanReadItsSettingsFromSomewhereElse(): void
    {
        $alerts = new class ([]) extends Alerts {
            protected static function getSetting(string $name): string
            {
                return $name === ChannelType::EMAIL->value ? 'ops@example.com' : '';
            }
        };

        $this->assertTrue($alerts::fromEnvironment()->hasChannels());
        $this->assertInstanceOf($alerts::class, $alerts::fromEnvironment());
    }

    /**
     * A visitor gets their page, and their connection is closed, before the alerts are sent.
     */
    public function testAlertsWaitForTheVisitor(): void
    {
        $channel = new RecordingChannel();
        $alerts = new class ([$channel], self::SOURCE) extends Alerts {
            public bool $is_waiting = true;

            protected function isVisitorWaiting(): bool
            {
                return $this->is_waiting;
            }
        };

        $this->assertTrue($alerts->send(self::alert(0)));
        $this->assertTrue($alerts->send(self::alert(0)));
        $this->assertCount(0, $channel->alerts);
        $this->assertSame(PHP_INT_MAX, array_key_last($GLOBALS['wp_filter']['shutdown']->callbacks));

        require_once __DIR__ . '/finish-request.php';
        $sent_when_finished = null;
        add_action('wp_utilities_tests_request_finished', static function () use ($channel, &$sent_when_finished): void {
            $sent_when_finished = count($channel->alerts);
        });
        // As at the end of the request. Not do_action(), which would run WordPress's own too.
        (new ReflectionMethod($alerts, 'deliverQueue'))->invoke($alerts);
        remove_all_actions('shutdown', PHP_INT_MAX);
        remove_all_actions('wp_utilities_tests_request_finished');
        $this->assertSame(0, $sent_when_finished, 'The connection is closed first.');
        $this->assertCount(2, $channel->alerts);

        // Another one after that, such as about an alert's email that failed.
        $alerts->is_waiting = false;
        $alerts->send(self::alert(0));
        $this->assertCount(3, $channel->alerts);
    }

    public function testNothingIsHookedOrSentWithoutAChannel(): void
    {
        $none = $this->getMailAlerts();
        $none->addHooks();
        $this->assertFalse(has_action('wp_mail_failed'));
        $this->assertFalse($none->send(self::alert()));

        $this->getMailAlerts(new RecordingChannel())->addHooks();
        $this->assertTrue(has_action('wp_mail_failed'));
    }

    /**
     * An alert that email fails is emailed too, and that fails as well. Without an interval it would go on forever.
     */
    public function testAnAlertAboutEmailDoesNotStartItselfAgain(): void
    {
        $emails = 0;
        add_filter('pre_wp_mail', static function () use (&$emails): bool {
            $emails++;
            do_action('wp_mail_failed', new WP_Error('wp_mail_failed', 'Refused: jane@example.com.'));

            return false;
        });
        $channel = new RecordingChannel();
        $this->getMailAlerts(new Email(self::EMAIL), $channel)->addHooks();

        wp_mail('jane@example.com', 'Hello', 'Hello');

        $this->assertSame(2, $emails, 'The email, and the alert about it.');
        $this->assertCount(1, $channel->alerts);
        $this->assertSame('Refused: [address].', $channel->alerts[0]->body, 'Without the address in the error.');
    }

    private static function alert(int $interval = HOUR_IN_SECONDS): Alert
    {
        return new Alert(self::ID, 'It broke', 'Fix it.', 'https://example.com/fix', $interval);
    }

    /**
     * Alerts about email that can't be sent, every time.
     */
    private function getMailAlerts(Email|RecordingChannel ...$channels): Alerts
    {
        return new class ($channels) extends Alerts {
            protected function addAlerts(): void
            {
                $this->addAction('wp_mail_failed', [$this, 'mailFailed']);
            }

            protected function mailFailed(WP_Error $error): void
            {
                $body = self::withoutAddresses($error->get_error_message());
                $this->send(new Alert('mail', 'Email failed', $body, interval: 0));
            }
        };
    }

    /**
     * Keep the emails and requests that would be sent.
     * @return object{requests: array<int, array<string, mixed>>}
     */
    private function capture(): object
    {
        $sent = new class {
            /** @var array<int, array<string, mixed>> */
            public array $requests = [];
        };
        add_filter('pre_http_request', static function (mixed $pre, array $args, string $url) use ($sent): array {
            $sent->requests[] = ['url' => $url];

            return ['response' => ['code' => 200], 'body' => 'ok'];
        }, 10, 3);
        add_filter('pre_wp_mail', static function (mixed $pre, array $email) use ($sent): bool {
            $sent->requests[] = $email;

            return true;
        }, 10, 2);

        return $sent;
    }
}
