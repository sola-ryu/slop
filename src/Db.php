<?php

declare(strict_types=1);

namespace Slop;

/**
 * Thin PDO wrapper: a fluent query builder for SELECTs, direct
 * insert/update/delete, and transactions. Not an ORM.
 *
 * Table and column names are spliced into SQL as written — pass only
 * developer-controlled strings. Values are always bound as prepared-statement
 * parameters.
 */
class Db
{
    public function __construct(private \PDO $pdo)
    {}

    /**
     * Connect and configure error + fetch modes.
     *
     * DSN examples: 'sqlite::memory:', 'sqlite:/path/to.db',
     * 'mysql:host=localhost;dbname=app', 'pgsql:host=localhost;dbname=app'.
     */
    public static function connect(string $dsn, string $user = '', string $pass = '', array $options = []): self
    {
        $pdo = new \PDO($dsn, $user, $pass, $options);
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);

        return new self($pdo);
    }

    public function pdo(): \PDO
    {
        return $this->pdo;
    }

    /** Start a query builder, e.g. $db->select('name')->from('users')->get(). */
    public function select(string ...$columns): QueryBuilder
    {
        return (new QueryBuilder($this))->select(...$columns);
    }

    /** Insert a row; returns the last insert id. */
    public function insert(string $table, array $data): int
    {
        $columns = implode(', ', array_keys($data));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));

        $stmt = $this->pdo->prepare("INSERT INTO {$table} ({$columns}) VALUES ({$placeholders})");
        $stmt->execute(array_values($data));

        return (int) $this->pdo->lastInsertId();
    }

    /** Update rows matching $where; returns the affected row count. */
    public function update(string $table, array $data, string $where, array $params = []): int
    {
        $set = implode(', ', array_map(
            static fn (string $column): string => "{$column} = ?",
            array_keys($data),
        ));

        $stmt = $this->pdo->prepare("UPDATE {$table} SET {$set} WHERE {$where}");
        $stmt->execute([...array_values($data), ...$params]);

        return $stmt->rowCount();
    }

    /** Delete rows matching $where; returns the affected row count. */
    public function delete(string $table, string $where, array $params = []): int
    {
        $stmt = $this->pdo->prepare("DELETE FROM {$table} WHERE {$where}");
        $stmt->execute($params);

        return $stmt->rowCount();
    }

    /**
     * Run $fn inside a transaction; roll back and rethrow on any exception.
     * No nesting — use savepoints by hand if you need them.
     */
    public function tx(callable $fn): mixed
    {
        $this->pdo->beginTransaction();

        try {
            $result = $fn($this);
            $this->pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
