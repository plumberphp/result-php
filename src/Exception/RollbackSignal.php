<?php

declare(strict_types=1);

namespace Plumber\Result\Exception;

use Exception;

/**
 * Thrown by `rollback_on_err()` inside a transaction helper, so that the helper rolls back, and
 * caught again by the same call. You may meet it in the helper's logs; don't throw or catch it.
 *
 * Neither a defect nor bad input, but still an `\Exception`: helpers that roll back in
 * `catch (\Exception $e)` would leave the transaction open on an `\Error`. The message is fixed,
 * because helpers such as Laravel's read it to decide whether to retry.
 *
 * @since 2.2
 *
 * @internal
 */
final class RollbackSignal extends Exception implements ResultException
{
    /**
     * @since 2.2
     */
    public function __construct()
    {
        parent::__construct('rollback_on_err(): the body returned an Err, so roll back');
    }
}
