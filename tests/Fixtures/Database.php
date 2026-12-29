<?php

declare(strict_types=1);

namespace Plumber\Result\Tests\Fixtures;

use Closure;
use PDO;
use Throwable;

/**
 * A transaction helper in the style of Laravel's `DB::transaction()`: commits unless the callback
 * throws, passes itself to the callback, and nests with savepoints.
 */
final class Database
{
    private readonly PDO $pdo;
    private int $depth = 0;

    public function __construct()
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->exec('CREATE TABLE log (line TEXT)');
    }

    /**
     * @template R
     *
     * @param Closure(self): R $callback
     *
     * @return R
     */
    public function transaction(Closure $callback): mixed
    {
        $savepoint = "level{$this->depth}";
        $this->depth === 0 ? $this->pdo->beginTransaction() : $this->pdo->exec("SAVEPOINT {$savepoint}");
        $this->depth++;

        try {
            $returned = $callback($this);
        } catch (Throwable $e) {
            $this->depth--;
            $this->depth === 0 ? $this->pdo->rollBack() : $this->pdo->exec("ROLLBACK TO {$savepoint}");

            throw $e;
        }

        $this->depth--;
        $this->depth === 0 ? $this->pdo->commit() : $this->pdo->exec("RELEASE {$savepoint}");

        return $returned;
    }

    public function write(string $line): void
    {
        $this->pdo->exec("INSERT INTO log VALUES ({$this->pdo->quote($line)})");
    }

    public function inTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }

    /**
     * @return array<array-key, mixed>
     */
    public function lines(): array
    {
        $rows = $this->pdo->query('SELECT line FROM log');

        return $rows === false ? [] : $rows->fetchAll(PDO::FETCH_COLUMN);
    }
}
