<?php

declare(strict_types=1);

namespace Plumber\Result\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Plumber\Result\Err;
use Plumber\Result\Ok;
use Plumber\Result\Result;

/**
 * docs/reference/api.md lists the whole public API, with the version of each `@since` tag. The code
 * is read from src/, so a new function, class or method fails here until it is documented.
 */
#[CoversNothing]
final class ApiReferenceTest extends TestCase
{
    public function testEveryFunctionIsListedWithItsVersion(): void
    {
        static::assertEquals(PublicApi::functions(), self::table('## Functions'));
    }

    public function testEveryMethodIsListedWithItsVersion(): void
    {
        static::assertEquals(PublicApi::methods(Result::class), self::table('## Methods of `Result<T, E>`'));
    }

    public function testOkAndErrHaveTheMethodsAndVersionsOfResult(): void
    {
        $methods = ['__construct' => '1.0', ...PublicApi::methods(Result::class)];

        static::assertEquals($methods, PublicApi::methods(Ok::class));
        static::assertEquals($methods, PublicApi::methods(Err::class));
    }

    public function testEveryTypeIsListedWithItsVersion(): void
    {
        $types = [];
        preg_match_all('/^### `[^`]*?(?:interface|class) (\w+)<.*\n\nSince (\d+\.\d+)\./m', self::reference(), $types);

        static::assertEquals(self::shortNames(PublicApi::classes()), array_combine($types[1], $types[2]));
    }

    public function testEveryExceptionIsListedWithItsVersion(): void
    {
        $exceptions = PublicApi::classes('Exception');

        static::assertEquals(self::shortNames($exceptions), self::table('## Exceptions'));
        foreach ($exceptions as $class => $since) {
            // An exception has no methods of its own but the constructor, as old as the class.
            static::assertContains(PublicApi::methods($class), [[], ['__construct' => $since]], $class);
        }
    }

    public function testEveryPublicPropertyIsListed(): void
    {
        foreach ([...PublicApi::classes(), ...PublicApi::classes('Exception')] as $class => $_since) {
            foreach (PublicApi::properties($class) as $property) {
                static::assertMatchesRegularExpression(
                    "/`public (readonly )?mixed \\\${$property}`/",
                    self::reference(),
                    "{$class}::\${$property}",
                );
            }
        }
    }

    public function testNoOtherNamespaceIsPublic(): void
    {
        static::assertSame(['Exception', 'Internal'], PublicApi::namespaces());
    }

    /**
     * @param array<class-string, string> $classes
     *
     * @return array<string, string>
     */
    private static function shortNames(array $classes): array
    {
        $names = array_map(static fn(string $class): string => substr(
            (string) strrchr($class, needle: '\\'),
            offset: 1,
        ), array_keys($classes));

        return array_combine($names, $classes);
    }

    /**
     * The rows of the first table after `$heading`: the name each row starts with, and its last cell.
     *
     * @return array<string, string>
     */
    private static function table(string $heading): array
    {
        $section = explode("\n## ", explode("\n{$heading}", self::reference(), limit: 2)[1] ?? '', limit: 2)[0];
        $rows = [];
        preg_match_all('/^\| `(\w+)[(`].*\| (\d+\.\d+) \|$/m', $section, $rows);

        return array_combine($rows[1], $rows[2]);
    }

    private static function reference(): string
    {
        return (string) file_get_contents(__DIR__ . '/../docs/reference/api.md');
    }
}
