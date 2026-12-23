<?php

declare(strict_types=1);

namespace Slop;

class App
{
    private Router $router;
    private Config $config;
    private ?Container $container = null;
    private ?string $viewPath = null;

    /** @var callable[] Global middleware, in add order (first = outermost). */
    private array $middleware = [];

    private string $prefix = '';

    public function __construct()
    {
        $this->router = new Router();
        $this->config = new Config();
    }

    public function get(string $path, callable|array $handler, ?string $name = null): Route
    {
        return $this->router->add('GET', $this->prefix . $path, $handler, $name);
    }

    public function post(string $path, callable|array $handler, ?string $name = null): Route
    {
        return $this->router->add('POST', $this->prefix . $path, $handler, $name);
    }

    public function put(string $path, callable|array $handler, ?string $name = null): Route
    {
        return $this->router->add('PUT', $this->prefix . $path, $handler, $name);
    }

    public function delete(string $path, callable|array $handler, ?string $name = null): Route
    {
        return $this->router->add('DELETE', $this->prefix . $path, $handler, $name);
    }

    public function any(string $path, callable|array $handler, ?string $name = null): Route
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

    /** @return Route[] Registered routes, in registration order. */
    public function routes(): array
    {
        return $this->router->all();
    }

    /** Load config files from a directory or a single file. */
    public function loadConfig(string $path): self
    {
        $this->config->load($path);
        return $this;
    }

    /** Load a dotenv file; its keys override anything loaded before. */
    public function loadEnv(string $path): self
    {
        $this->config->loadEnv($path);
        return $this;
    }

    public function config(): Config
    {
        return $this->config;
    }

    /**
     * Validate request data (query + body) against rules like
     * ['email' => 'required|email']. Returns a field => message error bag;
     * empty when valid.
     *
     * @param array<string, string> $rules
     * @return array<string, string>
     */
    public function validate(Request $request, array $rules): array
    {
        return Validator::validate($request->all(), $rules);
    }

    /**
     * The service registry. Seeded with 'app', 'config' and a lazy
     * 'session'; register your own services here.
     */
    public function container(): Container
    {
        if ($this->container === null) {
            $this->container = new Container();
            $this->container
                ->instance('app', $this)
                ->instance('config', $this->config)
                ->set('session', fn () => new Session());
        }
        return $this->container;
    }

    /**
     * Register global middleware: fn (Request $request, Closure $next): Response.
     * First added runs outermost. Runs for every request, including 404s.
     */
    public function addMiddleware(callable $middleware): self
    {
        $this->middleware[] = $middleware;
        return $this;
    }

    /** Set the directory templates are rendered from. */
    public function setViewPath(string $path): self
    {
        $this->viewPath = rtrim($path, '/');
        return $this;
    }

    /**
     * Build a lazy View result. Handlers return it; toResponse() renders it.
     *
     * @param array<string, mixed> $data
     */
    public function view(string $template, array $data = [], ?string $layout = null): View
    {
        if ($this->viewPath === null) {
            throw new \RuntimeException('View path not set — call $app->setViewPath() first');
        }

        return new View($this->viewPath, $template, $data, $layout);
    }

    public function run(Request $request): void
    {
        $this->dispatch($request)->send();
    }

    /**
     * Match and dispatch a request through the middleware pipeline.
     * The seam tests and middleware hook into.
     */
    public function dispatch(Request $request): Response
    {
        $match = $this->router->match($request->method(), $request->path());

        $layers = $this->middleware;
        if ($match !== null) {
            foreach ($match['route']->middleware as $middleware) {
                $layers[] = $middleware;
            }
        }

        $core = $match === null
            ? fn (Request $r): Response => $this->notFound($r)
            : fn (Request $r): Response => $this->invokeRoute($match, $r);

        try {
            $response = $this->pipeline($layers, $core)($request);
        } catch (\Throwable $e) {
            $response = $this->renderException($e, $request);
        }

        // HEAD responses carry headers only, never a body.
        if ($request->method() === 'HEAD') {
            $response = $response->withoutBody();
        }

        return $response;
    }

    private function notFound(Request $request): Response
    {
        $allowed = $this->router->allowedMethods($request->path());
        if ($allowed !== []) {
            return Response::json(['error' => 'Method Not Allowed', 'slop' => true], 405)
                ->withHeader('Allow', implode(', ', $allowed));
        }
        return Response::json(['error' => 'Not Found', 'slop' => true], 404);
    }

    private function invokeRoute(array $match, Request $request): Response
    {
        $handler = $this->resolveHandler($match['route']->handler);

        // Params are positional; array_values keeps the wildcard '...' key
        // from becoming a named argument.
        $result = $handler($request, ...array_values($match['params']));
        return $this->toResponse($result);
    }

    /**
     * Resolve a handler to a callable. The [Class::class, 'method'] form
     * builds a fresh controller per request; if its constructor takes
     * required parameters, the container is passed as the single argument.
     */
    private function resolveHandler(mixed $handler): callable
    {
        if (is_array($handler) && is_string($handler[0]) && class_exists($handler[0])) {
            [$class, $method] = $handler;
            return fn (...$args) => $this->makeController($class)->$method(...$args);
        }
        return $handler;
    }

    private function makeController(string $class): object
    {
        $constructor = (new \ReflectionClass($class))->getConstructor();

        if ($constructor !== null && $constructor->getNumberOfRequiredParameters() > 0) {
            return new $class($this->container());
        }
        return new $class();
    }

    /**
     * Onion composition: first layer added is outermost. Each layer is
     * fn (Request $request, Closure $next): Response; $next returns a Response.
     *
     * @param callable[] $layers
     */
    private function pipeline(array $layers, callable $core): callable
    {
        return array_reduce(
            array_reverse($layers),
            fn (callable $next, callable $layer): \Closure => fn (Request $request): Response => $layer($request, $next),
            $core,
        );
    }

    /**
     * Convert a handler's return value into a Response.
     */
    private function toResponse(mixed $result): Response
    {
        if ($result instanceof Response) {
            return $result;
        }
        if ($result instanceof View) {
            return Response::html($result->render());
        }
        if (is_array($result) || is_object($result)) {
            return Response::json($result);
        }
        return Response::html((string) $result);
    }

    /**
     * HttpExceptions render with their own status. Everything else is a 500:
     * generic in production; with config debug=true it carries message, file
     * and trace — as an HTML page for browsers (Accept: text/html) and as
     * JSON otherwise.
     */
    private function renderException(\Throwable $e, Request $request): Response
    {
        if ($e instanceof HttpException) {
            return Response::json(['error' => $e->getMessage(), 'slop' => true], $e->status());
        }

        if (!$this->config->get('debug', false)) {
            return Response::json(['error' => 'Internal Server Error', 'slop' => true], 500);
        }

        if (str_contains((string) $request->header('Accept', ''), 'text/html')) {
            return Response::html($this->debugPage($e, $request), 500);
        }

        return Response::json([
            'error' => 'Internal Server Error',
            'message' => $e->getMessage(),
            'exception' => $e::class,
            'file' => $e->getFile() . ':' . $e->getLine(),
            'trace' => $e->getTraceAsString(),
            'slop' => true,
        ], 500);
    }

    private function debugPage(\Throwable $e, Request $request): string
    {
        $class = e($e::class);
        $message = e($e->getMessage());
        $where = e($e->getFile() . ':' . $e->getLine());
        $trace = e($e->getTraceAsString());
        $method = e($request->method());
        $path = e($request->path());

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>SLOP debug: {$class}</title>
<style>
    body { font-family: system-ui, sans-serif; max-width: 900px; margin: 2rem auto; padding: 0 1rem; color: #1a1a1a; background: #fafafa; }
    h1 { color: #b00020; font-size: 1.4rem; }
    h2 { font-size: 1.1rem; margin-top: 1.5rem; }
    .meta { color: #666; }
    pre { background: #fff; border: 1px solid #ddd; border-radius: 6px; padding: 1rem; overflow-x: auto; font-size: 0.85rem; white-space: pre-wrap; }
    code { background: #eee; padding: 0.1em 0.3em; border-radius: 4px; }
</style>
</head>
<body>
<h1>{$class}</h1>
<p class="meta">{$method} {$path} — thrown at <code>{$where}</code></p>
<h2>Message</h2>
<pre>{$message}</pre>
<h2>Trace</h2>
<pre>{$trace}</pre>
</body>
</html>
HTML;
    }
}
