<?php

declare(strict_types=1);

namespace App\Controllers\Notes;

use App\Http\JsonResponse;
use App\Middleware\LoggingMiddleware;
use Sidalex\SwooleApp\Classes\Controllers\AbstractController;
use Sidalex\SwooleApp\Classes\Controllers\Route;
use Sidalex\SwooleApp\Classes\Middleware\Middleware;
use Swoole\Http\Response;

/**
 * GET /notes?limit=20 — reads from the "db" pool and the counter the NotesStatsJob keeps in Redis.
 * Two connections of two pools in one request; both return to their pools when the request ends.
 */
#[Route(uri: '/notes', method: 'GET')]
#[Middleware(LoggingMiddleware::class)]
final class ListNotes extends AbstractController
{
    use JsonResponse;

    public function execute(): Response
    {
        $limit = max(1, min(100, (int) ($this->request->get['limit'] ?? 20)));
        $pools = $this->application->getConnectionPools();

        /** @var \PDO $db */
        $db = $pools->connection('db');
        $statement = $db->prepare('SELECT id, title, source, created_at FROM notes ORDER BY id DESC LIMIT ' . $limit);
        $statement->execute();

        /** @var \Redis $redis */
        $redis = $pools->connection('redis');

        return $this->json([
            'notes' => $statement->fetchAll(\PDO::FETCH_ASSOC),
            'stats' => $redis->hGetAll('stats:notes') ?: null,
        ]);
    }
}
