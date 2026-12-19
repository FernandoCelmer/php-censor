<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Controller;

use Override;
use PHPCensor\BuildFactory;
use PHPCensor\Configuration;
use PHPCensor\Controller\BuildController;
use PHPCensor\DatabaseManager;
use PHPCensor\Model\Build;
use PHPCensor\Store\BuildStore;
use PHPCensor\StoreRegistry;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

use function ini_set;

/**
 * @internal
 */
class BuildControllerAjaxMetaTest extends TestCase
{
    private Configuration $configuration;
    private StoreRegistry $storeRegistry;

    #[Override]
    protected function setUp(): void
    {
        ini_set('error_log', '/dev/null');

        $this->configuration = new Configuration('');
        $databaseManager = $this
            ->getStubBuilder(DatabaseManager::class)
            ->setConstructorArgs([$this->configuration])
            ->getStub()
        ;
        $this->storeRegistry = $this
            ->getStubBuilder(StoreRegistry::class)
            ->setConstructorArgs([$databaseManager])
            ->getStub()
        ;
    }

    private function build(): Build
    {
        $build = new Build($this->storeRegistry);
        $build->setId(41);
        $build->setProjectId(3);
        $build->setBranch('master');

        return $build;
    }

    private function controller(array $query, BuildFactory $factory, BuildStore $store): BuildController
    {
        $controller = new class($this->configuration, $this->storeRegistry, new Request($query), new Session(new MockArraySessionStorage())) extends BuildController {
            public BuildFactory $factory;
            public BuildStore $store;

            #[Override]
            public function init(): void
            {
                $this->buildFactory = $this->factory;
                $this->buildStore = $this->store;
            }

            #[Override]
            protected function can(string $operation, ?int $projectId = null): bool
            {
                return true;
            }
        };
        $controller->factory = $factory;
        $controller->store = $store;
        $controller->init();

        return $controller;
    }

    public function testReturnsTheMetaRows(): void
    {
        $factory = $this->createStub(BuildFactory::class);
        $factory->method('getBuildById')->willReturn($this->build());
        $store = $this->createMock(BuildStore::class);
        $store->expects($this->once())->method('getMeta')->with('php_cpd-warnings', 3, 41, 'master', 20)->willReturn([['build_id' => 41, 'meta_key' => 'php_cpd-warnings', 'meta_value' => 2]]);

        $response = $this->controller(['key' => 'php_cpd-warnings', 'num_builds' => '20'], $factory, $store)->ajaxMeta(41);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('[{"build_id":41,"meta_key":"php_cpd-warnings","meta_value":2}]', $response->getContent());
    }

    public function testAnswersEmptyWhenTheStoreFails(): void
    {
        $factory = $this->createStub(BuildFactory::class);
        $factory->method('getBuildById')->willReturn($this->build());
        $store = $this->createStub(BuildStore::class);
        $store->method('getMeta')->willThrowException(new RuntimeException('database is locked'));

        $response = $this->controller(['key' => 'php_spec-data'], $factory, $store)->ajaxMeta(41);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('[]', $response->getContent());
    }

    public function testAnswersEvenWithInvalidUtf8(): void
    {
        $factory = $this->createStub(BuildFactory::class);
        $factory->method('getBuildById')->willReturn($this->build());
        $store = $this->createStub(BuildStore::class);
        $store->method('getMeta')->willReturn([['meta_value' => "bad \xB1 byte"]]);

        $response = $this->controller(['key' => 'php_spec-data'], $factory, $store)->ajaxMeta(41);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('meta_value', (string) $response->getContent());
    }

    public function testClampsTheNumberOfBuilds(): void
    {
        $factory = $this->createStub(BuildFactory::class);
        $factory->method('getBuildById')->willReturn($this->build());
        $store = $this->createMock(BuildStore::class);
        $store->expects($this->exactly(2))->method('getMeta')->with('technical_debt-warnings', 3, 41, 'master', $this->logicalOr(1, 100))->willReturn(null);

        $this->controller(['key' => 'technical_debt-warnings', 'num_builds' => '-5'], $factory, $store)->ajaxMeta(41);
        $this->controller(['key' => 'technical_debt-warnings', 'num_builds' => '100000'], $factory, $store)->ajaxMeta(41);
    }

    public function testAnswersEmptyForAnUnknownBuild(): void
    {
        $factory = $this->createStub(BuildFactory::class);
        $factory->method('getBuildById')->willReturn(null);
        $store = $this->createMock(BuildStore::class);
        $store->expects($this->never())->method('getMeta');

        $response = $this->controller(['key' => 'php_cpd-warnings'], $factory, $store)->ajaxMeta(99);

        $this->assertSame('[]', $response->getContent());
    }
}
