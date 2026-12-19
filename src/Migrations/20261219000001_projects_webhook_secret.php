<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class ProjectsWebhookSecret extends AbstractMigration
{
    public function up(): void
    {
        $this
            ->table('projects')
            ->addColumn('webhook_secret', 'string', ['limit' => 128, 'null' => true])
            ->save()
        ;
    }

    public function down(): void
    {
        $this
            ->table('projects')
            ->removeColumn('webhook_secret')
            ->save()
        ;
    }
}
