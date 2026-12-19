<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Store;

use PHPCensor\Model\Build;
use PHPCensor\Store\BuildStore;

use function array_keys;
use function array_map;

trait BuildStoreDashboardTestTrait
{
    public function testLatestBuildsByProjectsKeepsTheNewestPerProject(): void
    {
        $store = new BuildStore($this->databaseManager, $this->storeRegistry);
        $latest = $store->getLatestBuildsByProjects([1, 2, 3], 2);

        $this->assertSame([1, 2], array_keys($latest));
        $this->assertSame([3, 2], array_map(static fn (Build $build): ?int => $build->getId(), $latest[1]));
        $this->assertSame([4], array_map(static fn (Build $build): ?int => $build->getId(), $latest[2]));
        $this->assertNull($latest[1][0]->getLog());
        $this->assertSame([], $store->getLatestBuildsByProjects([]));
    }

    public function testCountsByProjects(): void
    {
        $store = new BuildStore($this->databaseManager, $this->storeRegistry);

        $this->assertSame([1 => 3, 2 => 1], $store->getCountsByProjects([1, 2, 3]));
        $this->assertSame([], $store->getCountsByProjects([]));
    }

    public function testLatestFilteredByProjectAndStatus(): void
    {
        $store = new BuildStore($this->databaseManager, $this->storeRegistry);
        $ids = static fn (array $builds): array => array_map(static fn (Build $build): ?int => $build->getId(), $builds);

        $this->assertSame([4, 3, 2, 1], $ids($store->getLatestFiltered([1, 2], null)));
        $this->assertSame([3, 2], $ids($store->getLatestFiltered([1], null, 2)));
        $this->assertSame([2], $ids($store->getLatestFiltered([1], null, 1, 1)));
        $this->assertSame([2], $ids($store->getLatestFiltered([1, 2], Build::STATUS_FAILED)));
        $this->assertSame([], $store->getLatestFiltered([], null));
    }

    protected function dashboardTestData(): array
    {
        $build = static fn (int $projectId, int $status, string $date): array => [
            'project_id' => $projectId,
            'commit_id' => 'abcdef1234567',
            'status' => $status,
            'log' => 'log',
            'branch' => 'main',
            'create_date' => $date,
            'source' => 0,
        ];

        return [
            'project_groups' => [
                ['title' => 'group', 'create_date' => '2026-01-01 00:00:00'],
            ],
            'projects' => [
                ['title' => 'one', 'reference' => 'ref', 'default_branch' => 'main', 'type' => 'local', 'create_date' => '2026-01-01 00:00:00'],
                ['title' => 'two', 'reference' => 'ref', 'default_branch' => 'main', 'type' => 'local', 'create_date' => '2026-01-01 00:00:00'],
                ['title' => 'three', 'reference' => 'ref', 'default_branch' => 'main', 'type' => 'local', 'create_date' => '2026-01-01 00:00:00'],
            ],
            'builds' => [
                $build(1, Build::STATUS_SUCCESS, '2026-12-17 10:00:00'),
                $build(1, Build::STATUS_FAILED, '2026-12-18 10:00:00'),
                $build(1, Build::STATUS_SUCCESS, '2026-12-19 09:00:00'),
                $build(2, Build::STATUS_RUNNING, '2026-12-19 10:00:00'),
            ],
        ];
    }
}
