<?php

declare(strict_types=1);

namespace App\Http;

use Swoole\Http\Response;

trait JsonResponse
{
    protected function json(mixed $data, int $status = 200): Response
    {
        $this->response->status($status);
        $this->response->header('Content-Type', 'application/json');
        $this->response->end(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $this->response;
    }
}
