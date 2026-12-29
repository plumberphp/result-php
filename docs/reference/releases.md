---
description: 'What each version of result-php added and changed, and what to check when you upgrade.'
---

# Release history

What each version changed for users of the library. Documentation changes and the full notes are on [GitHub Releases](https://github.com/plumberphp/result-php/releases). What a major, minor and patch may change is in [Compatibility](./compatibility.md#versioning).

```sh
composer show plumberphp/result-php     # the version you have
composer update plumberphp/result-php
```

## At a glance

| Added | Since |
| --- | --- |
| [`rollback_on_err()`](./api.md#rollback-on-err), `TransactionError`, `RollbackSignal` | 2.2 |
| [Agent skill](../guide/agent-skill.md) in the Composer package | 1.1 |
| `ensure()`, `partition()` | 1.1 |
| Everything else in the [API](./api.md) | 1.0 |

## 2.2.0 (2026-12-29)

- **`rollback_on_err()`** lets an `Err` roll back a transaction helper that commits unless something throws, such as Laravel's `DB::transaction()`.
- **JSON written by [result-ts](https://result-ts.dev/) for an undefined payload is accepted.** `is_result_array()` returns `true` for a lone `['ok' => true]` or `['ok' => false]`, and `from_array()` reads the missing payload as `null`. What `toArray()` and `json_encode()` write is the same as before.
- Tested on PHP 8.6.
- The Composer archive no longer contains the repository's `.claude/` folder.

**When you upgrade:** after `is_result_array($data)`, `value` and `error` are now optional keys for the analyzers. If you read `$data['value']` yourself, PHPStan (from level 7) and Mago report a possibly missing key, and they're right. Use `from_array($data)`, or `$data['value'] ?? null`. See [Troubleshooting](../guide/troubleshooting.md#offset-value-might-not-exist).

## 2.1.0 (2026-12-10)

- `all()` on a list is a `Result<list<T>, E>` for the analyzers, no longer an `array<int, T>`. An empty input to `all()` or `partition()` resolves to `never` instead of an unknown type.
- `isOk()`, `isErr()`, `unwrapOr()`, `toArray()`, `jsonSerialize()` and `is_result_array()` are `#[\NoDiscard]`.

**When you upgrade:** a call to one of those whose result you ignore is now a runtime warning and an analysis error. It did nothing before either; delete it.

## 2.0.0 (2026-12-10)

- The package moved from `nandordudas/result-php` to `plumberphp/result-php`, and the namespace from `NandorDudas\Result` to `Plumber\Result`. Nothing else changed.

**When you upgrade:**

```sh
composer remove nandordudas/result-php
composer require plumberphp/result-php
```

Then replace `NandorDudas\Result` with `Plumber\Result` in your code.

## 1.1.0 (2026-12-08)

- `Result::ensure()` turns a value that fails a check into an `Err`.
- `partition()` splits results into values and errors.
- The package ships an agent skill.

## 1.0.0 (2026-12-06)

First release.
