<?php

declare(strict_types=1);

namespace PHPCensor\Security\LoginThrottle;

interface AttemptStorage
{
    public function findAttempt(string $keyHash): ?Attempt;

    public function saveAttempt(Attempt $attempt): void;

    public function deleteAttempt(string $keyHash): void;

    public function purgeOlderThan(int $timestamp): void;
}
