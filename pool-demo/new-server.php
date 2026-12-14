<?php
// The new approach: the pool is described in connectionPools and created in every worker.
declare(strict_types=1);
require __DIR__ . '/vendor/autoload.php';

$config = new stdClass();
$config->controllers = ['Demo\\New\\Controllers'];
$config->connectionPools = (object) [
    'redis' => (object) ['factory' => 'redis', 'host' => getenv('REDIS_HOST') ?: 'redis', 'size' => (int) (getenv('POOL_SIZE') ?: 4)],
];
$config->SWOOLE = (object) [
    'worker_num' => (int) (getenv('WORKERS') ?: 2),
    'task_worker_num' => 0,
    'hook_flags' => SWOOLE_HOOK_ALL,
    'log_level' => SWOOLE_LOG_WARNING,
];

echo 'new approach, NEW_MODE=' . (getenv('NEW_MODE') ?: 'plain') . ", master pid " . getmypid() . "\n";
$app = new Sidalex\SwooleApp\Application($config);   // only pool definitions exist here

if (getenv('NEW_MODE') === 'warmup') {
    // The same startup check as OLD_MODE=warmup. The master gets its own pool; the workers
    // will still open their own connections after the fork.
    Swoole\Coroutine\run(function () use ($app): void {
        $app->getConnectionPools()->withConnection('redis', fn (\Redis $redis) => $redis->ping());
    });
    echo "master checked Redis through the pool\n";

    try {
        $app->getConnectionPools()->connection('redis');
    } catch (Sidalex\SwooleApp\Classes\Pool\Exceptions\PoolUsageException $e) {
        echo 'outside a coroutine: ' . $e->getMessage() . "\n";
    }
}

$app->createServer('0.0.0.0', 9501)->start();
