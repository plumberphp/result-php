<?php

declare(strict_types=1);

namespace Plumber\Result\Internal;

use Closure;
use Plumber\Result\Err;
use Plumber\Result\Exception\RollbackSignal;
use Plumber\Result\Exception\TransactionError;
use Plumber\Result\Result;
use Throwable;
use WeakMap;

/**
 * The state of one `rollback_on_err()` call. A helper may run the body more than once (a retry):
 * only the last attempt counts, unless the helper throws the signal of an earlier one.
 *
 * @internal
 *
 * @template A
 * @template T
 * @template E
 */
final class TransactionBody
{
    /** @var Result<T, E>|null */
    private ?Result $result = null;

    private ?Throwable $thrown = null;

    /** @var WeakMap<RollbackSignal, Err<E>> */
    private readonly WeakMap $errors;

    /**
     * @param Closure(A): Result<T, E> $body
     */
    public function __construct(
        private readonly Closure $body,
    ) {
        $this->errors = new WeakMap();
    }

    /**
     * @param callable(Closure(A=): null): mixed $run
     *
     * @return Result<T, E>
     */
    public function runWith(callable $run): Result
    {
        try {
            $run($this->attempt(...));
        } catch (RollbackSignal $signal) {
            return $this->errors[$signal] ?? throw $signal;
        }

        // The helper may have swallowed the body's exception: there is no result then either.
        return (
            $this->result ?? throw $this->thrown ?? new TransactionError(
                'rollback_on_err(): $run returned without calling its callback',
            )
        );
    }

    /**
     * Returns null, not void: `fn (Closure $run): mixed => $db->transaction($run)` passes it on.
     */
    private function attempt(mixed ...$args): null
    {
        $this->result = null;
        $this->thrown = null;

        try {
            $result = ($this->body)(...$args);
        } catch (Throwable $e) {
            throw $this->thrown = $e;
        }

        $this->result = $result;
        if ($result->isErr()) {
            $signal = new RollbackSignal();
            $this->errors[$signal] = $result;

            throw $signal;
        }

        return null;
    }
}
