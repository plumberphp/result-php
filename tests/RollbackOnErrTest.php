<?php

declare(strict_types=1);

namespace Plumber\Result\Tests;

use Closure;
use Exception;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\TestCase;
use Plumber\Result\Err;
use Plumber\Result\Exception\ResultException;
use Plumber\Result\Exception\RollbackSignal;
use Plumber\Result\Exception\TransactionError;
use Plumber\Result\Internal\TransactionBody;
use Plumber\Result\Ok;
use Plumber\Result\Result;
use Plumber\Result\Tests\Fixtures\Database;
use RuntimeException;
use Throwable;

use function Plumber\Result\err;
use function Plumber\Result\ok;
use function Plumber\Result\rollback_on_err;

#[CoversFunction('Plumber\Result\rollback_on_err')]
#[CoversClass(TransactionBody::class)]
#[CoversClass(RollbackSignal::class)]
#[CoversClass(Ok::class)]
#[CoversClass(Err::class)]
final class RollbackOnErrTest extends TestCase
{
    use AssertsResults;

    public function testAnOkCommitsAndIsReturnedAsTheSameInstance(): void
    {
        $db = new Database();
        $ok = ok(1);

        $result = rollback_on_err($db->transaction(...), static function (Database $db) use ($ok): Result {
            $db->write('kept');

            return $ok;
        });

        static::assertSame($ok, $result);
        static::assertSame(['kept'], $db->lines());
    }

    public function testAnErrRollsBackAndIsReturnedAsTheSameInstance(): void
    {
        $db = new Database();
        $err = err('no funds');

        $result = rollback_on_err($db->transaction(...), static function (Database $db) use ($err): Result {
            $db->write('undone');

            return $err;
        });

        static::assertSame($err, $result);
        static::assertSame([], $db->lines());
        static::assertFalse($db->inTransaction());
    }

    public function testAnExceptionRollsBackAndPropagatesUnchanged(): void
    {
        $db = new Database();
        $bug = new LogicException('bug');

        $thrown = self::thrown(static fn(): Result => rollback_on_err(
            $db->transaction(...),
            static function (Database $db) use ($bug): Result {
                $db->write('undone');

                return $db->inTransaction() ? throw $bug : ok(1);
            },
        ));

        static::assertSame($bug, $thrown);
        static::assertSame([], $db->lines());
    }

    public function testEveryArgumentOfTheHelperReachesTheBody(): void
    {
        $arguments = ['tx', 'two', 'three' => 3];
        $seen = [];
        $result = rollback_on_err(static function (callable $run) use ($arguments): void {
            $run(...$arguments);
        }, static function (mixed ...$args) use (&$seen): Result {
            $seen = $args;

            return ok();
        });

        static::assertTrue($result->isOk());
        static::assertSame($arguments, $seen);
    }

    /** Doctrine's documentation rolls back in `catch (\Exception $e)`: an `\Error` would skip that. */
    public function testAHelperThatCatchesOnlyExceptionRollsBack(): void
    {
        $signal = null;
        $result = rollback_on_err(
            static function (Closure $run) use (&$signal): void {
                try {
                    $run();
                } catch (Exception $e) {
                    $signal = $e;

                    throw $e;
                }
            },
            static fn(): Result => err('deadlock detected'),
        );

        static::assertSameResult(err('deadlock detected'), $result);
        static::assertInstanceOf(RollbackSignal::class, $signal);
        static::assertInstanceOf(ResultException::class, $signal);
        // Laravel retries when the message looks like a deadlock, so the error stays out of it.
        static::assertSame('rollback_on_err(): the body returned an Err, so roll back', $signal->getMessage());
        static::assertNull($signal->getPrevious());
    }

    public function testANestedErrRollsBackOnlyTheInnerPart(): void
    {
        $db = new Database();

        $result = rollback_on_err($db->transaction(...), static function (Database $db): Result {
            $db->write('outer');

            return rollback_on_err($db->transaction(...), static function (Database $db): Result {
                $db->write('inner');

                return err('inner failed');
            })->orElse(static fn(string $error): Result => ok("recovered: {$error}"));
        });

        static::assertSameResult(ok('recovered: inner failed'), $result);
        static::assertSame(['outer'], $db->lines());
    }

    public function testANestedErrThatTheOuterBodyReturnsRollsEverythingBack(): void
    {
        $db = new Database();
        $err = err('inner failed');

        $result = rollback_on_err($db->transaction(...), static function (Database $db) use ($err): Result {
            $db->write('outer');

            return rollback_on_err($db->transaction(...), static fn(): Result => $err);
        });

        static::assertSame($err, $result);
        static::assertSame([], $db->lines());
    }

    public function testAHelperThatNeverCallsItsCallbackIsADefect(): void
    {
        $thrown = self::thrown(static fn(): Result => rollback_on_err(
            static fn(Closure $_run): null => null,
            static fn(): Result => ok(1),
        ));

        static::assertInstanceOf(TransactionError::class, $thrown);
        static::assertInstanceOf(ResultException::class, $thrown);
        static::assertSame('rollback_on_err(): $run returned without calling its callback', $thrown->getMessage());
    }

    public function testTheLastAttemptOfARetryCounts(): void
    {
        $retryOnce = static function (Closure $run): void {
            try {
                $run();
            } catch (Exception) {
                $run();
            }
        };

        static::assertSameResult(ok('second'), rollback_on_err($retryOnce, self::attempts(err('first'), ok('second'))));
        static::assertSameResult(
            err('second'),
            rollback_on_err($retryOnce, self::attempts(err('first'), err('second'))),
        );
    }

    /** The commit of the second attempt failed, so its Ok must not be reported. */
    public function testRethrowingTheSignalOfAnEarlierAttemptReturnsItsErr(): void
    {
        $result = rollback_on_err(
            static function (Closure $run): void {
                try {
                    $run();
                } catch (Exception $first) {
                    $run();

                    throw $first;
                }
            },
            self::attempts(err('first'), ok('second')),
        );

        static::assertSameResult(err('first'), $result);
    }

    public function testAHelperThatSwallowsTheSignalStillGivesTheErr(): void
    {
        $result = rollback_on_err(self::swallow(...), static fn(): Result => err('no'));

        static::assertSameResult(err('no'), $result);
    }

    public function testAHelperThatSwallowsAnExceptionOfTheBodyDoesNotHideIt(): void
    {
        $bug = new LogicException('bug');
        $attempts = 0;

        $thrown = self::thrown(static fn(): Result => rollback_on_err(
            static function (Closure $run): void {
                self::swallow($run);
                self::swallow($run);
            },
            // The Ok of the first attempt is stale once the second one throws.
            static function () use (&$attempts, $bug): Result {
                return ++$attempts === 1 ? ok('stale') : throw $bug;
            },
        ));

        static::assertSame($bug, $thrown);
    }

    public function testAnExceptionOfAnEarlierAttemptIsForgotten(): void
    {
        $attempts = 0;
        $result = rollback_on_err(static function (Closure $run): void {
            self::swallow($run);
            $run();
        }, static function () use (&$attempts): Result {
            return ++$attempts === 1 ? throw new LogicException('lost connection') : ok('second');
        });

        static::assertSameResult(ok('second'), $result);
    }

    /** A failed rollBack() in a `finally` has the signal as its previous exception, just like a wrapper. */
    public function testAnExceptionThatReplacesTheSignalPropagates(): void
    {
        $failed = new RuntimeException('rollBack() failed');
        $thrown = self::thrown(static fn(): Result => rollback_on_err(
            static function (Closure $run) use ($failed): void {
                try {
                    $run();
                } finally {
                    self::raise($failed);
                }
            },
            static fn(): Result => err('no'),
        ));

        static::assertSame($failed, $thrown);
        static::assertInstanceOf(RollbackSignal::class, $thrown->getPrevious());
    }

    public function testAFailedCommitPropagates(): void
    {
        $failed = new RuntimeException('commit() failed');
        $thrown = self::thrown(static fn(): Result => rollback_on_err(
            static function (Closure $run) use ($failed): void {
                $run();

                throw $failed;
            },
            static fn(): Result => ok(1),
        ));

        static::assertSame($failed, $thrown);
    }

    public function testASignalThatIsNotFromThisCallPropagates(): void
    {
        $foreign = new RollbackSignal();
        $thrown = self::thrown(static fn(): Result => rollback_on_err(
            static function (Closure $run) use ($foreign): void {
                $run();

                throw $foreign;
            },
            static fn(): Result => ok(1),
        ));

        static::assertSame($foreign, $thrown);
    }

    /**
     * A body that returns `$first` on its first call and `$second` afterwards.
     *
     * @param Result<string, string> $first
     * @param Result<string, string> $second
     *
     * @return Closure(): Result<string, string>
     */
    private static function attempts(Result $first, Result $second): Closure
    {
        $calls = 0;

        return static function () use (&$calls, $first, $second): Result {
            return ++$calls === 1 ? $first : $second;
        };
    }

    /**
     * @param Closure(): void $run
     */
    private static function swallow(Closure $run): void
    {
        try {
            $run();
        } catch (Throwable) { // @mago-expect lint:no-empty-catch-clause a helper that hides failures
        }
    }

    private static function raise(Throwable $e): never
    {
        throw $e;
    }

    /**
     * @param callable(): mixed $f
     */
    private static function thrown(callable $f): Throwable
    {
        try {
            $f();
        } catch (Throwable $e) {
            return $e;
        }

        static::fail('Expected an exception');
    }
}
