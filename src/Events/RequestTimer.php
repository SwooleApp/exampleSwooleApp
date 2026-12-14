<?php

declare(strict_types=1);

namespace App\Events;

use Sidalex\SwooleApp\Application;
use Swoole\Coroutine;
use Swoole\Http\Request;
use Swoole\Http\Response;

/**
 * "request" event handlers: run for every request, including the ones no route matches,
 * before the global middlewares and after the response is sent.
 * Each request runs in its own coroutine, so per-request data goes to the coroutine context,
 * never to static properties shared by all concurrent requests of the worker.
 * The request id itself is set by RequestIdMiddleware (a global middleware).
 */
final class RequestTimer
{
    public static function start(Application $app, Request $request, Response $response): void
    {
        Coroutine::getContext()['startedAt'] = microtime(true);
    }

    public static function finish(Application $app, Request $request, Response $response): void
    {
        $context = Coroutine::getContext();
        $app->getLogger()->debug('Request {id} took {ms} ms', [
            'id' => $context['requestId'] ?? '-',
            'ms' => number_format((microtime(true) - ($context['startedAt'] ?? microtime(true))) * 1000, 1),
        ]);
    }
}
