<?php

declare(strict_types=1);

namespace PHPCensor\Http;

use PHPCensor\Exception\HttpException\NotFoundException;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;

use function array_key_exists;
use function array_values;
use function is_int;
use function str_ends_with;

final class ActionArguments
{
    /**
     * @param array<int, mixed> $arguments
     *
     * @throws NotFoundException
     */
    public static function assertValid(object|string $controller, string $action, array $arguments): void
    {
        $arguments = array_values($arguments);

        foreach (new ReflectionMethod($controller, $action)->getParameters() as $position => $parameter) {
            if (!array_key_exists($position, $arguments)) {
                if ($parameter->isOptional()) {
                    continue;
                }

                throw new NotFoundException('Page not found.');
            }

            if (!self::accepts($parameter, $arguments[$position])) {
                throw new NotFoundException('Page not found.');
            }
        }
    }

    private static function accepts(ReflectionParameter $parameter, mixed $value): bool
    {
        $type = $parameter->getType();
        $isInteger = null === $type || ($type instanceof ReflectionNamedType && 'int' === $type->getName());

        if ($isInteger && str_ends_with($parameter->getName(), 'Id')) {
            return is_int($value) && $value >= 1;
        }

        if ($isInteger && null !== $type) {
            return is_int($value);
        }

        return true;
    }
}
