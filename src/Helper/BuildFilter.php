<?php

declare(strict_types=1);

namespace PHPCensor\Helper;

use PHPCensor\Model\Build;

use function array_filter;
use function array_merge;
use function ceil;
use function ctype_digit;
use function implode;
use function is_scalar;
use function ltrim;
use function max;
use function mb_strtolower;
use function mb_substr;
use function min;
use function range;
use function str_replace;
use function trim;

/**
 * Search, filters, sort and page of the project builds list, read from the query string.
 */
final readonly class BuildFilter
{
    public const string ORDER_DESC = 'desc';
    public const string ORDER_ASC = 'asc';

    /**
     * @var array<string, int>
     */
    public const array STATUSES = [
        'pending' => Build::STATUS_PENDING,
        'running' => Build::STATUS_RUNNING,
        'success' => Build::STATUS_SUCCESS,
        'failed' => Build::STATUS_FAILED,
    ];

    public const int MAX_SEARCH_LENGTH = 100;

    public function __construct(
        public string $search = '',
        public string $branch = '',
        public string $environment = '',
        public string $status = '',
        public string $order = self::ORDER_DESC,
        public int $page = 1,
        public int $perPage = 10,
    ) {
    }

    /**
     * @param array<string, mixed> $params
     */
    public static function fromParams(array $params, int $perPage): self
    {
        $text = static fn (string $key): string => isset($params[$key]) && is_scalar($params[$key])
            ? trim((string) $params[$key])
            : '';

        $status = mb_strtolower($text('status'));

        if (!isset(self::STATUSES[$status])) {
            $status = '';
        }

        $order = self::ORDER_ASC === mb_strtolower($text('order')) ? self::ORDER_ASC : self::ORDER_DESC;
        $page = $text('page');

        return new self(
            mb_substr($text('q'), 0, self::MAX_SEARCH_LENGTH),
            $text('branch'),
            $text('environment'),
            $status,
            $order,
            ctype_digit($page) ? max(1, (int) $page) : 1,
            max(1, $perPage),
        );
    }

    public function withPage(int $page): self
    {
        return new self(
            $this->search,
            $this->branch,
            $this->environment,
            $this->status,
            $this->order,
            max(1, $page),
            $this->perPage,
        );
    }

    public function statusCode(): ?int
    {
        return self::STATUSES[$this->status] ?? null;
    }

    public function hasFilters(): bool
    {
        return '' !== $this->search || '' !== $this->branch || '' !== $this->environment || '' !== $this->status;
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    public function pageCount(int $total): int
    {
        return max(1, (int) ceil($total / $this->perPage));
    }

    /**
     * Page numbers to show around the current page; null marks a gap.
     *
     * @return list<int|null>
     */
    public function pageWindow(int $total, int $around = 1): array
    {
        $last = $this->pageCount($total);
        $current = min($this->page, $last);

        if ($last <= 5 + 2 * $around) {
            return range(1, $last);
        }

        $start = max(2, $current - $around);
        $end = min($last - 1, $current + $around);
        $pages = [1];

        if ($start > 2) {
            $pages[] = null;
        }

        $pages = array_merge($pages, range($start, $end));

        if ($end < $last - 1) {
            $pages[] = null;
        }

        $pages[] = $last;

        return $pages;
    }

    /**
     * Query string parameters of this state, without defaults.
     *
     * @param array<string, int|string> $overrides
     *
     * @return array<string, int|string>
     */
    public function toQuery(array $overrides = []): array
    {
        $query = array_merge([
            'q' => $this->search,
            'branch' => $this->branch,
            'environment' => $this->environment,
            'status' => $this->status,
            'order' => self::ORDER_DESC === $this->order ? '' : $this->order,
            'page' => 1 === $this->page ? '' : $this->page,
        ], $overrides);

        return array_filter($query, static fn (int|string $value): bool => '' !== $value);
    }

    /**
     * Build ID a search term points at ("38", "#38", "#000038"), if any.
     */
    public function searchedId(): ?int
    {
        $term = ltrim($this->search, '#');

        if ('' === $term || !ctype_digit($term)) {
            return null;
        }

        $id = ltrim($term, '0');

        return '' === $id ? null : (int) $id;
    }

    /**
     * SQL conditions (with the store's {{column}} quoting) and their parameters, for the builds table.
     *
     * @return array{0: list<string>, 1: list<int|string>}
     */
    public function conditions(int $projectId, ?int $environmentId = null): array
    {
        $where = ['{{project_id}} = ?'];
        $params = [$projectId];

        if (null !== $environmentId) {
            $where[] = '{{environment_id}} = ?';
            $params[] = $environmentId;
        }

        if ('' !== $this->branch) {
            $where[] = '{{branch}} = ?';
            $params[] = $this->branch;
        }

        $status = $this->statusCode();

        if (null !== $status) {
            $where[] = '{{status}} = ?';
            $params[] = $status;
        }

        if ('' !== $this->search) {
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($this->search)) . '%';
            $search = [];

            foreach (['commit_id', 'branch', 'committer_email', 'commit_message'] as $column) {
                $search[] = 'LOWER({{' . $column . "}}) LIKE ? ESCAPE '!'";
                $params[] = $like;
            }

            $id = $this->searchedId();

            if (null !== $id) {
                $search[] = '{{id}} = ?';
                $params[] = $id;
            }

            $where[] = '(' . implode(' OR ', $search) . ')';
        }

        return [$where, $params];
    }
}
