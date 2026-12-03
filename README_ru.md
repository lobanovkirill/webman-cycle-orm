# 🚀 Cycle ORM для фреймворка Webman

**Корутино-безопасная интеграция Cycle ORM 2.x с [webman](https://github.com/walkor/webman)** — сверхбыстрым PHP-фреймворком на базе Workerman. Паттерны Data Mapper и Unit of Work, подключаемые стратегии подключения, версионированные миграции и полностью ленивая архитектура, следующая принципам SOLID.

Пакет был портирован и полностью переработан для фреймворка Webman из [hyperf-cycle](https://github.com/liuzhanpeng/hyperf-cycle/tree/master).

**Требования:**
- PHP **>= 8.4**
- Cycle ORM **2.x**, Cycle Database **2.x**
- Полная **корутино-безопасность**: работает с рантаймами Workerman **Fibers**, **Swoole** и **Swow** (изоляция контекста корутин в webman)
- Драйверы: **MySQL**, **PostgreSQL**, **SQLite**, **SQL Server** (всё, что поддерживает `cycle/database`)

---

## Возможности

- **Корутино-безопасный DatabaseManager** — один экземпляр `Database` на запрос/корутину; аренда (lease) освобождается автоматически при завершении контекста запроса. Никаких утечек соединений и транзакций между запросами.
- **Три подключаемые стратегии подключения** — `per-context`, `pooled` (корутинный пул Workerman с heartbeat и таймаутами простоя), `process-shared`. Выбираются одним ключом конфигурации.
- **Изолированные heap ORM** — каждый запрос/корутина получает клон ORM со свежим `Heap`, поэтому `identity map` сущностей никогда не «протекает» между запросами.
- **Два режима схемы** — аннотированный (PHP 8 атрибуты через `cycle/annotated`) или простая с использованием массива, с опциональным файловым кэшем схемы для продакшен-деплоев.
- **Версионированные миграции** — полный рабочий процесс `cycle/migrations`: init, migrate, rollback, replay, status, generate (дифф схемы).
- **Инструменты схемы** — синхронизация базы данных со схемой ORM (`cycle:sync`), компиляция кэша схемы (`cycle:schema:dump`), рендеринг схемы в виде ER-диаграмм (`cycle:render`).
- **Консольные команды** для интроспекции базы данных (`cycle:db:list`, `cycle:db:table`).
- **Поведения сущностей** — `#[CreatedAt]`, `#[UpdatedAt]` и т.д. через `cycle/entity-behavior`.
- **Ленивость по дизайну** — схема, граф ORM и объекты миграций строятся при первом использовании; загрузка воркера никогда не обращается к базе данных.

## Установка

```bash
composer require klobanov/webman-cycle-orm
```

Во время `composer install` конфигурация плагина копируется в ваше webman-приложение
(`config/plugin/klobanov/cycle-orm/` — `app.php`, `bootstrap.php`, `command.php`, `config.php`).
Плагин включён по умолчанию; `Bootstrap` собирает ядро (kernel) для каждого воркера при старте.

> Консольные команды (`cycle:*`) требуют пакет `webman/console` в хост-приложении.

## Архитектура

Пакет строго следует SOLID. Все межмодульные зависимости проходят через
контракты в `src/Contract/`, а `KernelBuilder` — единственная композиционная точка (composition root) —
это единственное место, которое знает, как все части собираются вместе.

```
config (plugin config.php)
   │
   ▼
KernelBuilder  ── composition root, строит всё из SettingsInterface
   │
   ├── ConnectionSourceInterface   per-context | pooled | process-shared (стратегия)
   ├── DatabaseManager             контекстно-ограниченные аренды, авто-освобождение при уничтожении контекста
   ├── SchemaFactoryInterface      annotated | array (+ декоратор CachedSchemaFactory)
   ├── OrmFactory                  ленивый граф схемы/ORM, свежий Heap на контекст
   └── MigrationManager            нативный стек cycle/migrations
   │
   ▼
Kernel (иммутабельный readonly-хендл, зарегистрирован как синглтон в контейнере webman)
```

Ключевые проектные решения:

- **Инверсия зависимостей** — прикладной код должен зависеть от интерфейсов из
  `Contract/` (`ConnectionSourceInterface`, `OrmFactoryInterface`, `DatabaseProviderInterface`, …),
  а не от конкретных реализаций.
- **Паттерн «Стратегия»** — политика подключений и источник схемы выбираются
  конфигурацией (`connection_source`, `orm.mode`), а не изменениями кода.
- **Хранилище контекста** — состояние запроса/корутины живёт в `Support\WebmanContextStore`,
  построенном поверх `support\Context` из webman (изоляция на уровне файберов плюс
  колбэки `onDestroy`). Именно это делает один и тот же код безопасным под Fibers, Swoole и Swow.
- **Ленивая инициализация** — ничто не подключается к базе данных, пока это действительно не понадобится.

## Конфигурация

Конфигурация плагина публикуется в `config/plugin/klobanov/cycle-orm/config.php`. Все значения
могут управляться переменными окружения `DB_*`.

```php
<?php

declare(strict_types=1);

use Cycle\Database\Config\SQLite\FileConnectionConfig;
use KLobanov\CycleOrm\Config\MySQLDriverConfig;
use KLobanov\CycleOrm\Config\SQLiteDriverConfig;

$env = static fn (string $key, mixed $default = null): mixed => getenv($key) !== false ? getenv($key) : $default;

return [
    // Стратегия подключения: per-context | pooled | process-shared (см. таблицу ниже).
    'connection_source' => $env('DB_CONNECTION_SOURCE', 'pooled'),

    // Опции пула для источника `pooled` (могут переопределяться для каждого подключения).
    'pool' => [
        'min_connections'  => (int) $env('DB_MIN_CONNECTIONS', 1),
        'max_connections'  => (int) $env('DB_MAX_CONNECTIONS', 10),
        'wait_timeout'     => (float) $env('DB_WAIT_TIMEOUT', 3.0),
        'idle_timeout'     => (float) $env('DB_IDLE_TIMEOUT', 60.0),
        'heartbeat_interval' => (float) $env('DB_HEARTBEAT_INTERVAL', 50.0),
    ],

    // Конфигурация Cycle DatabaseProvider (нативный формат Cycle).
    'database' => [
        'default' => 'default',
        'aliases' => [],
        'databases' => [
            'default' => ['connection' => $env('DB_CONNECTION', 'sqlite')],
        ],
        'connections' => [
            'sqlite' => new SQLiteDriverConfig(
                connection: new FileConnectionConfig(runtime_path('cycle-orm/database.sqlite')),
                queryCache: true,
            ),
            // 'mysql' => new MySQLDriverConfig(
            //     connection: new \Cycle\Database\Config\MySQL\TcpConnectionConfig(
            //         database: $env('DB_MYSQL_DATABASE', 'webman'),
            //         host: $env('DB_MYSQL_HOST', '127.0.0.1'),
            //         port: (int) $env('DB_MYSQL_PORT', 3306),
            //         charset: $env('DB_MYSQL_CHARSET', 'utf8mb4'),
            //         user: $env('DB_MYSQL_USER', 'root'),
            //         password: $env('DB_MYSQL_PASSWORD', ''),
            //     ),
            //     reconnect: true,
            //     queryCache: true,
            //     poolOptions: ['max_connections' => 20], // переопределение пула для конкретного подключения
            // ),
        ],
    ],

    // Конфигурация ORM.
    'orm' => [
        // 'annotated' — сканировать директории `entities` на предмет PHP-атрибутов
        // 'array'     — использовать простой массив `schema` ниже
        'mode' => 'annotated',

        // Директории, сканируемые на предмет сущностей/встраиваемых объектов (аннотированный режим).
        'entities' => [
            app_path('model'),
        ],
        // Исключаемые директории для сканировния.
        'exclude_entities' => [],

        // Простая схема Cycle (массивный режим).
        'schema' => [],

        // Фрагменты схемы по умолчанию, применяемые к каждой сущности.
        'default_schema_classes' => [],

        // Включить слушатели cycle/entity-behavior (#[CreatedAt], #[UpdatedAt], …).
        'behaviors' => true,

        // Скомпилировать схему один раз при деплое (`php webman cycle:schema:dump`).
        // Установите null, чтобы отключить кэширование и всегда компилировать при старте воркера.
        'schema_cache' => runtime_path('cycle-orm/schema.php'),
    ],

    // Версионированные миграции (cycle/migrations).
    'migrations' => [
        // Где хранятся и генерируются файлы миграций. ОБЯЗАТЕЛЬНО должно быть установлено.
        'directory' => base_path('database/cycle-orm/migrations'),

        // Таблица, отслеживающая выполненные миграции.
        'table' => 'cycle_orm_migrations',

        // Пространство имён классов сгенерированных миграций.
        'namespace' => 'Database\CycleOrm\Migrations',

        // true -> запускать миграции без запросов подтверждения.
        'safe' => false,

        // Дополнительные read-only директории миграций (например, из vendor-пакетов).
        'vendor_directories' => [],
    ],

    // Логирование SQL-запросов через `support\Log` из webman.
    'logger' => [
        'enabled' => (bool) $env('DB_QUERY_LOG', false), // true -> включено логирование
        'channel' => 'default',
        'level' => 'debug',
    ],
];
```

### Стратегии подключения

Способ, которым воркер получает подключения к базе данных, контролируется ключом `connection_source`.
Сам менеджер никогда не хранит состояние подключений — подключения всегда получаются в момент
вызова и освобождаются ровно один раз, когда контекст запроса/корутины завершается.

| Режим | Что делает | Когда использовать |
|------|--------------|-------------|
| `per-context` | Для каждого запроса/корутины открывается совершенно новое подключение, которое закрывается (освобождается) по завершении запроса. Самый безопасный вариант: нулевой шанс утечки состояния между запросами. | Разработка, отладка, низконагруженные приложения, либо когда нужна гарантированная изоляция запросов ценой накладных расходов на установку/закрытие соединений. |
| `pooled` | Подключения переиспользуются из корутинного пула для каждой базы (`Coroutine\Pool` из Workerman) с параметрами `min/max`, `wait_timeout`, `idle_timeout` и `heartbeat_interval` (мёртвые соединения обнаруживаются и переподключаются автоматически). **Рекомендуется для продакшена.** | Продакшен под корутинами (Fibers / Swoole / Swow): высокая конкурентность с ограниченным числом подключений к MySQL/PostgreSQL. |
| `process-shared` | Одно подключение на процесс, разделяемое всеми запросами, обрабатываемыми этим воркером. Самый быстрый режим (вообще без acquire/release), но категорически **не** безопасен при конкурентных корутинах в одном процессе. | Только в классическом блокирующем режиме (без корутин) или когда весь воркер фактически однопоточный и вы полностью контролируете конкурентность. Никогда не используйте вместе с корутинными драйверами. |

> Размер пула можно настраивать глобально через секцию `pool` и переопределять для
> отдельных подключений через `poolOptions` в конфиге драйвера (см. пример с MySQL выше).

### Совместимость с рантаймами

Пакет опирается на `support\Context` из webman для изоляции контекстов и на
корутинный пул Workerman. Из коробки работает со следующими рантаймами:

| Рантайм | Примечания |
|---------|-------|
| Workerman **Fiber** (корутины webman по умолчанию) | Полная поддержка: `Database/ORM` на каждый файбер, пул подключений, авто-освобождение при уничтожении контекста. |
| **Swoole** | Поддерживается через интеграцию webman с Swoole (`support\Context` изолирует каждый запрос/корутину). |
| **Swow** | Поддерживается через интеграцию webman со Swow, те же гарантии. |

## Использование

### Определение сущностей (аннотированный режим)

```php
<?php

declare(strict_types=1);

namespace app\model;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;

#[Entity(table: 'users')]
class User
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $name;
}
```

### Рекомендуется: внедрение через конструктор

Внедряйте `OrmFactoryInterface` (или `DatabaseProviderInterface`) в ваши сервисы.
Сама фабрика безопасна для хранения в свойстве сервиса — она не содержит состояния подключений;
ORM/датабазные хендлы разрешаются для каждого запроса в момент вызова.

```php
<?php

declare(strict_types=1);

namespace app\service;

use app\model\User;
use KLobanov\CycleOrm\Contract\OrmFactoryInterface;

final class UserService
{
    public function __construct(
        private readonly OrmFactoryInterface $ormFactory,
    ) {}

    public function create(string $name): User
    {
        $user = new User();
        $user->name = $name;

        $this->ormFactory->entityManager()->persist($user)->run();

        return $user;
    }

    public function find(int $id): ?User
    {
        return $this->ormFactory->orm()->getRepository(User::class)->findByPK($id);
    }
}
```

### Быстрый доступ: фасад `Cycle`

Для прототипирования, представлений и легаси-кода есть статический локатор в стиле webman
(наподобие хелперов `Db`/`Redis`):

```php
use KLobanov\CycleOrm\Cycle;

$orm = Cycle::orm();                     // изолированный по запросу экземпляр ORM
$em  = Cycle::em();                      // изолированный по запросу EntityManager
$db  = Cycle::database();                // привязанный к запросу хендл базы данных
$db  = Cycle::database('reporting');     // именованная база данных
```

### Сырые SQL-запросы

```php
use KLobanov\CycleOrm\Cycle;

$users = Cycle::database()->query('SELECT * FROM users WHERE active = ?', [1])->fetchAll();
```

### Транзакции

Предпочитайте нативный хелпер `transaction()` — он гарантирует пару commit/rollback,
даже если колбэк бросит исключение, поэтому транзакция не может остаться висеть:

```php
use KLobanov\CycleOrm\Cycle;

Cycle::database()->transaction(static function ($db): void {
    $db->execute('UPDATE accounts SET balance = balance - 100 WHERE id = 1');
    $db->execute('UPDATE accounts SET balance = balance + 100 WHERE id = 2');
    // при успехе — commit; любое исключение — автоматический rollback и проброс
});
```

Ручное управление тоже возможно — просто всегда сочетайте `begin()` с
`commit()`/`rollback()`:

```php
$db = Cycle::database();
$db->begin();

try {
    $db->execute('UPDATE accounts SET balance = balance - 100 WHERE id = 1');
    $db->commit();
} catch (\Throwable $e) {
    $db->rollback();
    throw $e;
}
```

Если транзакция всё же осталась открытой (исключение «перепрыгнуло» через rollback),
плагин откатит её при завершении контекста запроса — см.
[Исключения, транзакции и безопасность подключений](#исключения-транзакции-и-безопасность-подключений).

### Несколько баз данных

Вы можете работать с любым количеством именованных баз, сконфигурированных в `database.databases`,
и свободно переключаться между ними **в момент вызова** — просто передавайте имя базы.
Нет никакого глобального состояния «текущей базы»: каждый запрос/корутина получает изолированный
хендл для каждого имени базы (ключ контекста — `webman_cycle.database.<имя>`), поэтому
переключение корутино-безопасно.

```php
// конфиг: database.databases
'databases' => [
    'default'   => ['connection' => 'mysql'],
    'reporting' => ['connection' => 'postgresql'],
    'archive'   => ['connection' => 'sqlite'],
],
```

```php
use KLobanov\CycleOrm\Cycle;

Cycle::database();              // база данных по умолчанию
Cycle::database('reporting');   // другая база
Cycle::database('archive');     // и третья
```

или через внедрённый провайдер:

```php
$this->dbal->database('reporting')->query('SELECT ...');
```

Примечания:

- В аннотированном режиме сущность можно привязать к конкретной базе данных с помощью
  `#[Entity(database: 'reporting')]` — её репозиторий будет автоматически работать с этой базой.
- `database.aliases` сопоставляет дополнительные имена сконфигурированным базам.
- В режиме `pooled` каждая именованная база получает **свой собственный пул подключений**, поэтому, интенсивный трафик в одной базе данных не приводит к истощению других.
- Новые подключения **нельзя** добавить во время выполнения: конфигурация собирается
  один раз при старте воркера (`KernelBuilder`). Объявляйте каждую базу, которую планируете
  использовать, в конфиге заранее.

## Консольные команды

Все команды запускаются как `php webman <команда>` (требуется `webman/console` в хост-приложении).

### Схема

| Команда | Описание |
|---------|-------------|
| `cycle:sync [--force] [--dry-run]` | Создать или изменить таблицы базы данных в соответствии со схемой Cycle ORM. Требует аннотированный режим. `--dry-run` только выводит обнаруженные изменения. |
| `cycle:schema:dump` | Скомпилировать схему ORM и записать её в файл из `orm.schema_cache`. Запускайте один раз при деплое, чтобы воркеры стартовали без повторного сканирования сущностей. |
| `cycle:render [roles...] [--format=php\|mermaid\|color\|plain]` | Отрендерить схему ORM (как PHP-массив, Mermaid ER-диаграмму, цветной или обычный текст). |

### Миграции

| Команда | Описание |
|---------|-------------|
| `cycle:migrate:init` | Создать таблицу отслеживания миграций (`migrations.table`) в каждой сконфигурированной базе, если её ещё нет. |
| `cycle:migrate [--one]` | Выполнить невыполненные миграции (все или только первую с `--one`). |
| `cycle:migrate:rollback [--all]` | Откатить одну (по умолчанию) или все выполненные миграции. |
| `cycle:migrate:replay [--all]` | Повторить (down, up) одну (по умолчанию) или все выполненные миграции. |
| `cycle:migrate:status` | Вывести список всех доступных миграций и их статусов (выполнена / ожидает). |
| `cycle:migrate:generate [--split] [--run]` | Сгенерировать миграции как дифф схемы ORM относительно живой базы данных. `--split` записывает один файл на таблицу; `--run` сразу выполняет сгенерированную миграцию. |

### Интроспекция базы данных

| Команда | Описание |
|---------|-------------|
| `cycle:db:list [db]` | Вывести список доступных баз данных с их таблицами и количеством записей. |
| `cycle:db:table <table> [--database=default]` | Описать схему таблицы (колонки, типы, индексы, внешние ключи) конкретной базы данных. |

Типичная последовательность первого запуска:

```bash
php webman cycle:migrate:init   # создать таблицу отслеживания (или используйте cycle:sync)
php webman cycle:migrate        # применить миграции
php webman cycle:migrate:status # проверить
```

## ⚠️ Правильное и неправильное использование

Webman — это **фреймворк долгоживущих процессов**: воркеры живут долго и обслуживают
множество запросов (часто конкурентно, в корутинах). Поэтому **никогда не кэшируйте
подключения к базе или экземпляры ORM в долгоживущих свойствах**. Получение подключения
один раз в конструкторе и его переиспользование между запросами приводит к утечкам соединений,
сломанным транзакциям (разные части одного запроса могут оказаться на *разных* подключениях)
и загрязнению состояния между запросами.

**❌ Неправильно — сохранение подключения/ORM в свойстве:**

```php
final class QuantityManager
{
    private \Cycle\Database\DatabaseInterface $database;

    public function __construct(private \Cycle\Database\DatabaseProviderInterface $dbal)
    {
        // НЕПРАВИЛЬНО: подключение захватывается один раз и переиспользуется во всех запросах.
        // Оно утекает (никогда не возвращается в пул) и может к моменту вызова
        // decrease() принадлежать контексту другого запроса.
        $this->database = $this->dbal->database();
    }

    public function decrease(int $productId, int $quantity): void
    {
        // Используется протухшее подключение — возможно, ДРУГОЕ подключение,
        // чем использует репозиторий, поэтому оборачивание кода в транзакцию
        // незаметно не сработает.
        $this->database->execute(
            'UPDATE products SET quantity = quantity - ? WHERE id = ? AND quantity >= ?',
            [$quantity, $productId, $quantity],
        );
    }
}
```

**✅ Правильно — получайте хендл в момент вызова (внедрение *фабрики* допустимо):**

```php
use Cycle\Database\DatabaseProviderInterface;

final class QuantityManager
{
    public function __construct(
        private readonly DatabaseProviderInterface $dbal, // НЕ хранит состояния подключений
    ) {}

    public function decrease(int $productId, int $quantity): void
    {
        // Получается в момент вызова: в рамках одного запроса/корутины это вернёт
        // ОДИН И ТОТ ЖЕ экземпляр везде (поэтому транзакции работают), и он будет
        // освобождён автоматически при завершении контекста запроса.
        $affected = $this->dbal->database()->execute(
            'UPDATE products SET quantity = quantity - ? WHERE id = ? AND quantity >= ?',
            [$quantity, $productId, $quantity],
        );

        if ($affected === 0) {
            throw new \RuntimeException('Not enough items in stock');
        }
    }
}
```

Правила на пальцах:

- Внедряйте `OrmFactoryInterface` / `DatabaseProviderInterface` (или `DatabaseManager`) в
  сервисы и храните их в свойствах — они не хранят состояния и корутино-безопасны.
- Вызывайте `->database()`, `->orm()`, `->entityManager()` **внутри метода, который их
  использует**, никогда — в конструкторах.
- Не кэшируйте `DatabaseInterface`, `ORMInterface` или `EntityManagerInterface` в статиках,
  свойствах синглтонов или глобальном состоянии — пакет уже бесплатно даёт вам
  изоляцию на уровне запроса.

## Исключения, транзакции и безопасность подключений

Частый вопрос для долгоживущего фреймворка: *что происходит с подключением к базе,
если в коде вылетит исключение — особенно посреди транзакции?* Короткий ответ:
подключение не утечёт и не останется «грязным», чем бы ни закончился запрос.

### Что происходит при исключении

1. **Webman всегда уничтожает контекст запроса.** Весь цикл запроса в webman обёрнут
   в `try/catch (Throwable)`, а отправка ответа вызывает `Context::destroy()` как на
   успешном пути, так и на пути с исключением. Очистка не зависит от того, чем
   закончился запрос.
2. **Уничтожение контекста освобождает все аренды (leases) соединений.** Когда вы
   впервые запрашиваете базу данных, `DatabaseManager` регистрирует в контексте запроса
   колбэк `onDestroy` для lease. При уничтожении контекста (штатно или после исключения)
   каждый lease освобождается ровно один раз.
3. **При освобождении незакрытые транзакции откатываются.** Прежде чем соединение
   сменит владельца, плагин проверяет уровень транзакции: если транзакция ещё открыта
   (вы забыли `commit`/`rollback` или исключение «перепрыгнуло» через них), она
   откатывается, а в лог пишется предупреждение: *"Open transaction rolled back during
   connection release; did you forget to commit?"*. Следите за этим сообщением в логах —
   оно указывает на пропущенный rollback в вашем коде.
4. **Дальше соединение возвращается владельцу в чистом виде:**
   - `pooled` — возвращается в пул (если пул его не принимает, соединение принудительно
     закрывается);
   - `per-context` — закрывается (`disconnect`);
   - `process-shared` — остаётся у процесса, но без открытой транзакции.

### Транзакции ORM откатываются ещё раньше

`EntityManager::run()` выполняет команды через `Transaction\Runner` из Cycle:
если какая-то команда падает, раннер сам откатывает транзакцию в базе и только потом
перебрасывает исключение. То есть в типичном сценарии ORM транзакция уже закрыта к тому
моменту, когда исключение долетает до контроллера, — а откат при освобождении,
описанный выше, является страховкой для случая **ручного** `$db->begin()` без парного
`commit()`/`rollback()`.

### Само освобождение устойчиво к сбоям

- `ConnectionLease::release()` идемпотентен — повторный вызов безвреден.
- Ошибка при откате транзакции перехватывается и логируется как error, но не пробрасывается.
- Ошибка при возвращении соединения в пул перехватывается, а соединение принудительно
  закрывается, чтобы сломанный хендл не вернулся в пул.

### Оговорки

- **Поймать исключение и продолжить работу в той же транзакции** — ваша
  ответственность. На PostgreSQL ошибка переводит всю транзакцию в состояние aborted:
  каждый следующий запрос будет падать с «current transaction is aborted», пока вы не
  выполните `ROLLBACK`. Внутри запроса плагин в это не вмешивается.
- **Не-HTTP контексты** (кастомные процессы Workerman, таймеры): там webman не вызывает
  `Context::destroy()` автоматически. Завершайте контекст сами в конце каждой итерации —
  `Cycle::destroyContext()` освобождает все lease детерминированно (без него они были бы
  освобождены только при сборке мусора контекста корутины):

  ```php
  use KLobanov\CycleOrm\Cycle;
  use Workerman\Timer;

  Timer::add(60, static function (): void {
      try {
          // работа с Cycle::database() / Cycle::orm()
      } finally {
          Cycle::destroyContext(); // детерминированное освобождение lease
      }
  });
  ```

  Кастомный процесс Workerman следует тому же паттерну — один контекст на итерацию
  цикла:

  ```php
  use KLobanov\CycleOrm\Cycle;
  use Workerman\Worker;

  $worker = new Worker();
  $worker->onWorkerStart = static function (): void {
      while (true) {
          try {
              // одна итерация: забрать задачу, записать результат, …
              $row = Cycle::database()->query('SELECT COUNT(*) FROM users')->fetch();
          } finally {
              Cycle::destroyContext(); // конец итерации = конец «запроса»
          }
          sleep(5);
      }
  };
  ```

  Правила для не-HTTP кода:

  - каждый тик/итерация — отдельный контекст: вызывайте `destroyContext()` ровно один
    раз, в блоке `finally`, а не посреди логики;
  - никогда не кэшируйте соединение или ORM-инстанс в долгоживущих свойствах —
    получайте их через `Cycle::database()` / `Cycle::orm()` / `Cycle::em()` на каждой
    итерации;
  - никогда не вызывайте `destroyContext()` посреди HTTP-запроса — метод очищает весь
    контекст webman, включая текущий `Request`.
- **Lease привязан к файберу (или корутине), впервые вызвавшему `database()`.**
  Привязка работает одинаково во всех поддерживаемых рантаймах — меняется только
  «единица изоляции»:

  | Рантайм | Хранилище контекста | Привязан к | Уничтожается когда |
  |---|---|---|---|
  | Workerman **Fiber** (по умолчанию) | `WeakMap<Fiber, ArrayObject>` | текущий объект `Fiber` | завершённый файбер собран GC или при `Context::destroy()` |
  | **Swoole** | контекст корутины Swoole | текущая корутина | корутина завершается — детерминированно, Swoole уничтожает её контекст сразу |
  | **Swow** | `WeakMap<Coroutine, ArrayObject>` | текущий `Swow\Coroutine` | завершённая корутина собрана GC или при `Context::destroy()` |

  Вложенный вспомогательный файбер/корутина — отдельный контекст, а не «часть»
  запроса: если код впервые трогает БД внутри короткоживущего файбера или
  корутины `go()` / `Coroutine::create()`, lease освобождается (с откатом
  открытой транзакции) сразу после её завершения — под Swoole мгновенно при
  завершении корутины, под Fiber/Swow при сборке мёртвого объекта GC. Объект
  `Database`, возвращённый из помощника наружу, продолжает указывать на
  соединение, уже возвращённое в пул. Получайте соединение в файбере/корутине
  запроса либо давайте помощнику самому взять и полностью освободить своё
  соединение в рамках его жизни:

  ```php
  use KLobanov\CycleOrm\Cycle;

  // НЕПРАВИЛЬНО (Fiber): lease живёт и умирает вместе с вспомогательным файбером
  $fiber = new Fiber(static function (): void {
      Cycle::database()->getDriver()->beginTransaction(); // откатится при завершении файбера
  });
  $fiber->start();

  // НЕПРАВИЛЬНО (Swoole): та же ловушка, и откат срабатывает сразу при завершении корутины
  \Swoole\Coroutine::create(static function (): void {
      Cycle::database()->getDriver()->beginTransaction(); // откатится при завершении корутины
  });

  // НЕПРАВИЛЬНО (Swow): lease освобождается при сборке завершённой корутины GC
  \Swow\Coroutine::run(static function (): void {
      Cycle::database()->getDriver()->beginTransaction(); // откатится после завершения корутины
  });

  // ПРАВИЛЬНО: обращайтесь к БД из файбера/корутины запроса
  $db = Cycle::database();
  $db->transaction(static function ($db): void {
      // ...
  });
  ```
- **«Забытый commit»** ничего не портит (плагин откатит транзакцию при освобождении
  и напишет warning в лог), но молча теряет ваши записи. Настоящее решение — не
  управлять транзакциями вручную: используйте `$db->transaction(fn ($db) => …)`,
  который всегда сочетает commit с rollback (см. раздел «Транзакции»). Воспринимайте
  предупреждение об откате в логе как сигнал о баге, а не как нормальный шум.
- **MySQL: `getTransactionLevel()` переподключает отключённый драйвер.** В Cycle
  MySQL-драйвер реализует этот метод через `getPDO()`, поэтому вызов на отключённом
  драйвере молча открывает новое подключение (и `isConnected()` снова становится
  `true`). Учитывайте это, если проверяете состояние соединения в собственном коде
  очистки или диагностики.

Всё описанное выше покрыто тестами: функциональные тесты проверяют откат при
освобождении для всех трёх стратегий подключения, тот же сценарий прогоняется
на реальных серверах MySQL/MariaDB/PostgreSQL в CI
(`tests/Functional/Database/DsnConnectionTest.php`), а паттерн таймера/кастомного
процесса покрыт тестом `tests/Integration/NonHttpContextTest.php`.

## Тестирование и разработка

```bash
make install   # composer install внутри контейнера
make test      # все наборы: Unit + Functional + Integration
make stan      # phpstan уровень 8
```

## Лицензия

MIT
