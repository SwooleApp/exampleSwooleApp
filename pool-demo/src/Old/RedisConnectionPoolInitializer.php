<?php

namespace Demo\Old;

use Sidalex\SwooleApp\Application;
use Sidalex\SwooleApp\Classes\Initiation\AbstractContainerInitiator;
use Swoole\Database\RedisConfig;
use Swoole\Database\RedisPool;

/**
 * The initializer from exampleSwooleApp, plus two common variations selected by OLD_MODE:
 *
 * - lazy   — exactly as in the example: the pool object is created, nothing is borrowed;
 * - warmup — the pool is also checked at startup ("fail fast if Redis is down");
 * - direct — a plain Redis connection instead of a pool (the README example did this with PDO).
 *
 * init() runs inside `new Application()`, i.e. in the master process, BEFORE the server forks
 * its workers. Whatever is open at this moment is inherited by every worker.
 */
class RedisConnectionPoolInitializer extends AbstractContainerInitiator
{
    protected string $key = self::class;

    public function init(Application $param): void
    {
        $mode = getenv('OLD_MODE') ?: 'lazy';

        if ($mode === 'direct') {
            $redis = new \Redis();
            $redis->connect(getenv('REDIS_HOST') ?: 'redis', 6379);
            $this->result = $redis;               // <-- one socket, opened in the master
            return;
        }

        $pool = new RedisPool((new RedisConfig())
            ->withHost(getenv('REDIS_HOST') ?: 'redis')
            ->withPort(6379), (int) (getenv('POOL_SIZE') ?: 4));

        if ($mode === 'warmup') {
            // Looks harmless: make sure Redis is reachable before accepting traffic.
            \Swoole\Coroutine\run(function () use ($pool): void {
                $redis = $pool->get();            // <-- opens a connection in the master...
                $redis->ping();
                $pool->put($redis);               // <-- ...and leaves it in the pool that every worker copies
            });
        }

        $this->result = $pool;
    }
}
