---
description: 'Testing functions that return a Result with PHPUnit: assertions, comparisons and transactions.'
---

# Testing results with PHPUnit

A function that returns a `Result` needs no `expectException()`: call it and look at what it returned.

```php
use function Plumber\Result\assert_ok;

public function testFindsAUser(): void
{
    $result = find_user(1);

    assert_ok($result);                              // Ok<User> from here on
    self::assertSame('Ada', $result->value->name);
}

public function testReportsAMissingUser(): void
{
    self::assertSame(Fail::Missing, find_user(0)->unwrapErr());
}
```

If the result is the wrong variant, `assert_ok()` and `unwrapErr()` throw an `UnwrapError`, and PHPUnit reports the test as an error. The unexpected value or error is in the exception's `$cause`.

`assert_ok()` isn't a PHPUnit assertion. A test with nothing else in it is reported as risky ("This test did not perform any assertions"), so also assert something about the value, or write `self::assertTrue($result->isOk())`.

## Compare the payload, not the results

Two results that hold the same value are different objects, and `assertEquals()` compares loosely:

```php
self::assertSame(ok(1), ok(1));         // fails: two instances
self::assertEquals(ok(0), ok('0'));     // passes, although the types differ
```

Compare the payload with `assertSame()`. To check the variant and the payload at once, compare the arrays:

```php
self::assertSame(ok(1)->toArray(), $result->toArray());
self::assertSame(['ok' => false, 'error' => Fail::Missing], $result->toArray());
```

An error class with data is a new object each time. Check its class and then its fields:

```php
$error = $result->unwrapErr();

self::assertInstanceOf(NotFound::class, $error);
self::assertSame(42, $error->id);
```

## Defects still throw

Bugs aren't part of the `Result`, so test them the usual way:

```php
public function testRejectsANegativeAmount(): void
{
    $this->expectException(InvalidArgumentException::class);

    withdraw(-1);
}
```

If `withdraw()` is marked `#[\NoDiscard]`, write `(void) withdraw(-1);`, or PHP warns about the discarded result.

## Transactions

[`rollback_on_err()`](../reference/api.md#rollback-on-err) takes any function that calls its callback, so a unit test needs no database:

```php
$result = rollback_on_err(static fn(Closure $run): mixed => $run(), static fn(): Result => transfer(500));

self::assertSame(Fail::NoFunds, $result->unwrapErr());
```

That checks the outcome, not the rollback. For the rollback, run the real helper against a database (in-memory SQLite is enough) and assert that the rows are unchanged.
