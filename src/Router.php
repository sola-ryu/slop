<?php

declare(strict_types=1);

namespace Slop;

/**
 * Registry of routes. Exact (param-free) routes are kept in a per-method map
 * for O(1) lookup; parameterized routes are scanned in registration order.
 * Exact matches always win over parameterized ones, regardless of the order
 * they were registered in.
 */
class Router
{
    /** @var array<string, array<string, Route>> Exact routes, by METHOD then path. */
    private array $exact = [];

    /** @var Route[] Parameterized routes, in registration order. */
    private array $patterns = [];

    /**
     * @param string|string[] $methods HTTP method(s), e.g. 'GET' or ['GET', 'POST'].
     */
    public function add(string|array $methods, string $path, callable $handler): Route
    {
        $methods = array_map('strtoupper', (array) $methods);
        $route = new Route($methods, $this->normalize($path), $handler);

        if ($route->hasParams()) {
            $this->patterns[] = $route;
        } else {
            foreach ($methods as $method) {
                $this->exact[$method][$route->pattern] = $route;
            }
        }

        return $route;
    }

    /**
     * @return array{route: Route, params: array<string, string>}|null
     */
    public function match(string $method, string $path): ?array
    {
        $method = strtoupper($method);
        $path = $this->normalize($path);

        if (isset($this->exact[$method][$path])) {
            return ['route' => $this->exact[$method][$path], 'params' => []];
        }

        foreach ($this->patterns as $route) {
            if (!$route->allows($method)) {
                continue;
            }
            $params = $route->match($path);
            if ($params !== null) {
                return ['route' => $route, 'params' => $params];
            }
        }

        return null;
    }

    private function normalize(string $path): string
    {
        $path = '/' . trim($path, '/');
        return $path === '/' ? '/' : rtrim($path, '/');
    }
}
