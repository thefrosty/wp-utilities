<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Utils;

use SensitiveParameter;
use function count;
use function explode;
use function filter_var;
use function get_option;
use function implode;
use function is_array;
use function is_email;
use function is_string;
use function mb_strlen;
use function mb_substr;
use function parse_url;
use function sprintf;
use function str_contains;
use function str_repeat;
use function strrpos;
use function substr;
use function trim;
use function update_option;
use function wp_generate_uuid4;
use function wp_privacy_anonymize_ip;
use const FILTER_FLAG_HOSTNAME;
use const FILTER_VALIDATE_DOMAIN;
use const FILTER_VALIDATE_IP;
use const FILTER_VALIDATE_URL;

/**
 * Trait Anonymizer
 * @package TheFrosty\WpUtilities\Utils
 */
trait Anonymizer
{

    /**
     * The character that replaces masked characters.
     */
    public const string MASK = '*';

    /**
     * The option that stores the site's anonymous ID.
     */
    public const string OPTION_UUID = '_wp_utilities_telemetry_uuid';

    /**
     * Length of a country-code TLD (uk in .co.uk).
     */
    private const int COUNTRY_CODE_TLD_LENGTH = 2;

    /**
     * Longest second-level label kept before a country-code TLD (co in .co.uk, com in .com.au).
     */
    private const int SECOND_LEVEL_MAX_LENGTH = 3;

    /**
     * Labels kept unmasked at the end of a domain: the TLD, or a second-level label plus a country-code TLD.
     */
    private const int KEEP_TLD = 1;

    private const int KEEP_SECOND_LEVEL_SUFFIX = 2;

    private const string DOMAIN_SEPARATOR = '.';

    private const string EMAIL_FORMAT = '%1$s@%2$s';

    private const string EMAIL_SEPARATOR = '@';

    private const string IPV6_HOST_FORMAT = '[%s]';

    private const string URL_FORMAT = '%1$s://%2$s';

    /**
     * Anonymize a value: email addresses and domains are masked label by label, URLs are reduced to their scheme
     * and masked host, IP addresses are anonymized the way WordPress does for privacy exports, and anything else is
     * masked as a string.
     * @param string $value The value to anonymize.
     * @return string
     */
    public function anonymize(#[SensitiveParameter] string $value): string
    {
        if (is_email($value) !== false) {
            return $this->maskEmail($value);
        }

        if (filter_var($value, FILTER_VALIDATE_IP) !== false) {
            return wp_privacy_anonymize_ip($value);
        }

        if (filter_var($value, FILTER_VALIDATE_URL) !== false) {
            return $this->maskUrl($value);
        }

        if ($this->isDomain($value)) {
            return $this->maskDomain($value);
        }

        return $this->maskString($value);
    }

    /**
     * Gets the site's anonymous ID: a random UUID v4, created once and stored in the `OPTION_UUID` option.
     * An ID stored by an earlier version (a 32-character hash) is returned as is.
     * @return string
     */
    public function uuid(): string
    {
        $id = get_option(self::OPTION_UUID);
        if (is_string($id) && $id !== '') {
            return $id;
        }

        $id = wp_generate_uuid4();

        update_option(self::OPTION_UUID, $id, false);

        return $id;
    }

    /**
     * Given a domain, mask each label with the MASK character.
     * The TLD remains intact (.com), as does a short second-level label before a country-code TLD (.co.uk).
     * A single label (localhost) is masked as a string.
     * @param string $domain
     * @return string
     */
    protected function maskDomain(string $domain = ''): string
    {
        if ($domain === '') {
            return '';
        }

        $parts = explode(self::DOMAIN_SEPARATOR, $domain);
        $count = count($parts);

        if ($count === 1) {
            return $this->maskString($domain);
        }

        $keep = $this->hasSecondLevelSuffix($parts) ? self::KEEP_SECOND_LEVEL_SUFFIX : self::KEEP_TLD;

        for ($i = 0; $i < $count - $keep; $i++) {
            $parts[$i] = $this->maskString($parts[$i]);
        }

        return implode(self::DOMAIN_SEPARATOR, $parts);
    }

    /**
     * Given an email address, mask the name and domain according to domain and string masking functions.
     * Will result in an email address like a***n@e*****e.org for admin@example.org.
     * @param string $email
     * @return string
     */
    protected function maskEmail(string $email): string
    {
        $at = strrpos($email, self::EMAIL_SEPARATOR);
        if ($at === false) {
            return $email;
        }

        $name = substr($email, 0, $at);
        $domain = substr($email, $at + 1);
        if ($name === '' || $domain === '') {
            return $email;
        }

        return sprintf(self::EMAIL_FORMAT, $this->maskString($name), $this->maskDomain($domain));
    }

    /**
     * Given a string, mask it with the MASK character.
     * First and last character will remain with the filling characters being changed to MASK. One character will
     * be left intact as is. Two character strings will have the first character remain and the second be masked.
     * Multibyte safe.
     * @param string $string
     * @return string
     */
    protected function maskString(string $string = ''): string
    {
        $length = mb_strlen($string);
        if ($length <= 1) {
            return $string;
        }

        $first = mb_substr($string, 0, 1);
        if ($length === 2) {
            return $first . self::MASK;
        }

        return $first . str_repeat(self::MASK, $length - 2) . mb_substr($string, -1);
    }

    /**
     * Given a URL, keep its scheme and mask its host. The path, query, fragment, port and user info are dropped,
     * since they can carry personal data or tokens.
     * @param string $url
     * @return string
     */
    protected function maskUrl(string $url): string
    {
        $parts = parse_url($url);
        $host = is_array($parts) ? ($parts['host'] ?? '') : '';
        if ($host === '') {
            return $this->maskString($url);
        }

        $ip = trim($host, '[]');
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            $masked = $this->maskDomain($host);
        } else {
            $masked = wp_privacy_anonymize_ip($ip);
            // An IPv6 host keeps its brackets (http://[2001:db8::]).
            $masked = $ip === $host ? $masked : sprintf(self::IPV6_HOST_FORMAT, $masked);
        }

        return sprintf(self::URL_FORMAT, $parts['scheme'] ?? '', $masked);
    }

    /**
     * Whether the value is a hostname with at least two labels (example.com).
     * @param string $value
     * @return bool
     */
    private function isDomain(string $value): bool
    {
        return str_contains($value, self::DOMAIN_SEPARATOR) &&
            filter_var($value, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    }

    /**
     * Whether the domain ends in a short second-level label and a country-code TLD (example.co.uk).
     * @param string[] $parts The domain's labels.
     * @return bool
     */
    private function hasSecondLevelSuffix(array $parts): bool
    {
        $count = count($parts);

        return $count > self::KEEP_SECOND_LEVEL_SUFFIX &&
            mb_strlen($parts[$count - 1]) === self::COUNTRY_CODE_TLD_LENGTH &&
            mb_strlen($parts[$count - 2]) <= self::SECOND_LEVEL_MAX_LENGTH;
    }
}
