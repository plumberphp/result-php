---
description: 'Wrap throwing code, roll back transactions on an Err, combine results, and send them as JSON.'
---

# Interop: exceptions, JSON, collections

## Throwing code: `try_catch`

```php
use function Plumber\Result\try_catch;

$data = try_catch(static fn(): mixed => json_decode($text, flags: JSON_THROW_ON_ERROR));
// Result<mixed, Exception>

$data = try_catch(
    static fn(): mixed => json_decode($text, flags: JSON_THROW_ON_ERROR),
    static fn(Exception $e): ConfigError => $e instanceof JsonException ? ConfigError::InvalidJson : throw $e,
);
// Result<mixed, ConfigError>
```

Only `\Exception` is caught. An `\Error` always propagates. Rethrowing from `$onThrow` keeps unexpected exceptions as exceptions.

## Back to exceptions: `unwrap`, `expect`, `assert_ok`

At the boundary where a failure really is a bug (tests, bootstrapping, a CLI command), turn the result back into a throw:

```php
$config = parse_config($text)->expect('config.json must be valid');   // UnwrapError with $cause

assert_ok($result);       // throws unless Ok; afterwards $result is Ok<T> for the analyzers
echo $result->value;
```

`Exception\UnwrapError` extends `\Error`. Its `$cause` holds the error, or the value for `unwrapErr` and `assert_err`. When the cause is a `Throwable`, it's also `getPrevious()`.

## Collections: `all`

```php
use function Plumber\Result\all;

all([ok(1), ok(2)]);                 // Ok([1, 2])
all(['a' => ok(1), 'b' => ok(2)]);   // Ok(['a' => 1, 'b' => 2]): keys are kept
all([ok(1), err('x'), err('y')]);    // Err('x'): the first Err; reading stops there
```

`all()` accepts any iterable, including generators. It stops reading at the first `Err`.

When every failure matters (a form reporting all its invalid fields), `partition()` reads every result and splits them, keys kept on both sides:

```php
use function Plumber\Result\partition;

[$values, $errors] = partition(['a' => ok(1), 'b' => err('x'), 'c' => err('y')]);
// $values: ['a' => 1], $errors: ['b' => 'x', 'c' => 'y']
```

## Transactions: `rollback_on_err`

`DB::transaction()` and its relatives roll back when the callback throws. A returned `Err` isn't a throw, so they commit what was written before it. `rollback_on_err()` makes an `Err` roll back too, and hands you that `Err`:

```php
use function Plumber\Result\rollback_on_err;

// Laravel
$result = rollback_on_err(
    fn ($run) => DB::transaction($run, attempts: 3),
    fn () => transfer($from, $to),
);

// Doctrine DBAL: the connection reaches the body
$result = rollback_on_err(
    fn ($run) => $connection->transactional($run),
    fn (Connection $connection) => transfer($connection, $from, $to),
);
```

An exception still rolls back and propagates. Doctrine's `EntityManager::wrapInTransaction()` works as well, but it **closes the entity manager** on every `Err`. The [reference](../reference/api.md#rollback-on-err) covers this, nesting, retries and helpers that hide exceptions. If you use PDO directly, the [transaction recipe](../recipes/transaction.md) needs no helper.

## Arrays, JSON, queues, caches

`toArray()` gives the plain form, and `Result` implements `JsonSerializable` with the same shape:

```php
ok(8080)->toArray();                // ['ok' => true, 'value' => 8080]
json_encode(ok(['port' => 8080]));   // {"ok":true,"value":{"port":8080}}
json_encode(err('InvalidJson'));     // {"ok":false,"error":"InvalidJson"}
```

To rebuild one:

```php
use function Plumber\Result\{from_array, is_result_array};

$data = json_decode($payload, associative: true, flags: JSON_THROW_ON_ERROR);
if (is_result_array($data)) {        // shape check: ['ok' => true, 'value' => …] | ['ok' => false, 'error' => …]
    $result = from_array($data);
}
```

`from_array` validates the shape and throws `Plumber\Result\Exception\InvalidArgumentException` if it's wrong. That's an `\Exception`, so `try_catch(fn () => from_array($data))` turns it into an `Err`. `try_catch()` doesn't flatten, so that gives a `Result<Result<T, E>, Exception>`: flatten it with `->andThen(fn (Result $r): Result => $r)`. It doesn't check the payload's types. If the data is untrusted, validate it (for example with `andThen`).

JSON from [result-ts](https://result-ts.dev/) is accepted too. `JSON.stringify` drops an undefined payload, so `ok()` arrives as `{"ok":true}` and `err(undefined)` as `{"ok":false}`: `from_array` reads the missing payload as `null`. If any other key is present, a missing payload is malformed (`{"ok":true,"vlaue":1}`). That's why `value` and `error` are optional keys after `is_result_array($data)`: let `from_array` read them, or write `$data['value'] ?? null`.

Enum errors serialize as their value only when they are backed enums. Pure enums can't be JSON-encoded, so map the error first: `->mapErr(fn (ConfigError $e) => $e->name)`. The same goes for a `Throwable` error, which encodes as `{}`: `->mapErr(fn (Throwable $e) => $e->getMessage())`.
