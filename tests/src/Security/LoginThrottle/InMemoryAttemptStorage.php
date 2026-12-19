<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Security\LoginThrottle;

use Override;
use PHPCensor\Security\LoginThrottle\Attempt;
use PHPCensor\Security\LoginThrottle\AttemptStorage;

final class InMemoryAttemptStorage implements AttemptStorage
{
    /** @var array<string, Attempt> */
    public array $attempts = [];

    #[Override]
    public function findAttempt(string $keyHash): ?Attempt
    {
        $attempt = $this->attempts[$keyHash] ?? null;

        return null === $attempt ? null : clone $attempt;
    }

    #[Override]
    public function saveAttempt(Attempt $attempt): void
    {
        $this->attempts[$attempt->keyHash] = clone $attempt;
    }

    #[Override]
    public function deleteAttempt(string $keyHash): void
    {
        unset($this->attempts[$keyHash]);
    }

    #[Override]
    public function purgeOlderThan(int $timestamp): void
    {
        foreach ($this->attempts as $keyHash => $attempt) {
            if ($attempt->lastFailureAt < $timestamp && $attempt->lockedUntil < $timestamp) {
                unset($this->attempts[$keyHash]);
            }
        }
    }
}
