<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use Slop\App;
use Slop\Request;
use Slop\Response;

$app = new App();

// Load config (config/app.php etc.)
$app->loadConfig(dirname(__DIR__) . '/config');

// .env overrides config when present (never committed)
$envPath = dirname(__DIR__) . '/.env';
if (is_file($envPath)) {
    $app->loadEnv($envPath);
}

// Templates live in views/
$app->setViewPath(dirname(__DIR__) . '/views');

// Load routes
require dirname(__DIR__) . '/routes/web.php';

// CLI: list registered routes (php public/index.php routes)
if (($argv[1] ?? '') === 'routes') {
    foreach ($app->routes() as $route) {
        printf("%-30s %-32s %s\n", implode('|', $route->methods), $route->pattern, $route->name ?? '');
    }
    exit(0);
}

// Run the app
$app->run(Request::fromGlobals());
