<?php

declare(strict_types=1);

namespace App\Controllers\Notes;

use App\Http\JsonResponse;
use App\Middleware\LoggingMiddleware;
use App\Tasks\AuditTask;
use Sidalex\SwooleApp\Classes\Builder\ErrorResponseBuilder;
use Sidalex\SwooleApp\Classes\Controllers\AbstractController;
use Sidalex\SwooleApp\Classes\Controllers\Route;
use Sidalex\SwooleApp\Classes\Middleware\Middleware;
use Sidalex\SwooleApp\Classes\Tasks\Data\BasicTaskData;
use Swoole\Http\Response;

/**
 * POST /notes {"title": "...", "body": "..."}
 *
 * A transaction on a pooled connection. If anything throws before commit, the connection goes back
 * to the pool anyway, and the PDO factory rolls the open transaction back on return, so the next
 * request never gets a connection stuck inside somebody else's transaction.
 * After the commit, a fire-and-forget task is sent to the task workers.
 */
#[Route(uri: '/notes', method: 'POST')]
#[Middleware(LoggingMiddleware::class)]
final class CreateNote extends AbstractController
{
    use JsonResponse;

    public function execute(): Response
    {
        $input = json_decode((string) $this->request->getContent(), true);
        if (!is_array($input) || trim((string) ($input['title'] ?? '')) === '') {
            return (new ErrorResponseBuilder($this->response))->errorResponse('JSON body with a non-empty "title" is required');
        }

        $id = $this->application->getConnectionPools()->withConnection('db', function (\PDO $db) use ($input): int {
            $db->beginTransaction();
            $statement = $db->prepare('INSERT INTO notes (title, body) VALUES (?, ?)');
            $statement->execute([trim((string) $input['title']), (string) ($input['body'] ?? '')]);
            $id = (int) $db->lastInsertId();
            $db->commit();

            return $id;
        });

        // task() returns at once; the result (if any) is not awaited.
        $this->server->task(new BasicTaskData(AuditTask::class, ['action' => 'note.created', 'id' => $id]));

        return $this->json(['id' => $id], 201);
    }
}
