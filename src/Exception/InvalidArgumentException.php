<?php

declare(strict_types=1);

namespace Plumber\Result\Exception;

/**
 * `from_array()` got an array that is not `['ok' => true, 'value' => …]` or
 * `['ok' => false, 'error' => …]`. Untrusted input, so an `\Exception`: `try_catch()` turns it
 * into an `Err`.
 *
 * @since 1.0
 */
final class InvalidArgumentException extends \InvalidArgumentException implements ResultException {}
