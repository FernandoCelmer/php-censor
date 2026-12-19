<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Helper;

use PHPCensor\Helper\Duration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
class DurationTest extends TestCase
{
    #[DataProvider('provideFormatCases')]
    public function testFormat(int $seconds, string $expected): void
    {
        $this->assertSame($expected, Duration::format($seconds));
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function provideFormatCases(): iterable
    {
        return [
            'negative' => [-5, '0s'],
            'seconds' => [15, '15s'],
            'minutes' => [92, '1m 32s'],
            'exact minute' => [60, '1m 0s'],
            'hours' => [7830, '2h 10m'],
        ];
    }
}
