<?php

namespace Demo\Old\Controllers;

use Demo\Old\RedisConnectionPoolInitializer;
use Sidalex\SwooleApp\Classes\Controllers\AbstractController;
use Sidalex\SwooleApp\Classes\Controllers\Route;
use Swoole\Database\RedisPool;

#[Route(uri: '/price', method: 'GET')]
class Price extends AbstractController
{
    public function execute(): \Swoole\Http\Response
    {
        /** @var RedisPool $pool */
        $pool = $this->application->getStateContainer()->getContainer(RedisConnectionPoolInitializer::class);

        try {
            $redis = $pool->get();
            if (isset($this->request->get['set'])) {
                $redis->set('demo:price', (string) $this->request->get['set']);
            }
            $this->response->end(json_encode(['price' => $redis->get('demo:price')]));
        } finally {
            $pool->put($redis);
        }

        return $this->response;
    }
}
