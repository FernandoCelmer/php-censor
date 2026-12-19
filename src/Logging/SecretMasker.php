<?php

declare(strict_types=1);

namespace PHPCensor\Logging;

use function preg_replace;

/**
 * Masks common secret shapes (tokens, private key blocks, credentials in URLs) in build log lines.
 */
final class SecretMasker
{
    public const string MASK = '***';

    private const array PATTERNS = [
        '/-----BEGIN [A-Z0-9 ]*PRIVATE KEY-----.*?(-----END [A-Z0-9 ]*PRIVATE KEY-----|$)/s' => '-----BEGIN PRIVATE KEY----- *** -----END PRIVATE KEY-----',
        '/\b(?:gh[pousr]_[A-Za-z0-9]{36,}|github_pat_[A-Za-z0-9_]{22,})\b/' => self::MASK,
        '/\bglpat-[A-Za-z0-9_-]{20,}/' => self::MASK,
        '/\bxox[abprs]-[A-Za-z0-9-]{10,}/' => self::MASK,
        '/\b(?:AKIA|ASIA)[A-Z0-9]{16}\b/' => self::MASK,
        '/\b(Bearer\s+)[A-Za-z0-9._~+\/=-]{8,}/i' => '$1' . self::MASK,
        '#\b([a-z][a-z0-9+.-]*://)[^/\s:@]+:[^/\s@]+@#i' => '$1' . self::MASK . ':' . self::MASK . '@',
    ];

    public static function mask(string $message): string
    {
        foreach (self::PATTERNS as $pattern => $replacement) {
            $message = (string) preg_replace($pattern, $replacement, $message);
        }

        return $message;
    }
}
