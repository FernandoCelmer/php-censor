<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Store;

use PHPCensor\Security\LoginThrottle\Attempt;
use PHPCensor\Store\LoginAttemptStore;

use function str_repeat;

trait LoginAttemptStoreTestTrait
{
    public function testSaveFindAndDelete(): void
    {
        $store = new LoginAttemptStore($this->databaseManager, $this->storeRegistry);
        $key = str_repeat('a', 64);

        $this->assertNull($store->findAttempt($key));

        $store->saveAttempt(new Attempt($key, 1, 1000, 0));
        $store->saveAttempt(new Attempt($key, 2, 1010, 1070));
        $store->saveAttempt(new Attempt($key, 2, 1010, 1070));

        $attempt = $store->findAttempt($key);

        $this->assertNotNull($attempt);
        $this->assertSame(2, $attempt->failures);
        $this->assertSame(1010, $attempt->lastFailureAt);
        $this->assertSame(1070, $attempt->lockedUntil);

        $store->deleteAttempt($key);

        $this->assertNull($store->findAttempt($key));
    }

    public function testDeleteOlderThanKeepsRecentAndLockedRows(): void
    {
        $store = new LoginAttemptStore($this->databaseManager, $this->storeRegistry);
        $store->saveAttempt(new Attempt(str_repeat('a', 64), 1, 100, 0));
        $store->saveAttempt(new Attempt(str_repeat('b', 64), 1, 900, 0));
        $store->saveAttempt(new Attempt(str_repeat('c', 64), 5, 100, 2000));

        $store->purgeOlderThan(500);

        $this->assertNull($store->findAttempt(str_repeat('a', 64)));
        $this->assertNotNull($store->findAttempt(str_repeat('b', 64)));
        $this->assertNotNull($store->findAttempt(str_repeat('c', 64)));
    }
}
