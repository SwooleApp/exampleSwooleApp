<?php

namespace Demo\Old\Controllers;

use Demo\Old\RedisConnectionPoolInitializer;
use Sidalex\SwooleApp\Classes\Controllers\AbstractController;
use Sidalex\SwooleApp\Classes\Controllers\Route;
use Swoole\Database\RedisPool;

/**
 * Writes a unique value and reads it back, and reports which Redis connection served the request.
 * The controller pattern is the one from exampleSwooleApp (RedisSetter / RedisGetter).
 */
#[Route(uri: '/whoami', method: 'GET')]
class WhoAmI extends AbstractController
{
    public function execute(): \Swoole\Http\Response
    {
        $storage = $this->application->getStateContainer()->getContainer(RedisConnectionPoolInitializer::class);
        $n = (string) ($this->request->get['n'] ?? '0');

        try {
            $redis = $storage instanceof RedisPool ? $storage->get() : $storage;
            $clientId = $redis->client('id');
            $redis->set("demo:$n", $n);
            $value = $redis->get("demo:$n");
            $this->response->end(json_encode(['pid' => getmypid(), 'client' => $clientId, 'ok' => $value === $n]));
        } catch (\Throwable $e) {
            $this->response->status(500);
            $this->response->end(json_encode(['pid' => getmypid(), 'error' => $e->getMessage()]));
        } finally {
            if ($storage instanceof RedisPool) {
                $storage->put($redis);
            }
        }

        return $this->response;
    }
}
