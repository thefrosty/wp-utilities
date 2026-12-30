<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Alerts\Channels;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use RuntimeException;
use TheFrosty\WpUtilities\Alerts\Alert;
use TheFrosty\WpUtilities\Alerts\Channels\ChannelType;
use TheFrosty\WpUtilities\Alerts\Channels\Email;
use TheFrosty\WpUtilities\Alerts\Channels\Slack;
use TheFrosty\WpUtilities\Alerts\LogLevel;
use TheFrosty\WpUtilities\Api\WpRemote;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use WP_Error;
use function add_filter;
use function json_decode;
use function remove_all_filters;

/**
 * Class ChannelsTest
 * @package TheFrosty\WpUtilities\Tests\Alerts\Channels
 */
#[CoversClass(ChannelType::class)]
#[CoversClass(Email::class)]
#[CoversClass(Slack::class)]
#[UsesClass(Alert::class)]
#[UsesClass(LogLevel::class)]
#[UsesTrait(WpRemote::class)]
#[Group('alerts')]
class ChannelsTest extends TestCase
{
    private const string SLACK = 'https://hooks.slack.com/services/T0/B0/x';

    protected function tearDown(): void
    {
        remove_all_filters('pre_http_request');
        remove_all_filters('pre_wp_mail');
        parent::tearDown();
    }

    /**
     * A setting's value, and the channel it makes.
     * @return array<string, array{ChannelType, string, class-string|null}>
     */
    public static function settingProvider(): array
    {
        return [
            'an email address' => [ChannelType::EMAIL, 'ops@example.com', Email::class],
            'not an email address' => [ChannelType::EMAIL, 'ops', null],
            'no email address' => [ChannelType::EMAIL, '', null],
            'a Slack webhook' => [ChannelType::SLACK, self::SLACK, Slack::class],
            'another URL' => [ChannelType::SLACK, 'https://hooks.slack.com.example.com/x', null],
            'no Slack webhook' => [ChannelType::SLACK, '', null],
        ];
    }

    #[DataProvider('settingProvider')]
    public function testATypeMakesItsChannelFromASetting(ChannelType $type, string $address, ?string $class): void
    {
        $channel = $type->create($address);

        $this->assertSame($class, $channel === null ? null : $channel::class);
    }

    public function testEmailHasTheSourceInItsSubjectAndTheUrlLast(): void
    {
        $emails = [];
        add_filter('pre_wp_mail', static function (mixed $pre, array $email) use (&$emails): bool {
            $emails[] = $email;

            return true;
        }, 10, 2);
        $channel = new Email('ops@example.com');

        $channel->send(new Alert('a', 'It broke', 'Fix it.', 'https://example.com/fix'), 'My Plugin');
        $channel->send(new Alert('a', 'It broke', 'Fix it.'), 'My Plugin');

        $this->assertSame('ops@example.com', $emails[0]['to']);
        $this->assertSame('[My Plugin] It broke', $emails[0]['subject']);
        $this->assertSame("Fix it.\n\nhttps://example.com/fix\n", $emails[0]['message']);
        $this->assertSame("Fix it.\n", $emails[1]['message']);
    }

    /**
     * Text from elsewhere can't mention everyone, or change the link.
     */
    public function testSlackGetsPlainTextAndALink(): void
    {
        $texts = [];
        $this->answer('ok', $texts);
        $channel = new Slack(self::SLACK);

        $channel->send(new Alert('a', '<!channel> A & B', 'Fix it.', 'https://example.com/?a=1&b=2|3'), 'My Plugin');
        $channel->send(new Alert('a', 'It broke', 'Fix it.'), 'My Plugin');

        $this->assertSame([
            ":rotating_light: *[My Plugin] &lt;!channel&gt; A &amp; B*\nFix it.\n<https://example.com/?a=1&amp;b=2%7C3|See more>",
            ":rotating_light: *[My Plugin] It broke*\nFix it.",
        ], $texts);
    }

    /**
     * `WpRemote`'s own timeout is shorter.
     */
    public function testSlackGetsWordPressDefaultTimeout(): void
    {
        $timeout = null;
        add_filter('pre_http_request', static function (mixed $pre, array $args) use (&$timeout): array {
            $timeout = $args['timeout'];

            return ['response' => ['code' => 200], 'body' => 'ok'];
        }, 10, 2);

        new Slack(self::SLACK)->send(new Alert('a', 'Title', 'Body'), 'My Plugin');

        $this->assertSame(5, $timeout);
    }

    /**
     * Problems stand out from news.
     */
    public function testSlackHasAnIconForTheLevel(): void
    {
        $texts = [];
        $this->answer('ok', $texts);
        foreach ([LogLevel::CRITICAL, LogLevel::WARNING, LogLevel::INFO] as $level) {
            new Slack(self::SLACK)->send(new Alert('a', 'Title', 'Body', level: $level), 'My Plugin');
        }

        $this->assertSame([
            ":rotating_light: *[My Plugin] Title*\nBody",
            ":warning: *[My Plugin] Title*\nBody",
            "*[My Plugin] Title*\nBody",
        ], $texts);
    }

    public function testSlackThrowsItsReason(): void
    {
        $this->answer('no_service');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Slack answered "no_service".');

        new Slack(self::SLACK)->send(new Alert('a', 'It broke', 'Fix it.'), 'My Plugin');
    }

    public function testSlackThrowsWhenItCanNotBeReached(): void
    {
        $this->answer(new WP_Error('http_request_failed', 'Timed out'));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Slack answered "Timed out".');

        new Slack(self::SLACK)->send(new Alert('a', 'It broke', 'Fix it.'), 'My Plugin');
    }

    /**
     * Answer every request, and keep the text it sent.
     * @param string|WP_Error $answer
     * @param string[] $texts
     */
    private function answer(string|WP_Error $answer, array &$texts = []): void
    {
        add_filter('pre_http_request', static function (mixed $pre, array $args) use ($answer, &$texts): array|WP_Error {
            $texts[] = json_decode($args['body'], true)['text'];

            return $answer instanceof WP_Error ? $answer : ['response' => ['code' => 200], 'body' => $answer];
        }, 10, 2);
    }
}
