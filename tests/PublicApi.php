<?php

declare(strict_types=1);

namespace Plumber\Result\Tests;

use PHPUnit\Framework\AssertionFailedError;
use ReflectionClass;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The public API as src/ defines it: names with the version of their `@since` tag.
 */
final class PublicApi
{
    private const string SRC = __DIR__ . '/../src';

    /**
     * @return array<string, string>
     */
    public static function functions(): array
    {
        $functions = [];
        foreach (get_defined_functions()['user'] as $name) {
            $function = new ReflectionFunction($name);
            if (realpath((string) $function->getFileName()) === realpath(self::SRC . '/functions.php')) {
                $functions[$function->getShortName()] = self::since($function);
            }
        }

        return $functions;
    }

    /**
     * Public methods that `$class` declares itself.
     *
     * @param class-string $class
     *
     * @return array<string, string>
     */
    public static function methods(string $class): array
    {
        $methods = [];
        foreach (new ReflectionClass($class)->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() !== $class) {
                continue;
            }

            $methods[$method->getName()] = self::since($method);
        }

        return $methods;
    }

    /**
     * Public properties that `$class` declares itself.
     *
     * @param class-string $class
     *
     * @return list<string>
     */
    public static function properties(string $class): array
    {
        $own = array_filter(
            new ReflectionClass($class)->getProperties(ReflectionProperty::IS_PUBLIC),
            static fn(ReflectionProperty $property): bool => $property->getDeclaringClass()->getName() === $class,
        );

        return array_values(array_map(static fn(ReflectionProperty $property): string => $property->getName(), $own));
    }

    /**
     * The classes and interfaces of one namespace: `src/*.php` or `src/Exception/*.php`.
     * The pattern skips functions.php, which autoloading as a class would load twice.
     *
     * @return array<class-string, string>
     */
    public static function classes(string $subNamespace = ''): array
    {
        $classes = [];
        foreach ((array) glob(self::SRC . "/{$subNamespace}/[A-Z]*.php") as $file) {
            $name =
                rtrim("Plumber\\Result\\{$subNamespace}", characters: '\\')
                . '\\'
                . basename((string) $file, suffix: '.php');
            if (class_exists($name) || interface_exists($name)) {
                $classes[$name] = self::since(new ReflectionClass($name));
            }
        }

        return $classes;
    }

    /**
     * @return list<string>
     */
    public static function namespaces(): array
    {
        return array_map(
            static fn(string|false $directory): string => basename((string) $directory),
            (array) glob(self::SRC . '/*', GLOB_ONLYDIR),
        );
    }

    /**
     * @param ReflectionClass<object>|ReflectionFunction|ReflectionMethod $symbol
     */
    private static function since(ReflectionClass|ReflectionFunction|ReflectionMethod $symbol): string
    {
        $match = [];
        if (preg_match('/^\s*\*\s*@since (\d+\.\d+)$/m', (string) $symbol->getDocComment(), $match) !== 1) {
            throw new AssertionFailedError("{$symbol->getName()} has no `@since X.Y`");
        }

        return $match[1];
    }
}
