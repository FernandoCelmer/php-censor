<?php

declare(strict_types=1);

namespace PHPCensor\Security\LoginThrottle;

use Closure;
use PHPCensor\Common\Application\ConfigurationInterface;

use function array_keys;
use function hash;
use function max;
use function mb_strtolower;
use function min;
use function time;
use function trim;

final readonly class LoginThrottle
{
    private const int MAX_EXPONENT = 20;

    private Closure $clock;

    public function __construct(
        private AttemptStorage $storage,
        private bool $enabled = true,
        private int $window = 900,
        private int $maxFailuresPerAccount = 5,
        private int $maxFailuresPerIp = 20,
        private int $lockSeconds = 60,
        private int $maxLockSeconds = 900,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? time(...);
    }

    public static function fromConfiguration(
        ConfigurationInterface $configuration,
        AttemptStorage $storage,
        ?Closure $clock = null,
    ): self {
        $prefix = 'php-censor.security.login_throttle.';

        return new self(
            $storage,
            (bool) $configuration->get($prefix . 'enabled', true),
            max(1, (int) $configuration->get($prefix . 'window', 900)),
            max(1, (int) $configuration->get($prefix . 'max_failures_per_account', 5)),
            max(1, (int) $configuration->get($prefix . 'max_failures_per_ip', 20)),
            max(1, (int) $configuration->get($prefix . 'lock_seconds', 60)),
            max(1, (int) $configuration->get($prefix . 'max_lock_seconds', 900)),
            $clock
        );
    }

    public function retryAfter(string $email, string $ip): int
    {
        if (!$this->enabled) {
            return 0;
        }

        $now = ($this->clock)();
        $wait = 0;

        foreach (array_keys($this->keys($email, $ip)) as $keyHash) {
            $attempt = $this->storage->findAttempt($keyHash);

            if (null !== $attempt && $attempt->lockedUntil > $now) {
                $wait = max($wait, $attempt->lockedUntil - $now);
            }
        }

        return $wait;
    }

    public function recordFailure(string $email, string $ip): int
    {
        if (!$this->enabled) {
            return 0;
        }

        $now = ($this->clock)();
        $wait = 0;

        foreach ($this->keys($email, $ip) as $keyHash => $limit) {
            $attempt = $this->storage->findAttempt($keyHash) ?? new Attempt($keyHash);

            if ($attempt->lockedUntil <= $now && $now - $attempt->lastFailureAt > $this->window) {
                $attempt->failures = 0;
            }

            ++$attempt->failures;
            $attempt->lastFailureAt = $now;

            if ($attempt->failures >= $limit) {
                $exponent = min(self::MAX_EXPONENT, $attempt->failures - $limit);
                $attempt->lockedUntil = $now + min($this->maxLockSeconds, $this->lockSeconds * (2 ** $exponent));
                $wait = max($wait, $attempt->lockedUntil - $now);
            }

            $this->storage->saveAttempt($attempt);
        }

        $this->storage->purgeOlderThan($now - $this->window - $this->maxLockSeconds);

        return $wait;
    }

    public function recordSuccess(string $email, string $ip): void
    {
        if (!$this->enabled) {
            return;
        }

        $this->storage->deleteAttempt($this->accountKey($email, $ip));
    }

    /**
     * @return array<string, int>
     */
    private function keys(string $email, string $ip): array
    {
        return [
            $this->accountKey($email, $ip) => $this->maxFailuresPerAccount,
            hash('sha256', 'ip|' . $ip) => $this->maxFailuresPerIp,
        ];
    }

    private function accountKey(string $email, string $ip): string
    {
        return hash('sha256', 'account|' . mb_strtolower(trim($email)) . '|' . $ip);
    }
}
