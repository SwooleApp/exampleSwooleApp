<?php

namespace Demo\Old\Controllers;

use Demo\Old\RedisConnectionPoolInitializer;
use Sidalex\SwooleApp\Classes\Controllers\AbstractController;
use Sidalex\SwooleApp\Classes\Controllers\Route;
use Swoole\Database\RedisPool;

/**
 * Starts a Redis transaction and fails before EXEC (validation error, exception in business code).
 * Same try/catch/finally as in exampleSwooleApp: the connection goes back to the pool in MULTI mode.
 */
#[Route(uri: '/tx-fail', method: 'POST')]
class TxFail extends AbstractController
{
    public function execute(): \Swoole\Http\Response
    {
        /** @var RedisPool $pool */
        $pool = $this->application->getStateContainer()->getContainer(RedisConnectionPoolInitializer::class);

        try {
            $redis = $pool->get();
            $redis->multi();
            $redis->set('demo:price', '200');
            throw new \RedisException('validation failed before EXEC');
        } catch (\RedisException $e) {
            $this->response->status(500);
            $this->response->end(json_encode(['error' => $e->getMessage()]));
        } finally {
            $pool->put($redis);                   // <-- returned while still inside MULTI
        }

        return $this->response;
    }
}
