<?php

declare(strict_types=1);

namespace Slop;

/**
 * A single registered route: the HTTP methods it answers, its normalized
 * path pattern, the handler to invoke, and an optional name for URL
 * generation. Pattern matching lives here so route features attach to the
 * route, not the router.
 */
class Route
{
    /**
     * @param string[]     $methods Uppercase HTTP methods, e.g. ['GET'].
     * @param string       $pattern Normalized path, e.g. '/users/{id}' or '/files/{...}'.
     * @param callable|array $handler Invoked as ($request, ...$params). The
     *                               [Class::class, 'method'] form is resolved
     *                               per request (see App::resolveHandler).
     * @param string|null  $name    Optional name for $app->url() generation.
     */
    public function __construct(
        public readonly array $methods,
        public readonly string $pattern,
        public readonly mixed $handler,
        public readonly ?string $name = null,
    ) {}

    /** @var callable[] Per-route middleware, applied after all global middleware. */
    public array $middleware = [];

    /** Append per-route middleware: fn (Request $request, Closure $next): Response. */
    public function addMiddleware(callable $middleware): self
    {
        $this->middleware[] = $middleware;
        return $this;
    }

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
     * Placeholders: {name} matches one segment, {name:regex} matches one
     * segment against a constraint, {...} as the final part matches one
     * or more remaining segments (the tail, under the '...' param).
     *
     * @return array<string, string>|null {param: value}, or null if no match.
     */
    public function match(string $path): ?array
    {
        $routeParts = explode('/', trim($this->pattern, '/'));
        $pathParts = explode('/', trim($path, '/'));

        if (end($routeParts) === '{...}') {
            $prefixCount = count($routeParts) - 1;
            if (count($pathParts) <= $prefixCount) {
                return null;
            }
            $params = $this->matchSegments($routeParts, $pathParts, $prefixCount);
            if ($params === null) {
                return null;
            }
            $params['...'] = implode('/', array_slice($pathParts, $prefixCount));
            return $params;
        }

        if (count($routeParts) !== count($pathParts)) {
            return null;
        }

        return $this->matchSegments($routeParts, $pathParts, count($routeParts));
    }

    /**
     * @param string[] $routeParts Route pattern segments.
     * @param string[] $pathParts  Request path segments.
     * @param int      $count      How many leading segments to compare.
     * @return array<string, string>|null
     */
    private function matchSegments(array $routeParts, array $pathParts, int $count): ?array
    {
        $params = [];

        for ($i = 0; $i < $count; $i++) {
            $part = $routeParts[$i];
            if (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)(?::([^}]+))?\}$/', $part, $m)) {
                $constraint = $m[2] ?? '[^/]+';
                // '~' delimiter: constraints commonly contain '/' (e.g. [^/]+).
                if (!preg_match('~^(' . $constraint . ')$~', $pathParts[$i])) {
                    return null;
                }
                $params[$m[1]] = $pathParts[$i];
            } elseif ($part !== $pathParts[$i]) {
                return null;
            }
        }

        return $params;
    }
}
