<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Store;

use Override;
use Tests\PHPCensor\BaseMysqlTestCase;

/**
 * @internal
 */
class BuildStoreDashboardMysqlTest extends BaseMysqlTestCase
{
    use BuildStoreDashboardTestTrait;

    #[Override]
    protected function getTestData(): array
    {
        return $this->dashboardTestData();
    }
}
