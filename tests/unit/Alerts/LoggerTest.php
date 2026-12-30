<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Alerts;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel as PsrLogLevel;
use RuntimeException;
use stdClass;
use TheFrosty\WpUtilities\Alerts\Alert;
use TheFrosty\WpUtilities\Alerts\Alerts;
use TheFrosty\WpUtilities\Alerts\LogLevel;
use TheFrosty\WpUtilities\Api\Hash;
use TheFrosty\WpUtilities\Api\TransientsTrait;
use TheFrosty\WpUtilities\Api\WpCacheTrait;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use function array_column;
use function delete_transient;
use const DAY_IN_SECONDS;
use const HOUR_IN_SECONDS;

/**
 * Class LoggerTest
 * `Alerts` as a PSR-3 logger, and the levels.
 * @package TheFrosty\WpUtilities\Tests\Alerts
 */
#[CoversClass(Alerts::class)]
#[CoversClass(LogLevel::class)]
#[UsesClass(Alert::class)]
#[UsesTrait(Hash::class)]
#[UsesTrait(TransientsTrait::class)]
#[UsesTrait(WpCacheTrait::class)]
#[Group('alerts')]
class LoggerTest extends TestCase
{
    private const array IDS = ['Order {order} failed', 'It broke', 'my-id'];

    private RecordingChannel $channel;
    private Alerts $logger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->channel = new RecordingChannel();
        $this->logger = new Alerts([$this->channel], 'My Plugin');
    }

    protected function tearDown(): void
    {
        foreach (self::IDS as $id) {
            delete_transient($this->logger->getSentKey($id));
        }
        parent::tearDown();
    }

    /**
     * Every level of PSR-3, and whether it's sent by default.
     * @return array<string, array{string, bool}>
     */
    public static function levelProvider(): array
    {
        return [
            'emergency' => [PsrLogLevel::EMERGENCY, true],
            'alert' => [PsrLogLevel::ALERT, true],
            'critical' => [PsrLogLevel::CRITICAL, true],
            'error' => [PsrLogLevel::ERROR, true],
            'warning' => [PsrLogLevel::WARNING, false],
            'notice' => [PsrLogLevel::NOTICE, false],
            'info' => [PsrLogLevel::INFO, false],
            'debug' => [PsrLogLevel::DEBUG, false],
        ];
    }

    #[DataProvider('levelProvider')]
    public function testEveryPsrLevelHasAMethodAndIsSentWhenItIsBadEnough(string $level, bool $is_sent): void
    {
        $this->assertInstanceOf(LoggerInterface::class, $this->logger);
        $this->logger->$level('It broke', ['interval' => 0]);
        $this->logger->log($level, 'It broke', ['interval' => 0]);

        $this->assertCount($is_sent ? 2 : 0, $this->channel->alerts);
        $this->assertSame($level, LogLevel::fromPsr($level)->value);
        $this->assertSame(LogLevel::from($level), LogLevel::fromPsr(LogLevel::from($level)), 'A case works too.');
        $this->assertSame($is_sent, LogLevel::fromPsr($level)->isAtLeast(LogLevel::ERROR));
        if ($is_sent) {
            $this->assertSame($level, $this->channel->alerts[0]->level->value);
        }
    }

    public function testASubclassSaysWhichLevelsAreSent(): void
    {
        $logger = new class ([$this->channel]) extends Alerts {
            protected function getMinimumLevel(): LogLevel
            {
                return LogLevel::INFO;
            }
        };
        $logger->info('It broke', ['interval' => 0]);
        $logger->debug('It broke', ['interval' => 0]);

        $this->assertCount(1, $this->channel->alerts);
    }

    /**
     * The same message is the same problem, whatever its placeholders are.
     */
    public function testAMessageIsFilledInAndSentOnce(): void
    {
        $this->logger->error('Order {order} failed', ['order' => 7, 'customer' => 'jane@example.com']);
        $this->logger->error('Order {order} failed', ['order' => 8]);
        $this->logger->error('Order {order} failed', ['order' => 8, 'id' => 'my-id']);

        $this->assertSame(['Order 7 failed', 'Order 8 failed'], array_column($this->channel->alerts, 'title'));
        $this->assertSame(['Order {order} failed', 'my-id'], array_column($this->channel->alerts, 'id'));
        $this->assertSame(HOUR_IN_SECONDS, $this->channel->alerts[0]->interval);
    }

    public function testTheContextHasTheRestOfTheAlert(): void
    {
        $this->logger->critical('It broke', [
            'body' => 'Ask jane@example.com.',
            'exception' => new RuntimeException('Not this'),
            'interval' => DAY_IN_SECONDS,
            'url' => 'https://example.com/fix',
        ]);

        $alert = $this->channel->alerts[0];
        $this->assertSame('Ask [address].', $alert->body);
        $this->assertSame('https://example.com/fix', $alert->url);
        $this->assertSame(DAY_IN_SECONDS, $alert->interval);
    }

    public function testAnExceptionIsTheBody(): void
    {
        $this->logger->error('It broke', ['exception' => new RuntimeException('Refused: jane@example.com')]);

        $this->assertSame('RuntimeException: Refused: [address]', $this->channel->alerts[0]->body);
    }

    /**
     * PSR-3: a logger must not fail over what's in the context.
     */
    public function testAnyContextIsFine(): void
    {
        $this->logger->error('Order {order} failed', [
            'body' => ['an array'],
            'exception' => 'not one',
            'id' => new stdClass(),
            'interval' => 'soon',
            'order' => [1, 2],
            'url' => null,
        ]);

        $alert = $this->channel->alerts[0];
        $this->assertSame('Order {order} failed', $alert->title, 'An array can\'t be text.');
        $this->assertSame('Order {order} failed', $alert->id);
        $this->assertSame('', $alert->body);
    }

    /**
     * PSR-3: an unknown level throws.
     */
    public function testAnUnknownLevelThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->logger->log('terrible', 'It broke');
    }
}
