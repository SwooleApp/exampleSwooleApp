<?php

declare(strict_types=1);

namespace App\StateContainerInitializers;

use Sidalex\SwooleApp\Application;
use Sidalex\SwooleApp\Classes\Initiation\AbstractContainerInitiator;

/**
 * State containers are built once, in the master process, before the workers are forked.
 * Every worker gets its own copy. Keep immutable data here: settings, feature flags, lookup tables.
 * Never keep connections here: a socket opened before the fork is shared by all workers.
 * Connections belong in connection pools (see "connectionPools" in config.json).
 */
final class AppInfoInitializer extends AbstractContainerInitiator
{
    public const KEY = 'appInfo';

    public function init(Application $param): void
    {
        $app = $param->getConfig()->getConfigFromKey('APP');

        $this->key = self::KEY;
        $this->result = new AppInfo(
            name: (string) ($app->NAME ?? 'app'),
            version: (string) ($app->VERSION ?? 'dev'),
            builtAt: date(DATE_ATOM),
            features: (array) ($app->FEATURES ?? []),
        );
    }
}
