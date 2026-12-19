<?php

declare(strict_types=1);

namespace PHPCensor\Service;

use DateTimeImmutable;
use DateTimeInterface;
use PHPCensor\Model\Build;
use PHPCensor\Model\Project;
use PHPCensor\Store\BuildStore;

use function array_fill;
use function array_map;
use function array_merge;
use function array_reverse;
use function array_slice;
use function count;
use function in_array;
use function intdiv;

class DashboardService
{
    public const int HISTORY_SIZE = 5;

    public const int TIMELINE_SIZE = 10;

    /**
     * @var array<int, string>
     */
    private const array STATUS_KEYS = [
        Build::STATUS_PENDING => 'pending',
        Build::STATUS_RUNNING => 'running',
        Build::STATUS_SUCCESS => 'success',
        Build::STATUS_FAILED => 'failed',
    ];

    public function __construct(
        private readonly BuildStore $buildStore,
    ) {
    }

    public static function statusKey(?int $status): string
    {
        if (null === $status) {
            return 'none';
        }

        return self::STATUS_KEYS[$status] ?? 'cancelled';
    }

    public static function statusFromKey(string $key): ?int
    {
        foreach (self::STATUS_KEYS as $status => $statusKey) {
            if ($statusKey === $key) {
                return $status;
            }
        }

        return null;
    }

    public static function formatDuration(int $seconds): string
    {
        $seconds = max(0, $seconds);

        if ($seconds < 60) {
            return $seconds . 's';
        }

        if ($seconds < 3600) {
            $rest = $seconds % 60;

            return intdiv($seconds, 60) . 'm' . ($rest > 0 ? ' ' . $rest . 's' : '');
        }

        $minutes = intdiv($seconds % 3600, 60);

        return intdiv($seconds, 3600) . 'h' . ($minutes > 0 ? ' ' . $minutes . 'm' : '');
    }

    /**
     * Turn newest-first builds into a fixed oldest-to-newest history, padded on the left with nulls.
     *
     * @param Build[] $newestFirst
     *
     * @return array<int, Build|null>
     */
    public static function history(array $newestFirst, int $size = self::HISTORY_SIZE): array
    {
        $builds = array_reverse(array_slice($newestFirst, 0, $size));

        return array_merge(array_fill(0, $size - count($builds), null), $builds);
    }

    public static function dayLabel(DateTimeInterface $date, DateTimeInterface $now): string
    {
        $day = DateTimeImmutable::createFromInterface($date)->setTimezone($now->getTimezone());
        $today = DateTimeImmutable::createFromInterface($now);

        if ($day->format('Y-m-d') === $today->format('Y-m-d')) {
            return 'Today, ' . $day->format('M j');
        }

        if ($day->format('Y-m-d') === $today->modify('-1 day')->format('Y-m-d')) {
            return 'Yesterday, ' . $day->format('M j');
        }

        return $day->format('M j, Y');
    }

    /**
     * Group newest-first builds into day sections.
     *
     * @param Build[] $builds
     *
     * @return array<int, array{label: string, builds: Build[]}>
     */
    public static function groupByDay(array $builds, DateTimeInterface $now): array
    {
        $groups = [];
        $index = -1;
        $current = null;

        foreach ($builds as $build) {
            $date = $build->getCreateDate() ?? $now;
            $label = self::dayLabel($date, $now);

            if ($label !== $current) {
                $groups[] = ['label' => $label, 'builds' => []];
                $current = $label;
                ++$index;
            }

            $groups[$index]['builds'][] = $build;
        }

        return $groups;
    }

    /**
     * @param Project[] $projects
     *
     * @return array{projectIds: int[], projectId: int|null, status: int|null}
     */
    public static function filters(array $projects, mixed $projectParam, mixed $statusParam): array
    {
        $allowed = array_map(static fn (Project $project): int => (int) $project->getId(), $projects);
        $projectId = is_numeric($projectParam) ? (int) $projectParam : null;

        if (null !== $projectId && !in_array($projectId, $allowed, true)) {
            $projectId = null;
        }

        return [
            'projectIds' => null === $projectId ? $allowed : [$projectId],
            'projectId' => $projectId,
            'status' => is_string($statusParam) ? self::statusFromKey($statusParam) : null,
        ];
    }

    /**
     * Load the project rows with build counts and the last builds in two queries.
     *
     * @param Project[] $projects
     *
     * @return array<int, array{project: Project, count: int, latest: Build|null, history: array<int, Build|null>, lastFailure: Build|null}>
     */
    public function projectRows(array $projects): array
    {
        $ids = array_map(static fn (Project $project): int => (int) $project->getId(), $projects);
        $latest = $this->buildStore->getLatestBuildsByProjects($ids, self::HISTORY_SIZE);
        $counts = $this->buildStore->getCountsByProjects($ids);
        $rows = [];

        foreach ($projects as $project) {
            $id = (int) $project->getId();
            $builds = $latest[$id] ?? [];
            $lastFailure = null;

            foreach ($builds as $build) {
                if (Build::STATUS_FAILED === $build->getStatus()) {
                    $lastFailure = $build;

                    break;
                }
            }

            $rows[] = [
                'project' => $project,
                'count' => $counts[$id] ?? 0,
                'latest' => $builds[0] ?? null,
                'history' => self::history($builds),
                'lastFailure' => $lastFailure,
            ];
        }

        return $rows;
    }

    /**
     * @param int[] $projectIds
     *
     * @return Build[]
     */
    public function timeline(array $projectIds, ?int $status, int $limit = self::TIMELINE_SIZE, int $offset = 0): array
    {
        return $this->buildStore->getLatestFiltered($projectIds, $status, $limit, $offset);
    }
}
