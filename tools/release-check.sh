#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

# Скрипт предназначен для локального стенда. Рабочие данные и миграции не меняет.
if [[ "${APP_ENV:-}" == production ]]; then
    echo 'Запускайте проверки только на локальном стенде.' >&2
    exit 1
fi
php -r 'if (!extension_loaded("pdo_sqlite") || !extension_loaded("mbstring")) { fwrite(STDERR, "Требуются pdo_sqlite и mbstring.\n"); exit(1); }'
composer check-platform-reqs
npm run build
npm run check:minified
# Кэш конфигурации может содержать рабочий адрес БД; проверяем, что тесты используют память.
php artisan config:clear
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DATABASE_URL= DB_URL= DATA_AUTO_UPDATE=false php artisan test
node --test tests/js/*.test.js
PYTHONDONTWRITEBYTECODE=1 python3 -m unittest discover -s tests/python -p 'test_*.py'
php artisan view:cache
php artisan view:clear
printf '\n%s\n' 'Автоматические проверки завершены. Импорт, развёртывание и скриншоты проверяются отдельно.'
