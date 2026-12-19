<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Controller;

use Override;
use PHPCensor\Configuration;
use PHPCensor\Controller\WebhookController;
use PHPCensor\DatabaseManager;
use PHPCensor\Model\Project;
use PHPCensor\Security\WebhookVerifier;
use PHPCensor\Store\ProjectStore;
use PHPCensor\StoreRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

use function bin2hex;
use function hash_hmac;
use function json_decode;
use function random_bytes;

/**
 * @internal
 */
class WebhookControllerVerificationTest extends TestCase
{
    use ProphecyTrait;

    private const string BODY = '{"ref":"refs/heads/main"}';

    private string $secret;

    private Configuration $configuration;

    private StoreRegistry $storeRegistry;

    /** @var ObjectProphecy<ProjectStore> */
    private $projectStore;

    #[Override]
    protected function setUp(): void
    {
        $this->secret = bin2hex(random_bytes(16));
        $this->configuration = new Configuration('');
        $databaseManager = $this
            ->getStubBuilder(DatabaseManager::class)
            ->setConstructorArgs([$this->configuration])
            ->getStub()
        ;
        $this->projectStore = $this->prophesize(ProjectStore::class);
        $this->storeRegistry = $this
            ->getStubBuilder(StoreRegistry::class)
            ->setConstructorArgs([$databaseManager])
            ->getStub()
        ;
        $this->storeRegistry->method('get')->willReturn($this->projectStore->reveal());
    }

    private function project(?string $secret): void
    {
        $project = new Project($this->storeRegistry);
        $project->setId(1);
        $project->setWebhookSecret($secret);

        $this->projectStore->getById(1)->willReturn($project);
    }

    private function controller(Request $request): WebhookController
    {
        $session = new Session(new MockArraySessionStorage());

        return new class($this->configuration, $this->storeRegistry, $request, $session) extends WebhookController {
            #[Override]
            public function init(): void
            {
                $this->projectStore = $this->storeRegistry->get('Project');
                $this->webhookVerifier = new WebhookVerifier();
            }

            #[Override]
            public function git(int $projectId): array
            {
                return ['status' => 'ok'];
            }

            #[Override]
            public function hg(int $projectId): array
            {
                return ['status' => 'ok'];
            }

            #[Override]
            public function svn(int $projectId): array
            {
                return ['status' => 'ok'];
            }

            #[Override]
            public function github(int $projectId): array
            {
                return ['status' => 'ok'];
            }

            #[Override]
            public function gitlab(int $projectId): array
            {
                return ['status' => 'ok'];
            }

            #[Override]
            public function bitbucket(int $projectId): array
            {
                return ['status' => 'ok'];
            }

            #[Override]
            public function gogs(int $projectId): array
            {
                return ['status' => 'ok'];
            }
        };
    }

    private function request(array $server = [], array $query = []): Request
    {
        $request = new Request($query, [], [], [], [], $server, self::BODY);
        $request->setMethod('POST');

        return $request;
    }

    private function handle(string $action, Request $request): array
    {
        $controller = $this->controller($request);
        $controller->init();
        $response = $controller->handleAction($action, [1]);

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true)];
    }

    #[DataProvider('actions')]
    public function testProjectWithoutSecretRefusesWith403(string $action): void
    {
        $this->project(null);

        [$status, $data] = $this->handle($action, $this->request(['HTTP_X_WEBHOOK_TOKEN' => '']));

        $this->assertSame(403, $status);
        $this->assertSame('failed', $data['status']);
    }

    #[DataProvider('actions')]
    public function testUnsignedRequestRefusedWith401(string $action): void
    {
        $this->project($this->secret);

        [$status, $data] = $this->handle($action, $this->request());

        $this->assertSame(401, $status);
        $this->assertSame('failed', $data['status']);
    }

    public static function actions(): iterable
    {
        foreach (['git', 'hg', 'svn', 'github', 'gitlab', 'bitbucket', 'gogs'] as $action) {
            yield $action => [$action];
        }
    }

    #[DataProvider('provideSignedRequestReachesTheActionCases')]
    public function testSignedRequestReachesTheAction(string $action, string $header, string $kind): void
    {
        $this->project($this->secret);
        $hmac = hash_hmac('sha256', self::BODY, $this->secret);
        $proof = match ($kind) {
            'prefixed' => 'sha256=' . $hmac,
            'hmac' => $hmac,
            default => $this->secret,
        };

        [$status, $data] = $this->handle($action, $this->request([$header => $proof]));

        $this->assertSame(200, $status);
        $this->assertSame(['status' => 'ok'], $data);
    }

    public static function provideSignedRequestReachesTheActionCases(): iterable
    {
        yield 'git' => ['git', 'HTTP_X_WEBHOOK_TOKEN', 'token'];
        yield 'hg' => ['hg', 'HTTP_X_WEBHOOK_TOKEN', 'token'];
        yield 'svn' => ['svn', 'HTTP_X_WEBHOOK_TOKEN', 'token'];
        yield 'github' => ['github', 'HTTP_X_HUB_SIGNATURE_256', 'prefixed'];
        yield 'gitlab' => ['gitlab', 'HTTP_X_GITLAB_TOKEN', 'token'];
        yield 'bitbucket' => ['bitbucket', 'HTTP_X_HUB_SIGNATURE', 'prefixed'];
        yield 'gogs' => ['gogs', 'HTTP_X_GOGS_SIGNATURE', 'hmac'];
    }

    public function testGenericTokenInTheQueryString(): void
    {
        $this->project($this->secret);

        [$status] = $this->handle('git', $this->request([], ['token' => $this->secret]));

        $this->assertSame(200, $status);
    }
}
