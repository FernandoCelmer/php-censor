<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Http;

use PHPCensor\Controller\BuildController;
use PHPCensor\Controller\BuildStatusController;
use PHPCensor\Controller\GroupController;
use PHPCensor\Controller\ProjectController;
use PHPCensor\Controller\SecretController;
use PHPCensor\Controller\SessionController;
use PHPCensor\Controller\UserController;
use PHPCensor\Controller\WebhookController;
use PHPCensor\Controller\WidgetAllProjectsController;
use PHPCensor\Exception\HttpException\NotFoundException;
use PHPCensor\Http\ActionArguments;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

use function str_ends_with;

/**
 * @internal
 */
class ActionArgumentsTest extends TestCase
{
    #[DataProvider('hostileIds')]
    public function testRejectsHostileIdOnProjectView(mixed $id): void
    {
        $this->expectException(NotFoundException::class);

        ActionArguments::assertValid(ProjectController::class, 'view', [$id]);
    }

    #[DataProvider('hostileIds')]
    public function testRejectsHostileIdOnUntypedIdParameter(mixed $id): void
    {
        $this->expectException(NotFoundException::class);

        ActionArguments::assertValid(ProjectController::class, 'delete', [$id]);
    }

    public static function hostileIds(): iterable
    {
        return [
            'quote' => ["'"],
            'sql or' => ["1' OR '1'='1"],
            'sql stacked' => ['1;SELECT 1'],
            'nul byte' => ["\0"],
            'negative' => [-1],
            'zero' => [0],
            'overflow' => ['99999999999999999999'],
            'empty' => [''],
            'float' => ['1.5'],
            'exponent' => ['1e3'],
            'array-like' => ['1[]'],
        ];
    }

    public function testAcceptsPositiveInteger(): void
    {
        ActionArguments::assertValid(ProjectController::class, 'view', [7]);
        ActionArguments::assertValid(UserController::class, 'edit', [\PHP_INT_MAX]);

        $this->addToAssertionCount(2);
    }

    public function testRejectsMissingRequiredId(): void
    {
        $this->expectException(NotFoundException::class);

        ActionArguments::assertValid(BuildController::class, 'view', []);
    }

    public function testAllowsOmittedOptionalId(): void
    {
        ActionArguments::assertValid(GroupController::class, 'edit', []);
        ActionArguments::assertValid(SecretController::class, 'edit', []);

        $this->addToAssertionCount(2);
    }

    public function testRejectsHostileOptionalId(): void
    {
        $this->expectException(NotFoundException::class);

        ActionArguments::assertValid(GroupController::class, 'edit', ["'"]);
    }

    public function testIgnoresExtraArguments(): void
    {
        ActionArguments::assertValid(BuildController::class, 'view', [3, 'extra']);

        $this->addToAssertionCount(1);
    }

    public function testDoesNotConstrainStringParameters(): void
    {
        ActionArguments::assertValid(SessionController::class, 'resetPassword', [4, "any'key"]);

        $this->addToAssertionCount(1);
    }

    #[DataProvider('provideEveryIdParameterRejectsHostileValuesCases')]
    public function testEveryIdParameterRejectsHostileValues(string $controller, string $action, int $position): void
    {
        $parameters = new ReflectionMethod($controller, $action)->getParameters();

        foreach (["'", '-1', '99999999999999999999', "\0", 0, -1] as $hostile) {
            $arguments = [];

            for ($index = 0; $index < $position; ++$index) {
                $arguments[] = 1;
            }

            $arguments[] = $hostile;

            for ($index = $position + 1; $index < count($parameters); ++$index) {
                $arguments[] = 'x';
            }

            try {
                ActionArguments::assertValid($controller, $action, $arguments);
                $this->fail($controller . '::' . $action . ' accepted ' . var_export($hostile, true));
            } catch (NotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public static function provideEveryIdParameterRejectsHostileValuesCases(): iterable
    {
        $controllers = [
            BuildController::class,
            BuildStatusController::class,
            GroupController::class,
            ProjectController::class,
            SecretController::class,
            SessionController::class,
            UserController::class,
            WebhookController::class,
            WidgetAllProjectsController::class,
        ];

        foreach ($controllers as $controller) {
            foreach (new ReflectionClass($controller)->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getDeclaringClass()->getName() !== $controller) {
                    continue;
                }

                foreach ($method->getParameters() as $position => $parameter) {
                    if (str_ends_with($parameter->getName(), 'Id')) {
                        yield $controller . '::' . $method->getName() . '($' . $parameter->getName() . ')' => [$controller, $method->getName(), $position];
                    }
                }
            }
        }
    }
}
