<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Helper;

use PHPCensor\Helper\Icon;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
class IconTest extends TestCase
{
    public function testSvgUsesThinStrokeAndClass(): void
    {
        $svg = Icon::svg('plus', 'ap-icon x');

        $this->assertStringContainsString('class="ap-icon x"', $svg);
        $this->assertStringContainsString('stroke-width="1.75"', $svg);
        $this->assertStringContainsString('<path d="M5 12h14"/>', $svg);
    }

    public function testUnknownIconRendersEmptySvg(): void
    {
        $this->assertStringEndsWith('></svg>', Icon::svg('nope'));
    }
}
