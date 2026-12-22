<?php

declare(strict_types=1);

namespace Slop;

class Router
{
    /** @var array<string, array<string, callable>> */
    private array $routes = [];

    public function add(string $method, string $path, callable $handler): void
    {
        $method = strtoupper($method);
        $this->routes[$method][$this->normalize($path)] = $handler;
    }

    /**
     * @return array{handler: callable, params: array<string, string>}|null
     */
    public function match(string $method, string $path): ?array
    {
        $method = strtoupper($method);
        $path = $this->normalize($path);

        if (!isset($this->routes[$method])) {
            return null;
        }

        // Exact match first
        if (isset($this->routes[$method][$path])) {
            return [
                'handler' => $this->routes[$method][$path],
                'params' => [],
            ];
        }

        // Parameterized routes: /users/{id}
        foreach ($this->routes[$method] as $routePath => $handler) {
            $params = $this->matchParams($routePath, $path);
            if ($params !== null) {
                return [
                    'handler' => $handler,
                    'params' => $params,
                ];
            }
        }

        return null;
    }

    private function normalize(string $path): string
    {
        $path = '/' . trim($path, '/');
        return $path === '/' ? '/' : rtrim($path, '/');
    }

    /**
     * @return array<string, string>|null
     */
    private function matchParams(string $route, string $path): ?array
    {
        $routeParts = explode('/', trim($route, '/'));
        $pathParts = explode('/', trim($path, '/'));

        if (count($routeParts) !== count($pathParts)) {
            return null;
        }

        $params = [];

        foreach ($routeParts as $i => $part) {
            if (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)\}$/', $part, $m)) {
                $params[$m[1]] = $pathParts[$i];
            } elseif ($part !== $pathParts[$i]) {
                return null;
            }
        }

        return $params;
    }
}
