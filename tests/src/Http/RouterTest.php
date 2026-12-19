<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Http;

use PHPCensor\Application;
use PHPCensor\Http\Router;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * @internal
 */
class RouterTest extends TestCase
{
    #[DataProvider('provideDispatchKeepsOnlyCanonicalIntegersCases')]
    public function testDispatchKeepsOnlyCanonicalIntegers(string $path, array $expected): void
    {
        $application = $this->createStub(Application::class);
        $application->method('isValidRoute')->willReturn(true);

        $router = new Router($application, Request::create($path));
        $router->clearRoutes();
        $router->register('/:controller/:action', ['controller' => 'Home', 'action' => 'index'], static fn (): bool => true);

        $route = $router->dispatch();

        $this->assertSame($expected, $route['args']);
    }

    public static function provideDispatchKeepsOnlyCanonicalIntegersCases(): iterable
    {
        return [
            'plain id' => ['/project/view/12', [12]],
            'zero is dropped as empty' => ['/project/view/0', []],
            'negative stays text' => ['/project/view/-1', ['-1']],
            'overflow stays text' => ['/project/view/99999999999999999999', ['99999999999999999999']],
            'max int' => ['/project/view/' . \PHP_INT_MAX, [\PHP_INT_MAX]],
            'float stays text' => ['/project/view/1.5', ['1.5']],
            'exponent stays text' => ['/project/view/1e3', ['1e3']],
            'leading zero stays text' => ['/project/view/012', ['012']],
            'encoded quote stays text' => ['/project/view/%27', ['%27']],
            'no id' => ['/project/view', []],
        ];
    }
}
