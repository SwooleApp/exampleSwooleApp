<?php

declare(strict_types=1);

namespace App\Middleware;

use Sidalex\SwooleApp\Application;
use Sidalex\SwooleApp\Classes\Middleware\MiddlewareInterface;
use Swoole\Coroutine;
use Swoole\Http\Request;
use Swoole\Http\Response;

/**
 * Global middleware ("globalMiddlewares" in config.json, plain class name): runs for every request
 * the router handles, including 404s, before the controller's own middlewares.
 *
 * Takes the X-Request-Id of the caller or creates one, returns it in the response and keeps it in
 * the coroutine context, so the logger, other middlewares and the controller can read it.
 * A middleware without options may implement MiddlewareInterface directly.
 */
final class RequestIdMiddleware implements MiddlewareInterface
{
    public const CONTEXT_KEY = 'requestId';

    public function process(Request $request, Response $response, Application $application, callable $next): Response
    {
        $requestId = (string) ($request->header['x-request-id'] ?? '');
        if (preg_match('/^[A-Za-z0-9._-]{8,64}$/', $requestId) !== 1) {
            $requestId = bin2hex(random_bytes(8));
        }

        Coroutine::getContext()[self::CONTEXT_KEY] = $requestId;
        $response->header('X-Request-Id', $requestId);

        return $next($request, $response);
    }
}
