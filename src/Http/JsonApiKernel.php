<?php

declare(strict_types=1);

namespace App\Http;

use Sidalex\SwooleApp\Application;
use Sidalex\SwooleApp\Classes\Http\RequestHandlerInterface;
use Swoole\Http\Request;
use Swoole\Http\Response;
use Swoole\Http\Server;

/**
 * Request handler used by request-handler-server.php: receives every request, the router and
 * the controllers are not used. A real application would convert the Swoole request to PSR-7
 * here and pass it to a PSR-15 middleware stack or another framework.
 */
final class JsonApiKernel implements RequestHandlerInterface
{
    public function handle(Request $request, Response $response, Application $application, Server $server): void
    {
        $response->header('Content-Type', 'application/json');
        $response->end(json_encode([
            'handledBy' => self::class,
            'method' => $request->getMethod(),
            'path' => $request->server['request_uri'] ?? '/',
            'query' => $request->get ?? [],
            'worker' => $server->getWorkerId(),
        ]));
    }
}
