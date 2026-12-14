<?php
// The approach of exampleSwooleApp: the Redis pool lives in a state container.
declare(strict_types=1);
require __DIR__ . '/vendor/autoload.php';

$config = new stdClass();
$config->controllers = ['Demo\\Old\\Controllers'];
$config->StateContainerInitiation = [Demo\Old\RedisConnectionPoolInitializer::class];
$config->SWOOLE = (object) [
    'worker_num' => (int) (getenv('WORKERS') ?: 2),
    'task_worker_num' => 0,
    'hook_flags' => SWOOLE_HOOK_ALL,
    'log_level' => SWOOLE_LOG_WARNING,
];

echo 'old approach, OLD_MODE=' . (getenv('OLD_MODE') ?: 'lazy') . ", master pid " . getmypid() . "\n";
$app = new Sidalex\SwooleApp\Application($config);   // <-- the initializer runs here, in the master
$app->createServer('0.0.0.0', 9501)->start();        // <-- the workers are forked here
