<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;
use PHPCensor\Security\WebhookVerifier;

final class ProjectsWebhookSecretBackfill extends AbstractMigration
{
    public function up(): void
    {
        $projects = $this->fetchAll(
            "SELECT id FROM projects WHERE webhook_secret IS NULL OR webhook_secret = ''"
        );

        foreach ($projects as $project) {
            $this
                ->getQueryBuilder('update')
                ->update('projects')
                ->set('webhook_secret', WebhookVerifier::generateSecret())
                ->where(['id' => $project['id']])
                ->execute()
            ;
        }
    }

    public function down(): void
    {
    }
}
