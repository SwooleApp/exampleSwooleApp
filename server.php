<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

use App\Config\AppConfigValidator;
use App\Events\RequestTimer;
use App\Events\WorkerLifecycleHandler;
use Sidalex\SwooleApp\Application;
use Sidalex\SwooleApp\Classes\Validators\MiddlewareConfigValidator;
use Sidalex\SwooleApp\Classes\Worker\StopSignal;
use Swoole\Http\Server;

// 1. Configuration: config.json, then .env, then SWOOLE_APP_* environment variables.
$config = json_decode(file_get_contents(__DIR__ . '/config.json'), false, 512, JSON_THROW_ON_ERROR);

// 2. Event handlers hold callables, so they are added in PHP rather than in JSON.
//    Keys are priorities: lower runs first. Every handler gets the Application first.
$config->events = [
    'workerStart' => [
        'after' => [
            0 => [WorkerLifecycleHandler::class, 'onWorkerStart'],
        ],
    ],
    'workerExit' => [
        'before' => [
            0 => [WorkerLifecycleHandler::class, 'onWorkerExit'],
        ],
    ],
    'workerStop' => [
        'after' => [
            0 => [WorkerLifecycleHandler::class, 'onWorkerStop'],
        ],
    ],
    'request' => [
        'before' => [
            0 => [RequestTimer::class, 'start'],
        ],
        'after' => [
            0 => [RequestTimer::class, 'finish'],
        ],
    ],
    'task' => [
        'after' => [
            0 => function (Application $app, Server $server, int $taskId, int $reactorId, mixed $data, mixed $result = null): void {
                $app->getLogger()->debug('Task {taskId} finished', ['taskId' => $taskId]);
            },
        ],
    ],
];

// 3. The application. Config validators run before anything else is built.
//    The logger comes from the "logger" config key; pass `logger: $myPsr3Logger` to override it.
$app = new Application($config, [MiddlewareConfigValidator::class, AppConfigValidator::class]);

// 4. A background coroutine registered in code (the other one comes from "workerCoroutines").
//    $stop->sleep() returns false as soon as the worker is asked to stop.
$app->addWorkerCoroutine(function (StopSignal $stop, Application $app, Server $server): void {
    while ($stop->sleep(60.0)) {
        $app->getLogger()->info('Heartbeat from worker {pid}: {stats}', [
            'pid' => getmypid(),
            'stats' => json_encode(array_map(static fn($s) => $s->toArray(), $app->getConnectionPools()->stats())),
        ]);
    }
});

// 5. The server: host, port, mode and Swoole settings come from the config.
$app->createServer()->start();
