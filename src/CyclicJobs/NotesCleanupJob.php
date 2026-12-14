<?php

declare(strict_types=1);

namespace App\CyclicJobs;

use Sidalex\SwooleApp\Classes\CyclicJobs\AbstractCyclicJob;

/**
 * Once an hour deletes notes older than APP.NOTES_TTL_DAYS days. Starts 30 seconds after the worker.
 */
final class NotesCleanupJob extends AbstractCyclicJob
{
    protected float $timeSleep = 3600;
    protected float $startupSleep = 30;

    public function runJob(): void
    {
        $days = (int) ($this->application->getConfig()->getConfigFromKey('APP')->NOTES_TTL_DAYS ?? 30);

        $deleted = $this->application->getConnectionPools()->withConnection('db', static function (\PDO $db) use ($days): int {
            $statement = $db->prepare('DELETE FROM notes WHERE created_at < NOW() - INTERVAL ? DAY');
            $statement->execute([$days]);

            return $statement->rowCount();
        });

        $this->application->getLogger()->info('Cleanup removed {count} notes older than {days} days', ['count' => $deleted, 'days' => $days]);
    }
}
