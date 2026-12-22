<?php

declare(strict_types=1);

namespace Slop;

/**
 * In-memory cache with optional TTLs. FileCache extends it with on-disk
 * storage. Values may be anything serialize() handles.
 */
class Cache
{
    /** @var array<string, array{value: mixed, expires: int|null}> */
    private array $items = [];

    public function get(string $key, mixed $default = null): mixed
    {
        $item = $this->items[$key] ?? null;

        if ($item === null) {
            return $default;
        }

        if ($item['expires'] !== null && $item['expires'] < time()) {
            unset($this->items[$key]);
            return $default;
        }

        return $item['value'];
    }

    public function set(string $key, mixed $value, ?int $ttl = null): self
    {
        $this->items[$key] = [
            'value' => $value,
            'expires' => $ttl === null ? null : time() + $ttl,
        ];

        return $this;
    }

    /** True when the key exists and hasn't expired. Null values count. */
    public function has(string $key): bool
    {
        $missing = new \stdClass();

        return $this->get($key, $missing) !== $missing;
    }

    public function delete(string $key): self
    {
        unset($this->items[$key]);

        return $this;
    }

    /** Get the key, or compute it, store it, and return it. */
    public function remember(string $key, int $ttl, callable $fn): mixed
    {
        if ($this->has($key)) {
            return $this->get($key);
        }

        $value = $fn();
        $this->set($key, $value, $ttl);

        return $value;
    }
}
