<?php

namespace Demo\New\Controllers;

use Sidalex\SwooleApp\Classes\Controllers\AbstractController;
use Sidalex\SwooleApp\Classes\Controllers\Route;

/**
 * Same check as Demo\Old\Controllers\WhoAmI, with a connection from connectionPools.
 * No try/finally around the pool: the connection returns when the request coroutine ends.
 */
#[Route(uri: '/whoami', method: 'GET')]
class WhoAmI extends AbstractController
{
    public function execute(): \Swoole\Http\Response
    {
        $n = (string) ($this->request->get['n'] ?? '0');

        try {
            /** @var \Redis $redis */
            $redis = $this->application->getConnectionPools()->connection('redis');
            $clientId = $redis->client('id');
            $redis->set("demo:$n", $n);
            $value = $redis->get("demo:$n");
            $this->response->end(json_encode(['pid' => getmypid(), 'client' => $clientId, 'ok' => $value === $n]));
        } catch (\Throwable $e) {
            $this->response->status(500);
            $this->response->end(json_encode(['pid' => getmypid(), 'error' => $e->getMessage()]));
        }

        return $this->response;
    }
}
