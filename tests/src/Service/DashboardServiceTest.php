<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Service;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use PHPCensor\Configuration;
use PHPCensor\DatabaseManager;
use PHPCensor\Model\Build;
use PHPCensor\Model\Project;
use PHPCensor\Service\DashboardService;
use PHPCensor\Store\BuildStore;
use PHPCensor\StoreRegistry;
use PHPUnit\Framework\TestCase;

use function array_column;
use function array_map;

/**
 * @internal
 */
class DashboardServiceTest extends TestCase
{
    private StoreRegistry $storeRegistry;

    private DatabaseManager $databaseManager;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->databaseManager = $this
            ->getStubBuilder(DatabaseManager::class)
            ->setConstructorArgs([new Configuration('')])
            ->getStub()
        ;

        $this->storeRegistry = $this
            ->getStubBuilder(StoreRegistry::class)
            ->setConstructorArgs([$this->databaseManager])
            ->getStub()
        ;
    }

    public function testStatusKeyMapsBackendStates(): void
    {
        $this->assertSame('pending', DashboardService::statusKey(Build::STATUS_PENDING));
        $this->assertSame('running', DashboardService::statusKey(Build::STATUS_RUNNING));
        $this->assertSame('success', DashboardService::statusKey(Build::STATUS_SUCCESS));
        $this->assertSame('failed', DashboardService::statusKey(Build::STATUS_FAILED));
        $this->assertSame('none', DashboardService::statusKey(null));
        $this->assertSame('cancelled', DashboardService::statusKey(99));
    }

    public function testStatusFromKeyIsTheInverse(): void
    {
        $this->assertSame(Build::STATUS_FAILED, DashboardService::statusFromKey('failed'));
        $this->assertSame(Build::STATUS_RUNNING, DashboardService::statusFromKey('running'));
        $this->assertNull(DashboardService::statusFromKey('nope'));
    }

    public function testFormatDuration(): void
    {
        $this->assertSame('0s', DashboardService::formatDuration(-5));
        $this->assertSame('15s', DashboardService::formatDuration(15));
        $this->assertSame('1m', DashboardService::formatDuration(60));
        $this->assertSame('1m 32s', DashboardService::formatDuration(92));
        $this->assertSame('2h 10m', DashboardService::formatDuration(7800));
        $this->assertSame('3h', DashboardService::formatDuration(10800));
    }

    public function testHistoryPadsOnTheLeftAndPutsNewestOnTheRight(): void
    {
        $newest = $this->build(3);
        $older = $this->build(2);
        $history = DashboardService::history([$newest, $older]);

        $this->assertCount(5, $history);
        $this->assertNull($history[0]);
        $this->assertNull($history[2]);
        $this->assertSame($older, $history[3]);
        $this->assertSame($newest, $history[4]);
    }

    public function testHistoryKeepsOnlyTheNewestFive(): void
    {
        $builds = [];

        for ($id = 7; $id >= 1; --$id) {
            $builds[] = $this->build($id);
        }

        $history = DashboardService::history($builds);

        $this->assertSame([3, 4, 5, 6, 7], array_map(static fn (?Build $build): ?int => $build?->getId(), $history));
    }

    public function testDayLabels(): void
    {
        $now = new DateTimeImmutable('2026-12-19 10:00:00', new DateTimeZone('UTC'));

        $this->assertSame('Today, Dec 19', DashboardService::dayLabel(new DateTimeImmutable('2026-12-19 00:01:00', new DateTimeZone('UTC')), $now));
        $this->assertSame('Yesterday, Dec 18', DashboardService::dayLabel(new DateTimeImmutable('2026-12-18 23:59:00', new DateTimeZone('UTC')), $now));
        $this->assertSame('Dec 17, 2026', DashboardService::dayLabel(new DateTimeImmutable('2026-12-17 12:00:00', new DateTimeZone('UTC')), $now));
    }

    public function testGroupByDayKeepsOrderAndSplitsDays(): void
    {
        $now = new DateTimeImmutable('2026-12-19 10:00:00');
        $groups = DashboardService::groupByDay([
            $this->build(4, '2026-12-19 09:00:00'),
            $this->build(3, '2026-12-19 08:00:00'),
            $this->build(2, '2026-12-18 08:00:00'),
            $this->build(1, '2026-12-10 08:00:00'),
        ], $now);

        $this->assertSame(['Today, Dec 19', 'Yesterday, Dec 18', 'Dec 10, 2026'], array_column($groups, 'label'));
        $this->assertCount(2, $groups[0]['builds']);
        $this->assertSame(2, $groups[1]['builds'][0]->getId());
    }

    public function testFiltersOnlyAcceptKnownProjectsAndStatuses(): void
    {
        $projects = [$this->project(1), $this->project(2)];

        $this->assertSame(['projectIds' => [1, 2], 'projectId' => null, 'status' => null], DashboardService::filters($projects, null, null));
        $this->assertSame(['projectIds' => [2], 'projectId' => 2, 'status' => Build::STATUS_FAILED], DashboardService::filters($projects, '2', 'failed'));
        $this->assertSame(['projectIds' => [1, 2], 'projectId' => null, 'status' => null], DashboardService::filters($projects, '99', 'bogus'));
    }

    public function testProjectRowsLoadEverythingInTwoQueries(): void
    {
        $store = $this->createMock(BuildStore::class);
        $failed = $this->build(5, null, Build::STATUS_FAILED);
        $latest = $this->build(6, null, Build::STATUS_SUCCESS);

        $store
            ->expects($this->once())
            ->method('getLatestBuildsByProjects')
            ->with([1, 2, 3], 5)
            ->willReturn([1 => [$latest, $failed]])
        ;

        $store
            ->expects($this->once())
            ->method('getCountsByProjects')
            ->with([1, 2, 3])
            ->willReturn([1 => 35])
        ;

        $store->expects($this->never())->method('getLatestBuilds');
        $store->expects($this->never())->method('getLastBuildByStatus');

        $rows = new DashboardService($store)->projectRows([$this->project(1), $this->project(2), $this->project(3)]);

        $this->assertCount(3, $rows);
        $this->assertSame(35, $rows[0]['count']);
        $this->assertSame($latest, $rows[0]['latest']);
        $this->assertSame($failed, $rows[0]['lastFailure']);
        $this->assertSame($latest, $rows[0]['history'][4]);
        $this->assertSame(0, $rows[1]['count']);
        $this->assertNull($rows[1]['latest']);
        $this->assertSame([null, null, null, null, null], $rows[2]['history']);
    }

    public function testTimelinePassesFiltersToTheStore(): void
    {
        $store = $this->createMock(BuildStore::class);

        $store
            ->expects($this->once())
            ->method('getLatestFiltered')
            ->with([4], Build::STATUS_RUNNING, 10, 0)
            ->willReturn([])
        ;

        $this->assertSame([], new DashboardService($store)->timeline([4], Build::STATUS_RUNNING));
    }

    private function build(int $id, ?string $created = null, int $status = Build::STATUS_SUCCESS): Build
    {
        return new Build($this->storeRegistry, [
            'id' => $id,
            'project_id' => 1,
            'status' => $status,
            'create_date' => $created ?? '2026-12-19 08:00:00',
        ]);
    }

    private function project(int $id): Project
    {
        return new Project($this->storeRegistry, ['id' => $id, 'title' => 'project ' . $id]);
    }
}
