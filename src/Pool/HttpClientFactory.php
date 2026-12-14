<?php

declare(strict_types=1);

namespace App\Pool;

use Sidalex\SwooleApp\Classes\Pool\ConfigurableConnectionFactoryInterface;
use Swoole\Coroutine\Http\Client;

/**
 * A connection factory of your own: keep-alive HTTP clients to one upstream service.
 * "factory": "App\\Pool\\HttpClientFactory" in connectionPools; the other keys of the pool
 * entry (except the pool options size, waitTimeout, maxIdleTime, maxLifetime) go to fromConfig().
 */
final class HttpClientFactory implements ConfigurableConnectionFactoryInterface
{
    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly float $timeout = 2.0,
    ) {
    }

    public static function fromConfig(array $options): static
    {
        if (empty($options['host'])) {
            throw new \InvalidArgumentException('option "host" is required');
        }

        return new static((string) $options['host'], (int) ($options['port'] ?? 80), (float) ($options['timeout'] ?? 2.0));
    }

    public function create(): object
    {
        $client = new Client($this->host, $this->port);
        $client->set(['timeout' => $this->timeout, 'keep_alive' => true]);

        return $client;
    }

    /**
     * Checked before an idle connection is handed out. A client whose last request failed is replaced.
     */
    public function isUsable(object $connection): bool
    {
        return $connection instanceof Client && $connection->errCode === 0;
    }

    /**
     * Called when the connection is returned. Throwing here discards the connection.
     */
    public function reset(object $connection): void
    {
        if ($connection instanceof Client && $connection->statusCode < 0) {
            throw new \RuntimeException('HTTP client returned after a failed request: ' . $connection->errMsg);
        }
        if ($connection instanceof Client) {
            $connection->setHeaders([]);
        }
    }

    public function close(object $connection): void
    {
        if ($connection instanceof Client) {
            $connection->close();
        }
    }
}
