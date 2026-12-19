<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Security;

use Override;
use PDO;
use Phinx\Console\Command\Migrate;
use PHPCensor\ArrayConfiguration;
use PHPCensor\Console\Application;
use PHPCensor\Controller\BuildController;
use PHPCensor\Controller\ProjectController;
use PHPCensor\Controller\SecretController;
use PHPCensor\Controller\UserController;
use PHPCensor\DatabaseManager;
use PHPCensor\Exception\HttpException\ForbiddenException;
use PHPCensor\Helper\Lang;
use PHPCensor\Security\CsrfTokenManager;
use PHPCensor\Security\ProjectAuthorization;
use PHPCensor\Store\ProjectMemberStore;
use PHPCensor\StoreRegistry;
use PHPCensor\View;
use PHPCensor\WebController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

use function file_exists;
use function restore_error_handler;
use function restore_exception_handler;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * @internal
 */
class ProjectRolesEnforcementTest extends TestCase
{
    private const int ADMIN = 1;
    private const int VIEWER = 2;
    private const int DEVELOPER = 3;
    private const int MAINTAINER = 4;
    private const int LEGACY = 5;
    private const int PROJECT = 1;

    private string $databaseFile;

    private ArrayConfiguration $configuration;

    private StoreRegistry $storeRegistry;

    private PDO $pdo;

    #[Override]
    protected function setUp(): void
    {
        $this->databaseFile = (string) tempnam(sys_get_temp_dir(), 'project-roles-');
        $this->configuration = new ArrayConfiguration(['php-censor' => ['database' => ['type' => DatabaseManager::SQLITE_TYPE, 'name' => $this->databaseFile]]]);
        $databaseManager = new DatabaseManager($this->configuration);
        $this->storeRegistry = new StoreRegistry($databaseManager);
        $application = new Application($this->configuration, $databaseManager, $this->storeRegistry);

        restore_error_handler();
        restore_exception_handler();

        $this->migrate($application, '20261219000002');
        $this->pdo = $databaseManager->getConnection('write')->getPdo();
        $this->pdo->exec("INSERT INTO project_groups (id, title, create_date) VALUES (1, 'Default', '2026-12-19 00:00:00')");
        $this->pdo->exec("INSERT INTO projects (id, title, reference, default_branch, type, create_date, group_id) VALUES (1, 'App', 'acme/app', 'main', 'github', '2026-12-19 00:00:00', 1)");

        $insert = $this->pdo->prepare("INSERT INTO users (id, email, hash, name, is_admin, provider_key) VALUES (?, ?, 'x', ?, ?, 'internal')");

        foreach ([[self::ADMIN, 'admin', 1], [self::VIEWER, 'viewer', 0], [self::DEVELOPER, 'developer', 0], [self::MAINTAINER, 'maintainer', 0], [self::LEGACY, 'legacy', 0]] as [$id, $name, $admin]) {
            $insert->execute([$id, $name . '@example.com', $name, $admin]);
        }

        $this->migrate($application, null);

        /** @var ProjectMemberStore $members */
        $members = $this->storeRegistry->get('ProjectMember');
        $members->setRole(self::PROJECT, self::VIEWER, ProjectAuthorization::ROLE_VIEWER);
        $members->setRole(self::PROJECT, self::MAINTAINER, ProjectAuthorization::ROLE_MAINTAINER);

        Lang::init($this->configuration, $this->storeRegistry, 'en');
    }

    #[Override]
    protected function tearDown(): void
    {
        if (file_exists($this->databaseFile)) {
            unlink($this->databaseFile);
        }
    }

    private function migrate(Application $application, ?string $target): void
    {
        $input = ['migrate'];

        if (null !== $target) {
            $input[] = '--target=' . $target;
        }

        new Migrate()
            ->setConfig($application->createPhinxConfig())
            ->setName('php-censor-migrations:migrate')
            ->run(new ArgvInput($input), new ConsoleOutput(OutputInterface::VERBOSITY_QUIET))
        ;
    }

    /**
     * @param class-string<WebController> $class
     */
    private function call(string $class, int $userId, string $action, array $args, string $method = 'GET', array $post = []): Response
    {
        $session = new Session(new MockArraySessionStorage());
        $session->start();
        $session->set('php-censor-user-id', $userId);

        if ('POST' === $method) {
            $post[CsrfTokenManager::FIELD_NAME] = new CsrfTokenManager($session)->getToken();
        }

        $request = new Request([], $post);
        $request->setMethod($method);

        $controller = new $class($this->configuration, $this->storeRegistry, $request, $session);
        $controller->init();
        $controller->layout = new class('layout') extends View {
            #[Override]
            public function render(): string
            {
                return ($this->data['actions'] ?? '') . $this->content;
            }
        };

        return $controller->handleAction($action, $args);
    }

    public function testMigrationMapsExistingUsersToDeveloper(): void
    {
        $roles = $this->pdo->query('SELECT user_id, role FROM project_members WHERE project_id = 1 ORDER BY user_id')->fetchAll(PDO::FETCH_KEY_PAIR);

        $this->assertArrayNotHasKey(self::ADMIN, $roles);
        $this->assertSame('developer', $roles[self::LEGACY]);
        $this->assertSame('developer', $roles[self::DEVELOPER]);
    }

    /**
     * @param class-string<WebController> $class
     */
    #[DataProvider('provideBackendRefusesCases')]
    public function testBackendRefuses(int $userId, string $class, string $action, array $args): void
    {
        $this->expectException(ForbiddenException::class);

        $this->call($class, $userId, $action, $args);
    }

    public static function provideBackendRefusesCases(): iterable
    {
        yield 'viewer runs a build' => [self::VIEWER, ProjectController::class, 'build', [self::PROJECT]];
        yield 'developer edits the pipeline' => [self::DEVELOPER, ProjectController::class, 'edit', [self::PROJECT]];
        yield 'maintainer manages secrets' => [self::MAINTAINER, SecretController::class, 'index', []];
        yield 'maintainer manages users' => [self::MAINTAINER, UserController::class, 'add', []];
        yield 'maintainer assigns roles' => [self::MAINTAINER, ProjectController::class, 'members', [self::PROJECT]];
    }

    public function testEveryRoleSeesTheProject(): void
    {
        foreach ([self::VIEWER, self::DEVELOPER, self::MAINTAINER, self::ADMIN] as $userId) {
            $this->assertSame(200, $this->call(ProjectController::class, $userId, 'view', [self::PROJECT])->getStatusCode());
        }
    }

    public function testViewerDoesNotSeeTheBuildButton(): void
    {
        $viewer = (string) $this->call(ProjectController::class, self::VIEWER, 'view', [self::PROJECT])->getContent();
        $developer = (string) $this->call(ProjectController::class, self::DEVELOPER, 'view', [self::PROJECT])->getContent();

        $this->assertStringNotContainsString('id="build-now"', $viewer);
        $this->assertStringContainsString('id="build-now"', $developer);
    }

    public function testMaintainerOpensThePipelineSettings(): void
    {
        $this->assertSame(200, $this->call(ProjectController::class, self::MAINTAINER, 'edit', [self::PROJECT])->getStatusCode());
    }

    public function testAdminAssignsRoles(): void
    {
        $page = $this->call(ProjectController::class, self::ADMIN, 'members', [self::PROJECT]);

        $this->assertStringContainsString('name="roles[' . self::VIEWER . ']"', (string) $page->getContent());

        $this->call(ProjectController::class, self::ADMIN, 'members', [self::PROJECT], 'POST', ['roles' => [self::VIEWER => 'maintainer', self::DEVELOPER => '', self::LEGACY => 'owner']]);

        /** @var ProjectMemberStore $members */
        $members = $this->storeRegistry->get('ProjectMember');

        $this->assertSame('maintainer', $members->getRole(self::PROJECT, self::VIEWER));
        $this->assertSame(3, (int) $this->pdo->query("SELECT COUNT(*) FROM audit_log WHERE event = 'permission.changed'")->fetchColumn());
        $this->assertNull($members->getRole(self::PROJECT, self::DEVELOPER));
        $this->assertNull($members->getRole(self::PROJECT, self::LEGACY));
    }

    public function testViewerCannotRebuild(): void
    {
        $this->pdo->exec("INSERT INTO builds (id, project_id, commit_id, status, create_date, branch, source) VALUES (1, 1, 'abc', 2, '2026-12-19 00:00:00', 'main', 1)");

        $this->expectException(ForbiddenException::class);

        $this->call(BuildController::class, self::VIEWER, 'rebuild', [1]);
    }
}
