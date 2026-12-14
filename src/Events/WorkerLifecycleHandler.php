<?php

declare(strict_types=1);

namespace App\Events;

use Sidalex\SwooleApp\Application;
use Swoole\Http\Server;

/**
 * Handlers for the worker lifecycle events, registered in server.php as [class, method].
 */
final class WorkerLifecycleHandler
{
    /**
     * After the framework started cyclic jobs and worker coroutines in this worker.
     */
    public static function onWorkerStart(Application $app, Server $server, int $workerId): void
    {
        $app->getLogger()->info('Worker {id} ready ({type}), pools: {pools}', [
            'id' => $workerId,
            'type' => $server->taskworker ? 'task worker' : 'HTTP worker',
            'pools' => implode(', ', $app->getConnectionPools()->getNames()),
        ]);
    }

    /**
     * The worker was asked to stop (SIGTERM, reload, max_request). The event loop still runs,
     * the stop signal is already set: background loops are leaving their sleeps right now.
     */
    public static function onWorkerExit(Application $app, Server $server, int $workerId): void
    {
        $app->getLogger()->info('Worker {id} is exiting', ['id' => $workerId]);
    }

    /**
     * Last moment of the worker. Runs outside a coroutine; pools are closed right after it.
     */
    public static function onWorkerStop(Application $app, Server $server, int $workerId): void
    {
        $app->getLogger()->info('Worker {id} stopped', ['id' => $workerId]);
    }
}
