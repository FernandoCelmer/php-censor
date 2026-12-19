<?php

declare(strict_types=1);

namespace PHPCensor\Monitoring;

use PHPCensor\Common\Application\ConfigurationInterface;

use function getenv;
use function is_string;
use function Sentry\init;
use function trim;

final class SentryReporter
{
    private const float DEFAULT_TRACES_SAMPLE_RATE = 0.1;

    public static function init(ConfigurationInterface $configuration, string $release): bool
    {
        $dsn = self::dsn($configuration);

        if ('' === $dsn) {
            return false;
        }

        init([
            'dsn' => $dsn,
            'release' => $release,
            'environment' => self::setting($configuration, 'SENTRY_ENVIRONMENT', 'php-censor.sentry.environment', 'production'),
            'traces_sample_rate' => self::DEFAULT_TRACES_SAMPLE_RATE,
            'send_default_pii' => false,
        ]);

        return true;
    }

    public static function dsn(ConfigurationInterface $configuration): string
    {
        return self::setting($configuration, 'SENTRY_DSN', 'php-censor.sentry.dsn', '');
    }

    private static function setting(ConfigurationInterface $configuration, string $env, string $key, string $default): string
    {
        $fromEnv = getenv($env);

        if (is_string($fromEnv) && '' !== trim($fromEnv)) {
            return trim($fromEnv);
        }

        $fromConfig = $configuration->get($key, $default);

        return is_string($fromConfig) ? trim($fromConfig) : $default;
    }
}
