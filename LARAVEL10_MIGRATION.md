> Быстрая установка описана в README.md (скрипт tools/post-install.php делает шаги 2, 4, 4а, 5 автоматически). Ниже ручной вариант.

# Перенос SS14 Tactical DB на Laravel 10 (PHP 8.1)

В архиве проекта нет «скелета» фреймворка (composer.json, bootstrap/, config/, artisan, vite.config.js, package.json),
поэтому правильный путь: взять чистый Laravel 10 и положить в него код проекта.

## Что уже исправлено в коде
- `app/Models/User.php`: убраны атрибуты `#[Fillable]` и `#[Hidden]` (есть только в новейших версиях Laravel), вместо них `$fillable`, `$hidden`, `$casts`.
- `app/Models/EquipmentItem.php`: метод `casts()` (Laravel 11+) заменён свойством `$casts`.
- `resources/css/app.css`: убран Tailwind 4 (`@import 'tailwindcss'`), его сброс стилей заменён собственным. Tailwind и Node 20 больше не нужны.
- `app/Console/Commands/SyncChemistry.php` и `SyncEquipment.php`: атрибуты `#[Signature]` и `#[Description]` заменены свойствами `$signature` и `$description`.
- `routes/console.php`: убран фасад `Schedule` (его нет в Laravel 10), расписание вынесено в шаг 4а.
- Остальной код проверен: функций PHP 8.2+ (readonly-классы, DNF-типы, `json_validate` и т.п.) нет.

## Шаги
1. Создай чистый проект (папку проекта на колледжском ПК не трогай до конца):
   ```
   composer create-project laravel/laravel:^10.0 ss14-l10
   ```
2. **Удали** из `ss14-l10/database/migrations/` четыре стандартные миграции Laravel 10, иначе будет ошибка «table users already exists»:
   `2014_10_12_000000_create_users_table.php`, `2014_10_12_100000_create_password_reset_tokens_table.php`,
   `2019_08_19_000000_create_failed_jobs_table.php`, `2019_12_14_000001_create_personal_access_tokens_table.php`.
   Также удали `database/factories/UserFactory.php`, `database/seeders/DatabaseSeeder.php` и `app/Models/User.php` (наши заменят их).
3. Скопируй из распакованного архива в `ss14-l10/` **со слиянием папок** (файлы поверх, папки целиком не заменяй, особенно `config/`, там лежат файлы Laravel):
   `app/`, `config/extractors.php`, `database/`, `routes/`, `resources/`, `public/js/`, `tests/`, `tools/`, а также `data.json`.
   Файл **`config/game_sources.php`** (реестр форков) уже лежит в архиве: он восстановлен из `config.py` образца, если свой оригинал потерян. Если оригинал нашёлся, оставь его.
   Если в старом проекте были другие свои файлы в `config/`, `storage/` или `public/` (спрайты, карты), перенеси и их.
4. Зарегистрируй проверку ролей. В `ss14-l10/app/Http/Kernel.php` в массив `$middlewareAliases` добавь строку:
   ```php
   'role' => \App\Http\Middleware\CheckRole::class,
   ```
4а. Расписание (в Laravel 10 оно живёт в Kernel, а не в `routes/console.php`). В `ss14-l10/app/Console/Kernel.php`
   в метод `schedule()` добавь:
   ```php
   $schedule->command('data:ensure --run')->dailyAt('04:17')->withoutOverlapping();
   ```
   Это необязательно: сайт и сам проверяет данные при просмотре страниц (см. раздел «Автообновление данных» ниже).
5. Настрой `.env` (скопируй `.env.example` в `.env`, задай `APP_KEY` командой `php artisan key:generate`) и базу данных:
   - SQLite: `DB_CONNECTION=sqlite`, остальные `DB_*` удали, создай пустой файл `database/database.sqlite`;
   - MySQL: впиши `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
   В Laravel 10 переменная кэша называется `CACHE_DRIVER` (в новых версиях `CACHE_STORE`), оставь `file`.
6. Установка и запуск:
   ```
   composer install
   php artisan migrate
   php artisan chemistry:sync --file=data.json   # импорт готового data.json (без запуска Python); можно пропустить: сайт загрузит данные сам
   npm install
   npm run build
   php artisan serve
   ```
7. Проверка: `php artisan test --filter=ReagentEffectPresenterTest`.

## Если Node на компьютере колледжа старый
Собери CSS дома (`npm run build`) и скопируй готовую папку `public/build/` вместе с проектом. Node на колледжском ПК тогда не нужен.

## Возможные проблемы
- «Class CheckRole / role not found»: не добавлен алиас из шага 4.
- «Table users already exists»: не удалены стандартные миграции из шага 2.
- «config game_sources»: не скопирован `config/game_sources.php` (он есть в архиве).
- Откат миграций (`migrate:rollback`) на SQLite в Laravel 10 требует `composer require doctrine/dbal`; обычный `migrate` не требует.

## Автообновление данных (Python спрятан и запускается сам)
Скрипты `ss14_chem_extractor.py`, `ss14_equipment_extractor.py`, `sources.py` теперь лежат в `tools/extractors/`.
**Положи туда же свой `config.py`** (если и он потерян, возьми `tools/extractors/config.reference.py` из архива и переименуй в `config.py`) и удали старые копии скриптов из корня (пока `tools/extractors/config.py` нет,
система использует старые скрипты из корня, ничего не ломается).

Сайт сам запускает экстракторы в фоне, если:
- **А. данных нет** (таблица пуста): сначала импортируется готовый `data.json`, если он есть (без Python), иначе запускается экстрактор;
- **Б. данные устарели** (старше 14 дней для химии, 30 для экипировки).

Проверка идёт при просмотре страниц, не чаще раза в 10 минут, процесс запускается один (блокировка), в шапке показывается уведомление.
Если Python или интернета нет, ошибка записывается, повтор через 6 часов, а старые данные остаются.
Настройки в `.env`: `DATA_AUTO_UPDATE=false` (выключить), `DATA_MAX_AGE_DAYS=14`, `SS14_PYTHON=python`, `PHP_CLI_BINARY=php`.
Команды: `php artisan data:ensure` (состояние), `php artisan data:ensure --run` (обновить сейчас), `--force` (обновить даже свежие).
Лог: `storage/logs/data-ensure.log`. Нужны Python 3 и `pip install pyyaml`; новый файл `config/extractors.php` входит в архив.
