<?php

declare(strict_types=1);

namespace App\Controllers\Redis;

use App\Http\JsonResponse;
use App\Middleware\LoggingMiddleware;
use Sidalex\SwooleApp\Classes\Builder\ErrorResponseBuilder;
use Sidalex\SwooleApp\Classes\Controllers\AbstractController;
use Sidalex\SwooleApp\Classes\Controllers\Route;
use Sidalex\SwooleApp\Classes\Middleware\Middleware;
use Swoole\Http\Response;

/**
 * Compare with the version from 0.2.x (pool-demo/src/Old): no pool in a state container,
 * no get()/put() pair, no shared socket between workers.
 */
#[Route(uri: '/redis/get/{key}', method: 'GET')]
#[Middleware(LoggingMiddleware::class)]
final class RedisGetter extends AbstractController
{
    use JsonResponse;

    public function execute(): Response
    {
        try {
            $value = $this->application->getConnectionPools()->withConnection(
                'redis',
                fn(\Redis $redis) => $redis->get($this->uri_params['key']),
            );
        } catch (\RedisException $e) {
            return (new ErrorResponseBuilder($this->response))->errorResponse('Redis is unavailable', 503);
        }

        if ($value === false) {
            return $this->json(['error' => 'not_found', 'key' => $this->uri_params['key']], 404);
        }

        return $this->json(['key' => $this->uri_params['key'], 'value' => $value]);
    }
}
