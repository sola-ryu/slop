<?php

declare(strict_types=1);

namespace Slop;

/**
 * Minimal service registry — the Hive replacement. Factories are lazy and
 * memoized; instances are eager. No auto-wiring: services are registered
 * by name, explicitly.
 */
class Container
{
    /** @var array<string, callable> */
    private array $factories = [];

    /** @var array<string, mixed> */
    private array $instances = [];

    /**
     * Register a lazy factory. It receives the container and is called at
     * most once; the result is memoized.
     */
    public function set(string $name, callable $factory): self
    {
        $this->factories[$name] = $factory;
        return $this;
    }

    /** Register a ready-made value. */
    public function instance(string $name, mixed $value): self
    {
        $this->instances[$name] = $value;
        return $this;
    }

    public function get(string $name, mixed $default = null): mixed
    {
        if (array_key_exists($name, $this->instances)) {
            return $this->instances[$name];
        }

        if (isset($this->factories[$name])) {
            return $this->instances[$name] = ($this->factories[$name])($this);
        }

        return $default;
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->instances) || isset($this->factories[$name]);
    }
}
