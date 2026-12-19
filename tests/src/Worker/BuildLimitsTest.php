<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Worker;

use PHPCensor\Common\Application\ConfigurationInterface;
use PHPCensor\Worker\BuildLimits;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
class BuildLimitsTest extends TestCase
{
    private function configuration(array $values): ConfigurationInterface
    {
        $configuration = $this->createStub(ConfigurationInterface::class);
        $configuration->method('get')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => $values[$key] ?? $default);

        return $configuration;
    }

    public function testDefaults(): void
    {
        $limits = BuildLimits::fromConfiguration($this->configuration([]));

        $this->assertSame(3600, $limits->maxDuration);
        $this->assertSame(0, $limits->maxConcurrentBuilds);
        $this->assertSame(10485760, $limits->maxLogSize);
        $this->assertSame(30, $limits->artifactsRetentionDays);
        $this->assertSame(4200, $limits->stuckAfter);
    }

    public function testReadsConfiguredValues(): void
    {
        $limits = BuildLimits::fromConfiguration($this->configuration([
            'php-censor.build.max_duration' => '120',
            'php-censor.build.max_concurrent_builds' => 2,
            'php-censor.build.max_log_size' => 1024,
            'php-censor.build.artifacts_retention_days' => 7,
            'php-censor.build.stuck_after' => 900,
        ]));

        $this->assertSame(120, $limits->maxDuration);
        $this->assertSame(2, $limits->maxConcurrentBuilds);
        $this->assertSame(1024, $limits->maxLogSize);
        $this->assertSame(7, $limits->artifactsRetentionDays);
        $this->assertSame(900, $limits->stuckAfter);
    }

    public function testDisabledDurationKeepsAStuckThreshold(): void
    {
        $limits = BuildLimits::fromConfiguration($this->configuration([
            'php-censor.build.max_duration' => 0,
            'php-censor.build.max_log_size' => -5,
        ]));

        $this->assertSame(0, $limits->maxDuration);
        $this->assertSame(0, $limits->maxLogSize);
        $this->assertSame(87000, $limits->stuckAfter);
    }
}
