<?php

declare(strict_types=1);

namespace Slop;

class App
{
    private Router $router;
    private string $prefix = '';

    public function __construct()
    {
        $this->router = new Router();
    }

    public function get(string $path, callable $handler, ?string $name = null): Route
    {
        return $this->router->add('GET', $this->prefix . $path, $handler, $name);
    }

    public function post(string $path, callable $handler, ?string $name = null): Route
    {
        return $this->router->add('POST', $this->prefix . $path, $handler, $name);
    }

    public function put(string $path, callable $handler, ?string $name = null): Route
    {
        return $this->router->add('PUT', $this->prefix . $path, $handler, $name);
    }

    public function delete(string $path, callable $handler, ?string $name = null): Route
    {
        return $this->router->add('DELETE', $this->prefix . $path, $handler, $name);
    }

    public function any(string $path, callable $handler, ?string $name = null): Route
    {
        return $this->router->add(['GET', 'POST', 'PUT', 'DELETE', 'PATCH'], $this->prefix . $path, $handler, $name);
    }

    /**
     * Register routes under a shared path prefix. The callback receives the
     * app; groups may nest.
     */
    public function group(string $prefix, callable $routes): self
    {
        $outer = $this->prefix;
        $this->prefix = $outer . $prefix;
        $routes($this);
        $this->prefix = $outer;
        return $this;
    }

    /**
     * Build a URL for a named route, e.g. $app->url('user.show', ['id' => 5]).
     *
     * @param array<string, string|int|array<string>> $params
     */
    public function url(string $name, array $params = []): string
    {
        return $this->router->url($name, $params);
    }

    public function run(Request $request): void
    {
        $this->dispatch($request)->send();
    }

    /**
     * Match and invoke a route, converting the result into a Response.
     * The seam tests and future middleware hook into.
     */
    public function dispatch(Request $request): Response
    {
        $match = $this->router->match($request->method(), $request->path());

        if ($match === null) {
            $allowed = $this->router->allowedMethods($request->path());
            if ($allowed !== []) {
                return Response::json(['error' => 'Method Not Allowed', 'slop' => true], 405)
                    ->withHeader('Allow', implode(', ', $allowed));
            }
            return Response::json(['error' => 'Not Found', 'slop' => true], 404);
        }

        try {
            // Params are positional; array_values keeps the wildcard '...' key
            // from becoming a named argument.
            $result = ($match['route']->handler)($request, ...array_values($match['params']));
            $response = $this->toResponse($result);
        } catch (\Throwable $e) {
            $response = $this->renderException($e);
        }

        // HEAD responses carry headers only, never a body.
        if ($request->method() === 'HEAD') {
            $response = $response->withoutBody();
        }

        return $response;
    }

    /**
     * Convert a handler's return value into a Response. Seam for Phase 3
     * (views): a View result will join the branches here.
     */
    private function toResponse(mixed $result): Response
    {
        if ($result instanceof Response) {
            return $result;
        }
        if (is_array($result) || is_object($result)) {
            return Response::json($result);
        }
        return Response::html((string) $result);
    }

    /**
     * Seam for Phase 1 (configurable error handling / debug mode): right
     * now every exception is an opaque JSON 500.
     */
    private function renderException(\Throwable $e): Response
    {
        return Response::json([
            'error' => 'Internal Server Error',
            'message' => $e->getMessage(),
            'slop' => true,
        ], 500);
    }
}
