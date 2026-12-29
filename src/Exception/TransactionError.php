<?php

declare(strict_types=1);

namespace Plumber\Result\Exception;

use Error;

/**
 * The transaction helper given to `rollback_on_err()` returned without calling its callback, so
 * there is no result to return. A defect, so an `\Error`.
 *
 * @since 2.2
 */
final class TransactionError extends Error implements ResultException {}
