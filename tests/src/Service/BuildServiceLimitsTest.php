<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Service;

use DateTime;
use PHPCensor\BuildFactory;
use PHPCensor\Common\Application\ConfigurationInterface;
use PHPCensor\DatabaseManager;
use PHPCensor\Model\Build;
use PHPCensor\Service\BuildService;
use PHPCensor\Store\BuildStore;
use PHPCensor\Store\ProjectStore;
use PHPCensor\StoreRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

use function file_put_contents;
use function mkdir;
use function sprintf;
use function sys_get_temp_dir;
use function time;
use function touch;
use function uniqid;

/**
 * @internal
 */
class BuildServiceLimitsTest extends TestCase
{
    private StoreRegistry $storeRegistry;

    private function service(BuildStore $buildStore): BuildService
    {
        $configuration = $this->createStub(ConfigurationInterface::class);
        $databaseManager = $this->getStubBuilder(DatabaseManager::class)->setConstructorArgs([$configuration])->getStub();
        $this->storeRegistry = $this->getStubBuilder(StoreRegistry::class)->setConstructorArgs([$databaseManager])->getStub();

        return new BuildService(
            $configuration,
            $this->storeRegistry,
            new BuildFactory($configuration, $this->storeRegistry),
            $buildStore,
            $this->createStub(ProjectStore::class)
        );
    }

    private function runningBuild(int $id, int $startedAgo): Build
    {
        $build = new Build($this->storeRegistry);
        $build->setId($id);
        $build->setStatusRunning();
        $build->setStartDate(new DateTime('@' . (time() - $startedAgo)));
        $build->setLog('output');

        return $build;
    }

    public function testCancelsOnlyBuildsRunningPastTheThreshold(): void
    {
        $buildStore = $this->createMock(BuildStore::class);
        $service = $this->service($buildStore);
        $stuck = $this->runningBuild(1, 5000);
        $alive = $this->runningBuild(2, 60);

        $buildStore->method('getByStatus')->willReturn(['items' => [$stuck, $alive], 'count' => 2]);
        $buildStore->expects($this->once())->method('save')->with($stuck)->willReturnArgument(0);

        $this->assertSame(1, $service->cancelStuckBuilds(4200));
        $this->assertSame(Build::STATUS_FAILED, $stuck->getStatus());
        $this->assertNotNull($stuck->getFinishDate());
        $this->assertStringContainsString(sprintf(BuildService::STUCK_BUILD_MESSAGE, 4200), (string) $stuck->getLog());
        $this->assertSame(Build::STATUS_RUNNING, $alive->getStatus());
    }

    public function testStuckDetectionCanBeDisabled(): void
    {
        $buildStore = $this->createMock(BuildStore::class);
        $buildStore->expects($this->never())->method('getByStatus');

        $this->assertSame(0, $this->service($buildStore)->cancelStuckBuilds(0));
    }

    public function testRemovesOnlyArtifactsOlderThanTheRetention(): void
    {
        $directory = sys_get_temp_dir() . '/artifacts-' . uniqid();
        mkdir($directory . '/phpunit/3', 0o777, true);
        file_put_contents($directory . '/phpunit/3/old.html', 'old');
        file_put_contents($directory . '/phpunit/3/new.html', 'new');
        touch($directory . '/phpunit/3/old.html', time() - (10 * 86400));

        $service = $this->service($this->createStub(BuildStore::class));

        $this->assertSame(1, $service->deleteOldArtifacts(7, $directory));
        $this->assertFileDoesNotExist($directory . '/phpunit/3/old.html');
        $this->assertFileExists($directory . '/phpunit/3/new.html');
        $this->assertSame(0, $service->deleteOldArtifacts(0, $directory));
        $this->assertDirectoryExists($directory . '/phpunit/3');

        new Filesystem()->remove($directory);
    }
}
