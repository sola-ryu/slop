# SLOP

**S**lop **L**ayer **O**f **P**HP

A delightfully simple recursive microframework.

> "It's not a framework. It's a layer of slop."

## Requirements

- PHP 8.1+

## Quick Start

```bash
composer install
cp .env.example .env   # optional: per-deployment values (gitignored)
composer serve
# → http://localhost:8000

php public/index.php routes   # list registered routes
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

// Views: templates in views/, optional layout, e() escapes output
$app->setViewPath(__DIR__ . '/../views');

$app->get('/', fn () => $app->view('home', ['name' => 'World'], 'layouts/main'));

// views/home.php:
// <p>Hello, <?= e($name) ?>!</p>

// Data: thin PDO layer, register what your app needs
$app->container()->set('db', fn ($c) => \Slop\Db::connect($c->get('config')->get('db.dsn')));

$db = $app->container()->get('db');
$users = $db->select('name')->from('users')->where('active = ?', 1)->orderBy('name')->get();

$feed = $db->select('users.name', 'posts.title')
    ->from('users')
    ->join('posts', 'posts.user_id = users.id')
    ->get();

$db->insert('users', ['name' => 'alan']);
$db->tx(function ($db) {
    $db->insert('logs', ['msg' => 'a']);
    $db->update('users', ['seen' => 1], 'id = ?', [5]);
});

// Cache: array (default) or files
$app->container()->set('cache', fn () => new \Slop\FileCache(__DIR__ . '/../storage/cache'));
$app->container()->get('cache')->remember('users', 300, fn () => $db->select()->from('users')->get());

// Validation: rule strings, clean error bags
$errors = $app->validate($request, ['email' => 'required|email', 'age' => 'int|min:18']);
if ($errors !== []) {
    return Response::json(['errors' => $errors], 422);
}

// Middleware toolkit
$app->addMiddleware(\Slop\Middleware::basicAuth('alan', 'secret'));
$app->addMiddleware(\Slop\Middleware::sessionGuard($app->container()->get('session')));
$app->addMiddleware(\Slop\Middleware::cors(['https://app.example']));

// Cookies and redirects
return Response::redirect('/dashboard')
    ->withCookie('sid', $sessionId, ['httponly' => true, 'samesite' => 'Lax', 'max-age' => 3600]);
```

## Features

- Tiny core (16 classes)
- Method + path routing with `{params}`, `{param:\d+}` constraints, and `{...}` wildcard tails
- Route groups with shared prefixes, named routes + `$app->url()` generation
- Middleware: global (`$app->addMiddleware`) and per-route (`$route->addMiddleware`)
- Controllers: `[UserController::class, 'index']` handlers, container-injected when needed
- Service container (`$app->container()`) with lazy factories
- Sessions with flash messages, started lazily
- Native PHP views with layouts, partials, and `e()` escaping
- Thin PDO layer: fluent SELECT builder with joins, insert/update/delete, transactions (sqlite/mysql/pgsql)
- Cache: in-memory or file-backed, TTLs, `remember()`
- Request validation: rule strings (`required|email|min:18`) with error bags
- Middleware toolkit: basic auth, session guard, CORS
- Cookies (`Set-Cookie` with options), redirects, flash messages
- JSON / HTML / text responses
- Automatic JSON body parsing; file uploads, cookies, raw body, `_method` override
- Config loading (PHP / JSON / INI / `.env`) with dot-notation access
- `HttpException` mapping + debug mode: HTML exception page for browsers,
  JSON details for APIs; production 500s stay generic
- 405 with `Allow` header, HEAD handled as bodyless GET
- Route listing CLI: `php public/index.php routes`
- Zero runtime dependencies

## Philosophy

1. Be small
2. Be readable
3. Be recursive
4. Embrace the slop

---

MIT License. Do whatever you want with the slop.
