<?php

declare(strict_types=1);

namespace PHPCensor\Helper;

use function intdiv;
use function max;

final class Duration
{
    /**
     * Compact duration: "15s", "1m 32s", "2h 10m".
     */
    public static function format(int $seconds): string
    {
        $seconds = max(0, $seconds);

        if ($seconds < 60) {
            return $seconds . 's';
        }

        if ($seconds < 3600) {
            return intdiv($seconds, 60) . 'm ' . ($seconds % 60) . 's';
        }

        return intdiv($seconds, 3600) . 'h ' . intdiv($seconds % 3600, 60) . 'm';
    }
}
