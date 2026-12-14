<?php

declare(strict_types=1);

namespace App\Controllers\Tasks;

use App\Http\JsonResponse;
use App\Middleware\LoggingMiddleware;
use App\Tasks\TasksExample;
use Sidalex\SwooleApp\Classes\Builder\ErrorResponseBuilder;
use Sidalex\SwooleApp\Classes\Controllers\AbstractController;
use Sidalex\SwooleApp\Classes\Controllers\Route;
use Sidalex\SwooleApp\Classes\Middleware\Middleware;
use Sidalex\SwooleApp\Classes\Tasks\Data\BasicTaskData;
use Sidalex\SwooleApp\Classes\Tasks\TaskResulted;
use Swoole\Http\Response;

/**
 * POST /test-task {"any": "json"} — runs a task in a task worker and waits for its result.
 * taskwait() suspends only this request's coroutine; the worker keeps serving other requests.
 */
#[Route(uri: '/test-task', method: 'POST')]
#[Middleware(LoggingMiddleware::class)]
final class TestTaskController extends AbstractController
{
    use JsonResponse;

    public function execute(): Response
    {
        $body = (string) $this->request->getContent();
        if (!json_validate($body)) {
            return (new ErrorResponseBuilder($this->response))->errorResponse('Bad request: body is not valid JSON');
        }

        $result = $this->server->taskwait(new BasicTaskData(TasksExample::class, ['data' => $body]), 10);

        if (!$result instanceof TaskResulted) {
            return (new ErrorResponseBuilder($this->response))->errorResponse('Task timed out', 504);
        }
        if (!$result->isSuccess()) {
            // getResult() of a failed task throws TaskException with the error.
            return (new ErrorResponseBuilder($this->response))->errorResponse('Task failed', 500);
        }

        return $this->json(['task' => $result->getResult()]);
    }
}
