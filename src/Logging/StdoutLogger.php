<?php

declare(strict_types=1);

namespace App\Logging;

use App\Middleware\RequestIdMiddleware;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Swoole\Coroutine;

/**
 * PSR-3 logger that writes one line per record to stdout, which is what `docker logs` shows.
 * Selected by the "logger" config key; any PSR-3 logger (Monolog...) can be used the same way
 * or passed to the Application constructor: new Application($config, logger: $logger).
 */
final class StdoutLogger extends AbstractLogger
{
    private const LEVELS = [
        LogLevel::DEBUG => 0, LogLevel::INFO => 1, LogLevel::NOTICE => 2, LogLevel::WARNING => 3,
        LogLevel::ERROR => 4, LogLevel::CRITICAL => 5, LogLevel::ALERT => 6, LogLevel::EMERGENCY => 7,
    ];

    /** @var resource */
    private $stream;
    private int $minLevel;

    public function __construct(string $minLevel = LogLevel::INFO)
    {
        $this->stream = fopen('php://stdout', 'wb');
        $this->minLevel = self::LEVELS[getenv('LOG_LEVEL') ?: $minLevel] ?? 1;
    }

    public function log($level, \Stringable|string $message, array $context = []): void
    {
        if ((self::LEVELS[$level] ?? 1) < $this->minLevel) {
            return;
        }

        $replace = [];
        foreach ($context as $key => $value) {
            if (is_scalar($value) || $value instanceof \Stringable) {
                $replace['{' . $key . '}'] = (string) $value;
            }
        }
        $line = sprintf('%s %-7s [pid %d]%s %s', date('H:i:s'), strtoupper((string) $level), getmypid(), $this->requestTag(), strtr((string) $message, $replace));
        if (isset($context['exception']) && $context['exception'] instanceof \Throwable) {
            $line .= ' (' . $context['exception']::class . ': ' . $context['exception']->getMessage() . ')';
        }

        fwrite($this->stream, $line . "\n");
    }

    /**
     * Inside a request coroutine RequestIdMiddleware keeps the request id in the coroutine context.
     */
    private function requestTag(): string
    {
        if (Coroutine::getCid() < 0) {
            return '';
        }
        $requestId = Coroutine::getContext()[RequestIdMiddleware::CONTEXT_KEY] ?? null;

        return $requestId === null ? '' : " [req {$requestId}]";
    }
}
