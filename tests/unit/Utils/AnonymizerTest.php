<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Utils;

use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use TheFrosty\WpUtilities\Utils\Anonymizer;
use function delete_option;
use function get_option;
use function get_site_option;
use function sprintf;
use function update_option;
use function wp_is_uuid;
use function wp_privacy_anonymize_ip;

/**
 * Class AnonymizerTest
 * @package TheFrosty\WpUtilities\Tests\Utils
 */
#[CoversTrait(Anonymizer::class)]
#[Group('utils')]
class AnonymizerTest extends TestCase
{

    private const string LEGACY_ID = '0123456789abcdef0123456789abcdef';

    private const int UUID_VERSION = 4;

    private object $anonymizer;

    /**
     * Values and their masked form.
     * @return array<string, array{string, string}>
     */
    public static function anonymizeProvider(): array
    {
        return [
            'email' => ['john@example.com', 'j**n@e*****e.com'],
            'email with subdomain' => ['john@mail.example.com', 'j**n@m**l.e*****e.com'],
            'url drops path and query' => ['https://www.example.com/private/path?token=abc', 'https://w*w.e*****e.com'],
            'url drops user info, port and fragment' => [
                'https://user:secret@example.co.uk:8443/x#top',
                'https://e*****e.co.uk',
            ],
            'url with a single-label host' => ['http://localhost:8080', 'http://l*******t'],
            'bare domain keeps its tld' => ['example.com', 'e*****e.com'],
            'string' => ['test', 't**t'],
            'three characters' => ['bob', 'b*b'],
            'two characters' => ['ab', 'a*'],
            'one character' => ['A', 'A'],
            'zero is not empty' => ['0', '0'],
            'empty' => ['', ''],
            'multibyte latin' => ['José', 'J**é'],
            'multibyte cjk' => ['日本語', '日*語'],
        ];
    }

    /**
     * Domains and their masked form.
     * @return array<string, array{string, string}>
     */
    public static function maskDomainProvider(): array
    {
        return [
            'country-code second level' => ['mail.example.co.uk', 'm**l.e*****e.co.uk'],
            'country-code second level only' => ['example.co.uk', 'e*****e.co.uk'],
            'subdomain' => ['www.example.com', 'w*w.e*****e.com'],
            'two labels' => ['example.org', 'e*****e.org'],
            'short label before a generic tld' => ['mail.abc.com', 'm**l.a*c.com'],
            'short labels before a generic tld' => ['api.io.com', 'a*i.i*.com'],
            'single label' => ['localhost', 'l*******t'],
            'empty' => ['', ''],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->anonymizer = new class() {
            use Anonymizer;
        };
        $this->reflection = $this->getReflection($this->anonymizer);
    }

    protected function tearDown(): void
    {
        delete_option($this->anonymizer::OPTION_UUID);
        parent::tearDown();
    }

    #[DataProvider('anonymizeProvider')]
    public function testAnonymize(string $value, string $expected): void
    {
        $this->assertSame($expected, $this->anonymizer->anonymize($value));
    }

    public function testAnonymizeIpAddresses(): void
    {
        $ipv4 = '192.168.1.10';
        $ipv6 = '2001:db8::1';

        $this->assertSame(wp_privacy_anonymize_ip($ipv4), $this->anonymizer->anonymize($ipv4));
        $this->assertSame(wp_privacy_anonymize_ip($ipv6), $this->anonymizer->anonymize($ipv6));
        $this->assertSame(
            sprintf('http://%s', wp_privacy_anonymize_ip('10.0.0.5')),
            $this->anonymizer->anonymize('http://10.0.0.5/wp-admin/')
        );
        $this->assertSame(
            sprintf('http://[%s]', wp_privacy_anonymize_ip($ipv6)),
            $this->anonymizer->anonymize(sprintf('http://[%s]/path', $ipv6))
        );
    }

    #[DataProvider('maskDomainProvider')]
    public function testMaskDomain(string $domain, string $expected): void
    {
        $this->assertSame($expected, $this->reflection->getMethod('maskDomain')->invoke($this->anonymizer, $domain));
    }

    public function testMaskEmailLeavesNonEmailsAlone(): void
    {
        $mask = $this->reflection->getMethod('maskEmail');

        $this->assertSame('not-an-email', $mask->invoke($this->anonymizer, 'not-an-email'));
        $this->assertSame('name@', $mask->invoke($this->anonymizer, 'name@'));
        $this->assertSame('@example.com', $mask->invoke($this->anonymizer, '@example.com'));
    }

    public function testMaskUrlWithoutAHostIsMaskedAsAString(): void
    {
        $mask = $this->reflection->getMethod('maskUrl');

        $this->assertSame('f******/', $mask->invoke($this->anonymizer, 'file:///'));
        // parse_url() returns false for a malformed URL.
        $this->assertSame('h*****************m', $mask->invoke($this->anonymizer, 'http:///example.com'));
    }

    public function testUuid(): void
    {
        $this->assertFalse(get_option($this->anonymizer::OPTION_UUID));
        $id = $this->anonymizer->uuid();
        $this->assertTrue(wp_is_uuid($id, self::UUID_VERSION));
        $this->assertSame($id, get_site_option($this->anonymizer::OPTION_UUID));
        // The stored ID is reused.
        $this->assertSame($id, $this->anonymizer->uuid());
    }

    public function testUuidKeepsAnIdStoredByAnEarlierVersion(): void
    {
        update_option($this->anonymizer::OPTION_UUID, self::LEGACY_ID, false);

        $this->assertSame(self::LEGACY_ID, $this->anonymizer->uuid());
    }
}
