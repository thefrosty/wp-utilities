<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Alerts;

use Psr\Log\InvalidArgumentException;
use Psr\Log\LogLevel as PsrLogLevel;
use Stringable;
use function array_search;
use function is_string;
use function sprintf;
use function strtolower;

// PHPCompatibility doesn't know enums.
// phpcs:disable PHPCompatibility.FunctionDeclarations.NewParamTypeDeclarations.SelfOutsideClassScopeFound
// phpcs:disable PHPCompatibility.Variables.ForbiddenThisUseContexts.OutsideObjectContext

/**
 * Enum LogLevel
 * How bad something is: the levels of PSR-3, the most severe first.
 * @see https://www.php-fig.org/psr/psr-3/
 * @package TheFrosty\WpUtilities\Alerts
 */
enum LogLevel: string
{
    case EMERGENCY = PsrLogLevel::EMERGENCY;
    case ALERT = PsrLogLevel::ALERT;
    case CRITICAL = PsrLogLevel::CRITICAL;
    case ERROR = PsrLogLevel::ERROR;
    case WARNING = PsrLogLevel::WARNING;
    case NOTICE = PsrLogLevel::NOTICE;
    case INFO = PsrLogLevel::INFO;
    case DEBUG = PsrLogLevel::DEBUG;

    /**
     * The level that a PSR-3 logger is given.
     * @param mixed $level One of `Psr\Log\LogLevel`'s constants, or a case of this enum.
     * @return self
     * @throws InvalidArgumentException When it isn't one of PSR-3's, as PSR-3 asks for.
     */
    public static function fromPsr(mixed $level): self
    {
        if ($level instanceof self) {
            return $level;
        }

        $name = is_string($level) || $level instanceof Stringable ? strtolower((string)$level) : '';

        return self::tryFrom($name) ??
            throw new InvalidArgumentException(sprintf('"%s" is not a PSR-3 log level.', $name));
    }

    /**
     * Whether this is as bad as another level, or worse.
     * @param self $level
     * @return bool
     */
    public function isAtLeast(self $level): bool
    {
        return array_search($this, self::cases(), true) <= array_search($level, self::cases(), true);
    }
}
