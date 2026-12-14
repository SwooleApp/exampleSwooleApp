<?php

namespace Demo\New\Controllers;

use Sidalex\SwooleApp\Classes\Controllers\AbstractController;
use Sidalex\SwooleApp\Classes\Controllers\Route;

/**
 * The same mistake as Demo\Old\Controllers\TxFail: MULTI without EXEC or DISCARD.
 * The pool sees a connection returned in MULTI mode, closes it and opens a clean one.
 */
#[Route(uri: '/tx-fail', method: 'POST')]
class TxFail extends AbstractController
{
    public function execute(): \Swoole\Http\Response
    {
        try {
            /** @var \Redis $redis */
            $redis = $this->application->getConnectionPools()->connection('redis');
            $redis->multi();
            $redis->set('demo:price', '200');
            throw new \RedisException('validation failed before EXEC');
        } catch (\RedisException $e) {
            $this->response->status(500);
            $this->response->end(json_encode(['error' => $e->getMessage()]));
        }

        return $this->response;
    }
}
