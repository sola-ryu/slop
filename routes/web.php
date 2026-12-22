<?php

declare(strict_types=1);

use Slop\Request;
use Slop\Response;

/** @var \Slop\App $app */

$app->get('/', function () use ($app) {
    return $app->view('home', [], 'layouts/main');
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
