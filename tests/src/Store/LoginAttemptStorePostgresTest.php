<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Store;

use Tests\PHPCensor\BasePostgresTestCase;

/**
 * @internal
 */
class LoginAttemptStorePostgresTest extends BasePostgresTestCase
{
    use LoginAttemptStoreTestTrait;
}
