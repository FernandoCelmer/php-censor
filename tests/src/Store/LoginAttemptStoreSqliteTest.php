<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Store;

use Override;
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
class LoginAttemptStoreSqliteTest extends TestCase
{
    use LoginAttemptStoreTestTrait;

    private string $databaseFile;

    private DatabaseManager $databaseManager;

    private StoreRegistry $storeRegistry;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->databaseFile = (string) tempnam(sys_get_temp_dir(), 'php-censor-sqlite-');
        $configuration = new ArrayConfiguration([
            'php-censor' => [
                'database' => [
                    'type' => DatabaseManager::SQLITE_TYPE,
                    'name' => $this->databaseFile,
                ],
            ],
        ]);
        $this->databaseManager = new DatabaseManager($configuration);
        $this->storeRegistry = new StoreRegistry($this->databaseManager);
        $application = new Application($configuration, $this->databaseManager, $this->storeRegistry);

        restore_error_handler();
        restore_exception_handler();

        new Migrate()
            ->setConfig($application->createPhinxConfig())
            ->setName('php-censor-migrations:migrate')
            ->run(new ArgvInput([]), new ConsoleOutput(OutputInterface::VERBOSITY_QUIET))
        ;
    }

    #[Override]
    protected function tearDown(): void
    {
        if (file_exists($this->databaseFile)) {
            unlink($this->databaseFile);
        }

        parent::tearDown();
    }
}
