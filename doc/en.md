# SwooleApp example: a guided tour

This application is a small notes API on top of [sidalex/swoole-app](https://github.com/SwooleApp/SwooleApp) 0.4.1.
It uses MySQL and Redis and shows every extension point of the framework. Read the files in the order of this
guide; each class has a comment explaining why it is written the way it is.

* [1. Why Swoole is different](#1-why-swoole-is-different)
* [2. Running the example](#2-running-the-example)
* [3. Project structure](#3-project-structure)
* [4. Entry point: server.php](#4-entry-point-serverphp)
* [5. Configuration](#5-configuration)
* [6. Controllers and routing](#6-controllers-and-routing)
* [7. Middleware](#7-middleware)
* [8. Connection pools](#8-connection-pools)
* [9. State containers](#9-state-containers)
* [10. Tasks](#10-tasks)
* [11. Cyclic jobs](#11-cyclic-jobs)
* [12. Worker coroutines](#12-worker-coroutines)
* [13. Event handlers](#13-event-handlers)
* [14. Logging](#14-logging)
* [15. Custom dispatcher](#15-custom-dispatcher)
* [16. Request handler instead of the router](#16-request-handler-instead-of-the-router)
* [17. Graceful stop](#17-graceful-stop)
* [18. Rules of thumb](#18-rules-of-thumb)

## 1. Why Swoole is different

In classic PHP (PHP-FPM) every request starts from a clean state, and everything is thrown away at the end.
A Swoole server starts once and keeps running:

- the master process reads the config and builds the application, then **forks** worker processes;
- every HTTP worker serves many requests, each request in its own **coroutine**; while one request waits for
  MySQL or Redis, the worker serves others;
- task workers run tasks you send them; background loops (cyclic jobs, worker coroutines) live in HTTP workers.

Two consequences shape the whole example:

1. **Objects live between requests.** Static properties and state containers are shared by all requests of a
   worker. Per-request data goes to local variables or the coroutine context.
2. **Connections must be opened after the fork.** A socket opened in the master is inherited by every worker,
   and their replies get mixed up. Connections come from connection pools that every worker fills itself
   (`pool-demo/` demonstrates the problem live).

## 2. Running the example

```bash
docker compose up -d --build
docker compose logs -f app
```

| Service | Port | What it is |
|---|---|---|
| `app` | `82` | The main application (`server.php`) |
| `request-handler` | `83` | Second entry point with a request handler (`request-handler-server.php`) |
| `mysql`, `redis` | internal | Storage |

Routes of the main application:

| Method and path | Controller | Shows |
|---|---|---|
| `GET /` | `Controller` | The simplest controller, middleware |
| `GET /health` | `System\HealthController` | `withConnection()` on two pools, HTTP 503 when degraded |
| `GET /app/info` | `System\AppInfoController` | State container, coroutine hook flags |
| `GET /pools/stats` | `System\PoolStatsController` | Pool statistics, two middleware, API key (`X-Api-Key: change-me`) |
| `GET /upstream` | `System\UpstreamController` | A pool of your own (HTTP clients), feature flag |
| `POST /redis/set/{key}` | `Redis\RedisSetter` | Path parameter, `connection()` |
| `GET /redis/get/{key}` | `Redis\RedisGetter` | `withConnection()`, 404 |
| `GET /notes?limit=20` | `Notes\ListNotes` | Two pools in one request |
| `GET /notes/{id}` | `Notes\GetNote` | Route matching by segments |
| `POST /notes` | `Notes\CreateNote` | Transaction, fire-and-forget task |
| `POST /notes/queue` | `Notes\QueueNote` | Hands work to a worker coroutine |
| `POST /test-task` | `Tasks\TestTaskController` | `taskwait()`, coroutine task |
| anything else | `Http\NotFoundController` | Custom 404 |

```bash
curl -X POST localhost:82/notes -d '{"title":"first","body":"hello"}'
curl -X POST localhost:82/notes/queue -d '{"title":"from the queue"}'
curl localhost:82/notes
curl -X POST localhost:82/test-task -d '{"a":1}'
curl -H 'X-Api-Key: change-me' localhost:82/pools/stats
curl localhost:83/any/path?x=1
```

## 3. Project structure

```
server.php                    entry point of the main application
request-handler-server.php    entry point with a request handler
config.json                   configuration (overridden by SWOOLE_APP_* variables)
src/
  Config/                     config validator
  Controllers/                controllers, found by namespace (config "controllers")
  CyclicJobs/                 periodic jobs
  Dispatcher/                 custom Swoole dispatch function (off by default)
  Events/                     event handlers
  Http/                       404 controller, request handler, JSON helper
  Logging/                    PSR-3 logger
  Middleware/                 middleware
  Pool/                       connection factory of your own
  StateContainerInitializers/ state containers
  Tasks/                      task executors
  Workers/                    worker coroutines
pool-demo/                    old (0.2) vs new pools, where the old approach breaks
```

## 4. Entry point: server.php

```php
$config = json_decode(file_get_contents(__DIR__ . '/config.json'));
$config->events = [/* event handlers, see section 13 */];

$app = new Application($config, [MiddlewareConfigValidator::class, AppConfigValidator::class]);
$app->addWorkerCoroutine(function (StopSignal $stop, Application $app, Server $server): void { /* ... */ });

$app->createServer()->start();
```

`createServer()` takes host, port, mode and Swoole settings from the config and registers all Swoole callbacks
(`workerStart`, `workerExit`, `workerStop`, `request`, `task`, `finish`...). You no longer write
`$server->on('request', ...)`.

## 5. Configuration

Sources, from lowest to highest priority: `config.json` (or a `stdClass` you build) → `.env` file →
environment variables `SWOOLE_APP_*` (`__` separates nesting levels). SwooleApp 0.4 reads the environment with
`getenv()`, so Docker variables work without changing `variables_order`. `docker-compose.yaml` uses this to set
the database password and the hosts:

```yaml
SWOOLE_APP_connectionPools__db__password: 'app-password'
SWOOLE_APP_CYCLIC_JOBS_STRATEGY: 'ROUND_ROBIN'
```

Keys used by the example:

| Key | Meaning |
|---|---|
| `controllers` | Namespaces scanned for classes with `#[Route]` |
| `notFoundController` | Controller for requests no route matches |
| `logger` | PSR-3 logger class |
| `globalMiddlewares` | Middlewares around every request |
| `server` | `host`, `port`, `mode` (`PROCESS` or `BASE`) |
| `SWOOLE` | Swoole server settings |
| `connectionPools` | Named connection pools |
| `StateContainerInitiation` | State container initializers |
| `CyclicJobs`, `cyclic_jobs.strategy` | Cyclic jobs and how they are spread over workers |
| `workerCoroutines` | Worker coroutine classes |
| `APP` | Settings of the application itself, read with `getConfig()->getConfigFromKey('APP')` |

**Swoole settings.** If the config does not set them, SwooleApp 0.4 uses `hook_flags = SWOOLE_HOOK_ALL`
(PDO, phpredis, curl and `sleep` switch coroutines instead of blocking the worker), `reload_async = true` and
`max_wait_time = 10`. The example sets `hook_flags` by name, which works in JSON:
`"hook_flags": "SWOOLE_HOOK_ALL"`. `task_enable_coroutine: true` makes every task run in a coroutine.

**Validators.** The second argument of the `Application` constructor is a list of `ConfigValidatorInterface`
classes. `MiddlewareConfigValidator` comes with the framework; `App\Config\AppConfigValidator` checks that the
pools and the API key the example needs are configured. All errors are reported together, and the application
does not start.

## 6. Controllers and routing

A controller is a class in one of the `controllers` namespaces with a `#[Route]` attribute; it extends
`AbstractController` and implements `execute()`:

```php
#[Route(uri: '/notes/{id}', method: 'GET')]
final class GetNote extends AbstractController
{
    public function execute(): Response
    {
        $id = (int) $this->uri_params['id'];   // path parameter
        // $this->request, $this->response, $this->application, $this->server
    }
}
```

- `{name}` segments become `$this->uri_params['name']`; the query string is in `$this->request->get`.
- A route matches only paths with the same number of segments; a trailing slash is ignored.
  `/notes/1` and `/notes/1/` reach `GetNote`, `/notes/1/extra` reaches the 404 controller.
- `ErrorResponseBuilder` writes a JSON error: `{"status":"error","message":...,"details":...}`.
- `Http\NotFoundController` replaces the built-in 404 answer (config `notFoundController`).

## 7. Middleware

Middleware wraps a controller: code before `$next()` runs before it, code after `$next()` runs after it.
Not calling `$next()` stops the request (that is how `ApiKeyMiddleware` answers 401).

```php
#[Middleware(LoggingMiddleware::class)]
#[Middleware(ApiKeyMiddleware::class, ['header' => 'X-Api-Key'])]
final class PoolStatsController extends AbstractController
```

Attributes run in the order they are written. The second argument of `#[Middleware]` is passed to the
constructor of a configurable middleware; `AbstractMiddleware` stores it in `$this->options`.

**Global middlewares** (`globalMiddlewares` in `config.json`) wrap every request the router handles, around the
controller and its own middlewares, and also run for requests without a route:

```json
"globalMiddlewares": [
  "App\\Middleware\\RequestIdMiddleware",
  {"class": "App\\Middleware\\CorsMiddleware", "options": {"origins": ["http://localhost:3000"], "methods": ["GET", "POST", "OPTIONS"]}}
]
```

- `RequestIdMiddleware` (plain class name) takes the caller's `X-Request-Id` or creates one, returns it in the
  response and keeps it in the coroutine context; the logger adds it to every line of the request.
- `CorsMiddleware` (object with options) adds CORS headers and answers browser preflight `OPTIONS` requests to
  any path itself, without a controller.

The full order for `GET /pools/stats` is `RequestIdMiddleware → CorsMiddleware → LoggingMiddleware →
ApiKeyMiddleware → PoolStatsController`. Global middlewares do not run with a request handler (section 16).

## 8. Connection pools

Pools are described in `connectionPools`. Each worker opens its own connections on first use, after the fork,
and closes them when it stops.

```json
"db":    { "factory": "pdo",   "dsn": "mysql:host=...", "username": "app", "initCommands": ["CREATE TABLE IF NOT EXISTS ..."], "size": 4 },
"redis": { "factory": "redis", "host": "redis", "port": 6379, "size": 8 },
"self":  { "factory": "App\\Pool\\HttpClientFactory", "host": "127.0.0.1", "port": 9501, "size": 2 }
```

Pool options: `size` (connections per worker), `waitTimeout` (seconds to wait for a free connection, then
`PoolTimeoutException`), `maxIdleTime`, `maxLifetime`. Other keys go to the factory.

Two ways to borrow a connection:

```php
// For the rest of the request: returned automatically when the request coroutine ends.
$redis = $this->application->getConnectionPools()->connection('redis');

// For one block of code: returned right after the callback, even if it throws.
$value = $pools->withConnection('redis', fn(\Redis $redis) => $redis->get($key));
```

Use `connection()` in controllers and `withConnection()` in loops (cyclic jobs, worker coroutines, tasks),
which would otherwise hold a connection forever.

On return the factory resets the connection: the PDO factory rolls back a forgotten transaction, and the Redis
factory discards a connection left inside `MULTI` or with another database selected. `CreateNote` relies on
this: if anything throws inside the transaction, the next request never gets a connection stuck in it.

`App\Pool\HttpClientFactory` is a factory of your own (`ConfigurableConnectionFactoryInterface`): keep-alive
HTTP clients to an upstream service. It shows the four methods every factory implements: `create`, `isUsable`
(checked before an idle connection is handed out), `reset` (on return; throw to discard) and `close`.

## 9. State containers

A state container is built once in the master, before the fork, and every worker gets a copy.
`AppInfoInitializer` builds an immutable `AppInfo` (name, version, feature flags):

```php
$info = $this->application->getStateContainer()->getContainer(AppInfoInitializer::KEY);
if ($info->isEnabled('upstream')) { /* ... */ }
```

Keep settings, flags and lookup tables there, **never connections**. In 0.2 the example kept a Redis pool in a
state container; `pool-demo/` shows the mixed-up replies this causes.

## 10. Tasks

Tasks run in task workers. A task is a `TaskDataInterface` object (usually `BasicTaskData`) naming an executor
class, which extends `AbstractTaskExecutor` and returns a `TaskResulted`.

```php
// Wait for the result: only this request's coroutine waits, the worker keeps serving.
$result = $this->server->taskwait(new BasicTaskData(TasksExample::class, ['data' => $body]), 10);

// Fire and forget.
$this->server->task(new BasicTaskData(AuditTask::class, ['action' => 'note.created', 'id' => $id]));
```

With `task_enable_coroutine: true` each task runs in a coroutine: `TasksExample` uses `Coroutine::sleep()`
without blocking other tasks, and `AuditTask` borrows a Redis connection from the pool of its task worker.
`taskwait()` returns `false` on timeout; `getResult()` of a failed task throws `TaskException`.

## 11. Cyclic jobs

A cyclic job extends `AbstractCyclicJob`, sets `$timeSleep` (interval) and `$startupSleep` (delay after the
worker starts; `0` is allowed) and implements `runJob()`.

| Strategy | Who runs the jobs |
|---|---|
| `ALL_WORKERS` (default) | Every HTTP worker runs every job |
| `ROUND_ROBIN` | Jobs are spread over the workers; each job runs in one worker |
| `DEDICATED_WORKER` | Worker 0 runs all jobs and receives no HTTP requests |

The example uses `ROUND_ROBIN`: `NotesStatsJob` (every 10 s, numbers to Redis) and `NotesCleanupJob` (every hour)
end up in different workers; the start-up log shows which. Sleeping between runs is the framework's job, and
the sleep ends at once when the worker stops.

## 12. Worker coroutines

A worker coroutine is a long-running loop started in every HTTP worker: a queue consumer, a cache refresher.
`NotesQueueConsumer` (config `workerCoroutines`) takes notes queued by `POST /notes/queue` from a Redis list
and stores them in MySQL. `server.php` adds a second one in code with `addWorkerCoroutine()`: a heartbeat that
logs pool statistics every minute.

Each gets the worker's `StopSignal`:

```php
while ($stop->sleep(60.0)) {        // false as soon as the worker stops
    // ...
}
```

Rules: wait with `$stop->sleep()` or short blocking calls (BLPOP with a 1 s timeout), never with a long
`Coroutine::sleep()`; borrow connections per iteration; catch your own errors (an exception ends the coroutine
and is logged).

## 13. Event handlers

`config->events` adds code before or after the framework's handling of a Swoole event: `workerStart`,
`workerExit`, `workerStop`, `request`, `task`, `connect`, `close`. Handlers are closures, `[class, method]`
pairs or invokable classes, keyed by priority (lower runs first), and always get the `Application` first.
Because they hold callables, `server.php` adds them in PHP.

- `RequestTimer` (`request`, before and after) measures every request; it keeps the start time in
  `Coroutine::getContext()`, not in a static property. `request` handlers run outside the global middlewares:
  `before` first, `after` once the response is sent.
- `WorkerLifecycleHandler` logs `workerStart`, `workerExit` (the worker begins to stop; the event loop still
  runs) and `workerStop` (the last moment; pools are closed right after it).
- A closure on `task` / `after` gets the task result as the last argument.

## 14. Logging

The framework writes through a PSR-3 logger. The example selects `App\Logging\StdoutLogger` with the `logger`
config key: one line per record on stdout, which `docker logs` shows (`LOG_LEVEL=debug` shows more). Any PSR-3
logger can be used the same way, or passed directly: `new Application($config, logger: $monolog)`. Your own code
gets the same logger with `$app->getLogger()`; pools and connection factories log through it too.
Inside a request the logger adds `[req <id>]`, the id `RequestIdMiddleware` keeps in the coroutine context.

## 15. Custom dispatcher

`App\Dispatcher\StickyClientDispatcher` (`DispatcherInterface`) returns a Swoole `dispatch_func` that picks the
worker for every connection. It is off by default; enable it with
`SWOOLE_APP_DISPATCHER=App\Dispatcher\StickyClientDispatcher`. The `DEDICATED_WORKER` strategy installs a
dispatch function of its own.

## 16. Request handler instead of the router

`request-handler-server.php` (port 83) sends every request to one `RequestHandlerInterface`
(`App\Http\JsonApiKernel`) instead of the router and controllers. This is how a PSR-15 stack or another framework
is plugged in while keeping the SwooleApp lifecycle (config, logger, pools, cyclic jobs, worker coroutines).

```php
$app->setRequestHandler(new JsonApiKernel());   // or config: "requestHandler": "App\\Http\\JsonApiKernel"
```

## 17. Graceful stop

```bash
time docker compose stop app
```

On SIGTERM each worker gets `workerExit`: the stop signal wakes cyclic jobs and worker coroutines, the request in
progress is finished, `workerStop` runs and pools close their connections. The example stops in about a second
(the BLPOP timeout of the queue consumer). Before 0.4 a server with cyclic jobs hung until `max_wait_time` and
ended with "all coroutines are asleep - deadlock".

## 18. Rules of thumb

- Per-request data: local variables or `Coroutine::getContext()`, never static properties.
- Connections: only from pools. Never in state containers, static properties or the master process.
- Long waits in background loops: `$stop->sleep()`.
- Blocking code that Swoole cannot hook (CPU-heavy work, unsupported extensions): a task.
- Workers do not share memory: each has its own pools, caches and static properties.
