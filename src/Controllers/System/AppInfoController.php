<?php

declare(strict_types=1);

namespace App\Controllers\System;

use App\Http\JsonResponse;
use App\StateContainerInitializers\AppInfo;
use App\StateContainerInitializers\AppInfoInitializer;
use Sidalex\SwooleApp\Classes\Controllers\AbstractController;
use Sidalex\SwooleApp\Classes\Controllers\Route;
use Swoole\Http\Response;

/**
 * Reads the state container built by AppInfoInitializer.
 */
#[Route(uri: '/app/info', method: 'GET')]
final class AppInfoController extends AbstractController
{
    use JsonResponse;

    public function execute(): Response
    {
        /** @var AppInfo $info */
        $info = $this->application->getStateContainer()->getContainer(AppInfoInitializer::KEY);

        return $this->json([
            'name' => $info->name,
            'version' => $info->version,
            'builtAt' => $info->builtAt,
            'features' => $info->features,
            'worker' => ['id' => $this->server->getWorkerId(), 'pid' => getmypid()],
            'hookFlags' => \Swoole\Runtime::getHookFlags(),
        ]);
    }
}
