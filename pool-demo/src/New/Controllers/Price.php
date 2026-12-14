<?php

namespace Demo\New\Controllers;

use Sidalex\SwooleApp\Classes\Controllers\AbstractController;
use Sidalex\SwooleApp\Classes\Controllers\Route;

#[Route(uri: '/price', method: 'GET')]
class Price extends AbstractController
{
    public function execute(): \Swoole\Http\Response
    {
        /** @var \Redis $redis */
        $redis = $this->application->getConnectionPools()->connection('redis');
        if (isset($this->request->get['set'])) {
            $redis->set('demo:price', (string) $this->request->get['set']);
        }
        $this->response->end(json_encode(['price' => $redis->get('demo:price')]));

        return $this->response;
    }
}
