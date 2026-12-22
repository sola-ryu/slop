<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use Slop\App;
use Slop\Request;
use Slop\Response;

$app = new App();

// Load routes
require dirname(__DIR__) . '/routes/web.php';

// Run the app
$app->run(Request::fromGlobals());
