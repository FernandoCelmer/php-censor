<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Security\LoginThrottle;

use Override;
use PHPCensor\ArrayConfiguration;
use PHPCensor\Security\LoginThrottle\LoginThrottle;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
class LoginThrottleTest extends TestCase
{
    private InMemoryAttemptStorage $storage;

    private int $now = 1_000_000;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->storage = new InMemoryAttemptStorage();
    }

    private function throttle(int $perAccount = 5, int $perIp = 20, bool $enabled = true): LoginThrottle
    {
        return new LoginThrottle($this->storage, $enabled, 900, $perAccount, $perIp, 60, 900, fn (): int => $this->now);
    }

    private function failTimes(LoginThrottle $throttle, int $times, string $email = 'jane@example.com', string $ip = '10.0.0.1'): int
    {
        $wait = 0;

        for ($i = 0; $i < $times; ++$i) {
            $wait = $throttle->recordFailure($email, $ip);
        }

        return $wait;
    }

    public function testLocksTheAccountFromOneIpAfterTheLimit(): void
    {
        $throttle = $this->throttle();

        $this->assertSame(0, $this->failTimes($throttle, 4));
        $this->assertSame(0, $throttle->retryAfter('jane@example.com', '10.0.0.1'));
        $this->assertSame(60, $this->failTimes($throttle, 1));
        $this->assertSame(60, $throttle->retryAfter('JANE@example.com ', '10.0.0.1'));
        $this->assertSame(0, $throttle->retryAfter('jane@example.com', '10.0.0.2'));
    }

    public function testLockIsTimeBoxedAndGrowsExponentiallyUpToTheCap(): void
    {
        $throttle = $this->throttle();
        $this->failTimes($throttle, 5);

        $this->now += 59;
        $this->assertSame(1, $throttle->retryAfter('jane@example.com', '10.0.0.1'));

        ++$this->now;
        $this->assertSame(0, $throttle->retryAfter('jane@example.com', '10.0.0.1'));
        $this->assertSame(120, $this->failTimes($throttle, 1));

        $this->now += 120;
        $this->assertSame(240, $this->failTimes($throttle, 1));

        $this->now += 240;
        $this->assertSame(480, $this->failTimes($throttle, 1));

        $this->now += 480;
        $this->assertSame(900, $this->failTimes($throttle, 1));

        $this->now += 900;
        $this->assertSame(900, $this->failTimes($throttle, 1));

        $this->now += 900;
        $this->assertSame(0, $throttle->retryAfter('jane@example.com', '10.0.0.1'));
    }

    public function testFailuresOutsideTheWindowAreForgotten(): void
    {
        $throttle = $this->throttle();
        $this->failTimes($throttle, 4);

        $this->now += 901;

        $this->assertSame(0, $this->failTimes($throttle, 4));
        $this->assertSame(0, $throttle->retryAfter('jane@example.com', '10.0.0.1'));
    }

    public function testSuccessResetsTheAccountCounter(): void
    {
        $throttle = $this->throttle();
        $this->failTimes($throttle, 4);

        $throttle->recordSuccess('jane@example.com', '10.0.0.1');

        $this->assertSame(0, $this->failTimes($throttle, 4));
    }

    public function testPerIpCeilingAcrossManyEmails(): void
    {
        $throttle = $this->throttle(5, 8);

        for ($i = 0; $i < 7; ++$i) {
            $this->assertSame(0, $throttle->recordFailure('user' . $i . '@example.com', '10.0.0.9'));
        }

        $this->assertSame(60, $throttle->recordFailure('other@example.com', '10.0.0.9'));
        $this->assertSame(60, $throttle->retryAfter('fresh@example.com', '10.0.0.9'));
        $this->assertSame(0, $throttle->retryAfter('fresh@example.com', '10.0.0.10'));
    }

    public function testKnownAndUnknownEmailsAreTreatedAlike(): void
    {
        $throttle = $this->throttle();

        $this->assertSame($this->failTimes($throttle, 5, 'known@example.com'), $this->failTimes($throttle, 5, 'unknown@example.com', '10.0.0.2'));
    }

    public function testDisabledThrottleNeverLocks(): void
    {
        $throttle = $this->throttle(enabled: false);

        $this->assertSame(0, $this->failTimes($throttle, 50));
        $this->assertSame(0, $throttle->retryAfter('jane@example.com', '10.0.0.1'));
        $this->assertSame([], $this->storage->attempts);
    }

    public function testStaleRowsArePurged(): void
    {
        $throttle = $this->throttle();
        $this->failTimes($throttle, 1, 'old@example.com', '10.0.0.3');

        $this->now += 5000;
        $this->failTimes($throttle, 1);

        $this->assertCount(2, $this->storage->attempts);
    }

    public function testReadsTheConfiguration(): void
    {
        $configuration = new ArrayConfiguration(['php-censor' => ['security' => ['login_throttle' => [
            'max_failures_per_account' => 2,
            'lock_seconds' => 30,
        ]]]]);
        $throttle = LoginThrottle::fromConfiguration($configuration, $this->storage, fn (): int => $this->now);

        $this->assertSame(0, $this->failTimes($throttle, 1));
        $this->assertSame(30, $this->failTimes($throttle, 1));
    }
}
