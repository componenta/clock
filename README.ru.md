# Componenta Clock

PSR-20 часы и фабрики даты/времени для детерминированной работы со временем.

## Установка

```bash
composer require componenta/clock
```

Пакет объявляет `Componenta\Clock\ConfigProvider` в `extra.componenta.config-providers`.
Если установлен `componenta/composer-plugin`, провайдер автоматически добавляется в сгенерированный список провайдеров.

## Требования

- PHP 8.4+ с расширением `mbstring`
- Componenta Config 3 или 4 только для ConfigProvider (устанавливается явно)
- `psr/clock`

## Связанные пакеты

| Пакет | Зачем нужен здесь |
|---|---|
| `psr/clock` | Определяет `ClockInterface`, на который может зависеть доменный и прикладной код. |
| `componenta/di` | Регистрирует `ClockInterface` и `DateTimeFactoryInterface` через `ConfigProvider`. |
| `componenta/cqrs` | Команды и обработчики используют часы для детерминированного времени вместо прямого `new DateTimeImmutable()`. |
| `componenta/session` | Может использовать время для TTL, активности и истечения сессий. |

## Что предоставляет пакет

- `Clock`: минимальные UTC-часы PSR-20.
- `DateTimeFactoryInterface`: PSR-20 clock плюс методы создания дат.
- `DateTimeFactory`: фабрика для продакшена с поддержкой timezone.
- `FrozenClock`: детерминированные часы и фабрика для тестов.
- Типизированные исключения для невалидных timezone и ошибок парсинга даты.

## DateTimeFactory

```php
use Componenta\Clock\DateTimeFactory;

$clock = new DateTimeFactory('Europe/Kaliningrad');

$now = $clock->now();
$today = $clock->today();
$fromTimestamp = $clock->fromTimestamp(1_700_000_000);
$parsed = $clock->parse('2026-06-07 12:00:00');
$fromFormat = $clock->fromFormat('Y-m-d', '2026-06-07');
```

Сконфигурированный timezone доступен как read-only property:

```php
$clock->timezone->getName();
```

Смена timezone выполняется иммутабельно:

```php
$utc = $clock->withTimezone('UTC');
```

`withTimezone()` возвращает тот же инстанс, если запрошенный timezone уже активен.

## FrozenClock

Используйте `FrozenClock` в тестах и детерминированных workflow.

```php
use Componenta\Clock\FrozenClock;

$clock = new FrozenClock('2026-06-07 12:00:00', 'UTC');

$clock->now();      // fixed point in time
$clock->advance('+1 day');
$clock->freeze('2026-06-10 09:00:00');
```

## DI-регистрация

`ConfigProvider` регистрирует:

- фабрику для `DateTimeFactory::class`
- alias `Psr\Clock\ClockInterface` на `DateTimeFactoryInterface`
- alias `DateTimeFactoryInterface` на `DateTimeFactory`

## Монотонное время

| Сигнатура | Назначение |
|---|---|
| `MonotonicClockInterface::nowNanoseconds(): int\|float` | Неотрицательное, конечное, неубывающее показание одного источника в наносекундах. Начало отсчёта не определено. |
| `new MonotonicClock()` | Системный источник `hrtime(true)`, не зависящий от календарного времени. На 64-битной платформе — точный int, на 32-битной — приближённый float. При недоступности источника — RuntimeException. |
| `new ManualMonotonicClock(int $nanoseconds = 0)` | Управляемые часы для детерминированных тестов, неотрицательное начальное значение. |
| `ManualMonotonicClock::advance(int $nanoseconds): void` | Неотрицательное приращение. Отрицательное значение и переполнение отклоняются без изменения показания. |

Используйте разность показаний одного источника для измерения интервалов; не сравнивайте произвольные часы и не интерпретируйте значения как Unix timestamp. Монотонный интерфейс регистрируется отдельно от PSR-20. Для реальных блокирующих ожиданий не используйте ручные часы, если вызывающий код не продвигает их явно.

Ветка готовит версию 2: Config становится необязательной зависимостью времени выполнения. Приложения с `ConfigProvider` должны явно устанавливать Config 3 или 4. Установочный контракт опубликованной серии 1.x не меняется.

Свойства `timezone` и `FrozenClock::$frozen`, а также `getTimezone()` возвращают независимые снимки. Повторный вызов конструктора переданного или возвращённого объекта даты/часового пояса не изменяет состояние фабрики. Изменяйте замороженное время только через `freeze()` или `advance()`. Повторная инициализация существующей фабрики или FrozenClock через конструктор отклоняется с `LogicException`.

### Календарные границы и модификаторы

`today()`, `tomorrow()` и `yesterday()` возвращают начало соответствующего местного календарного дня согласно правилам часового пояса PHP, включая нормализацию при пропуске полуночи или даты. Это не фиксированные интервалы по 24 часа. `relative()` и `FrozenClock::advance()` отклоняют предупреждения и ошибки разбора, сохраняют допустимую календарную арифметику PHP и приводят результат к настроенному часовому поясу, в том числе для `@timestamp`. Ошибка `advance()` не изменяет замороженное время.

### Создание календарных часов и фабрик

| Сигнатура | Поведение |
|---|---|
| `Clock::utc()`, `Clock::local()` | Системные часы UTC или часовой пояс PHP, зафиксированный при создании. |
| `Clock::inTimezone($timezone)` | Системные часы в заданном часовом поясе. Конструктор без аргументов по-прежнему выбирает UTC. |
| `TimezoneAwareInterface::$timezone`, `withTimezone($timezone)` | Независимый снимок часового пояса и преобразование без изменения исходного объекта. При совпадении имени возвращается тот же экземпляр. |
| `DateTimeFactory::utc($clock)`, `local($clock)`, `inTimezone($timezone, $clock)` | Фабрика с необязательным источником PSR-20. |
| `FrozenClock::fromClock($clock, $timezone = null)` | Снимок одного показания; null сохраняет часовой пояс результата. |
| `FrozenClock::advance(string\|DateInterval $modifier)` | Строковый модификатор или знаковый календарный интервал. |

`CalendarInterface` объединяет локальные календарные операции с PSR-20 и контрактом часового пояса. Внешние реализации DateTimeFactoryInterface в версии 2 должны реализовать today(), tomorrow(), yesterday(). Фабрика использует внедрённый источник один раз на календарную операцию или relative(), сохраняет его при смене часового пояса и передаёт исключения источника без преобразования. Явные временные метки не требуют чтения часов. parse() и fromFormat() сохраняют нативную семантику PHP для неполных дат; для вычислений относительно внедрённых часов используйте relative().

`createStrict(int $year, int $month, int $day, int $hour = 0, int $minute = 0, int $second = 0, int $microsecond = 0): DateTimeImmutable` отклоняет некорректные компоненты и несуществующее местное время. Годы — 1–9999. При повторяющемся местном времени применяется правило PHP; для однозначного выбора используйте явное смещение или Unix-метку. `create()` сохраняет прежнюю нормализацию PHP.
