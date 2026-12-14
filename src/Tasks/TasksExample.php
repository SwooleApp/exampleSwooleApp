<?php

declare(strict_types=1);

namespace App\Tasks;

use Sidalex\SwooleApp\Classes\Tasks\Executors\AbstractTaskExecutor;
use Sidalex\SwooleApp\Classes\Tasks\TaskResulted;
use Swoole\Coroutine;

/**
 * Runs in a task worker. With "task_enable_coroutine": true (config.json) every task runs in its
 * own coroutine: Coroutine::sleep() or hooked I/O here does not block the other tasks of the same
 * task worker. Without it, use tasks for blocking work only (sleep(), CPU-heavy code).
 */
final class TasksExample extends AbstractTaskExecutor
{
    public function execute(): TaskResulted
    {
        $started = microtime(true);
        Coroutine::sleep(1.0); // imitate a slow call to another service

        return new TaskResulted([
            'received' => json_decode($this->dataStorage['data'], true),
            'taskId' => $this->taskId,
            'taskWorkerPid' => getmypid(),
            'inCoroutine' => Coroutine::getCid() > 0,
            'tookSeconds' => round(microtime(true) - $started, 2),
        ]);
    }
}
