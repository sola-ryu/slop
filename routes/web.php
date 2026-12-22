<?php

declare(strict_types=1);

use Slop\Request;
use Slop\Response;

/** @var \Slop\App $app */

$app->get('/', function (Request $request) {
    return Response::html(<<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SLOP</title>
    <style>
        body {
            font-family: system-ui, -apple-system, sans-serif;
            max-width: 640px;
            margin: 4rem auto;
            padding: 0 1.5rem;
            line-height: 1.6;
            color: #1a1a1a;
            background: #fafafa;
        }
        h1 { font-size: 2.5rem; margin-bottom: 0.25rem; }
        .tagline { color: #666; font-size: 1.1rem; margin-bottom: 2rem; }
        code { background: #eee; padding: 0.15em 0.4em; border-radius: 4px; font-size: 0.9em; }
        a { color: #0066cc; }
        .footer { margin-top: 3rem; font-size: 0.85rem; color: #888; }
    </style>
</head>
<body>
    <h1>SLOP</h1>
    <p class="tagline">Slop Layer Of PHP</p>
    <p>A delightfully simple recursive microframework.</p>
    <p>Try the <a href="/hello">/hello</a> route or <a href="/hello/World">/hello/{name}</a>.</p>
    <p class="footer">Built with pure PHP. No bloat. Just slop.</p>
</body>
</html>
HTML);
});

$app->get('/hello', function (Request $request) {
    return [
        'message' => 'Hello from SLOP',
        'framework' => 'Slop Layer Of PHP',
        'recursive' => true,
    ];
});

$app->get('/hello/{name}', function (Request $request, string $name) {
    return Response::json([
        'message' => "Hello, {$name}!",
        'slop' => true,
    ]);
});

$app->post('/echo', function (Request $request) {
    return [
        'you_sent' => $request->input(),
        'query' => $request->query(),
    ];
});
