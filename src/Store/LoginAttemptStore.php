<?php

declare(strict_types=1);

namespace PHPCensor\Store;

use Override;
use PDO;
use PDOStatement;
use PHPCensor\Security\LoginThrottle\Attempt;
use PHPCensor\Security\LoginThrottle\AttemptStorage;
use PHPCensor\Store;

class LoginAttemptStore extends Store implements AttemptStorage
{
    protected string $tableName = 'login_attempts';

    #[Override]
    public function findAttempt(string $keyHash): ?Attempt
    {
        $stmt = $this->databaseManager->getConnection('write')->prepare(
            'SELECT {{failures}}, {{last_failure_at}}, {{locked_until}} FROM {{login_attempts}} WHERE {{key_hash}} = :key_hash'
        );
        $stmt->bindValue(':key_hash', $keyHash);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        return new Attempt(
            $keyHash,
            (int) $row['failures'],
            (int) $row['last_failure_at'],
            (int) $row['locked_until']
        );
    }

    #[Override]
    public function saveAttempt(Attempt $attempt): void
    {
        $connection = $this->databaseManager->getConnection('write');
        $update = $connection->prepare(
            'UPDATE {{login_attempts}} SET {{failures}} = :failures, {{last_failure_at}} = :last_failure_at, {{locked_until}} = :locked_until WHERE {{key_hash}} = :key_hash'
        );
        $this->bind($update, $attempt);
        $update->execute();

        if ($update->rowCount() > 0 || null !== $this->findAttempt($attempt->keyHash)) {
            return;
        }

        $insert = $connection->prepare(
            'INSERT INTO {{login_attempts}} ({{key_hash}}, {{failures}}, {{last_failure_at}}, {{locked_until}}) VALUES (:key_hash, :failures, :last_failure_at, :locked_until)'
        );
        $this->bind($insert, $attempt);
        $insert->execute();
    }

    #[Override]
    public function deleteAttempt(string $keyHash): void
    {
        $stmt = $this->databaseManager->getConnection('write')->prepare(
            'DELETE FROM {{login_attempts}} WHERE {{key_hash}} = :key_hash'
        );
        $stmt->bindValue(':key_hash', $keyHash);
        $stmt->execute();
    }

    #[Override]
    public function purgeOlderThan(int $timestamp): void
    {
        $stmt = $this->databaseManager->getConnection('write')->prepare(
            'DELETE FROM {{login_attempts}} WHERE {{last_failure_at}} < :failure_before AND {{locked_until}} < :lock_before'
        );
        $stmt->bindValue(':failure_before', $timestamp, PDO::PARAM_INT);
        $stmt->bindValue(':lock_before', $timestamp, PDO::PARAM_INT);
        $stmt->execute();
    }

    private function bind(PDOStatement $stmt, Attempt $attempt): void
    {
        $stmt->bindValue(':key_hash', $attempt->keyHash);
        $stmt->bindValue(':failures', $attempt->failures, PDO::PARAM_INT);
        $stmt->bindValue(':last_failure_at', $attempt->lastFailureAt, PDO::PARAM_INT);
        $stmt->bindValue(':locked_until', $attempt->lockedUntil, PDO::PARAM_INT);
    }
}
