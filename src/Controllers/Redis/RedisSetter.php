<?php

declare(strict_types=1);

namespace App\Controllers\Redis;

use App\Middleware\LoggingMiddleware;
use Sidalex\SwooleApp\Classes\Builder\ErrorResponseBuilder;
use Sidalex\SwooleApp\Classes\Controllers\AbstractController;
use Sidalex\SwooleApp\Classes\Controllers\Route;
use Sidalex\SwooleApp\Classes\Middleware\Middleware;
use Swoole\Http\Response;

/**
 * {key} is a path parameter: $this->uri_params['key'].
 */
#[Route(uri: '/redis/set/{key}', method: 'POST')]
#[Middleware(LoggingMiddleware::class)]
final class RedisSetter extends AbstractController
{
    public function execute(): Response
    {
        try {
            /** @var \Redis $redis */
            $redis = $this->application->getConnectionPools()->connection('redis');
            $redis->set($this->uri_params['key'], (string) $this->request->getContent());
        } catch (\RedisException $e) {
            return (new ErrorResponseBuilder($this->response))->errorResponse('Redis is unavailable', 503);
        }

        $this->response->status(201);
        $this->response->end();

        return $this->response;
    }
}
