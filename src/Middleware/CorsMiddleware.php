<?php

declare(strict_types=1);

namespace App\Middleware;

use Sidalex\SwooleApp\Application;
use Sidalex\SwooleApp\Classes\Middleware\AbstractMiddleware;
use Swoole\Http\Request;
use Swoole\Http\Response;

/**
 * Global middleware with options. In config.json it is an object:
 *
 *     {"class": "App\\Middleware\\CorsMiddleware", "options": {"origins": [...], "methods": [...]}}
 *
 * As a global middleware it also covers paths without a route, so a browser preflight
 * (OPTIONS) to any path gets an answer here, without reaching a controller.
 */
final class CorsMiddleware extends AbstractMiddleware
{
    public function process(Request $request, Response $response, Application $application, callable $next): Response
    {
        $origin = (string) ($request->header['origin'] ?? '');
        $allowed = in_array($origin, (array) ($this->options['origins'] ?? []), true);

        if ($allowed) {
            $response->header('Access-Control-Allow-Origin', $origin);
            $response->header('Vary', 'Origin');
        }

        if ($request->getMethod() === 'OPTIONS') {
            if ($allowed) {
                $response->header('Access-Control-Allow-Methods', implode(', ', (array) ($this->options['methods'] ?? ['GET'])));
                $response->header('Access-Control-Allow-Headers', 'Content-Type, X-Api-Key, X-Request-Id');
            }
            $response->status($allowed ? 204 : 403);
            $response->end();

            return $response;
        }

        return $next($request, $response);
    }
}
