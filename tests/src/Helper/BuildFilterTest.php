<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Helper;

use PHPCensor\Helper\BuildFilter;
use PHPCensor\Model\Build;
use PHPUnit\Framework\TestCase;

use function mb_strlen;
use function str_repeat;

/**
 * @internal
 */
class BuildFilterTest extends TestCase
{
    public function testDefaultsWhenParamsAreMissingOrInvalid(): void
    {
        $filter = BuildFilter::fromParams(['status' => 'nope', 'order' => 'sideways', 'page' => '-3', 'q' => ['x']], 0);

        $this->assertSame('', $filter->search);
        $this->assertSame('', $filter->status);
        $this->assertNull($filter->statusCode());
        $this->assertSame(BuildFilter::ORDER_DESC, $filter->order);
        $this->assertSame(1, $filter->page);
        $this->assertSame(1, $filter->perPage);
        $this->assertFalse($filter->hasFilters());
    }

    public function testReadsFiltersSortAndPage(): void
    {
        $filter = BuildFilter::fromParams([
            'q' => '  refund ',
            'branch' => 'feature/x',
            'status' => 'FAILED',
            'order' => 'asc',
            'page' => '3',
        ], 10);

        $this->assertSame('refund', $filter->search);
        $this->assertSame('feature/x', $filter->branch);
        $this->assertSame(Build::STATUS_FAILED, $filter->statusCode());
        $this->assertSame(BuildFilter::ORDER_ASC, $filter->order);
        $this->assertSame(20, $filter->offset());
        $this->assertTrue($filter->hasFilters());
    }

    public function testSearchIsTruncated(): void
    {
        $filter = BuildFilter::fromParams(['q' => str_repeat('a', 300)], 10);

        $this->assertSame(BuildFilter::MAX_SEARCH_LENGTH, mb_strlen($filter->search));
    }

    public function testQueryOmitsDefaultsAndAppliesOverrides(): void
    {
        $filter = new BuildFilter('abc', 'main', '', 'success', BuildFilter::ORDER_ASC, 2, 10);

        $this->assertSame(
            ['q' => 'abc', 'branch' => 'main', 'status' => 'success', 'order' => 'asc', 'page' => 2],
            $filter->toQuery()
        );
        $this->assertSame(['q' => 'abc', 'branch' => 'main', 'status' => 'success', 'order' => 'asc'], $filter->toQuery(['page' => '']));
        $this->assertSame([], new BuildFilter()->toQuery());
    }

    public function testPageCountAndWindow(): void
    {
        $filter = new BuildFilter(page: 1, perPage: 10);

        $this->assertSame(1, $filter->pageCount(0));
        $this->assertSame(4, $filter->pageCount(35));
        $this->assertSame([1, 2, 3, 4], $filter->pageWindow(35));
        $this->assertSame([1, 2, null, 20], $filter->pageWindow(200));
        $this->assertSame([1, null, 9, 10, 11, null, 20], $filter->withPage(10)->pageWindow(200));
        $this->assertSame([1, null, 19, 20], $filter->withPage(20)->pageWindow(200));
    }

    public function testWithPageNeverGoesBelowOne(): void
    {
        $this->assertSame(1, new BuildFilter()->withPage(0)->page);
    }

    public function testSearchedId(): void
    {
        $this->assertSame(38, new BuildFilter('#000038')->searchedId());
        $this->assertSame(38, new BuildFilter('38')->searchedId());
        $this->assertNull(new BuildFilter('#000')->searchedId());
        $this->assertNull(new BuildFilter('a41f')->searchedId());
    }

    public function testConditionsWithoutFilters(): void
    {
        $this->assertSame([['{{project_id}} = ?'], [7]], new BuildFilter()->conditions(7));
    }

    public function testConditionsCombineEveryFilter(): void
    {
        [$where, $params] = new BuildFilter('#38', 'main', '', 'running')->conditions(7, 3);

        $this->assertSame('{{project_id}} = ?', $where[0]);
        $this->assertSame('{{environment_id}} = ?', $where[1]);
        $this->assertSame('{{branch}} = ?', $where[2]);
        $this->assertSame('{{status}} = ?', $where[3]);
        $this->assertStringContainsString("LOWER({{commit_id}}) LIKE ? ESCAPE '!'", $where[4]);
        $this->assertStringContainsString('LOWER({{committer_email}}) LIKE ?', $where[4]);
        $this->assertStringContainsString('{{id}} = ?', $where[4]);
        $this->assertSame([7, 3, 'main', Build::STATUS_RUNNING, '%#38%', '%#38%', '%#38%', '%#38%', 38], $params);
    }

    public function testSearchEscapesLikeWildcards(): void
    {
        [$where, $params] = new BuildFilter('50%_A!')->conditions(1);

        $this->assertStringNotContainsString('{{id}}', $where[1]);
        $this->assertSame('%50!%!_a!!%', $params[1]);
    }
}
