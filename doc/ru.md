# Пример SwooleApp: путеводитель

Это приложение — небольшой API заметок на [sidalex/swoole-app](https://github.com/SwooleApp/SwooleApp) 0.4.1.
Оно работает с MySQL и Redis и показывает все точки расширения фреймворка. Читайте файлы в порядке этого
руководства: в каждом классе есть комментарий, почему он написан именно так.

* [1. Чем Swoole отличается](#1-чем-swoole-отличается)
* [2. Запуск](#2-запуск)
* [3. Структура проекта](#3-структура-проекта)
* [4. Точка входа: server.php](#4-точка-входа-serverphp)
* [5. Конфигурация](#5-конфигурация)
* [6. Контроллеры и маршрутизация](#6-контроллеры-и-маршрутизация)
* [7. Middleware](#7-middleware)
* [8. Пулы соединений](#8-пулы-соединений)
* [9. Контейнеры состояний](#9-контейнеры-состояний)
* [10. Задачи](#10-задачи)
* [11. Циклические задачи](#11-циклические-задачи)
* [12. Фоновые корутины воркера](#12-фоновые-корутины-воркера)
* [13. Обработчики событий](#13-обработчики-событий)
* [14. Логирование](#14-логирование)
* [15. Собственный диспатчер](#15-собственный-диспатчер)
* [16. Обработчик запросов вместо маршрутизатора](#16-обработчик-запросов-вместо-маршрутизатора)
* [17. Мягкая остановка](#17-мягкая-остановка)
* [18. Практические правила](#18-практические-правила)

## 1. Чем Swoole отличается

В классическом PHP (PHP-FPM) каждый запрос начинается с чистого состояния, а в конце всё выбрасывается.
Сервер Swoole запускается один раз и продолжает работать:

- мастер-процесс читает конфиг и собирает приложение, затем **форкает** процессы-воркеры;
- каждый HTTP-воркер обслуживает много запросов, каждый запрос — в своей **корутине**: пока один запрос ждёт
  MySQL или Redis, воркер обслуживает другие;
- task-воркеры выполняют присланные задачи; фоновые циклы (циклические задачи, фоновые корутины) живут в
  HTTP-воркерах.

Из этого следуют два правила, на которых построен весь пример:

1. **Объекты живут между запросами.** Статические свойства и контейнеры состояний общие для всех запросов
   воркера. Данные запроса хранятся в локальных переменных или в контексте корутины.
2. **Соединения открываются только после fork.** Сокет, открытый в мастере, наследуют все воркеры, и их ответы
   перемешиваются. Соединения берутся из пулов, которые каждый воркер наполняет сам (вживую проблема показана
   в `pool-demo/`).

## 2. Запуск

```bash
docker compose up -d --build
docker compose logs -f app
```

| Сервис | Порт | Что это |
|---|---|---|
| `app` | `82` | Основное приложение (`server.php`) |
| `request-handler` | `83` | Вторая точка входа с обработчиком запросов (`request-handler-server.php`) |
| `mysql`, `redis` | внутри сети | Хранилища |

Маршруты основного приложения:

| Метод и путь | Контроллер | Что показывает |
|---|---|---|
| `GET /` | `Controller` | Простейший контроллер, middleware |
| `GET /health` | `System\HealthController` | `withConnection()` на двух пулах, HTTP 503 при сбое |
| `GET /app/info` | `System\AppInfoController` | Контейнер состояний, флаги хуков корутин |
| `GET /pools/stats` | `System\PoolStatsController` | Статистика пулов, два middleware, API-ключ (`X-Api-Key: change-me`) |
| `GET /upstream` | `System\UpstreamController` | Собственный пул (HTTP-клиенты), флаг функциональности |
| `POST /redis/set/{key}` | `Redis\RedisSetter` | Параметр пути, `connection()` |
| `GET /redis/get/{key}` | `Redis\RedisGetter` | `withConnection()`, 404 |
| `GET /notes?limit=20` | `Notes\ListNotes` | Два пула в одном запросе |
| `GET /notes/{id}` | `Notes\GetNote` | Сопоставление маршрутов по сегментам |
| `POST /notes` | `Notes\CreateNote` | Транзакция, задача без ожидания результата |
| `POST /notes/queue` | `Notes\QueueNote` | Передача работы фоновой корутине |
| `POST /test-task` | `Tasks\TestTaskController` | `taskwait()`, задача в корутине |
| всё остальное | `Http\NotFoundController` | Собственный ответ 404 |

```bash
curl -X POST localhost:82/notes -d '{"title":"first","body":"hello"}'
curl -X POST localhost:82/notes/queue -d '{"title":"from the queue"}'
curl localhost:82/notes
curl -X POST localhost:82/test-task -d '{"a":1}'
curl -H 'X-Api-Key: change-me' localhost:82/pools/stats
curl localhost:83/any/path?x=1
```

## 3. Структура проекта

```
server.php                    точка входа основного приложения
request-handler-server.php    точка входа с обработчиком запросов
config.json                   конфигурация (переопределяется переменными SWOOLE_APP_*)
src/
  Config/                     валидатор конфига
  Controllers/                контроллеры, находятся по namespace (ключ "controllers")
  CyclicJobs/                 периодические задачи
  Dispatcher/                 собственная функция распределения Swoole (по умолчанию выключена)
  Events/                     обработчики событий
  Http/                       контроллер 404, обработчик запросов, помощник для JSON
  Logging/                    логгер PSR-3
  Middleware/                 middleware
  Pool/                       собственная фабрика соединений
  StateContainerInitializers/ контейнеры состояний
  Tasks/                      исполнители задач
  Workers/                    фоновые корутины воркера
pool-demo/                    старые (0.2) и новые пулы: где ломается старый подход
```

## 4. Точка входа: server.php

```php
$config = json_decode(file_get_contents(__DIR__ . '/config.json'));
$config->events = [/* обработчики событий, раздел 13 */];

$app = new Application($config, [MiddlewareConfigValidator::class, AppConfigValidator::class]);
$app->addWorkerCoroutine(function (StopSignal $stop, Application $app, Server $server): void { /* ... */ });

$app->createServer()->start();
```

`createServer()` берёт хост, порт, режим и настройки Swoole из конфига и регистрирует все колбэки Swoole
(`workerStart`, `workerExit`, `workerStop`, `request`, `task`, `finish`...). Писать `$server->on('request', ...)`
больше не нужно.

## 5. Конфигурация

Источники в порядке возрастания приоритета: `config.json` (или собранный вами `stdClass`) → файл `.env` →
переменные окружения `SWOOLE_APP_*` (`__` разделяет уровни вложенности). SwooleApp 0.4 читает окружение через
`getenv()`, поэтому переменные Docker работают без изменения `variables_order`. `docker-compose.yaml` так задаёт
пароль базы и хосты:

```yaml
SWOOLE_APP_connectionPools__db__password: 'app-password'
SWOOLE_APP_CYCLIC_JOBS_STRATEGY: 'ROUND_ROBIN'
```

Ключи, которые использует пример:

| Ключ | Значение |
|---|---|
| `controllers` | Namespace, в которых ищутся классы с `#[Route]` |
| `notFoundController` | Контроллер для запросов, которым не нашёлся маршрут |
| `logger` | Класс логгера PSR-3 |
| `globalMiddlewares` | Middleware вокруг каждого запроса |
| `server` | `host`, `port`, `mode` (`PROCESS` или `BASE`) |
| `SWOOLE` | Настройки сервера Swoole |
| `connectionPools` | Именованные пулы соединений |
| `StateContainerInitiation` | Инициализаторы контейнеров состояний |
| `CyclicJobs`, `cyclic_jobs.strategy` | Циклические задачи и их распределение по воркерам |
| `workerCoroutines` | Классы фоновых корутин |
| `APP` | Настройки самого приложения, читаются через `getConfig()->getConfigFromKey('APP')` |

**Настройки Swoole.** Если конфиг их не задаёт, SwooleApp 0.4 использует `hook_flags = SWOOLE_HOOK_ALL`
(PDO, phpredis, curl и `sleep` переключают корутины, а не блокируют воркер), `reload_async = true` и
`max_wait_time = 10`. В примере `hook_flags` задан по имени — так можно и в JSON: `"hook_flags": "SWOOLE_HOOK_ALL"`.
`task_enable_coroutine: true` запускает каждую задачу в корутине.

**Валидаторы.** Второй аргумент конструктора `Application` — список классов `ConfigValidatorInterface`.
`MiddlewareConfigValidator` входит во фреймворк, `App\Config\AppConfigValidator` проверяет, что нужные примеру
пулы и API-ключ настроены. Все ошибки выводятся вместе, и приложение не запускается.

## 6. Контроллеры и маршрутизация

Контроллер — класс в одном из namespace из `controllers` с атрибутом `#[Route]`, наследник `AbstractController`
с методом `execute()`:

```php
#[Route(uri: '/notes/{id}', method: 'GET')]
final class GetNote extends AbstractController
{
    public function execute(): Response
    {
        $id = (int) $this->uri_params['id'];   // параметр пути
        // $this->request, $this->response, $this->application, $this->server
    }
}
```

- Сегменты `{name}` попадают в `$this->uri_params['name']`, строка запроса — в `$this->request->get`.
- Маршрут совпадает только с путём из того же числа сегментов, завершающий слэш не учитывается.
  `/notes/1` и `/notes/1/` попадают в `GetNote`, `/notes/1/extra` — в контроллер 404.
- `ErrorResponseBuilder` пишет ошибку в JSON: `{"status":"error","message":...,"details":...}`.
- `Http\NotFoundController` заменяет встроенный ответ 404 (ключ `notFoundController`).

## 7. Middleware

Middleware оборачивает контроллер: код до `$next()` выполняется до него, код после `$next()` — после.
Если не вызвать `$next()`, запрос на этом заканчивается (так `ApiKeyMiddleware` отвечает 401).

```php
#[Middleware(LoggingMiddleware::class)]
#[Middleware(ApiKeyMiddleware::class, ['header' => 'X-Api-Key'])]
final class PoolStatsController extends AbstractController
```

Атрибуты выполняются в порядке записи. Второй аргумент `#[Middleware]` передаётся в конструктор
конфигурируемого middleware; `AbstractMiddleware` сохраняет его в `$this->options`.

**Глобальные middleware** (`globalMiddlewares` в `config.json`) оборачивают каждый запрос, который обрабатывает
маршрутизатор, снаружи от контроллера и его middleware, и выполняются также для запросов без маршрута:

```json
"globalMiddlewares": [
  "App\\Middleware\\RequestIdMiddleware",
  {"class": "App\\Middleware\\CorsMiddleware", "options": {"origins": ["http://localhost:3000"], "methods": ["GET", "POST", "OPTIONS"]}}
]
```

- `RequestIdMiddleware` (просто имя класса) берёт `X-Request-Id` вызывающей стороны или создаёт новый, возвращает
  его в ответе и кладёт в контекст корутины; логгер добавляет его в каждую строку этого запроса.
- `CorsMiddleware` (объект с опциями) добавляет заголовки CORS и сам отвечает на предварительные запросы браузера
  `OPTIONS` к любому пути, без контроллера.

Полный порядок для `GET /pools/stats`: `RequestIdMiddleware → CorsMiddleware → LoggingMiddleware →
ApiKeyMiddleware → PoolStatsController`. С обработчиком запросов глобальные middleware не выполняются (раздел 16).

## 8. Пулы соединений

Пулы описываются в `connectionPools`. Каждый воркер открывает свои соединения при первом использовании, после
fork, и закрывает их при остановке.

```json
"db":    { "factory": "pdo",   "dsn": "mysql:host=...", "username": "app", "initCommands": ["CREATE TABLE IF NOT EXISTS ..."], "size": 4 },
"redis": { "factory": "redis", "host": "redis", "port": 6379, "size": 8 },
"self":  { "factory": "App\\Pool\\HttpClientFactory", "host": "127.0.0.1", "port": 9501, "size": 2 }
```

Параметры пула: `size` (соединений на воркер), `waitTimeout` (сколько секунд ждать свободное соединение, потом
`PoolTimeoutException`), `maxIdleTime`, `maxLifetime`. Остальные ключи передаются фабрике.

Два способа взять соединение:

```php
// До конца запроса: вернётся в пул сам, когда завершится корутина запроса.
$redis = $this->application->getConnectionPools()->connection('redis');

// На один блок кода: вернётся сразу после колбэка, даже если он бросил исключение.
$value = $pools->withConnection('redis', fn(\Redis $redis) => $redis->get($key));
```

`connection()` удобен в контроллерах, `withConnection()` — в циклах (циклические задачи, фоновые корутины,
задачи), которые иначе держали бы соединение вечно.

При возврате фабрика сбрасывает соединение: PDO-фабрика откатывает забытую транзакцию, Redis-фабрика
выбрасывает соединение, оставленное внутри `MULTI` или с другой выбранной базой. `CreateNote` на это
опирается: если внутри транзакции что-то упадёт, следующий запрос не получит соединение, застрявшее в ней.

`App\Pool\HttpClientFactory` — собственная фабрика (`ConfigurableConnectionFactoryInterface`): keep-alive
HTTP-клиенты к внешнему сервису. На ней видны четыре метода любой фабрики: `create`, `isUsable` (проверяется
перед выдачей простаивающего соединения), `reset` (при возврате; исключение — соединение выбрасывается) и `close`.

## 9. Контейнеры состояний

Контейнер состояний собирается один раз в мастере до fork, каждый воркер получает копию.
`AppInfoInitializer` собирает неизменяемый `AppInfo` (имя, версия, флаги функциональности):

```php
$info = $this->application->getStateContainer()->getContainer(AppInfoInitializer::KEY);
if ($info->isEnabled('upstream')) { /* ... */ }
```

Храните там настройки, флаги и справочники, **но не соединения**. В версии 0.2 пример держал пул Redis в
контейнере состояний; `pool-demo/` показывает, к каким перепутанным ответам это приводит.

## 10. Задачи

Задачи выполняются в task-воркерах. Задача — объект `TaskDataInterface` (обычно `BasicTaskData`) с именем класса
исполнителя, который наследует `AbstractTaskExecutor` и возвращает `TaskResulted`.

```php
// С ожиданием результата: ждёт только корутина этого запроса, воркер продолжает обслуживать другие.
$result = $this->server->taskwait(new BasicTaskData(TasksExample::class, ['data' => $body]), 10);

// Без ожидания.
$this->server->task(new BasicTaskData(AuditTask::class, ['action' => 'note.created', 'id' => $id]));
```

С `task_enable_coroutine: true` каждая задача выполняется в корутине: `TasksExample` вызывает `Coroutine::sleep()`,
не блокируя другие задачи, а `AuditTask` берёт соединение Redis из пула своего task-воркера.
`taskwait()` при таймауте возвращает `false`; `getResult()` неуспешной задачи бросает `TaskException`.

## 11. Циклические задачи

Циклическая задача наследует `AbstractCyclicJob`, задаёт `$timeSleep` (интервал) и `$startupSleep` (задержку
после старта воркера, можно `0`) и реализует `runJob()`.

| Стратегия | Кто выполняет задачи |
|---|---|
| `ALL_WORKERS` (по умолчанию) | Каждый HTTP-воркер выполняет каждую задачу |
| `ROUND_ROBIN` | Задачи распределяются по воркерам, каждая выполняется в одном |
| `DEDICATED_WORKER` | Воркер 0 выполняет все задачи и не получает HTTP-запросов |

В примере `ROUND_ROBIN`: `NotesStatsJob` (раз в 10 с пишет статистику в Redis) и `NotesCleanupJob` (раз в час)
попадают в разные воркеры — в стартовом логе видно, в какие. Паузы между запусками выдерживает фреймворк, и при
остановке воркера они сразу прерываются.

## 12. Фоновые корутины воркера

Фоновая корутина — долгоживущий цикл в каждом HTTP-воркере: потребитель очереди, обновление кэша.
`NotesQueueConsumer` (ключ `workerCoroutines`) забирает заметки, поставленные в очередь через `POST /notes/queue`,
из списка Redis и сохраняет их в MySQL. Вторую `server.php` добавляет в коде через `addWorkerCoroutine()`:
раз в минуту она пишет в лог статистику пулов.

Каждая получает `StopSignal` воркера:

```php
while ($stop->sleep(60.0)) {        // false, как только воркер останавливается
    // ...
}
```

Правила: ждите через `$stop->sleep()` или короткие блокирующие вызовы (BLPOP с таймаутом 1 с), но не через
долгий `Coroutine::sleep()`; берите соединения на каждую итерацию; ловите свои ошибки сами (исключение завершает
корутину и пишется в лог).

## 13. Обработчики событий

`config->events` добавляет код до или после обработки события Swoole фреймворком: `workerStart`, `workerExit`,
`workerStop`, `request`, `task`, `connect`, `close`. Обработчики — замыкания, пары `[класс, метод]` или
вызываемые классы; ключ — приоритет (меньший выполняется раньше); первым аргументом всегда приходит `Application`.
Так как в обработчиках callable, `server.php` задаёт их в PHP.

- `RequestTimer` (`request`, до и после) замеряет время каждого запроса и хранит момент начала в
  `Coroutine::getContext()`, а не в статическом свойстве. Обработчики `request` выполняются снаружи глобальных
  middleware: `before` — первым, `after` — после отправки ответа.
- `WorkerLifecycleHandler` пишет в лог `workerStart`, `workerExit` (воркер начал останавливаться, event loop
  ещё работает) и `workerStop` (последний момент; сразу после него закрываются пулы).
- Замыкание на `task` / `after` получает результат задачи последним аргументом.

## 14. Логирование

Фреймворк пишет через логгер PSR-3. Пример выбирает `App\Logging\StdoutLogger` ключом `logger`: одна строка на
запись в stdout, который показывает `docker logs` (`LOG_LEVEL=debug` — подробнее). Так же подключается любой
логгер PSR-3, или его можно передать напрямую: `new Application($config, logger: $monolog)`. Ваш код получает тот
же логгер через `$app->getLogger()`; через него пишут и пулы с фабриками соединений.
Внутри запроса логгер добавляет `[req <id>]` — идентификатор, который `RequestIdMiddleware` хранит в контексте корутины.

## 15. Собственный диспатчер

`App\Dispatcher\StickyClientDispatcher` (`DispatcherInterface`) возвращает функцию `dispatch_func` Swoole,
которая выбирает воркер для каждого соединения. По умолчанию выключен, включается переменной
`SWOOLE_APP_DISPATCHER=App\Dispatcher\StickyClientDispatcher`. Стратегия `DEDICATED_WORKER` ставит свою функцию
распределения.

## 16. Обработчик запросов вместо маршрутизатора

`request-handler-server.php` (порт 83) отдаёт каждый запрос одному `RequestHandlerInterface`
(`App\Http\JsonApiKernel`) вместо маршрутизатора и контроллеров. Так подключается стек PSR-15 или другой
фреймворк, а жизненный цикл SwooleApp (конфиг, логгер, пулы, циклические задачи, фоновые корутины) остаётся.

```php
$app->setRequestHandler(new JsonApiKernel());   // или в конфиге: "requestHandler": "App\\Http\\JsonApiKernel"
```

## 17. Мягкая остановка

```bash
time docker compose stop app
```

По SIGTERM каждый воркер получает `workerExit`: сигнал остановки будит циклические задачи и фоновые корутины,
текущий запрос доводится до конца, выполняется `workerStop`, пулы закрывают соединения. Пример
останавливается примерно за секунду (таймаут BLPOP у потребителя очереди). До версии 0.4 сервер с циклическими
задачами висел до `max_wait_time` и завершался с "all coroutines are asleep - deadlock".

## 18. Практические правила

- Данные запроса — в локальных переменных или `Coroutine::getContext()`, но не в статических свойствах.
- Соединения — только из пулов. Не в контейнерах состояний, не в статических свойствах и не в мастер-процессе.
- Долгие ожидания в фоновых циклах — через `$stop->sleep()`.
- Блокирующий код, который Swoole не умеет перехватывать (тяжёлые вычисления, неподдерживаемые расширения), —
  в задачу.
- Воркеры не делят память: у каждого свои пулы, кэши и статические свойства.
