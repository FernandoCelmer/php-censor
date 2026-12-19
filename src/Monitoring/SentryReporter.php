<?php

declare(strict_types=1);

namespace PHPCensor\Monitoring;

use PHPCensor\Common\Application\ConfigurationInterface;
use Sentry\Event;

use function getenv;
use function is_string;
use function Sentry\init;
use function strtok;
use function trim;

final class SentryReporter
{
    private const float DEFAULT_TRACES_SAMPLE_RATE = 0.1;

    private const array SCRUBBED_REQUEST_KEYS = ['data', 'cookies', 'headers', 'env', 'query_string'];

    public static function init(ConfigurationInterface $configuration, string $release): bool
    {
        $dsn = self::dsn($configuration);

        if ('' === $dsn) {
            return false;
        }

        init(self::options($configuration, $dsn, $release));

        return true;
    }

    public static function options(ConfigurationInterface $configuration, string $dsn, string $release): array
    {
        return [
            'dsn' => $dsn,
            'release' => $release,
            'environment' => self::setting($configuration, 'SENTRY_ENVIRONMENT', 'php-censor.sentry.environment', 'production'),
            'traces_sample_rate' => self::DEFAULT_TRACES_SAMPLE_RATE,
            'send_default_pii' => false,
            'before_send' => self::scrub(...),
        ];
    }

    /**
     * Removes request data, cookies, headers, query strings and environment values before an event leaves the server.
     */
    public static function scrub(Event $event): Event
    {
        $request = $event->getRequest();

        foreach (self::SCRUBBED_REQUEST_KEYS as $key) {
            unset($request[$key]);
        }

        if (isset($request['url']) && is_string($request['url'])) {
            $request['url'] = (string) strtok($request['url'], '?');
        }

        $event->setRequest($request);

        return $event;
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
