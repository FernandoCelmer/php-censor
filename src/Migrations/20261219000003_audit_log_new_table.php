<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AuditLogNewTable extends AbstractMigration
{
    public function up(): void
    {
        $auditLog = $this->table('audit_log');

        $auditLog
            ->addColumn('actor_user_id', 'integer', ['null' => true])
            ->addColumn('actor', 'string', ['limit' => 255])
            ->addColumn('project_id', 'integer', ['null' => true])
            ->addColumn('event', 'string', ['limit' => 64])
            ->addColumn('result', 'string', ['limit' => 16])
            ->addColumn('ip', 'string', ['limit' => 45, 'null' => true])
            ->addColumn('request_id', 'string', ['limit' => 64, 'null' => true])
            ->addColumn('detail', 'text', ['null' => true])
            ->addColumn('create_date', 'datetime')

            ->addIndex(['event'])
            ->addIndex(['project_id'])
            ->addIndex(['create_date'])

            ->save()
        ;
    }

    public function down(): void
    {
        $auditLog = $this->table('audit_log');

        $auditLog
            ->drop()
            ->save()
        ;
    }
}
