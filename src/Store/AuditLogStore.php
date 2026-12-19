<?php

declare(strict_types=1);

namespace PHPCensor\Store;

use PDO;
use PHPCensor\Store;

use function implode;
use function is_int;

class AuditLogStore extends Store
{
    public const array FILTERS = ['event', 'result', 'project_id', 'actor'];

    protected string $tableName = 'audit_log';

    /**
     * @param array{actor_user_id: int|null, actor: string, project_id: int|null, event: string, result: string, ip: string|null, request_id: string|null, detail: string|null, create_date: string} $entry
     */
    public function insert(array $entry): void
    {
        $stmt = $this->databaseManager->getConnection('write')->prepare(
            'INSERT INTO {{audit_log}} ({{actor_user_id}}, {{actor}}, {{project_id}}, {{event}}, {{result}}, {{ip}}, {{request_id}}, {{detail}}, {{create_date}}) '
            . 'VALUES (:actor_user_id, :actor, :project_id, :event, :result, :ip, :request_id, :detail, :create_date)'
        );

        foreach ($entry as $column => $value) {
            $stmt->bindValue(':' . $column, $value, null === $value ? PDO::PARAM_NULL : (is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR));
        }

        $stmt->execute();
    }

    /**
     * @param array<string, int|string> $filters
     *
     * @return array{items: list<array<string, mixed>>, count: int}
     */
    public function search(array $filters, int $limit, int $offset): array
    {
        $where = [];
        $params = [];

        foreach (self::FILTERS as $column) {
            if (!isset($filters[$column]) || '' === $filters[$column]) {
                continue;
            }

            $where[] = '{{' . $column . '}} = :' . $column;
            $params[':' . $column] = $filters[$column];
        }

        $whereSql = [] === $where ? '' : ' WHERE ' . implode(' AND ', $where);
        $connection = $this->databaseManager->getConnection('read');

        $count = $connection->prepare('SELECT COUNT(*) AS {{count}} FROM {{audit_log}}' . $whereSql);
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $stmt = $connection->prepare('SELECT * FROM {{audit_log}}' . $whereSql . ' ORDER BY {{id}} DESC LIMIT :limit OFFSET :offset');

        foreach ($params as $name => $value) {
            $stmt->bindValue($name, $value);
        }

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return ['items' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'count' => $total];
    }
}
