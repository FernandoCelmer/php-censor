<?php

declare(strict_types=1);

namespace PHPCensor\Security\LoginThrottle;

final class Attempt
{
    public function __construct(
        public readonly string $keyHash,
        public int $failures = 0,
        public int $lastFailureAt = 0,
        public int $lockedUntil = 0,
    ) {
    }
}
