---
description: 'How each part of result-ts maps to result-php, and how the two exchange JSON.'
---

# Coming from result-ts

The design rules are the same: expected failure → `Err`, defect → `throw`, and nothing catches by accident. The surface follows PHP's idioms.

| result-ts | result-php | Note |
| --- | --- | --- |
| `ok(v)`, `err(e)` | `ok($v)`, `err($e)` | namespaced functions |
| `r.ok` / `if (r.ok)` | `$r->isOk()` / `$r->isErr()` | narrows for PHPStan and Mago |
| `r.value`, `r.error` | `$r->value`, `$r->error` | after narrowing |
| `map`, `mapErr`, `andThen`, `orElse`, `inspect`, `inspectErr` | same | `#[\NoDiscard]` on transformations |
| `match({ ok, err })` | `match(ok: …, err: …)` | named arguments |
| `unwrap`, `expect`, `unwrapErr`, `unwrapOr`, `unwrapOrElse` | same | `Exception\UnwrapError extends \Error`, `$cause` |
| `Result.try(f, onThrow)` | `try_catch($f, $onThrow)` | `try` is reserved; catches `\Exception` only |
| `Result.gen(function* () { const x = yield* r })` | `gen(function () { $x = yield from $r->bind(); })` | `bind()`: see [Generators](./generators.md) |
| `Result.genAsync`, `fromAsync`, `ResultPromise` | n/a | PHP has no promises in core; use `gen()` inside your async runtime's fibers |
| `using` / `await using` | `finally` | runs on early exit |
| `{ type: 'NotFound' }` tags | enum cases, classes | the tag is the type |
| `catchTag('NotFound', f)` | `catch(NotFound::class, $f)`, `catch(Error::Case, $f)` | like a `catch` clause; the handled case is not removed from `E` |
| `matchTag(e, {...})` | native `match` | exhaustive for enums |
| `taggedBy('kind')` | n/a | it picks the property that holds the tag; here the type is the tag |
| `setMessages`, `defineMessages` | n/a | messages are plain English and always loaded; there's no bundle to keep small. Don't match on their text: use the class and `$cause` |
| `Result.all` | `all()` | keeps keys, accepts any iterable |
| `Result.assertOk` / `assertErr` | `assert_ok()` / `assert_err()` | `@phpstan-assert` |
| `toJSON` / `Result.fromJSON` / `isResultJSON` | `toArray()`, `json_encode` / `from_array` / `is_result_array` | same JSON in both directions, see [below](#json-between-the-two) |
| `Result.rollbackOnErr(run, body)` | `rollback_on_err($run, $body)` | the same rules, synchronous; a helper that wraps the exception isn't unwrapped in either |
| `wrap`, `wrapAsync` | n/a | write `fn (...$a) => try_catch(fn () => $f(...$a))` |
| `Symbol.for('result-ts.Result@1')` brand | n/a | `instanceof` already works across Composer installs |
| `OkOf<typeof f>` / `ErrOf<…>` | n/a | PHPStan has no type-level function inference |

## JSON between the two

A result written by one library can be read by the other:

| Written by | JSON | Read by the other as |
| --- | --- | --- |
| result-ts `ok(1)`, result-php `ok(1)` | `{"ok":true,"value":1}` | `ok(1)` |
| result-ts `ok()` | `{"ok":true}` | `ok(null)` |
| result-ts `err(undefined)` | `{"ok":false}` | `err(null)` |
| result-php `ok()` | `{"ok":true,"value":null}` | `ok(null)`, not `ok(undefined)` |

JavaScript drops `undefined` when it writes JSON, and PHP has only `null`. So an `undefined` that passes through PHP comes back as `null`. Both sides reject a missing payload when any other key is present. [`tests/Fixtures/result-json.json`](https://github.com/plumberphp/result-php/blob/main/tests/Fixtures/result-json.json) holds the samples.
