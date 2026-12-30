<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Api;

use Illuminate\Encryption\Encrypter;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use TheFrosty\WpUtilities\Api\Hash;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use function get_site_option;
use function hash;
use function hash_hkdf;
use function base64_decode;
use function base64_encode;
use function method_exists;
use function openssl_decrypt;
use function openssl_encrypt;
use function random_bytes;
use function str_repeat;
use function sprintf;
use function str_starts_with;
use function strlen;
use function substr;
use const OPENSSL_RAW_DATA;
use const TheFrosty\WpUtilities\ENCRYPTION_KEY_OPTION;

/**
 * Trait HashTest
 * @package TheFrosty\WpUtilities\Tests\Api
 */
#[CoversTrait(Hash::class)]
#[Group('api')]
class HashTest extends TestCase
{
    private $hash;

    protected function setUp(): void
    {
        $this->hash = new class() {
            use Hash;
        };
        $this->reflection = $this->getReflection($this->hash);
    }

    public function testDecrypt(): void
    {
        $data = 'test data';
        $key = 'aSecureKey|';

        // Encrypt the data first to get a valid encrypted string with delimiter
        $encrypted_data = $this->hash->encrypt($data, $key);
        $this->assertNotEquals($data, $encrypted_data);

        // Decrypt the data and assert that it matches the original data
        $decrypted_data = $this->hash->decrypt($encrypted_data, $key);
        $this->assertEquals($data, $decrypted_data);
    }

    public function testDecryptNullKey(): void
    {
        $data = 'test data';

        // Encrypt the data first to get a valid encrypted string with delimiter
        $encrypted_data = $this->hash->encrypt($data);
        $this->assertNotEquals($data, $encrypted_data);

        // Decrypt the data and assert that it matches the original data
        $decrypted_data = $this->hash->decrypt($encrypted_data);
        $this->assertEquals($data, $decrypted_data);
    }

    public function testDecryptException(): void
    {
        $data = 'test data';

        // Encrypt the data first to get a valid encrypted string with delimiter
        $encrypted_data = $this->hash->encrypt($data, 'SomeIncorrectKey');
        $this->assertNotEquals($data, $encrypted_data);

        $this->expectException(RuntimeException::class);
        $this->hash->decrypt($encrypted_data);
    }

    public function testDecryptFailed(): void
    {
        $data = 'test data';
        $key = 'aSecureKey|';

        // Encrypt the data first to get a valid encrypted string with delimiter
        $encrypted_data = $this->hash->encrypt($data, $key);
        $this->assertNotEquals($data, $encrypted_data);

        // Decrypt the data and assert that it matches the original data
        $decrypted_data = $this->hash->decrypt($encrypted_data, 'SomeNewChangedKey');
        $this->assertfalse($decrypted_data);
    }

    public function testEncrypt(): void
    {
        $data = 'test data';
        $key = 'aSecureKey|';

        // Encrypt the data and assert that it is not equal to the original data
        $encrypted_data = $this->hash->encrypt($data, $key);
        $this->assertNotEquals($data, $encrypted_data);

        // Decrypt the encrypted data and assert that it matches the original data
        $decrypted_data = $this->hash->decrypt($encrypted_data, $key);
        $this->assertEquals($data, $decrypted_data);
    }

    public function testGetEncryptionKey(): void
    {
        $this->assertTrue(method_exists($this->hash, 'getEncryptionKey'));
        $actual = $this->reflection->getMethod('getEncryptionKey')->invoke($this->hash);
        $this->assertIsString($actual);
        $this->assertSame(get_site_option(ENCRYPTION_KEY_OPTION), $actual);
    }

    public function testGetHashedKey(): void
    {
        $this->assertTrue(method_exists($this->hash, 'getHashedKey'));
        $data = 'example_input';
        $expected = hash('sha256', $data);
        $actual = $this->reflection->getMethod('getHashedKey')->invoke($this->hash, $data);
        $this->assertEquals($expected, $actual);
    }

    public function testGetCipher(): void
    {
        $this->assertTrue(method_exists($this->hash, 'getCipher'));
        $expected = 'AES-256-CBC';
        $actual = $this->reflection->getMethod('getCipher')->invoke($this->hash);
        $this->assertEquals($expected, $actual);
    }

    public function testGetEncrypter(): void
    {
        $this->assertTrue(method_exists($this->hash, 'getEncrypter'));
        $this->assertNull($this->reflection->getMethod('getEncrypter')->invoke($this->hash));
    }

    public function testUseEncrypter(): void
    {
        $this->assertTrue(method_exists($this->hash, 'useEncrypter'));
        $this->assertFalse($this->reflection->getMethod('useEncrypter')->invoke($this->hash));
    }

    public function testEncryptUsesTheAuthenticatedFormatWithARandomNonce(): void
    {
        $first = $this->hash->encrypt('same value', 'aSecureKey|');
        $second = $this->hash->encrypt('same value', 'aSecureKey|');

        $this->assertTrue(str_starts_with($first, 'v2::'));
        $this->assertNotSame($first, $second, 'Identical plaintexts must not produce identical ciphertexts.');
        $this->assertSame('same value', $this->hash->decrypt($first, 'aSecureKey|'));
        $this->assertSame('same value', $this->hash->decrypt($second, 'aSecureKey|'));
    }

    /**
     * Plaintexts around the AES block size (16 bytes), where CBC would add padding.
     * @return array<string, array{0: string}>
     */
    public static function plaintexts(): array
    {
        return [
            'empty' => [''],
            'one byte' => ['a'],
            'one under a block' => [str_repeat('b', 15)],
            'one block' => [str_repeat('c', 16)],
            'one over a block' => [str_repeat('d', 17)],
            'longer' => [str_repeat('e', 100)],
        ];
    }

    /**
     * Guard: new values must always be AES-256-GCM (`v2::`), never the legacy AES-256-CBC format. The payload is
     * decrypted here without Hash, from its documented layout, so a change of cipher or format fails this test.
     */
    #[DataProvider('plaintexts')]
    public function testEncryptOnlyWritesAes256Gcm(string $plaintext): void
    {
        $encrypted = $this->hash->encrypt($plaintext, 'aSecureKey|');
        $this->assertStringStartsWith('v2::', $encrypted);

        $raw = base64_decode(substr($encrypted, strlen('v2::')), true);
        $this->assertIsString($raw);
        // 12-byte nonce + 16-byte tag + the ciphertext, which GCM keeps the plaintext's length (CBC would pad it).
        $this->assertSame(12 + 16 + strlen($plaintext), strlen($raw));

        $this->assertSame($plaintext, openssl_decrypt(
            substr($raw, 12 + 16),
            'aes-256-gcm',
            hash_hkdf('sha256', 'aSecureKey|', 32, 'wp-utilities/hash/v2'),
            OPENSSL_RAW_DATA,
            substr($raw, 0, 12),
            substr($raw, 12, 16)
        ));
    }

    public function testTamperedCiphertextIsRejected(): void
    {
        $encrypted = $this->hash->encrypt('test data', 'aSecureKey|');
        $raw = base64_decode(substr($encrypted, 4));
        $raw[-1] = $raw[-1] === 'a' ? 'b' : 'a';
        $tampered = 'v2::' . base64_encode($raw);

        $this->assertFalse($this->hash->decrypt($tampered, 'aSecureKey|'));

        // With the default key a failed authentication throws, matching the legacy null-key behaviour.
        $raw = base64_decode(substr($this->hash->encrypt('test data'), 4));
        $raw[-1] = $raw[-1] === 'a' ? 'b' : 'a';
        $this->expectException(RuntimeException::class);
        $this->hash->decrypt('v2::' . base64_encode($raw));
    }

    public function testLegacyKeyedValuesStillDecrypt(): void
    {
        $key = 'aSecureKey|';
        $legacy = base64_encode(openssl_encrypt(
            'legacy data',
            'AES-256-CBC',
            hash('sha256', $key),
            0,
            substr(hash('sha256', sprintf('%s_iv', $key)), 0, 16)
        ));

        $this->assertSame('legacy data', $this->hash->decrypt($legacy, $key));
    }

    public function testLegacyDefaultKeyValuesStillDecrypt(): void
    {
        $key = $this->reflection->getMethod('getEncryptionKey')->invoke($this->hash);
        $iv = random_bytes(16);
        $legacy = sprintf(
            '%1$s::%2$s',
            base64_encode($iv),
            base64_encode(openssl_encrypt('legacy data', 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv))
        );

        $this->assertSame('legacy data', $this->hash->decrypt($legacy));
    }

    public function testLegacyKeyedValueWithInvalidBase64ReturnsFalse(): void
    {
        $this->assertFalse($this->hash->decrypt('not*base64!', 'aSecureKey|'));
    }

    public function testLegacyDefaultKeyValueWithInvalidBase64Throws(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The data is invalid.');
        $this->hash->decrypt('not*base64!::also*not!');
    }

    /**
     * The Illuminate Encrypter is only built when it's enabled: its constructor throws for a key that isn't exactly
     * 32 bytes, which broke encrypt()/decrypt() whenever illuminate/encryption was installed.
     */
    public function testTheEncrypterIsNotBuiltWhenDisabled(): void
    {
        $hash = new HashWithThrowingEncrypter();
        $encrypted = $hash->encrypt('secret', 'a key that is not 32 bytes');

        $this->assertStringStartsWith('v2::', $encrypted);
        $this->assertSame('secret', $hash->decrypt($encrypted, 'a key that is not 32 bytes'));
    }

    public function testGetEncryptionKeyIsStable(): void
    {
        $method = $this->reflection->getMethod('getEncryptionKey');
        $this->assertSame($method->invoke($this->hash), $method->invoke($this->hash));
    }
}

/**
 * Class HashWithThrowingEncrypter
 * Stands in for an installed illuminate/encryption rejecting the key: building the Encrypter throws.
 * @package TheFrosty\WpUtilities\Tests\Api
 */
class HashWithThrowingEncrypter
{
    use Hash;

    private static function getEncrypter(?string $key = null): ?Encrypter
    {
        throw new RuntimeException('Unsupported cipher or incorrect key length.');
    }
}
