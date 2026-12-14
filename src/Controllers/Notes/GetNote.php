<?php

declare(strict_types=1);

namespace App\Controllers\Notes;

use App\Http\JsonResponse;
use Sidalex\SwooleApp\Classes\Controllers\AbstractController;
use Sidalex\SwooleApp\Classes\Controllers\Route;
use Swoole\Http\Response;

/**
 * GET /notes/{id}. A route matches only paths with the same number of segments:
 * /notes/5 and /notes/5/ match, /notes/5/extra does not (it goes to the NotFoundController).
 */
#[Route(uri: '/notes/{id}', method: 'GET')]
final class GetNote extends AbstractController
{
    use JsonResponse;

    public function execute(): Response
    {
        $note = $this->application->getConnectionPools()->withConnection('db', function (\PDO $db): array|false {
            $statement = $db->prepare('SELECT * FROM notes WHERE id = ?');
            $statement->execute([(int) $this->uri_params['id']]);

            return $statement->fetch(\PDO::FETCH_ASSOC);
        });

        return $note === false
            ? $this->json(['error' => 'not_found'], 404)
            : $this->json($note);
    }
}
