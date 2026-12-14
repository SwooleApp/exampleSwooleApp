<?php

declare(strict_types=1);

namespace App\Config;

use Sidalex\SwooleApp\Classes\Validators\ConfigValidatorInterface;

/**
 * Runs before the application is built (second argument of the Application constructor).
 * Throw to stop the start-up: all errors of all validators are reported together.
 */
final class AppConfigValidator implements ConfigValidatorInterface
{
    private const REQUIRED_POOLS = ['db', 'redis'];

    public function validate(\stdClass $config): void
    {
        foreach (self::REQUIRED_POOLS as $pool) {
            if (!isset($config->connectionPools->{$pool})) {
                throw new \InvalidArgumentException("connectionPools.{$pool} is required by the example application.");
            }
        }

        if (empty($config->APP->API_KEY)) {
            throw new \InvalidArgumentException('APP.API_KEY must not be empty (set SWOOLE_APP_APP__API_KEY).');
        }
    }
}
