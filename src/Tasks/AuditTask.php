<?php

declare(strict_types=1);

namespace App\Tasks;

use Sidalex\SwooleApp\Classes\Tasks\Executors\AbstractTaskExecutor;
use Sidalex\SwooleApp\Classes\Tasks\TaskResulted;

/**
 * Fire-and-forget task, sent with $server->task() by CreateNote. Nobody waits for the result.
 * Keeps the last 100 audit records in a Redis list.
 *
 * The connection pool works here because tasks run in coroutines ("task_enable_coroutine": true);
 * each task worker has its own pool, opened after the fork.
 */
final class AuditTask extends AbstractTaskExecutor
{
    public function execute(): TaskResulted
    {
        $record = json_encode($this->dataStorage + ['at' => date(DATE_ATOM)]);

        $this->app->getConnectionPools()->withConnection('redis', static function (\Redis $redis) use ($record): void {
            $redis->lPush('audit', $record);
            $redis->lTrim('audit', 0, 99);
        });
        $this->app->getLogger()->info('Audit: {record}', ['record' => $record]);

        return new TaskResulted(true);
    }
}
