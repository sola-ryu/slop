<?php

declare(strict_types=1);

namespace Slop;

/**
 * Fluent SELECT builder. Conditions and ORDER BY are raw SQL supplied by
 * the developer; values are bound as parameters. Builders are effectively
 * single-use: first() and count() clone before mutating.
 */
class QueryBuilder
{
    /** @var string[] */
    private array $columns = ['*'];

    private ?string $table = null;

    /** @var array<int, array{0: string, 1: array<int, mixed>}> */
    private array $wheres = [];

    /** @var array<int, array{0: string, 1: string, 2: bool}> joins: table, ON condition, is-left. */
    private array $joins = [];

    private ?string $order = null;
    private ?int $limit = null;
    private ?int $offset = null;

    public function __construct(private Db $db)
    {}

    public function select(string ...$columns): self
    {
        if ($columns !== []) {
            $this->columns = $columns;
        }
        return $this;
    }

    public function from(string $table): self
    {
        $this->table = $table;
        return $this;
    }

    /** INNER JOIN. $on is a raw condition, e.g. 'posts.user_id = users.id'. */
    public function join(string $table, string $on): self
    {
        $this->joins[] = [$table, $on, false];
        return $this;
    }

    /** LEFT JOIN. $on is a raw condition, e.g. 'posts.user_id = users.id'. */
    public function leftJoin(string $table, string $on): self
    {
        $this->joins[] = [$table, $on, true];
        return $this;
    }

    /** AND-joined condition with bound values, e.g. where('id = ?', 5). */
    public function where(string $condition, mixed ...$params): self
    {
        $this->wheres[] = [$condition, $params];
        return $this;
    }

    /** Raw ORDER BY expression, e.g. 'age DESC'. */
    public function orderBy(string $expression): self
    {
        $this->order = $expression;
        return $this;
    }

    public function limit(int $limit): self
    {
        $this->limit = $limit;
        return $this;
    }

    public function offset(int $offset): self
    {
        $this->offset = $offset;
        return $this;
    }

    /** @return array<int, array<string, mixed>> */
    public function get(): array
    {
        if ($this->table === null) {
            throw new \RuntimeException('QueryBuilder: call from() before get()');
        }

        $stmt = $this->db->pdo()->prepare($this->sql());
        $stmt->execute($this->params());

        return $stmt->fetchAll();
    }

    /** First row, or null. Does not mutate this builder. */
    public function first(): ?array
    {
        $clone = clone $this;
        $clone->limit = 1;

        return $clone->get()[0] ?? null;
    }

    /** Row count under the same conditions. Does not mutate this builder. */
    public function count(): int
    {
        $clone = clone $this;
        $clone->columns = ['COUNT(*)'];
        $clone->order = null;
        $clone->limit = null;
        $clone->offset = null;

        $row = $clone->get()[0] ?? [];

        return (int) reset($row);
    }

    private function sql(): string
    {
        $sql = 'SELECT ' . implode(', ', $this->columns) . ' FROM ' . $this->table;

        foreach ($this->joins as [$table, $on, $isLeft]) {
            $sql .= ($isLeft ? ' LEFT JOIN ' : ' INNER JOIN ') . $table . ' ON ' . $on;
        }

        if ($this->wheres !== []) {
            $sql .= ' WHERE ' . implode(' AND ', array_map(
                static fn (array $where): string => $where[0],
                $this->wheres,
            ));
        }
        if ($this->order !== null) {
            $sql .= ' ORDER BY ' . $this->order;
        }
        if ($this->limit !== null) {
            $sql .= ' LIMIT ' . $this->limit;
        }
        if ($this->offset !== null) {
            $sql .= ' OFFSET ' . $this->offset;
        }

        return $sql;
    }

    /** @return array<int, mixed> */
    private function params(): array
    {
        $params = [];

        foreach ($this->wheres as [, $whereParams]) {
            foreach ($whereParams as $param) {
                $params[] = $param;
            }
        }

        return $params;
    }
}
