# SLOP

**S**lop **L**ayer **O**f **P**HP

A delightfully simple recursive microframework.

> "It's not a framework. It's a layer of slop."

## Requirements

- PHP 8.1+

## Quick Start

```bash
composer install
composer serve
# → http://localhost:8000
```

## Usage

```php
// routes/web.php

$app->get('/', function () {
    return 'Hello, SLOP';
});

$app->get('/users/{id}', function ($request, string $id) {
    return ['id' => $id];
});

$app->post('/submit', function ($request) {
    return ['received' => $request->input()];
});

// Middleware: global or per-route
$app->addMiddleware(function ($request, $next) {
    $response = $next($request);
    return $response->withHeader('X-Powered-By', 'slop');
});

$app->get('/admin', $handler)->addMiddleware($authMiddleware);

// Controllers: fresh instance per request; constructor gets the container
// when it has required parameters
$app->get('/users', [UserController::class, 'index']);

// Services
$app->container()->set('db', fn ($c) => new Db($c->get('config')->get('db.dsn')));

// Views: templates in views/, optional layout, e() escapes output
$app->setViewPath(__DIR__ . '/../views');

$app->get('/', fn () => $app->view('home', ['name' => 'World'], 'layouts/main'));

// views/home.php:
// <p>Hello, <?= e($name) ?>!</p>
```

## Features

- Tiny core (10 classes)
- Method + path routing with `{params}`, `{param:\d+}` constraints, and `{...}` wildcard tails
- Route groups with shared prefixes, named routes + `$app->url()` generation
- Middleware: global (`$app->addMiddleware`) and per-route (`$route->addMiddleware`)
- Controllers: `[UserController::class, 'index']` handlers, container-injected when needed
- Service container (`$app->container()`) with lazy factories
- Sessions with flash messages, started lazily
- Native PHP views with layouts, partials, and `e()` escaping
- JSON / HTML / text responses
- Automatic JSON body parsing; file uploads, cookies, raw body, `_method` override
- Config loading (PHP / JSON / INI) with dot-notation access
- `HttpException` mapping + debug mode (generic 500s in production)
- 405 with `Allow` header, HEAD handled as bodyless GET
- Zero runtime dependencies

## Philosophy

1. Be small
2. Be readable
3. Be recursive
4. Embrace the slop

---

MIT License. Do whatever you want with the slop.
