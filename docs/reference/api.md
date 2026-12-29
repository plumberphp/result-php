---
description: 'Every function, method, class and exception of result-php, with the version that added it.'
---

# API reference

Namespace `Plumber\Result`. Import the functions with `use function Plumber\Result\{ok, err, …};`. *Since* is the version that added a name; see the [release history](./releases.md).

## Types

### `interface Result<T, E>` (sealed: `Ok | Err`)

Since 1.0. Implemented only by `Ok` and `Err`. Both are `final readonly` and immutable. A method that passes a result through unchanged returns the same instance. Extends `JsonSerializable`.

### `final readonly class Ok<T> implements Result<T, never>`

Since 1.0. `public mixed $value`.

### `final readonly class Err<E> implements Result<never, E>`

Since 1.0. `public mixed $error`.

### Narrowed return types

`Ok` and `Err` declare narrower native return types than the interface (PHP return types are covariant):

| Method | `Ok<T>` | `Err<E>` |
| --- | --- | --- |
| `map` | `Ok<U>` | `static` (itself) |
| `mapErr` | `static` | `Err<F>` |
| `andThen` | `Result<U, F>` | `static` |
| `ensure` | `Result<T, F>` | `static` |
| `orElse`, `catch` | `static` | `Result<U, F>` |
| `unwrap`, `expect` | `T` | `never` |
| `unwrapErr` | `never` | `E` |

So `ok(1)->map(fn ($n) => $n * 2)` is an `Ok<int>`, and code after `$err->unwrap()` is unreachable for the analyzers.

## Exceptions (`Plumber\Result\Exception`)

Everything the library throws implements the marker interface `ResultException` (`extends \Throwable`).

| Class | Extends | Thrown by | Kind | Since |
| --- | --- | --- | --- | --- |
| `ResultException` | `\Throwable` | | the marker interface: `catch (ResultException $e)` catches everything below | 1.0 |
| `UnwrapError` | `\Error` | `unwrap`, `expect`, `unwrapErr`, `assert_ok`, `assert_err` | defect. `public readonly mixed $cause` holds the unexpected error or value, and `getPrevious()` returns it when it's a `Throwable`. The message never contains the payload (it may hold user data), so log `$cause` when you need it | 1.0 |
| `GeneratorError` | `\Error` | `gen()` when the body yields anything but an `Err` (use `yield from $r->bind()`), or a generator resumed after an `Err` | defect | 1.0 |
| `TransactionError` | `\Error` | `rollback_on_err()` when the helper returns without calling its callback | defect | 2.2 |
| `RollbackSignal` | `\Exception` | `rollback_on_err()`, inside the transaction helper | internal: makes the helper roll back, and is caught again by the same call. You may see it in the helper's logs; don't throw or catch it | 2.2 |
| `InvalidArgumentException` | `\InvalidArgumentException` | `from_array()` on a malformed shape | untrusted input, so `try_catch()` catches it | 1.0 |

## Functions

| Signature | Description | Since |
| --- | --- | --- |
| `ok(T $value = null): Ok<T>` | Success. | 1.0 |
| `err(E $error): Err<E>` | Expected failure. | 1.0 |
| `try_catch(callable(): T $f, ?callable(Exception): E $onThrow = null): Result<T, E>` | `Ok($f())`, or `Err` of the caught `\Exception` (mapped by `$onThrow`). An `\Error` propagates. Without `$onThrow`, `E` is `Exception`. | 1.0 |
| `gen(callable(): Generator<int, Err<E>, mixed, Result<T, F>> $body): Result<T, E\|F>` | Do-notation with `yield from $r->bind()`. See [Generators](../guide/generators.md). | 1.0 |
| `all(iterable<K, Result<T, E>> $results): Result<array<K, T>, E>` | The first `Err`, or `Ok` of all values with their keys (`Result<list<T>, E>` for a list). Stops at the first `Err`. A generator that repeats a key keeps the last value for it. | 1.0 |
| `partition(iterable<K, Result<T, E>> $results): array{array<K, T>, array<K, E>}` | `[$values, $errors]`, both under the original keys. Reads every result, unlike `all()`. Accepts generators; one that repeats a key keeps the last value or error for it. | 1.1 |
| `rollback_on_err(callable(Closure): mixed $run, callable(A): Result<T, E> $body): Result<T, E>` | Runs `$body` in the transaction that `$run` starts. An `Ok` commits; an `Err` rolls back and is returned as the same instance. See [below](#rollback-on-err). | 2.2 |
| `assert_ok(Result<T, E> $r, string $message = 'Expected Ok, got Err'): void` | Throws `UnwrapError` unless `Ok`. Afterwards `$r` is `Ok<T>`. | 1.0 |
| `assert_err(Result<T, E> $r, string $message = 'Expected Err, got Ok'): void` | Throws `UnwrapError` unless `Err`. Afterwards `$r` is `Err<E>`. | 1.0 |
| `is_result_array(mixed $value): bool` | Shape check: `['ok' => true, 'value' => …]` or `['ok' => false, 'error' => …]`. A lone `['ok' => true]` or `['ok' => false]` passes too: result-ts writes that for an undefined payload. Afterwards `value` / `error` is an optional key for the analyzers. | 1.0 |
| `from_array(array{ok: true, value?: T}\|array{ok: false, error?: E} $array): Result<T, E>` | Rebuilds a result from `toArray()` or decoded JSON. The missing payload of a lone `ok` is read as `null`, and an array whose payload may be missing gives `Result<T\|null, E\|null>`. Throws `Exception\InvalidArgumentException` on a malformed shape. | 1.0 |

`ok`, `err`, `try_catch`, `gen`, `all`, `partition`, `rollback_on_err`, `is_result_array` and `from_array` are `#[\NoDiscard]`.

### `rollback_on_err()` {#rollback-on-err}

Transaction helpers commit unless their callback throws, so a returned `Err` would keep the writes made before it. `rollback_on_err()` turns that `Err` into a rollback:

```php
$result = rollback_on_err(
    fn ($run) => DB::transaction($run),
    fn () => transfer($from, $to),
);
```

- `$run` starts the transaction with the callback it gets. What the helper passes to that callback (Laravel and Doctrine pass the connection) reaches `$body`. Every argument arrives; the analyzers know the type of the first one.
- Any other exception propagates unchanged: one thrown by the body, a failed commit, a failed rollback.
- **Nested calls** are independent. An inner `Err` rolls back the inner transaction (a savepoint, if your helper uses them), and the outer body decides what to do with it.
- **Retries:** if the helper runs the callback again, the last attempt counts. An `Err` alone doesn't look like a deadlock to Laravel, so it isn't retried.
- **A helper that hides exceptions** still gives you the `Err`, or the exception the body threw.
- **A helper that wraps exceptions** throws its wrapper, and you don't get the `Err`. A failed `rollBack()` in a `finally` block looks exactly the same to PHP, and that must not be hidden. Unwrap it inside `$run` if your helper does this.
- **A helper must throw when it can't commit.** One that rolls back and only returns `false` after an `Ok` can't be told apart from a success.
- A helper that never calls its callback is a bug: `TransactionError`.

::: warning Doctrine closes the entity manager
`EntityManager::wrapInTransaction()` closes the entity manager when anything throws, and so on every `Err` too. Managed entities become detached, and you need a new entity manager afterwards. If an `Err` is an everyday outcome, use DBAL's `$connection->transactional()`, which only rolls back, or check before you open the transaction.
:::

## Methods of `Result<T, E>`

| Method | On `Ok` | On `Err` | Since |
| --- | --- | --- | --- |
| `isOk(): bool` (narrows to `Ok<T>`) | `true` | `false` | 1.0 |
| `isErr(): bool` (narrows to `Err<E>`) | `false` | `true` | 1.0 |
| `map(callable(T): U): Result<U, E>` | `Ok($f($value))` | itself | 1.0 |
| `mapErr(callable(E): F): Result<T, F>` | itself | `Err($f($error))` | 1.0 |
| `andThen(callable(T): Result<U, F>): Result<U, E\|F>` | `$f($value)` | itself | 1.0 |
| `ensure(callable(T): bool $predicate, callable(T): F $error): Result<T, E\|F>` | itself if `$predicate($value)`, else `Err($error($value))` | itself (neither callback runs) | 1.1 |
| `orElse(callable(E): Result<U, F>): Result<T\|U, F>` | itself | `$f($error)` | 1.0 |
| `catch(class-string<C>\|C&UnitEnum $type, callable(C): Result<U, F>): Result<T\|U, E\|F>` | itself | `$f($error)` if the error is an instance of the class / is the enum case, else itself | 1.0 |
| `inspect(callable(T): mixed): static` | calls `$f` (its return value is ignored), returns itself | itself | 1.0 |
| `inspectErr(callable(E): mixed): static` | itself | calls `$f`, returns itself | 1.0 |
| `match(callable(T): A $ok, callable(E): B $err): A\|B` | `$ok($value)` | `$err($error)` | 1.0 |
| `unwrap(): T` | value | throws `UnwrapError('Called unwrap() on Err')` | 1.0 |
| `expect(string $message): T` | value | throws `UnwrapError($message)` | 1.0 |
| `unwrapErr(): E` | throws `UnwrapError('Called unwrapErr() on Ok')` | error | 1.0 |
| `unwrapOr(U $default): T\|U` | value | `$default` | 1.0 |
| `unwrapOrElse(callable(E): U): T\|U` | value | `$f($error)` | 1.0 |
| `bind(): Generator<int, Err<E>, mixed, T>` | returns the value | yields itself | 1.0 |
| `toArray(): array` | `['ok' => true, 'value' => …]` | `['ok' => false, 'error' => …]` | 1.0 |
| `jsonSerialize(): array` | same as `toArray()` | same as `toArray()` | 1.0 |

`isOk`, `isErr`, `map`, `mapErr`, `andThen`, `ensure`, `orElse`, `catch`, `unwrapOr`, `toArray` and `jsonSerialize` are `#[\NoDiscard]`: cast to `(void)` to discard on purpose.

`catch()` does not narrow `E`: the result keeps the handled type, and a `$type` that can't occur in `E` is accepted (its handler never runs).

`toArray()` and `jsonSerialize()` keep the payload as is. A `Throwable` error encodes as `{}` and a pure enum makes `json_encode()` fail, so map such errors with `mapErr()` first.

## Laws

[`tests/LawsTest.php`](https://github.com/plumberphp/result-php/blob/main/tests/LawsTest.php) checks these on generated values (set `RESULT_LAWS_SEED` to replay a run):

- functor identity: `$r->map(fn ($x) => $x) == $r`
- functor composition: `$r->map($f)->map($g) == $r->map(fn ($x) => $g($f($x)))`
- monad left identity: `ok($a)->andThen($f) == $f($a)`
- monad right identity: `$r->andThen(ok(...)) == $r`
- associativity: `$r->andThen($f)->andThen($g) == $r->andThen(fn ($x) => $f($x)->andThen($g))`
- `orElse` mirrors `andThen` on the error side: `err($e)->orElse($f) == $f($e)`
- `ensure` with a passing predicate is identity: `$r->ensure(fn () => true, $f) === $r`
- `ensure` is a filtering `andThen`: `$r->ensure($p, $f) == $r->andThen(fn ($x) => $p($x) ? ok($x) : err($f($x)))`
- `mapErr` identity and composition, the same as `map` on the error side
- `catch` is an `orElse` filtered by type, and passes anything else through as the same instance
- `partition` agrees with `all`: `all($rs)` is `Ok` iff `partition($rs)[1] === []`, and then holds `partition($rs)[0]`; otherwise it holds the first error
