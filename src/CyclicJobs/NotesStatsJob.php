<?php

declare(strict_types=1);

namespace App\CyclicJobs;

use Sidalex\SwooleApp\Classes\CyclicJobs\AbstractCyclicJob;

/**
 * Every 10 seconds counts the notes in the database and stores the numbers in Redis.
 *
 * Which worker runs a job depends on the strategy ("cyclic_jobs.strategy" or
 * SWOOLE_APP_CYCLIC_JOBS_STRATEGY): ALL_WORKERS — every HTTP worker runs every job;
 * ROUND_ROBIN — jobs are spread over the workers, each job runs once;
 * DEDICATED_WORKER — worker 0 runs all jobs and receives no HTTP requests.
 *
 * Use withConnection() per run: the connection goes back to the pool between runs.
 * Sleeping between runs is the framework's job; it ends at once when the worker stops.
 */
final class NotesStatsJob extends AbstractCyclicJob
{
    protected float $timeSleep = 10;
    protected float $startupSleep = 0;

    public function runJob(): void
    {
        $pools = $this->application->getConnectionPools();

        $stats = $pools->withConnection('db', static fn(\PDO $db) => $db->query(
            "SELECT COUNT(*) AS total, COALESCE(SUM(source = 'queue'), 0) AS queued, COALESCE(MAX(id), 0) AS last_id FROM notes"
        )->fetch(\PDO::FETCH_ASSOC));

        $pools->withConnection('redis', static fn(\Redis $redis) => $redis->hMSet('stats:notes', $stats + [
            'updated_at' => date(DATE_ATOM),
            'updated_by_pid' => getmypid(),
        ]));

        $this->application->getLogger()->debug('Notes stats: {total} total', ['total' => $stats['total']]);
    }
}
