<?php

declare(strict_types=1);

namespace App\Middleware;

use Sidalex\SwooleApp\Application;
use Sidalex\SwooleApp\Classes\Middleware\AbstractMiddleware;
use Swoole\Http\Request;
use Swoole\Http\Response;

/**
 * Controller middleware: #[Middleware(LoggingMiddleware::class)] on a controller.
 * Code before $next runs before the controller, code after it runs once the controller returned.
 */
final class LoggingMiddleware extends AbstractMiddleware
{
    public function process(Request $request, Response $response, Application $application, callable $next): Response
    {
        $started = microtime(true);

        $result = $next($request, $response);

        $application->getLogger()->info('{method} {uri} handled in {ms} ms', [
            'method' => $request->getMethod(),
            'uri' => $request->server['request_uri'] ?? '/',
            'ms' => number_format((microtime(true) - $started) * 1000, 1),
        ]);

        return $result;
    }
}
