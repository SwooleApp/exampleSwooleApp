<?php

declare(strict_types=1);

namespace App\Controllers\System;

use App\Http\JsonResponse;
use Sidalex\SwooleApp\Classes\Controllers\AbstractController;
use Sidalex\SwooleApp\Classes\Controllers\Route;
use Swoole\Http\Response;

/**
 * Readiness check: borrows a connection from each pool and pings the service.
 * withConnection() returns the connection to the pool even if the callback throws.
 */
#[Route(uri: '/health', method: 'GET')]
final class HealthController extends AbstractController
{
    use JsonResponse;

    public function execute(): Response
    {
        $pools = $this->application->getConnectionPools();
        $checks = [];

        foreach (['db' => fn(\PDO $db) => $db->query('SELECT 1')->fetchColumn() == 1,
                  'redis' => fn(\Redis $redis) => $redis->ping() !== false] as $name => $probe) {
            try {
                $checks[$name] = $pools->withConnection($name, $probe) ? 'ok' : 'failed';
            } catch (\Throwable $e) {
                $this->application->getLogger()->warning('Health check of {pool} failed', ['pool' => $name, 'exception' => $e]);
                $checks[$name] = 'unavailable';
            }
        }

        $healthy = !in_array(false, array_map(static fn($s) => $s === 'ok', $checks), true);

        return $this->json(['status' => $healthy ? 'ok' : 'degraded', 'checks' => $checks], $healthy ? 200 : 503);
    }
}
