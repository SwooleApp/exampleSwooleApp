<?php

declare(strict_types=1);

namespace App\Controllers\System;

use App\Http\JsonResponse;
use App\StateContainerInitializers\AppInfoInitializer;
use Sidalex\SwooleApp\Classes\Builder\ErrorResponseBuilder;
use Sidalex\SwooleApp\Classes\Controllers\AbstractController;
use Sidalex\SwooleApp\Classes\Controllers\Route;
use Sidalex\SwooleApp\Classes\Pool\Exceptions\PoolTimeoutException;
use Swoole\Coroutine\Http\Client;
use Swoole\Http\Response;

/**
 * Calls an HTTP service through the "self" pool (App\Pool\HttpClientFactory, a factory of your own).
 * Here the "upstream" is this very server, to keep the example self-contained.
 * connection() binds the client to the request coroutine: it goes back to the pool automatically
 * when the request ends, no put() needed.
 */
#[Route(uri: '/upstream', method: 'GET')]
final class UpstreamController extends AbstractController
{
    use JsonResponse;

    public function execute(): Response
    {
        $info = $this->application->getStateContainer()->getContainer(AppInfoInitializer::KEY);
        if (!$info->isEnabled('upstream')) {
            return (new ErrorResponseBuilder($this->response))->errorResponse('Feature "upstream" is disabled', 404);
        }

        try {
            /** @var Client $client */
            $client = $this->application->getConnectionPools()->connection('self');
        } catch (PoolTimeoutException $e) {
            return (new ErrorResponseBuilder($this->response))->errorResponse('No free upstream connection', 503);
        }

        $client->get('/');

        return $this->json([
            'upstreamStatus' => $client->statusCode,
            'upstreamBody' => $client->body,
        ], $client->statusCode === 200 ? 200 : 502);
    }
}
