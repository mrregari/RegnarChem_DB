# Python-экстракторы SS14

Оба экстрактора являются самостоятельными Python-инструментами и используют единый реестр `FORK_REGISTRY` из `config.py`. Вызовы PHP, Laravel и `config/game_sources.php` не требуются.

## Химия

Из корня проекта:

```bash
python tools/extractors/ss14_chem_extractor.py --chemistry-only
```

Результат записывается в `data/catalog.json`. Переменная `SS14_PROJECT_ROOT` позволяет указать другой корень проекта. Кэш находится в `cache/chemistry`.

## Экипировка

Один форк:

```bash
python tools/extractors/ss14_equipment_extractor.py --fork vanilla --output data/equipment/vanilla.json
```

Полный синхрон всех форков:

```bash
python tools/extractors/sync_equipment.py
```

Агрегированный экспорт публикуется атомарно только после успешной обработки всех форков. При ошибке предыдущая выгрузка остаётся нетронутой. Кэш находится в `cache/equipment`.

Требуется Python 3.11+ и `PyYAML`. Сетевые запросы направляются к upstream-репозиториям игровых форков.
