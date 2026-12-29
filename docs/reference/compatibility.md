---
description: 'Supported PHP and analyzer versions, and what counts as a breaking change.'
---

# Compatibility

## PHP

| Version | Support |
| --- | --- |
| 8.5 | ✓ CI runs every check on Linux and Windows |
| 8.6 | ✓ CI runs every check on Linux |
| below 8.5 | ✗ `#[\NoDiscard]` and the `(void)` cast need 8.5 |

There are no runtime dependencies and no required extensions. The tests, benchmarks and static analysis need development packages, which Composer doesn't install for you.

## Static analysis

The types are checked with PHPStan 2.4 or newer at level max, and with Mago 1.65. Older versions may work, but nothing tests them. [Static analysis](../guide/static-analysis.md) lists what each of them understands.

## Versioning

result-php follows [semantic versioning](https://semver.org). The public API is what the [API reference](./api.md) lists. Everything marked `@internal`, the `Plumber\Result\Internal` namespace included, can change in any release.

| Change | Release |
| --- | --- |
| a function, class or method removed or renamed | major |
| a parameter that accepts less, natively or in its PHPDoc type; a return type that promises less | major |
| a higher minimum PHP version | major |
| something thrown that wasn't before, or another exception class | major |
| another shape from `toArray()` or `json_encode()` | major |
| a new function, class or method; an optional parameter | minor |
| a parameter that accepts more; a more precise return type | minor |
| `#[\NoDiscard]` on something whose only effect is its return value | minor |
| a fix, documentation, another message text of an exception | patch |

`Result` is sealed. A new method on it is a minor change, because only `Ok` and `Err` may implement it.

### Types count too

The PHPDoc types are part of the API, because a changed type can turn your analysis red. The rules above apply to them, with one exception: **a type that was wrong is fixed in a minor or patch release**, even if the fix makes the analyzers report more. Such a fix points at code that could already fail at runtime. The [release history](./releases.md) names each one and says what to check.

These are not breaking changes:

- a new version of PHPStan or Mago that reports more on the same types
- another wording or identifier of an analyzer's message
- a more precise type that makes a check of yours redundant ("always true")
