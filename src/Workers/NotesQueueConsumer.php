<?php

declare(strict_types=1);

namespace App\Workers;

use Sidalex\SwooleApp\Application;
use Sidalex\SwooleApp\Classes\Worker\StopSignal;
use Sidalex\SwooleApp\Classes\Worker\WorkerCoroutineInterface;
use Swoole\Http\Server;

/**
 * Worker coroutine ("workerCoroutines" in config.json): a long-running loop started in every HTTP
 * worker. It takes notes queued by POST /notes/queue from a Redis list and stores them in the database.
 *
 * Rules for such loops:
 * - check $stop and return soon after the worker is asked to stop;
 * - wait with $stop->sleep() or with short blocking calls (here BLPOP with a 1 s timeout),
 *   never with a long Coroutine::sleep(): it would keep a stopping worker alive until max_wait_time;
 * - borrow connections per iteration, so they go back to the pool between messages;
 * - catch errors yourself: an exception ends the coroutine (it is logged, not restarted).
 */
final class NotesQueueConsumer implements WorkerCoroutineInterface
{
    public const QUEUE = 'queue:notes';

    public function run(StopSignal $stop, Application $application, Server $server): void
    {
        $pools = $application->getConnectionPools();
        $logger = $application->getLogger();

        while (!$stop->isStopping()) {
            try {
                $message = $pools->withConnection('redis', static fn(\Redis $redis) => $redis->blPop([self::QUEUE], 1));
                if (empty($message)) {
                    continue; // timeout: check the stop signal and wait again
                }

                $note = json_decode($message[1], true, 512, JSON_THROW_ON_ERROR);
                $id = $pools->withConnection('db', static function (\PDO $db) use ($note): int {
                    $db->prepare("INSERT INTO notes (title, body, source) VALUES (?, ?, 'queue')")
                        ->execute([(string) $note['title'], (string) ($note['body'] ?? '')]);

                    return (int) $db->lastInsertId();
                });
                $logger->info('Queued note stored as #{id} by worker {worker}', ['id' => $id, 'worker' => $server->getWorkerId()]);
            } catch (\Throwable $e) {
                $logger->error('Notes queue consumer failed, retrying in 5 s', ['exception' => $e]);
                $stop->sleep(5.0); // returns at once if the worker stops meanwhile
            }
        }

        $logger->info('Notes queue consumer of worker {worker} stopped', ['worker' => $server->getWorkerId()]);
    }
}
