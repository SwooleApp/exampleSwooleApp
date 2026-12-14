<?php
// Sends requests to the demo server and summarises what came back.
//   php client.php load   — 200 concurrent requests to /whoami
//   php client.php tx     — a transaction fails, then three ordinary reads
declare(strict_types=1);

$host = getenv('APP_HOST') ?: 'app';
$mode = $argv[1] ?? 'load';

function request(string $host, string $method, string $path): array
{
    $client = new Swoole\Coroutine\Http\Client($host, 9501);
    $client->set(['timeout' => 5]);
    $client->setMethod($method);
    $client->execute($path);
    $body = json_decode((string) $client->body, true);

    return is_array($body) ? $body : ['error' => $client->statusCode < 0 ? 'no response (worker crashed?)' : "HTTP {$client->statusCode}"];
}

Swoole\Coroutine\run(function () use ($host, $mode): void {
    for ($i = 0; $i < 100 && !isset(request($host, 'GET', '/whoami?n=warmup')['pid']); $i++) {
        Swoole\Coroutine::sleep(0.1);
    }

    if ($mode === 'tx') {
        echo '  set price 100   -> ', json_encode(request($host, 'GET', '/price?set=100')), "\n";
        echo '  failed MULTI    -> ', json_encode(request($host, 'POST', '/tx-fail')), "\n";
        for ($i = 1; $i <= 3; $i++) {
            echo "  read price #$i  -> ", json_encode(request($host, 'GET', '/price')), "\n";
        }
        return;
    }

    $results = [];
    $wg = new Swoole\Coroutine\WaitGroup();
    for ($i = 0; $i < 200; $i++) {
        $wg->add();
        go(function () use ($host, $i, &$results, $wg): void {
            $results[] = request($host, 'GET', "/whoami?n=$i");
            $wg->done();
        });
    }
    $wg->wait();

    $clientsByWorker = [];
    $wrong = 0;
    $errors = [];
    foreach ($results as $r) {
        if (isset($r['error'])) {
            $errors[$r['error']] = ($errors[$r['error']] ?? 0) + 1;
            continue;
        }
        $clientsByWorker[$r['pid']][$r['client']] = true;
        $wrong += $r['ok'] ? 0 : 1;
    }

    $owners = [];
    foreach ($clientsByWorker as $pid => $clients) {
        ksort($clients);
        echo "  worker $pid used Redis connections: ", implode(', ', array_keys($clients)), "\n";
        foreach (array_keys($clients) as $client) {
            $owners[$client][$pid] = true;
        }
    }
    $shared = array_keys(array_filter($owners, fn (array $pids) => count($pids) > 1));

    echo '  workers that answered: ', count($clientsByWorker), " (2 configured; more means workers crashed and restarted)\n";
    echo '  connections used by more than one worker: ', $shared === [] ? 'none' : implode(', ', $shared), "\n";
    echo "  wrong values (read back something else than written): $wrong of ", count($results), "\n";
    echo '  errors: ', $errors === [] ? 'none' : json_encode($errors, JSON_UNESCAPED_UNICODE), "\n";
});
