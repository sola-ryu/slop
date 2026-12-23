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

    /** Load config files from a directory or a single file. */
    public function loadConfig(string $path): self
    {
        $this->config->load($path);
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
            $response = $this->renderException($e);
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
     * HttpExceptions render with their own status; anything else is a 500.
     * With config debug=true the 500 carries message, file and trace;
     * in production it stays generic.
     */
    private function renderException(\Throwable $e): Response
    {
        if ($e instanceof HttpException) {
            return Response::json(['error' => $e->getMessage(), 'slop' => true], $e->status());
        }

        $payload = [
            'error' => 'Internal Server Error',
            'slop' => true,
        ];

        if ($this->config->get('debug', false)) {
            $payload['message'] = $e->getMessage();
            $payload['exception'] = $e::class;
            $payload['file'] = $e->getFile() . ':' . $e->getLine();
            $payload['trace'] = $e->getTraceAsString();
        }

        return Response::json($payload, 500);
    }
}
