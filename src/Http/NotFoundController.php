<?php

declare(strict_types=1);

namespace App\Http;

use Sidalex\SwooleApp\Classes\Controllers\AbstractController;
use Swoole\Http\Response;

/**
 * Answers requests no route matches ("notFoundController" in config.json).
 * It lives outside the "controllers" namespace, because it has no #[Route].
 */
final class NotFoundController extends AbstractController
{
    public function execute(): Response
    {
        $this->response->status(404);
        $this->response->header('Content-Type', 'application/json');
        $this->response->end(json_encode([
            'error' => 'not_found',
            'path' => $this->request->server['request_uri'] ?? '/',
            'hint' => 'See README.md for the list of routes',
        ]));

        return $this->response;
    }
}
