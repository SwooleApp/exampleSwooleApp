<?php

declare(strict_types=1);

namespace App\Controllers\Notes;

use App\Http\JsonResponse;
use App\Workers\NotesQueueConsumer;
use Sidalex\SwooleApp\Classes\Builder\ErrorResponseBuilder;
use Sidalex\SwooleApp\Classes\Controllers\AbstractController;
use Sidalex\SwooleApp\Classes\Controllers\Route;
use Swoole\Http\Response;

/**
 * POST /notes/queue {"title": "..."} — answers 202 at once; the NotesQueueConsumer worker coroutine
 * stores the note in the background.
 */
#[Route(uri: '/notes/queue', method: 'POST')]
final class QueueNote extends AbstractController
{
    use JsonResponse;

    public function execute(): Response
    {
        $input = json_decode((string) $this->request->getContent(), true);
        if (!is_array($input) || trim((string) ($input['title'] ?? '')) === '') {
            return (new ErrorResponseBuilder($this->response))->errorResponse('JSON body with a non-empty "title" is required');
        }

        $length = $this->application->getConnectionPools()->withConnection(
            'redis',
            fn(\Redis $redis) => $redis->rPush(NotesQueueConsumer::QUEUE, json_encode($input)),
        );

        return $this->json(['queued' => true, 'queueLength' => $length], 202);
    }
}
