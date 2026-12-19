<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Store;

use Override;
use Tests\PHPCensor\BasePostgresTestCase;

/**
 * @internal
 */
class BuildStoreDashboardPostgresTest extends BasePostgresTestCase
{
    use BuildStoreDashboardTestTrait;

    #[Override]
    protected function getTestData(): array
    {
        return $this->dashboardTestData();
    }
}
