# SwooleApp example application

Example application for [sidalex/swoole-app](https://github.com/SwooleApp/SwooleApp) 0.4.1: an HTTP API with
MySQL and Redis that uses every extension point of the framework.

```bash
docker compose up -d --build
curl localhost:82/health
```

| Topic | Where in the example |
|---|---|
| Entry point, config, validators, events | `server.php`, `config.json`, `src/Config`, `src/Events` |
| Controllers, routes, path parameters | `src/Controllers` |
| Middleware: global (from the config) and per controller, plain and configurable | `config.json` → `globalMiddlewares`, `src/Middleware` |
| Custom 404 controller, JSON errors | `src/Http/NotFoundController.php`, `ErrorResponseBuilder` |
| Connection pools: PDO, Redis, your own factory | `config.json` → `connectionPools`, `src/Pool` |
| State containers | `src/StateContainerInitializers` |
| Tasks: `taskwait()`, `task()`, coroutine tasks | `src/Tasks`, `src/Controllers/Tasks`, `CreateNote` |
| Cyclic jobs and their strategies | `src/CyclicJobs` |
| Worker coroutines and `StopSignal` | `src/Workers`, `server.php` |
| PSR-3 logger | `src/Logging` |
| Custom dispatcher | `src/Dispatcher` |
| Request handler instead of the router | `request-handler-server.php`, `src/Http/JsonApiKernel.php` |
| Why pools must not live in state containers | `pool-demo/` |

## English Description

[Detailed description of the sample application](/doc/en.md)

## Описание на русском

[Подробное описание приложения-примера](/doc/ru.md)
