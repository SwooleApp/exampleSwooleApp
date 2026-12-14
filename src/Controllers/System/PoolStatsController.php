<?php

declare(strict_types=1);

namespace App\Controllers\System;

use App\Http\JsonResponse;
use App\Middleware\ApiKeyMiddleware;
use App\Middleware\LoggingMiddleware;
use Sidalex\SwooleApp\Classes\Controllers\AbstractController;
use Sidalex\SwooleApp\Classes\Controllers\Route;
use Sidalex\SwooleApp\Classes\Middleware\Middleware;
use Swoole\Http\Response;

/**
 * Pool statistics of the worker that served the request. Several #[Middleware] attributes run in
 * the order they are written: LoggingMiddleware wraps ApiKeyMiddleware, which wraps the controller.
 */
#[Route(uri: '/pools/stats', method: 'GET')]
#[Middleware(LoggingMiddleware::class)]
#[Middleware(ApiKeyMiddleware::class, ['header' => 'X-Api-Key'])]
final class PoolStatsController extends AbstractController
{
    use JsonResponse;

    public function execute(): Response
    {
        $pools = $this->application->getConnectionPools();

        return $this->json([
            'workerPid' => getmypid(),
            'pools' => array_map(static fn($stats) => $stats->toArray(), $pools->stats()),
        ]);
    }
}
