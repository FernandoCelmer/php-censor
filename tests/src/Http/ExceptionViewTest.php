<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Http;

use PHPCensor\Exception\HttpException\NotFoundException;
use PHPCensor\View;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @internal
 */
class ExceptionViewTest extends TestCase
{
    public function testHttpExceptionShowsOnlyTheMessage(): void
    {
        $view = new View('exception');
        $view->exception = new NotFoundException('Project with id: 5 not found');

        $html = $view->render();

        $this->assertStringContainsString('Project with id: 5 not found', $html);
        $this->assertStringContainsString('Not Found', $html);
        $this->assertStringNotContainsString(__FILE__, $html);
        $this->assertStringNotContainsString('Trace', $html);
        $this->assertStringNotContainsString('#0 ', $html);
    }

    public function testOtherExceptionsAreRenderedWithoutTrace(): void
    {
        $view = new View('exception');
        $view->exception = new RuntimeException('boom');

        $html = $view->render();

        $this->assertStringNotContainsString(__FILE__, $html);
        $this->assertStringNotContainsString('Stack trace', $html);
        $this->assertStringNotContainsString('#0 ', $html);
    }
}
