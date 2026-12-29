---
description: 'Messages from PHPStan, Mago and PHP that you may meet with result-php, each with a short fix.'
---

# Troubleshooting

Look up the message you see. Every message here was reproduced with PHPStan 2.4 (level max), Mago 1.65 and PHP 8.5.

## Access to an undefined property Result::$value

> PHPStan: `Access to an undefined property Plumber\Result\Result<App\User, App\Fail>::$value.` (`property.notFound`)
>
> Mago: `Property $value does not exist on interface Plumber\Result\Result.` (`non-existent-property`)

You read the value before checking which variant you have. Check first:

```php
$user = find_user($id);
if ($user->isErr()) {
    return $user;
}

echo $user->value->name;
```

If the message names `Err<…>::$value` instead, the branches are swapped: inside `if ($r->isErr())` there is only `$r->error`.

## Cannot access property on mixed, after `instanceof`

> PHPStan: `Cannot access property $name on mixed.` (`property.nonObject`)

`$r instanceof Ok` narrows to `Ok<mixed>`, so the value has lost its type. Use `$r->isOk()` or `$r->isErr()`. More in [Static analysis](./static-analysis.md).

## A separate line discards the return value

> PHPStan: `Call to method Plumber\Result\Result<int,App\Fail>::map() on a separate line discards return value.` (`method.resultDiscarded`)
>
> Mago: `The return value of 'map' must be used.` (`unused-method-call`)
>
> PHP: `Warning: The return value of method Plumber\Result\Ok::map() should either be used or intentionally ignored by casting it as (void)`

Nothing looks at the result, so a failure would be lost. Return it or handle it. For a side effect, use `inspect()` instead of `map()`. If you really mean to ignore it, write `(void) $r->map(…)`; PHPStan's error can't be suppressed with a comment.

## Does not specify its types: T, E

> PHPStan: `Function App\load() return type with generic interface Plumber\Result\Result does not specify its types: T, E` (`missingType.generics`)

PHP can't express generics natively. Put them in the docblock: `@return Result<User, NotFound>`.

## Should return `Result<User, never>` but returns `Result<User, Fail>`

> PHPStan: `Function App\load() should return Plumber\Result\Result<App\User, never> but returns Plumber\Result\Result<App\User, App\Fail>.` (`return.type`)
>
> Mago: `Invalid return type for function App\load` (`invalid-return-statement`)

There are two usual causes:

- **An undeclared error.** A step in the chain can fail in a way that the docblock doesn't mention. Add it to `E`.
- **`catch()` doesn't narrow `E`.** After you handled every case with `catch()`, the type still lists them. Finish with `match()` or `orElse()` where the type matters. More in [Errors](./errors.md).

## Mago: less specific than the declared return type, on `gen()`

> Mago: `Returned type Plumber\Result\Result<mixed, mixed> is less specific than the declared return type` (`less-specific-nested-return-statement`)

Mago doesn't infer what a generator closure yields. Annotate the closure; PHPStan doesn't need it:

```php
return gen(
    /** @return Generator<int, Err<Fail>, mixed, Ok<int>> */
    static function () use ($id): Generator {
        $user = yield from find_user($id)->bind();

        return ok(strlen($user->name));
    },
);
```

## Offset 'value' might not exist

> PHPStan: `Offset 'value' might not exist on array{ok: true, value?: mixed}.` (`offsetAccess.notFound`, from level 7)
>
> Mago: `Possibly undefined array key 'value'` (`possibly-undefined-string-array-index`)

Since 2.2, `is_result_array()` accepts `{"ok":true}`, which is how result-ts writes an undefined value. Let `from_array($data)` read the payload, or write `$data['value'] ?? null`.

## Unreachable statement

> PHPStan: `Unreachable statement - code above always terminates.` (`deadCode.unreachable`)
>
> Mago: `Unreachable code detected.` (`unevaluated-code`)

You called `unwrap()` or `expect()` on something that is always an `Err`, or `unwrapErr()` on an `Ok`. These calls can only throw there.

## Match expression does not handle remaining value

> PHPStan: `Match expression does not handle remaining value: App\Fail::Taken` (`match.unhandled`)
>
> Mago: `Non-exhaustive match expression` (`match-not-exhaustive`)

A new error case has no arm yet. That's the check working: add the arm rather than a `default`, which would hide the next one.

## At runtime

| Message | Cause |
| --- | --- |
| `UnwrapError: Called unwrap() on Err` | The error is in `$e->cause`. Handle the `Err`, or use `expect('why this cannot fail')`. |
| `GeneratorError: gen(): yield only through yield from $result->bind()` | The body has a plain `yield $x` or `yield $result`. Write `yield from $result->bind()`. |
| `Error: Cannot yield from finally in a force-closed generator` | A `finally` block in a `gen()` body yields. PHP forbids it on early exit; see [Generators](./generators.md#early-exit-and-cleanup). |
| `Error: Call to undefined method Plumber\Result\Ok::valid()` | The function given to `gen()` has no `yield`, so it isn't a generator. Call it directly. |
| `JsonException: Non-backed enums have no default serialization` | Map a pure enum first: `->mapErr(fn (Fail $e) => $e->name)`. |
| The JSON has `"error":{}` | The error is a `Throwable`, whose properties aren't public. Map it: `->mapErr(fn (Throwable $e) => $e->getMessage())`. |
| `TransactionError: rollback_on_err(): $run returned without calling its callback` | `$run` has to hand its argument to the transaction helper: `fn ($run) => DB::transaction($run)`. |
| `rollback_on_err(): the body returned an Err, so roll back` in a log | Not a failure. It's how [`rollback_on_err()`](../reference/api.md#rollback-on-err) makes the helper roll back. |
