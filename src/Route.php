<?php

declare(strict_types=1);

namespace Slop;

/**
 * A single registered route: the HTTP methods it answers, its normalized
 * path pattern, and the handler to invoke. Pattern matching lives here so
 * Phase 1 additions (constraints, named routes) attach to the route, not
 * the router.
 */
class Route
{
    /**
     * @param string[]                $methods Uppercase HTTP methods, e.g. ['GET'].
     * @param string                  $pattern Normalized path, e.g. '/users/{id}'.
     * @param callable                $handler Invoked as ($request, ...$params).
     */
    public function __construct(
        public readonly array $methods,
        public readonly string $pattern,
        public readonly mixed $handler,
    ) {}

    public function allows(string $method): bool
    {
        return in_array(strtoupper($method), $this->methods, true);
    }

    public function hasParams(): bool
    {
        return str_contains($this->pattern, '{');
    }

    /**
     * Match an already-normalized path against this route's pattern.
     *
     * @param string $path Normalized request path.
     * @return array<string, string>|null {param: value}, or null if no match.
     */
    public function match(string $path): ?array
    {
        $routeParts = explode('/', trim($this->pattern, '/'));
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
