# Карта полной миграции RegnarChem DB

Цель: один Python-проект без рантайма PHP/Laravel. Сохраняются полезные данные и игровая логика; интерфейс упрощается, но сохраняет тёмную визуальную основу. Ветка: `rewrite/python-foundation`.

| Старый раздел / актив | Решение в Python rewrite | Статус |
|---|---|---|
| Reagent catalog / reactions | Flask-модули каталога, SQLAlchemy, поиск, фильтры по форкам | Импортёр добавлен; страницы в работе |
| `data.json` | `data/catalog.json` + нормализованные таблицы + полный JSON snapshot | Подключение файла и импортёр добавлены |
| `tools/extractors/config.py`, `sources.py` | Оставить как Python-источник реестра и атрибуции | Источник переиспользуется |
| Python chemistry extractor | Убрать вызов PHP; писать экспорт в `data/catalog.json` | Изменение добавлено |
| Python equipment extractor | Убрать вызов PHP; выгружать в `data/`; агрегировать все форки | Изменение добавлено |
| Mixture planner / dose calculations / reaction graph | Перенести доменную логику в независимые Python-сервисы, сохранить тестовые сценарии | Следующий этап |
| Equipment extractor / read-only catalog | Самостоятельная выгрузка, strict full-fork import, schema, list/detail pages, content hashes and variant collapse | Implemented; awaiting latest CI |
| User equipment loadouts | Не переносить без аккаунтов | Исключено из первой версии |
| Login, registration, users, roles, admin auth | Не переносить: вход не нужен | Исключено из целевой версии |
| Comments, favorites, per-user inventory | Не переносить без аккаунтов; при необходимости заменить общими устройствами/локальным хранением | Исключено из первой версии |
| Botany, medbay, antag reference, species, shift presets | Сохранить исходные данные в snapshot; переносить разделы только после каталога и калькулятора | Отложено |
| Maps | Не переносить сейчас | Отложено по решению пользователя |
| PHP migrations, Artisan, Blade, Composer, Vite, PHP database tools | Удалить после замены соответствующих функций и проверки данных | Не удалять до завершения миграции |

## Порядок завершения

1. Самостоятельные Python-экстракторы и воспроизводимый импорт каталога.
2. Полноценные страницы реагентов и реакций; фильтры и корректная изоляция данных форков.
3. Перенос reaction graph, mixture planner и расчёта доз с тестами на старые сценарии.
4. Read-only каталог экипировки; далее — audit remaining calculators and safe public reference sections.
5. Схемные миграции, проверка чистой установки и обновления данных.
6. Полный поиск оставшихся PHP/Laravel/Vite зависимостей, удаление заменённых файлов и переходного кода.
7. CI, тестовый импорт полного экспорта, запуск приложения и draft PR. Слияние остаётся за владельцем репозитория.
