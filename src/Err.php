<?php

declare(strict_types=1);

namespace Plumber\Result;

use Generator;
use NoDiscard;
use Override;
use Plumber\Result\Exception\GeneratorError;
use Plumber\Result\Exception\UnwrapError;
use UnitEnum;

/**
 * Expected failure: holds the error. Create one with `err($error)` or `new Err($error)`.
 *
 * The error is usually an enum case or a small readonly class; it does not have to be a `Throwable`.
 *
 * @since 1.0
 *
 * @template-covariant E
 *
 * @implements Result<never, E>
 */
final readonly class Err implements Result
{
    /**
     * @since 1.0
     *
     * @param E $error
     */
    public function __construct(
        public mixed $error,
    ) {}

    /**
     * @since 1.0
     *
     * @return false
     */
    #[Override]
    #[NoDiscard]
    public function isOk(): bool
    {
        return false;
    }

    /**
     * @since 1.0
     *
     * @return true
     */
    #[Override]
    #[NoDiscard]
    public function isErr(): bool
    {
        return true;
    }

    /**
     * @since 1.0
     */
    #[Override]
    #[NoDiscard]
    public function map(callable $f): static
    {
        return $this;
    }

    /**
     * @since 1.0
     *
     * @template F
     *
     * @param callable(E): F $f
     *
     * @return Err<F>
     */
    #[Override]
    #[NoDiscard]
    public function mapErr(callable $f): self
    {
        return new self($f($this->error));
    }

    /**
     * @since 1.0
     */
    #[Override]
    #[NoDiscard]
    public function andThen(callable $f): static
    {
        return $this;
    }

    /**
     * @since 1.1
     */
    #[Override]
    #[NoDiscard]
    public function ensure(callable $predicate, callable $error): static
    {
        return $this;
    }

    /**
     * @since 1.0
     *
     * @template U
     * @template F
     *
     * @param callable(E): Result<U, F> $f
     *
     * @return Result<U, F>
     */
    #[Override]
    #[NoDiscard]
    public function orElse(callable $f): Result
    {
        return $f($this->error);
    }

    /**
     * @since 1.0
     */
    #[Override]
    #[NoDiscard]
    public function catch(string|UnitEnum $type, callable $f): Result
    {
        if ($type instanceof UnitEnum) {
            return $this->error === $type ? $f($type) : $this;
        }

        if (!$this->error instanceof $type) {
            return $this;
        }

        // Mago narrows `E instanceof class-string<C>` to never here; PHPStan infers C.
        // @mago-expect analysis:docblock-type-contradiction
        return $f($this->error);
    }

    /**
     * @since 1.0
     */
    #[Override]
    public function inspect(callable $f): static
    {
        return $this;
    }

    /**
     * @since 1.0
     *
     * @param callable(E): mixed $f
     */
    #[Override]
    public function inspectErr(callable $f): static
    {
        $f($this->error);

        return $this;
    }

    /**
     * @since 1.0
     *
     * @template B
     *
     * @param callable(E): B $err
     *
     * @return B
     */
    #[Override]
    public function match(callable $ok, callable $err): mixed
    {
        return $err($this->error);
    }

    /**
     * @since 1.0
     *
     * @throws UnwrapError always: an `Err` has no value.
     */
    #[Override]
    public function unwrap(): never
    {
        throw new UnwrapError('Called unwrap() on Err', $this->error);
    }

    /**
     * @since 1.0
     *
     * @throws UnwrapError always, with `$message`.
     */
    #[Override]
    public function expect(string $message): never
    {
        throw new UnwrapError($message, $this->error);
    }

    /**
     * @since 1.0
     *
     * @return E
     */
    #[Override]
    public function unwrapErr(): mixed
    {
        return $this->error;
    }

    /**
     * @since 1.0
     *
     * @template U
     *
     * @param U $default
     *
     * @return U
     */
    #[Override]
    #[NoDiscard]
    public function unwrapOr(mixed $default): mixed
    {
        return $default;
    }

    /**
     * @since 1.0
     *
     * @template U
     *
     * @param callable(E): U $f
     *
     * @return U
     */
    #[Override]
    public function unwrapOrElse(callable $f): mixed
    {
        return $f($this->error);
    }

    /**
     * Hands this `Err` to `gen()`, which stops and destroys the generator. Resuming it is a defect.
     *
     * @since 1.0
     *
     * @return Generator<int, Err<E>, mixed, never>
     */
    #[Override]
    public function bind(): Generator
    {
        yield $this;

        throw new GeneratorError('A generator was resumed after it yielded an Err');
    }

    /**
     * @since 1.0
     *
     * @return array{ok: false, error: E}
     */
    #[Override]
    #[NoDiscard]
    public function toArray(): array
    {
        return ['ok' => false, 'error' => $this->error];
    }

    /**
     * @since 1.0
     *
     * @return array{ok: false, error: E}
     */
    #[Override]
    #[NoDiscard]
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
