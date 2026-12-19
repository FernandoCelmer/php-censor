<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Service;

use Override;
use Phinx\Console\Command\Migrate;
use PHPCensor\ArrayConfiguration;
use PHPCensor\Console\Application;
use PHPCensor\DatabaseManager;
use PHPCensor\Model\User;
use PHPCensor\Security\ClientIpResolver;
use PHPCensor\Service\AuditLog;
use PHPCensor\Store\AuditLogStore;
use PHPCensor\StoreRegistry;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpFoundation\Request;

use function file_exists;
use function ini_set;
use function json_decode;
use function mb_strlen;
use function restore_error_handler;
use function restore_exception_handler;
use function str_repeat;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * @internal
 */
class AuditLogTest extends TestCase
{
    private ?string $databaseFile = null;

    #[Override]
    protected function tearDown(): void
    {
        if (null !== $this->databaseFile && file_exists($this->databaseFile)) {
            unlink($this->databaseFile);
        }
    }

    private function registry(AuditLogStore $store): StoreRegistry
    {
        $registry = $this->createStub(StoreRegistry::class);
        $registry->method('get')->willReturn($store);

        return $registry;
    }

    public function testRecordsTheEntry(): void
    {
        $store = new RecordingAuditLogStore();
        $user = new User($this->registry($store));
        $user->setId(3);
        $user->setName('Jane');

        $request = new Request(server: ['REMOTE_ADDR' => '203.0.113.5']);
        $request->headers->set('X-Request-Id', 'req-123');

        new AuditLog($this->registry($store))
            ->withRequest($request, new ClientIpResolver())
            ->record(AuditLog::PROJECT_DELETED, AuditLog::RESULT_SUCCESS, $user, 9, ['title' => 'App'])
        ;

        $entry = $store->entries[0];

        $this->assertSame(3, $entry['actor_user_id']);
        $this->assertSame('Jane', $entry['actor']);
        $this->assertSame(9, $entry['project_id']);
        $this->assertSame('project.deleted', $entry['event']);
        $this->assertSame('success', $entry['result']);
        $this->assertSame('203.0.113.5', $entry['ip']);
        $this->assertSame('req-123', $entry['request_id']);
        $this->assertSame(['title' => 'App'], json_decode((string) $entry['detail'], true));
    }

    public function testGeneratesARequestIdWhenTheHeaderIsMissingOrInvalid(): void
    {
        $store = new RecordingAuditLogStore();
        $request = new Request();
        $request->headers->set('X-Request-Id', "bad id\n");

        new AuditLog($this->registry($store))->withRequest($request, new ClientIpResolver())->record(AuditLog::AUTH_LOGOUT);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', (string) $store->entries[0]['request_id']);
        $this->assertSame(AuditLog::ACTOR_SYSTEM, $store->entries[0]['actor']);
        $this->assertNull($store->entries[0]['detail']);
    }

    public function testNeverStoresSecretValuesOrTokens(): void
    {
        $redacted = AuditLog::redact([
            'name' => 'DEPLOY_TOKEN',
            'value' => 'hunter2',
            'password' => 'p4ss',
            'webhook_secret' => 'abc',
            'nested' => ['api_token' => 'xyz', 'branch' => 'main'],
            'long' => str_repeat('a', 600),
            'message' => 'pushed with ghp_' . str_repeat('b', 36),
        ]);

        $this->assertSame('DEPLOY_TOKEN', $redacted['name']);
        $this->assertSame(AuditLog::REDACTED, $redacted['value']);
        $this->assertSame(AuditLog::REDACTED, $redacted['password']);
        $this->assertSame(AuditLog::REDACTED, $redacted['webhook_secret']);
        $this->assertSame(['api_token' => AuditLog::REDACTED, 'branch' => 'main'], $redacted['nested']);
        $this->assertSame(500, mb_strlen($redacted['long']));
        $this->assertSame('pushed with ***', $redacted['message']);
    }

    public function testAFailingStoreNeverBreaksTheOperation(): void
    {
        ini_set('error_log', '/dev/null');

        $store = $this->createStub(AuditLogStore::class);
        $store->method('insert')->willThrowException(new RuntimeException('database is down'));

        new AuditLog($this->registry($store))->record(AuditLog::AUTH_LOGIN);

        $this->addToAssertionCount(1);
    }

    public function testStoreSearchFiltersAndPaginates(): void
    {
        $this->databaseFile = (string) tempnam(sys_get_temp_dir(), 'audit-log-');
        $configuration = new ArrayConfiguration(['php-censor' => ['database' => ['type' => DatabaseManager::SQLITE_TYPE, 'name' => $this->databaseFile]]]);
        $databaseManager = new DatabaseManager($configuration);
        $registry = new StoreRegistry($databaseManager);
        $application = new Application($configuration, $databaseManager, $registry);

        restore_error_handler();
        restore_exception_handler();

        new Migrate()
            ->setConfig($application->createPhinxConfig())
            ->setName('php-censor-migrations:migrate')
            ->run(new ArgvInput([]), new ConsoleOutput(OutputInterface::VERBOSITY_QUIET))
        ;

        $auditLog = new AuditLog($registry);

        for ($i = 0; $i < 3; ++$i) {
            $auditLog->record(AuditLog::BUILD_TRIGGERED, AuditLog::RESULT_SUCCESS, null, 5, ['build_id' => $i], AuditLog::ACTOR_WEBHOOK);
        }

        $auditLog->record(AuditLog::AUTH_LOGIN_FAILED, AuditLog::RESULT_FAILURE, null, null, ['login' => 'jane']);

        /** @var AuditLogStore $store */
        $store = $registry->get('AuditLog');

        $all = $store->search([], 2, 0);
        $this->assertSame(4, $all['count']);
        $this->assertCount(2, $all['items']);
        $this->assertSame('auth.login_failed', $all['items'][0]['event']);

        $failures = $store->search(['result' => 'failure'], 10, 0);
        $this->assertSame(1, $failures['count']);

        $project = $store->search(['project_id' => 5, 'event' => 'build.triggered', 'actor' => 'webhook'], 10, 2);
        $this->assertSame(3, $project['count']);
        $this->assertCount(1, $project['items']);
    }
}
