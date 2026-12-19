<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Service;

use DateTime;
use Override;
use PHPCensor\BuildFactory;
use PHPCensor\Command\AddSecretCommand;
use PHPCensor\Command\CreateBuildCommand;
use PHPCensor\Command\WorkerCommand;
use PHPCensor\Configuration;
use PHPCensor\Controller\BuildController;
use PHPCensor\Controller\ProjectController;
use PHPCensor\Controller\SecretController;
use PHPCensor\Controller\SessionController;
use PHPCensor\Controller\UserController;
use PHPCensor\Controller\WebhookController;
use PHPCensor\DatabaseManager;
use PHPCensor\Form;
use PHPCensor\Helper\Lang;
use PHPCensor\Model\Build;
use PHPCensor\Model\Project;
use PHPCensor\Model\Secret;
use PHPCensor\Model\User;
use PHPCensor\Security\Authentication\Service;
use PHPCensor\Security\Authentication\UserProvider\Internal;
use PHPCensor\Security\CsrfTokenManager;
use PHPCensor\Security\LoginThrottle\LoginThrottle;
use PHPCensor\Service\AuditLog;
use PHPCensor\Service\BuildService;
use PHPCensor\Service\ProjectService;
use PHPCensor\Service\UserService;
use PHPCensor\Store\BuildStore;
use PHPCensor\Store\EnvironmentStore;
use PHPCensor\Store\ProjectMemberStore;
use PHPCensor\Store\ProjectStore;
use PHPCensor\Store\SecretStore;
use PHPCensor\Store\UserStore;
use PHPCensor\StoreRegistry;
use PHPCensor\View;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Tests\PHPCensor\Security\LoginThrottle\InMemoryAttemptStorage;

use function array_key_last;
use function password_hash;

/**
 * @internal
 */
class AuditLogWiringTest extends TestCase
{
    private RecordingAuditLogStore $auditStore;

    private Configuration $configuration;

    private StoreRegistry $storeRegistry;

    private Session $session;

    private User $admin;

    /** @var array<string, object> */
    private array $stores = [];

    #[Override]
    protected function setUp(): void
    {
        $this->auditStore = new RecordingAuditLogStore();
        $this->configuration = new Configuration('');
        $databaseManager = $this->getStubBuilder(DatabaseManager::class)->setConstructorArgs([$this->configuration])->getStub();
        $this->storeRegistry = $this->getStubBuilder(StoreRegistry::class)->setConstructorArgs([$databaseManager])->getStub();
        $this->storeRegistry->method('get')->willReturnCallback(fn (string $name): object => 'AuditLog' === $name ? $this->auditStore : $this->stores[$name]);

        Lang::init($this->configuration, $this->storeRegistry, 'en');

        $this->admin = new User($this->storeRegistry);
        $this->admin->setId(1);
        $this->admin->setName('Admin');
        $this->admin->setEmail('admin@example.com');
        $this->admin->setProviderKey('internal');
        $this->admin->setHash(password_hash('right', \PASSWORD_DEFAULT));
        $this->admin->setIsAdmin(true);

        $userStore = $this->createStub(UserStore::class);
        $userStore->method('getById')->willReturnCallback(fn (int $id): ?User => 1 === $id ? $this->admin : null);
        $userStore->method('getByEmailOrName')->willReturnCallback(fn (string $login): ?User => 'admin@example.com' === $login ? $this->admin : null);
        $userStore->method('save')->willReturnArgument(0);

        $this->stores['User'] = $userStore;
        $this->stores['Build'] = $this->createStub(BuildStore::class);
        $this->stores['Project'] = $this->createStub(ProjectStore::class);
        $this->stores['Secret'] = $this->createStub(SecretStore::class);
        $this->stores['ProjectMember'] = $this->createStub(ProjectMemberStore::class);

        $this->session = new Session(new MockArraySessionStorage());
        $this->session->start();
        $this->session->set('php-censor-user-id', 1);
    }

    private function lastEntry(): array
    {
        $this->assertNotEmpty($this->auditStore->entries);

        return $this->auditStore->entries[array_key_last($this->auditStore->entries)];
    }

    private function quietLayout(): View
    {
        return new class('layout') extends View {
            #[Override]
            public function render(): string
            {
                return (string) $this->content;
            }
        };
    }

    private function post(array $data = []): Request
    {
        $request = new Request([], $data);
        $request->setMethod('POST');
        $request->server->set('REMOTE_ADDR', '198.51.100.7');

        return $request;
    }

    private function project(): Project
    {
        $project = new Project($this->storeRegistry);
        $project->setId(4);
        $project->setTitle('App');
        $project->setType('github');
        $project->setReference('acme/app');
        $project->setDefaultBranch('main');
        $project->setArchived(false);

        return $project;
    }

    private function sessionController(Request $request): SessionController
    {
        $controller = new class($this->configuration, $this->storeRegistry, $request, $this->session) extends SessionController {
            #[Override]
            public function init(): void
            {
                $this->userStore = $this->storeRegistry->get('User');
                $this->loginThrottle = new LoginThrottle(new InMemoryAttemptStorage(), true, 900, 5, 20, 60, 900);
                $this->auditLogger = new NullLogger();
                $this->authentication = new Service($this->configuration, $this->storeRegistry, [
                    'internal' => new Internal($this->storeRegistry, 'internal', ['type' => 'internal']),
                ]);
                $this->className = 'Session';
                $this->layout = new class('layoutSession') extends View {
                    #[Override]
                    public function render(): string
                    {
                        return (string) $this->content;
                    }
                };
            }
        };
        $controller->init();

        return $controller;
    }

    public function testLoginIsRecorded(): void
    {
        $this->session->remove('php-censor-user-id');
        $this->sessionController($this->post(['email' => 'admin@example.com', 'password' => 'right']))->login();

        $entry = $this->lastEntry();

        $this->assertSame(AuditLog::AUTH_LOGIN, $entry['event']);
        $this->assertSame(1, $entry['actor_user_id']);
        $this->assertSame('198.51.100.7', $entry['ip']);
    }

    public function testFailedLoginIsRecordedWithoutThePassword(): void
    {
        $this->session->remove('php-censor-user-id');
        $token = new CsrfTokenManager($this->session)->getToken();
        $this->sessionController($this->post([CsrfTokenManager::FIELD_NAME => $token, 'email' => 'admin@example.com', 'password' => 'wrong-password']))->handleAction('login', []);

        $entry = $this->lastEntry();

        $this->assertSame(AuditLog::AUTH_LOGIN_FAILED, $entry['event']);
        $this->assertSame(AuditLog::RESULT_FAILURE, $entry['result']);
        $this->assertStringNotContainsString('wrong-password', (string) $entry['detail']);
    }

    public function testLogoutIsRecorded(): void
    {
        $this->sessionController(new Request())->logout();

        $this->assertSame(AuditLog::AUTH_LOGOUT, $this->lastEntry()['event']);
        $this->assertSame(1, $this->lastEntry()['actor_user_id']);
    }

    private function projectController(Request $request, ?ProjectService $projectService = null, ?BuildService $buildService = null): ProjectController
    {
        $controller = new class($this->configuration, $this->storeRegistry, $request, $this->session) extends ProjectController {
            public ?ProjectService $injectedProjectService = null;

            public ?BuildService $injectedBuildService = null;

            #[Override]
            public function init(): void
            {
                $this->projectStore = $this->storeRegistry->get('Project');
                $this->buildStore = $this->storeRegistry->get('Build');
                $this->projectService = $this->injectedProjectService ?? new ProjectService($this->storeRegistry, $this->projectStore);
                $this->buildService = $this->injectedBuildService ?? new BuildService($this->configuration, $this->storeRegistry, new BuildFactory($this->configuration, $this->storeRegistry), $this->buildStore, $this->projectStore);
                $this->className = 'Project';
                $this->layout = new class('layout') extends View {
                    #[Override]
                    public function render(): string
                    {
                        return (string) $this->content;
                    }
                };
            }

            #[Override]
            protected function projectForm($values, $type = 'add', ?Project $project = null)
            {
                return new class extends Form {
                    #[Override]
                    public function validate(): bool
                    {
                        return true;
                    }

                    #[Override]
                    public function getValues(): array
                    {
                        return ['build_config' => null, 'environments' => null];
                    }
                };
            }
        };
        $controller->injectedProjectService = $projectService;
        $controller->injectedBuildService = $buildService;
        $controller->init();

        return $controller;
    }

    public function testProjectCreatedIsRecorded(): void
    {
        $projectService = $this->createStub(ProjectService::class);
        $projectService->method('createProject')->willReturn($this->project());

        $this->projectController($this->post(['title' => 'App', 'type' => 'github', 'reference' => 'acme/app']), $projectService)->add();

        $this->assertSame(AuditLog::PROJECT_CREATED, $this->lastEntry()['event']);
        $this->assertSame(4, $this->lastEntry()['project_id']);
    }

    public function testProjectCloneIsRecordedAsCreated(): void
    {
        $projectStore = $this->createStub(ProjectStore::class);
        $projectStore->method('getById')->willReturn($this->project());
        $projectStore->method('save')->willReturnArgument(0);
        $this->stores['Project'] = $projectStore;

        $this->projectController($this->post())->clone(4);

        $this->assertSame(AuditLog::PROJECT_CREATED, $this->lastEntry()['event']);
    }

    public function testProjectDeletedIsRecorded(): void
    {
        $projectStore = $this->createStub(ProjectStore::class);
        $projectStore->method('getById')->willReturn($this->project());
        $this->stores['Project'] = $projectStore;
        $projectService = $this->createStub(ProjectService::class);
        $projectService->method('deleteProject')->willReturn(true);

        $this->projectController($this->post(), $projectService)->delete(4);

        $this->assertSame(AuditLog::PROJECT_DELETED, $this->lastEntry()['event']);
        $this->assertSame(4, $this->lastEntry()['project_id']);
    }

    public function testPipelineUpdateIsRecorded(): void
    {
        $environmentStore = $this->createStub(EnvironmentStore::class);
        $environmentStore->method('getByProjectId')->willReturn(['items' => [], 'count' => 0]);
        $this->stores['Environment'] = $environmentStore;
        $projectStore = $this->createStub(ProjectStore::class);
        $projectStore->method('getById')->willReturn($this->project());
        $this->stores['Project'] = $projectStore;
        $projectService = $this->createStub(ProjectService::class);
        $projectService->method('updateProject')->willReturn($this->project());

        $this->projectController($this->post(['title' => 'App', 'type' => 'github', 'reference' => 'acme/app']), $projectService)->edit(4);

        $this->assertSame(AuditLog::PIPELINE_UPDATED, $this->lastEntry()['event']);
    }

    public function testWebhookSecretRotationIsRecordedAsTokenRevoked(): void
    {
        $projectStore = $this->createStub(ProjectStore::class);
        $projectStore->method('getById')->willReturn($this->project());
        $this->stores['Project'] = $projectStore;

        $this->projectController($this->post())->rotateWebhookSecret(4);

        $entry = $this->lastEntry();

        $this->assertSame(AuditLog::TOKEN_REVOKED, $entry['event']);
        $this->assertStringNotContainsString((string) $this->project()->getWebhookSecret() ?: 'never', (string) $entry['detail']);
    }

    private function build(): Build
    {
        $build = new Build($this->storeRegistry);
        $build->setId(77);
        $build->setProjectId(4);
        $build->setSource(Build::SOURCE_WEBHOOK_PUSH);

        return $build;
    }

    public function testManualBuildIsRecorded(): void
    {
        $projectStore = $this->createStub(ProjectStore::class);
        $projectStore->method('getById')->willReturn($this->project());
        $this->stores['Project'] = $projectStore;
        $buildService = $this->createStub(BuildService::class);
        $buildService->method('createBuild')->willReturn($this->build());

        $this->projectController($this->post(), null, $buildService)->build(4);

        $this->assertSame(AuditLog::BUILD_TRIGGERED, $this->lastEntry()['event']);
        $this->assertSame(1, $this->lastEntry()['actor_user_id']);
    }

    public function testRebuildIsRecorded(): void
    {
        $projectStore = $this->createStub(ProjectStore::class);
        $projectStore->method('getById')->willReturn($this->project());
        $this->stores['Project'] = $projectStore;

        $buildFactory = $this->createStub(BuildFactory::class);
        $buildFactory->method('getBuildById')->willReturn($this->build());
        $buildService = $this->createStub(BuildService::class);
        $buildService->method('createDuplicateBuild')->willReturn($this->build());

        $controller = new class($this->configuration, $this->storeRegistry, $this->post(), $this->session) extends BuildController {
            public BuildFactory $factory;

            public BuildService $service;

            #[Override]
            public function init(): void
            {
                $this->buildFactory = $this->factory;
                $this->buildService = $this->service;
            }
        };
        $controller->factory = $buildFactory;
        $controller->service = $buildService;
        $controller->init();
        $controller->rebuild(70);

        $this->assertSame(AuditLog::BUILD_TRIGGERED, $this->lastEntry()['event']);
    }

    public function testWebhookBuildIsRecorded(): void
    {
        $buildStore = $this->createStub(BuildStore::class);
        $buildStore->method('getByProjectAndCommit')->willReturn(['items' => [], 'count' => 0]);
        $buildService = $this->createStub(BuildService::class);
        $buildService->method('createBuild')->willReturn($this->build());

        $project = $this->createStub(Project::class);
        $project->method('getId')->willReturn(4);
        $project->method('getArchived')->willReturn(false);
        $project->method('getEnvironmentsObjects')->willReturn(['items' => [], 'count' => 0]);

        $controller = new class($this->configuration, $this->storeRegistry, $this->post(), $this->session) extends WebhookController {
            public BuildStore $store;

            public BuildService $service;

            #[Override]
            public function init(): void
            {
                $this->buildStore = $this->store;
                $this->buildService = $this->service;
            }
        };
        $controller->store = $buildStore;
        $controller->service = $buildService;
        $controller->init();

        new ReflectionMethod($controller, 'createBuild')->invoke($controller, Build::SOURCE_WEBHOOK_PUSH, $project, 'abc', 'main', null, 'dev@example.com', 'message');

        $this->assertSame(AuditLog::BUILD_TRIGGERED, $this->lastEntry()['event']);
        $this->assertSame(AuditLog::ACTOR_WEBHOOK, $this->lastEntry()['actor']);
    }

    public function testConsoleBuildIsRecorded(): void
    {
        $projectStore = $this->createStub(ProjectStore::class);
        $projectStore->method('getById')->willReturn($this->project());
        $buildService = $this->createStub(BuildService::class);
        $buildService->method('createBuild')->willReturn($this->build());

        $command = new CreateBuildCommand($this->configuration, $this->createStub(DatabaseManager::class), $this->storeRegistry, new NullLogger(), $projectStore, $buildService);
        new CommandTester($command)->execute(['project-id' => '4', '--commit' => 'abc123', '--branch' => 'main']);

        $this->assertSame(AuditLog::BUILD_TRIGGERED, $this->lastEntry()['event']);
        $this->assertSame(AuditLog::ACTOR_CONSOLE, $this->lastEntry()['actor']);
    }

    public function testStuckBuildCancellationIsRecorded(): void
    {
        $build = $this->build();
        $build->setStatusRunning();
        $build->setStartDate(new DateTime('-2 days'));

        $buildStore = $this->createStub(BuildStore::class);
        $buildStore->method('getByStatus')->willReturn(['items' => [$build], 'count' => 1]);
        $buildStore->method('save')->willReturnArgument(0);

        $service = new BuildService($this->configuration, $this->storeRegistry, new BuildFactory($this->configuration, $this->storeRegistry), $buildStore, $this->createStub(ProjectStore::class));
        $service->cancelStuckBuilds(60);

        $this->assertSame(AuditLog::BUILD_CANCELLED, $this->lastEntry()['event']);
        $this->assertSame(4, $this->lastEntry()['project_id']);
    }

    private function secretController(Request $request): SecretController
    {
        $controller = new class($this->configuration, $this->storeRegistry, $request, $this->session) extends SecretController {
            public View $quietLayout;

            #[Override]
            public function init(): void
            {
                $this->secretStore = $this->storeRegistry->get('Secret');
                $this->layout = $this->quietLayout;
            }
        };
        $controller->quietLayout = $this->quietLayout();
        $controller->init();

        return $controller;
    }

    private function existingSecret(): Secret
    {
        $secret = new Secret($this->storeRegistry);
        $secret->setName('DEPLOY_TOKEN');
        $secret->setValue('old-value');

        return $secret;
    }

    public function testSecretCreatedIsRecordedWithoutItsValue(): void
    {
        $secretStore = $this->createStub(SecretStore::class);
        $secretStore->method('save')->willReturnArgument(0);
        $this->stores['Secret'] = $secretStore;

        $this->secretController($this->post(['name' => 'DEPLOY_TOKEN', 'value' => 'top-secret-value']))->edit();

        $entry = $this->lastEntry();

        $this->assertSame(AuditLog::SECRET_CREATED, $entry['event']);
        $this->assertStringContainsString('DEPLOY_TOKEN', (string) $entry['detail']);
        $this->assertStringNotContainsString('top-secret-value', (string) $entry['detail']);
    }

    public function testSecretUpdatedIsRecorded(): void
    {
        $secretStore = $this->createStub(SecretStore::class);
        $secretStore->method('getById')->willReturn($this->existingSecret());
        $secretStore->method('save')->willReturnArgument(0);
        $this->stores['Secret'] = $secretStore;

        $this->secretController($this->post(['name' => 'DEPLOY_TOKEN', 'value' => 'new-value']))->edit(3);

        $this->assertSame(AuditLog::SECRET_UPDATED, $this->lastEntry()['event']);
    }

    public function testSecretDeletedIsRecorded(): void
    {
        $secretStore = $this->createStub(SecretStore::class);
        $secretStore->method('getById')->willReturn($this->existingSecret());
        $secretStore->method('delete')->willReturn(true);
        $this->stores['Secret'] = $secretStore;

        $this->secretController($this->post())->delete(3);

        $this->assertSame(AuditLog::SECRET_DELETED, $this->lastEntry()['event']);
    }

    public function testConsoleSecretIsRecorded(): void
    {
        $secretStore = $this->createStub(SecretStore::class);
        $secretStore->method('getByNames')->willReturn([]);
        $secretStore->method('save')->willReturnArgument(0);

        $command = new AddSecretCommand($this->configuration, $this->createStub(DatabaseManager::class), $this->storeRegistry, new NullLogger(), $secretStore);
        new CommandTester($command)->execute(['secret-name' => 'API_KEY', 'secret-value' => 'console-secret']);

        $entry = $this->lastEntry();

        $this->assertSame(AuditLog::SECRET_CREATED, $entry['event']);
        $this->assertStringNotContainsString('console-secret', (string) $entry['detail']);
    }

    private function userController(Request $request): UserController
    {
        $controller = new class($this->configuration, $this->storeRegistry, $request, $this->session) extends UserController {
            public View $quietLayout;

            #[Override]
            public function init(): void
            {
                $this->userStore = $this->storeRegistry->get('User');
                $this->userService = new UserService($this->storeRegistry, $this->userStore);
                $this->authentication = new Service($this->configuration, $this->storeRegistry, [
                    'internal' => new Internal($this->storeRegistry, 'internal', ['type' => 'internal']),
                ]);
                $this->className = 'User';
                $this->layout = $this->quietLayout;
            }
        };
        $controller->quietLayout = $this->quietLayout();
        $controller->init();

        return $controller;
    }

    public function testPermissionChangeIsRecorded(): void
    {
        $member = new User($this->storeRegistry);
        $member->setId(2);
        $member->setName('Member');
        $member->setEmail('member@example.com');
        $member->setProviderKey('internal');
        $member->setHash('hash');
        $member->setIsAdmin(false);
        $member->setLanguage('en');
        $member->setPerPage(10);

        $userStore = $this->createStub(UserStore::class);
        $userStore->method('getById')->willReturnCallback(fn (int $id): User => 1 === $id ? $this->admin : $member);
        $userStore->method('save')->willReturnArgument(0);
        $this->stores['User'] = $userStore;

        $token = new CsrfTokenManager($this->session)->getToken();
        $this->userController($this->post([CsrfTokenManager::FIELD_NAME => $token, 'name' => 'Member', 'email' => 'member@example.com', 'is_admin' => '1']))->edit(2);

        $entry = $this->lastEntry();

        $this->assertSame(AuditLog::PERMISSION_CHANGED, $entry['event']);
        $this->assertStringContainsString('"is_admin":true', (string) $entry['detail']);
    }

    public function testWorkerRegistrationIsRecorded(): void
    {
        $command = new WorkerCommand($this->configuration, $this->createStub(DatabaseManager::class), $this->storeRegistry, new NullLogger(), $this->createStub(BuildService::class), $this->createStub(BuildFactory::class));
        $command->recordRegistration('php-censor-queue', true);

        $this->assertSame(AuditLog::WORKER_REGISTERED, $this->lastEntry()['event']);
        $this->assertStringContainsString('php-censor-queue', (string) $this->lastEntry()['detail']);
    }

    public function testEveryEventIsCoveredByThisTest(): void
    {
        $tested = [
            AuditLog::AUTH_LOGIN, AuditLog::AUTH_LOGIN_FAILED, AuditLog::AUTH_LOGOUT, AuditLog::PROJECT_CREATED,
            AuditLog::PROJECT_DELETED, AuditLog::PIPELINE_UPDATED, AuditLog::BUILD_TRIGGERED, AuditLog::BUILD_CANCELLED,
            AuditLog::SECRET_CREATED, AuditLog::SECRET_UPDATED, AuditLog::SECRET_DELETED, AuditLog::PERMISSION_CHANGED,
            AuditLog::WORKER_REGISTERED, AuditLog::TOKEN_REVOKED,
        ];

        $this->assertEqualsCanonicalizing(AuditLog::EVENTS, $tested);
    }
}
