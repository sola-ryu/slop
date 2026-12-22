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
```

## Features

- Tiny core (4 classes)
- Method + path routing with `{params}`
- JSON / HTML / text responses
- Automatic JSON body parsing
- Zero dependencies

## Philosophy

1. Be small
2. Be readable
3. Be recursive
4. Embrace the slop

---

MIT License. Do whatever you want with the slop.
