<?php

declare(strict_types=1);

namespace App\Dispatcher;

use Sidalex\SwooleApp\Application;
use Sidalex\SwooleApp\Classes\Dispatcher\DispatcherInterface;

/**
 * Custom dispatcher: decides which worker gets a connection (Swoole "dispatch_func").
 * Not enabled by default. Enable it with the "DISPATCHER" config key or the
 * SWOOLE_APP_DISPATCHER=App\Dispatcher\StickyClientDispatcher environment variable.
 *
 * This one sends all requests of a connection to the same worker (fd modulo worker count),
 * which keeps per-worker caches warm for keep-alive clients.
 */
final class StickyClientDispatcher implements DispatcherInterface
{
    public function getDispatchFunction(Application $app): callable
    {
        return static function (\Swoole\Server $server, int $fd, int $type, string $data = ''): int {
            return $fd % $server->setting['worker_num'];
        };
    }
}
