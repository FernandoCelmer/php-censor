<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class LoginAttemptsNewTable extends AbstractMigration
{
    public function up(): void
    {
        $attempts = $this->table('login_attempts');

        $attempts
            ->addColumn('key_hash', 'string', ['limit' => 64])
            ->addColumn('failures', 'integer', ['default' => 0])
            ->addColumn('last_failure_at', 'biginteger', ['default' => 0])
            ->addColumn('locked_until', 'biginteger', ['default' => 0])

            ->addIndex(['key_hash'], ['unique' => true])
            ->addIndex(['last_failure_at'])

            ->save()
        ;
    }

    public function down(): void
    {
        $attempts = $this->table('login_attempts');

        $attempts
            ->drop()
            ->save()
        ;
    }
}
