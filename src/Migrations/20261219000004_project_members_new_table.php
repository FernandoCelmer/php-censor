<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class ProjectMembersNewTable extends AbstractMigration
{
    public function up(): void
    {
        $members = $this->table('project_members');

        $members
            ->addColumn('project_id', 'integer')
            ->addColumn('user_id', 'integer')
            ->addColumn('role', 'string', ['limit' => 16])

            ->addIndex(['project_id', 'user_id'], ['unique' => true])
            ->addIndex(['user_id'])

            ->addForeignKey('project_id', 'projects', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])

            ->save()
        ;

        $users = $this->fetchAll('SELECT id FROM users WHERE is_admin = 0');
        $projects = $this->fetchAll('SELECT id FROM projects');
        $rows = [];

        foreach ($projects as $project) {
            foreach ($users as $user) {
                $rows[] = ['project_id' => (int) $project['id'], 'user_id' => (int) $user['id'], 'role' => 'developer'];
            }
        }

        if ([] !== $rows) {
            $this->table('project_members')->insert($rows)->saveData();
        }
    }

    public function down(): void
    {
        $this->table('project_members')->drop()->save();
    }
}
