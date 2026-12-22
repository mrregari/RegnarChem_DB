#!/usr/bin/env bash
set -euo pipefail
src=$(cd "$(dirname "$0")/.." && pwd)
if [[ $# != 1 || -e "$1" ]]; then
    echo 'Укажите новый, ещё не существующий каталог учебной копии.' >&2
    exit 1
fi
target=$(realpath -m "$1")
case "$target/" in "$src/"*) echo 'Учебную копию создавайте вне исходного проекта.' >&2; exit 1;; esac
php -r 'if (PHP_MAJOR_VERSION !== 8 || PHP_MINOR_VERSION !== 1) { fwrite(STDERR, "Для проверки совместимости запустите скрипт через PHP 8.1.\n"); exit(1); }'

# Создаём отдельную копию; зависимости и рабочая БД основной ветки не меняются.
composer create-project --no-interaction 'laravel/laravel:^10.0' "$target"
composer --working-dir="$target" require 'laravel/framework:10.50.4' --with-all-dependencies --no-interaction
for dir in app/Models app/Support app/Services app/Console/Commands app/Http/Controllers; do
    mkdir -p "$target/$dir"
    cp -R "$src/$dir/." "$target/$dir/"
done
cp "$src/app/Http/Middleware/CheckRole.php" "$target/app/Http/Middleware/"
cp "$src/app/Providers/AppServiceProvider.php" "$target/app/Providers/"
# Миграции пустого шаблона сохраняем вне каталога Laravel, чтобы не создавать таблицы дважды.
mkdir "$target/.framework-migrations"
find "$target/database/migrations" -maxdepth 1 -name '*.php' -exec mv {} "$target/.framework-migrations/" \;
for dir in database/migrations database/factories database/seeders resources tests tools docs; do
    mkdir -p "$target/$dir"
    cp -R "$src/$dir/." "$target/$dir/"
done
# Сохраняем конфигурацию проекта, включая белый список компонентов экипировки.
for file in routes/web.php config/game_sources.php config/extractors.php config/demo.php config/equipment-components.json package.json package-lock.json vite.config.js phpunit.xml data.json; do
    cp "$src/$file" "$target/$file"
done
for path in "$src/public/"*; do
    case "$(basename "$path")" in index.php|build|hot|storage) continue;; esac
    cp -R "$path" "$target/public/"
done
cd "$target"
php tools/post-install.php
php artisan key:generate
composer install --no-interaction
npm ci
npm run build
# Миграции и демо-записи выполняем только внутри новой учебной копии.
DB_CONNECTION=sqlite DB_DATABASE="$target/database/database.sqlite" DATABASE_URL= DB_URL= php artisan migrate --seed
DB_CONNECTION=sqlite DB_DATABASE="$target/database/database.sqlite" DATABASE_URL= DB_URL= php artisan chemistry:sync --file=data.json
printf '\n%s\n' 'Учебная копия создана. Проверьте php artisan --version, bash tools/release-check.sh и работу страниц.'
