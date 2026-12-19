<?php

declare(strict_types=1);

namespace PHPCensor\Worker;

use PHPCensor\Common\Application\ConfigurationInterface;

use function max;

/**
 * Limits applied to every build, read from the "php-censor.build" section of config.yml.
 */
final readonly class BuildLimits
{
    public const int DEFAULT_MAX_DURATION = 3600;
    public const int DEFAULT_MAX_CONCURRENT_BUILDS = 0;
    public const int DEFAULT_MAX_LOG_SIZE = 10485760;
    public const int DEFAULT_ARTIFACTS_RETENTION_DAYS = 30;
    public const int STUCK_GRACE_PERIOD = 600;
    public const int UNLIMITED_DURATION = 86400;

    public function __construct(
        public int $maxDuration = self::DEFAULT_MAX_DURATION,
        public int $maxConcurrentBuilds = self::DEFAULT_MAX_CONCURRENT_BUILDS,
        public int $maxLogSize = self::DEFAULT_MAX_LOG_SIZE,
        public int $artifactsRetentionDays = self::DEFAULT_ARTIFACTS_RETENTION_DAYS,
        public int $stuckAfter = 0,
    ) {
    }

    public static function fromConfiguration(ConfigurationInterface $configuration): self
    {
        $maxDuration = max(0, (int) $configuration->get('php-censor.build.max_duration', self::DEFAULT_MAX_DURATION));
        $defaultStuckAfter = ($maxDuration > 0 ? $maxDuration : self::UNLIMITED_DURATION) + self::STUCK_GRACE_PERIOD;

        return new self(
            $maxDuration,
            max(0, (int) $configuration->get('php-censor.build.max_concurrent_builds', self::DEFAULT_MAX_CONCURRENT_BUILDS)),
            max(0, (int) $configuration->get('php-censor.build.max_log_size', self::DEFAULT_MAX_LOG_SIZE)),
            max(0, (int) $configuration->get('php-censor.build.artifacts_retention_days', self::DEFAULT_ARTIFACTS_RETENTION_DAYS)),
            max(0, (int) $configuration->get('php-censor.build.stuck_after', $defaultStuckAfter)),
        );
    }
}
