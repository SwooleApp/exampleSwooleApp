<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Middleware\LoggingMiddleware;
use Sidalex\SwooleApp\Classes\Controllers\AbstractController;
use Sidalex\SwooleApp\Classes\Controllers\Route;
use Sidalex\SwooleApp\Classes\Middleware\Middleware;
use Swoole\Http\Response;

#[Route(uri: '/', method: 'GET')]
#[Middleware(LoggingMiddleware::class)]
class Controller extends AbstractController
{
    public function execute(): Response
    {
        $this->response->end('Hello World from worker ' . $this->server->getWorkerId());

        return $this->response;
    }
}
