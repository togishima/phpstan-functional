<?php

declare(strict_types=1);

namespace PhpstanFunctional\Support;

use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ExtendedParameterReflection;

/**
 * Parameters of the named function, method or property hook the Scope is in.
 *
 * Inside closures and arrow functions the Scope still reports the enclosing named
 * function (ADR 0001 (d) 3), so these are the parameters a closure can capture.
 */
final class FunctionParameters
{
    /**
     * @return array<string, ExtendedParameterReflection> by parameter name
     */
    public static function of(Scope $scope): array
    {
        $function = $scope->getFunction();
        if ($function === null) {
            return [];
        }

        $parameters = [];
        foreach ($function->getOnlyVariant()->getParameters() as $parameter) {
            $parameters[$parameter->getName()] = $parameter;
        }

        return $parameters;
    }

    /**
     * e.g. `App\Order::cancel()`, `App\calculate()`, `App\Order::$name::set` (hook).
     */
    public static function describe(Scope $scope): string
    {
        $function = $scope->getFunction();
        $name = $scope->getFunctionName() ?? ($function === null ? 'function' : $function->getName());
        // Property hooks are named `$property::set` / `$property::get`.
        $name = str_contains($name, '::') ? $name : $name . '()';
        if (!$scope->isInClass()) {
            return $name;
        }
        $class = $scope->getClassReflection();

        return ($class->isAnonymous() ? 'class@anonymous' : $class->getDisplayName()) . '::' . $name;
    }

    public static function isMutable(ExtendedParameterReflection $parameter): bool
    {
        return MutabilityAttributes::has($parameter->getAttributes(), MutabilityAttributes::MUTABLE);
    }
}
