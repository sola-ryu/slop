<?php

declare(strict_types=1);

namespace Slop;

class App
{
    private Router $router;

    public function __construct()
    {
        $this->router = new Router();
    }

    public function get(string $path, callable $handler): self
    {
        $this->router->add('GET', $path, $handler);
        return $this;
    }

    public function post(string $path, callable $handler): self
    {
        $this->router->add('POST', $path, $handler);
        return $this;
    }

    public function put(string $path, callable $handler): self
    {
        $this->router->add('PUT', $path, $handler);
        return $this;
    }

    public function delete(string $path, callable $handler): self
    {
        $this->router->add('DELETE', $path, $handler);
        return $this;
    }

    public function any(string $path, callable $handler): self
    {
        $this->router->add(['GET', 'POST', 'PUT', 'DELETE', 'PATCH'], $path, $handler);
        return $this;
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
            return Response::json(['error' => 'Not Found', 'slop' => true], 404);
        }

        try {
            $result = ($match['route']->handler)($request, ...$match['params']);
            return $this->toResponse($result);
        } catch (\Throwable $e) {
            return $this->renderException($e);
        }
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
