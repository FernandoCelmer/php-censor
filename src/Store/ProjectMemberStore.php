<?php

declare(strict_types=1);

namespace PHPCensor\Store;

use PDO;
use PHPCensor\Store;

class ProjectMemberStore extends Store
{
    protected string $tableName = 'project_members';

    public function getRole(int $projectId, int $userId): ?string
    {
        $stmt = $this->databaseManager->getConnection('read')->prepare(
            'SELECT {{role}} FROM {{project_members}} WHERE {{project_id}} = :project_id AND {{user_id}} = :user_id'
        );
        $stmt->bindValue(':project_id', $projectId, PDO::PARAM_INT);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->execute();
        $role = $stmt->fetchColumn();

        return false === $role ? null : (string) $role;
    }

    /**
     * @return array<int, string> role by user id
     */
    public function getRolesByProject(int $projectId): array
    {
        $stmt = $this->databaseManager->getConnection('read')->prepare(
            'SELECT {{user_id}}, {{role}} FROM {{project_members}} WHERE {{project_id}} = :project_id'
        );
        $stmt->bindValue(':project_id', $projectId, PDO::PARAM_INT);
        $stmt->execute();
        $roles = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $roles[(int) $row['user_id']] = (string) $row['role'];
        }

        return $roles;
    }

    public function setRole(int $projectId, int $userId, ?string $role): void
    {
        $connection = $this->databaseManager->getConnection('write');
        $delete = $connection->prepare('DELETE FROM {{project_members}} WHERE {{project_id}} = :project_id AND {{user_id}} = :user_id');
        $delete->bindValue(':project_id', $projectId, PDO::PARAM_INT);
        $delete->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $delete->execute();

        if (null === $role) {
            return;
        }

        $insert = $connection->prepare('INSERT INTO {{project_members}} ({{project_id}}, {{user_id}}, {{role}}) VALUES (:project_id, :user_id, :role)');
        $insert->bindValue(':project_id', $projectId, PDO::PARAM_INT);
        $insert->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $insert->bindValue(':role', $role);
        $insert->execute();
    }
}
