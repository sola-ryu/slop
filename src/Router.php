<?php

declare(strict_types=1);

namespace Slop;

/**
 * Registry of routes. Exact (param-free) routes live in a per-method map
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

    /** @var array<string, Route> Named routes, by name. */
    private array $named = [];

    /** @var Route[] All routes, in registration order. */
    private array $all = [];

    /**
     * @param string|string[] $methods HTTP method(s), e.g. 'GET' or ['GET', 'POST'].
     */
    public function add(string|array $methods, string $path, callable|array $handler, ?string $name = null): Route
    {
        $methods = array_map('strtoupper', (array) $methods);
        $route = new Route($methods, $this->normalize($path), $handler, $name);

        if ($route->hasParams()) {
            $this->patterns[] = $route;
        } else {
            foreach ($methods as $method) {
                $this->exact[$method][$route->pattern] = $route;
            }
        }

        if ($name !== null) {
            $this->named[$name] = $route;
        }

        $this->all[] = $route;

        return $route;
    }

    /** @return Route[] Registered routes, in registration order. */
    public function all(): array
    {
        return $this->all;
    }

    /**
     * @return array{route: Route, params: array<string, string>}|null
     */
    public function match(string $method, string $path): ?array
    {
        $method = strtoupper($method);
        $path = $this->normalize($path);

        // HEAD is a GET without a body; matching is identical.
        if ($method === 'HEAD') {
            $method = 'GET';
        }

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

    /**
     * The methods that have a route for this path — used for 405 responses.
     *
     * @return string[] Unique method names.
     */
    public function allowedMethods(string $path): array
    {
        $path = $this->normalize($path);
        $methods = [];

        foreach ($this->exact as $method => $routes) {
            if (isset($routes[$path])) {
                $methods[] = $method;
            }
        }

        foreach ($this->patterns as $route) {
            if ($route->match($path) !== null) {
                $methods = array_merge($methods, $route->methods);
            }
        }

        return array_values(array_unique($methods));
    }

    /**
     * Build a URL for a named route by substituting its {param} placeholders.
     * An array value joins with '/' into a {...} tail.
     *
     * @param array<string, string|int|array<string>> $params
     * @throws \InvalidArgumentException When the name is unknown or a param is missing.
     */
    public function url(string $name, array $params = []): string
    {
        $route = $this->named[$name] ?? null;
        if ($route === null) {
            throw new \InvalidArgumentException("Unknown route name: {$name}");
        }

        return preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*|\.\.\.)(?::[^}]+)?\}/',
            function (array $m) use ($name, &$params): string {
                $key = $m[1];
                if (!array_key_exists($key, $params)) {
                    throw new \InvalidArgumentException("Missing parameter '{$key}' for route '{$name}'");
                }
                $value = $params[$key];
                unset($params[$key]);
                return is_array($value) ? implode('/', $value) : (string) $value;
            },
            $route->pattern,
        );
    }

    private function normalize(string $path): string
    {
        $path = '/' . trim($path, '/');
        return $path === '/' ? '/' : rtrim($path, '/');
    }
}
