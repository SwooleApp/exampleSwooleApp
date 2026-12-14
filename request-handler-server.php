<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

use App\Http\JsonApiKernel;
use Sidalex\SwooleApp\Application;

// A request handler takes every request instead of the router and the controllers.
// Use it to plug in a PSR-15 stack or another framework while keeping the SwooleApp
// lifecycle: config, logger, pools, cyclic jobs, worker coroutines, graceful stop.
$config = (object) [
    'controllers' => [],
    'logger' => App\Logging\StdoutLogger::class,
    'server' => (object) ['port' => 9502],
    'SWOOLE' => (object) ['worker_num' => 1, 'task_worker_num' => 0],
    // The same handler could be set here: 'requestHandler' => JsonApiKernel::class,
];

$app = new Application($config);
$app->setRequestHandler(new JsonApiKernel());
$app->createServer()->start();
