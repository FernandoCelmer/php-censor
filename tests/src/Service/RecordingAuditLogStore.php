<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Service;

use Override;
use PHPCensor\Store\AuditLogStore;

use function array_column;

/**
 * Keeps the inserted audit entries in memory.
 */
class RecordingAuditLogStore extends AuditLogStore
{
    /** @var list<array<string, mixed>> */
    public array $entries = [];

    public function __construct()
    {
    }

    #[Override]
    public function insert(array $entry): void
    {
        $this->entries[] = $entry;
    }

    /**
     * @return list<string>
     */
    public function events(): array
    {
        return array_column($this->entries, 'event');
    }
}
