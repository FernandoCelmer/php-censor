Console commands
================

* `php-censor:create-admin` - Create an admin user.
* `php-censor:create-build` - Create a build for a project.
* `php-censor:remove-old-builds` - Clean up old builds.
* `php-censor:remove-old-artifacts` - Delete public artifacts older than `php-censor.build.artifacts_retention_days`.
* `php-censor:cancel-stuck-builds` - Fail builds left in running longer than `php-censor.build.stuck_after` (no worker alive).
* `php-censor:install` - Install Action CI PHP.
* `php-censor:rebuild-queue` - Rebuilds the Action CI PHP worker queue.
* `php-censor:worker` - Runs the Action CI PHP build worker.
* `php-censor:add-secret` - Create or update a [secret variable](interpolation.md#secret-variables) (arguments:
  `secret-name`, `secret-value`; option `-f|--force` updates an existing secret).

Database migrations
-------------------

The following [Phinx](https://phinx.org/) commands are available (see [updating](updating.md)):

* `php-censor-migrations:create` - Create a new migration.
* `php-censor-migrations:migrate` - Apply pending migrations.
* `php-censor-migrations:rollback` - Roll back the last migration.
* `php-censor-migrations:status` - Show migration status.
