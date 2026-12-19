<?php

declare(strict_types=1);

namespace Tests\PHPCensor;

use Override;
use PDO;
use Phinx\Console\Command\Migrate;
use PHPCensor\ArrayConfiguration;
use PHPCensor\Console\Application;
use PHPCensor\DatabaseManager;
use PHPCensor\StoreRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\OutputInterface;

use function file_exists;
use function restore_error_handler;
use function restore_exception_handler;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * @internal
 */
class DatabaseSqliteTest extends TestCase
{
    private string $databaseFile;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->databaseFile = (string) tempnam(sys_get_temp_dir(), 'php-censor-sqlite-');
    }

    #[Override]
    protected function tearDown(): void
    {
        if (file_exists($this->databaseFile)) {
            unlink($this->databaseFile);
        }

        parent::tearDown();
    }

    private function createConfiguration(): ArrayConfiguration
    {
        return new ArrayConfiguration([
            'php-censor' => [
                'database' => [
                    'type' => DatabaseManager::SQLITE_TYPE,
                    'name' => $this->databaseFile,
                ],
            ],
        ]);
    }

    public function testGetConnectionUsesSqliteFile(): void
    {
        $databaseManager = new DatabaseManager($this->createConfiguration());

        $pdo = $databaseManager->getConnection('write')->getPdo();

        $this->assertSame(DatabaseManager::SQLITE_TYPE, $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

        $pdo->exec('CREATE TABLE probe (id INTEGER PRIMARY KEY)');
        $otherPdo = new PDO('sqlite:' . $this->databaseFile);

        $this->assertSame(
            'probe',
            $otherPdo->query("SELECT name FROM sqlite_master WHERE name = 'probe'")->fetchColumn()
        );
    }

    public function testMigrationsCreateSchemaOnSqliteFile(): void
    {
        $configuration = $this->createConfiguration();
        $databaseManager = new DatabaseManager($configuration);
        $application = new Application($configuration, $databaseManager, new StoreRegistry($databaseManager));

        restore_error_handler();
        restore_exception_handler();

        new Migrate()
            ->setConfig($application->createPhinxConfig())
            ->setName('php-censor-migrations:migrate')
            ->run(new ArgvInput([]), new ConsoleOutput(OutputInterface::VERBOSITY_QUIET))
        ;

        $pdo = $databaseManager->getConnection('write')->getPdo();
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);

        foreach (['users', 'projects', 'builds', 'build_metas', 'build_errors', 'secrets', 'webhook_requests', 'user_identities', 'login_attempts', 'audit_log', 'project_members'] as $table) {
            $this->assertContains($table, $tables);
        }

        $this->assertSame(
            10,
            (int) $pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn()
        );
    }

    public function testWebhookSecretBackfillFillsOnlyMissingSecrets(): void
    {
        $configuration = $this->createConfiguration();
        $databaseManager = new DatabaseManager($configuration);
        $application = new Application($configuration, $databaseManager, new StoreRegistry($databaseManager));

        restore_error_handler();
        restore_exception_handler();

        $this->migrate($application, ['--target' => '20261219000001']);

        $pdo = $databaseManager->getConnection('write')->getPdo();
        $pdo->exec("INSERT INTO project_groups (id, title, create_date) VALUES (1, 'Default', '2026-12-19 00:00:00')");

        $insert = $pdo->prepare(
            'INSERT INTO projects (title, reference, default_branch, type, create_date, webhook_secret) VALUES (?, ?, ?, ?, ?, ?)'
        );

        $insert->execute(['null', 'a/a', 'main', 'github', '2026-12-19 00:00:00', null]);
        $insert->execute(['empty', 'b/b', 'main', 'github', '2026-12-19 00:00:00', '']);
        $insert->execute(['kept', 'c/c', 'main', 'github', '2026-12-19 00:00:00', 'existing-secret']);

        $this->migrate($application, []);

        $secrets = $pdo->query('SELECT title, webhook_secret FROM projects')->fetchAll(PDO::FETCH_KEY_PAIR);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $secrets['null']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $secrets['empty']);
        $this->assertNotSame($secrets['null'], $secrets['empty']);
        $this->assertSame('existing-secret', $secrets['kept']);

        $this->migrate($application, []);

        $this->assertSame(
            $secrets,
            $pdo->query('SELECT title, webhook_secret FROM projects')->fetchAll(PDO::FETCH_KEY_PAIR)
        );
    }

    /**
     * @param array<string, string> $options
     */
    private function migrate(Application $application, array $options): void
    {
        $input = ['migrate'];

        foreach ($options as $name => $value) {
            $input[] = $name . '=' . $value;
        }

        new Migrate()
            ->setConfig($application->createPhinxConfig())
            ->setName('php-censor-migrations:migrate')
            ->run(new ArgvInput($input), new ConsoleOutput(OutputInterface::VERBOSITY_QUIET))
        ;
    }
}
