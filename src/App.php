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
        foreach (['GET', 'POST', 'PUT', 'DELETE', 'PATCH'] as $method) {
            $this->router->add($method, $path, $handler);
        }
        return $this;
    }

    public function run(Request $request): void
    {
        $route = $this->router->match($request->method(), $request->path());

        if ($route === null) {
            Response::json(['error' => 'Not Found', 'slop' => true], 404)->send();
            return;
        }

        try {
            $result = ($route['handler'])($request, ...$route['params']);

            if ($result instanceof Response) {
                $result->send();
            } elseif (is_array($result) || is_object($result)) {
                Response::json($result)->send();
            } elseif (is_string($result)) {
                Response::html($result)->send();
            } else {
                Response::html((string) $result)->send();
            }
        } catch (\Throwable $e) {
            Response::json([
                'error' => 'Internal Server Error',
                'message' => $e->getMessage(),
                'slop' => true,
            ], 500)->send();
        }
    }
}
