<?php

declare(strict_types=1);

namespace App\Middleware;

use Sidalex\SwooleApp\Application;
use Sidalex\SwooleApp\Classes\Builder\ErrorResponseBuilder;
use Sidalex\SwooleApp\Classes\Middleware\AbstractMiddleware;
use Swoole\Http\Request;
use Swoole\Http\Response;

/**
 * Configurable middleware: the options of the attribute are passed to the constructor
 * (AbstractMiddleware stores them in $this->options):
 *
 *     #[Middleware(ApiKeyMiddleware::class, ['header' => 'x-api-key'])]
 *
 * The expected key comes from the APP.API_KEY config value. Not calling $next stops the chain:
 * the controller is not executed.
 */
final class ApiKeyMiddleware extends AbstractMiddleware
{
    public function process(Request $request, Response $response, Application $application, callable $next): Response
    {
        $header = strtolower((string) ($this->options['header'] ?? 'x-api-key'));
        $expected = (string) $application->getConfig()->getConfigFromKey('APP')->API_KEY;
        $given = (string) ($request->header[$header] ?? '');

        if ($given === '' || !hash_equals($expected, $given)) {
            return (new ErrorResponseBuilder($response))->errorResponse('Invalid or missing API key', 401, ['header' => $header]);
        }

        return $next($request, $response);
    }
}
