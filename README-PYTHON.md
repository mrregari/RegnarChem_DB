# RegnarChem DB — Python rewrite

Единая реализация проекта на Flask, Jinja2 и SQLAlchemy. Laravel не является частью целевой архитектуры. Интерфейс остаётся серверным и минималистичным: каталог химии, поиск и игровые калькуляторы; регистрация и вход не требуются.

## Запуск

```bash
python -m venv .venv
source .venv/bin/activate
pip install -e ".[dev]"
cp .env.python.example .env
flask --app run.py db-upgrade
flask --app run.py import-catalog
python tools/extractors/sync_equipment.py
flask --app run.py import-equipment
flask --app run.py run
```

Приложение доступно на `http://127.0.0.1:5000`. Для обновления химического экспорта запустите `python tools/extractors/ss14_chem_extractor.py --chemistry-only`, затем повторите `flask --app run.py import-catalog`.

## Данные

`data/catalog.json` — экспорт реагентов и реакций по форкам. `data/equipment-items.json` — полный экспорт экипировки из всех зарегистрированных форков. Команда `import-catalog` идемпотентно обновляет нормализованные таблицы и сохраняет полный снимок JSON, включая поля, которые ещё не представлены отдельными моделями. Одинаковые ID из разных форков остаются отдельными записями.

## Схема базы

Структура управляется Alembic. Для чистой установки и обновления после получения изменений используйте `flask --app run.py db-upgrade`. Команда `init-db` оставлена как совместимый псевдоним. Новые изменения моделей должны сопровождаться миграцией в `migrations/versions`.

## Анонимные оценки

Входа нет. Браузер создаёт случайный 128-битный токен и хранит его локально; сервер сохраняет только HMAC-SHA256 хеш. Это идентификатор браузера, а не скрытый аппаратный fingerprint: очистка данных сайта или другой браузер создаст новую запись.

## Разработка

```bash
pytest
ruff check app tests
```

Калькулятор предназначен только для игровых данных Space Station 14 и не моделирует реальные химические процессы.
