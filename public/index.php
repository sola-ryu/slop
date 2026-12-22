<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use Slop\App;
use Slop\Request;
use Slop\Response;

$app = new App();

// Load config (config/app.php etc.)
$app->loadConfig(dirname(__DIR__) . '/config');

// Templates live in views/
$app->setViewPath(dirname(__DIR__) . '/views');

// Load routes
require dirname(__DIR__) . '/routes/web.php';

// Run the app
$app->run(Request::fromGlobals());
