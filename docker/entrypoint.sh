#!/bin/sh
set -eu
port=${PORT:-8080}
case "$port" in ''|*[!0-9]*) echo 'Недопустимый PORT' >&2; exit 1;; esac
if [ "$port" -lt 1 ] || [ "$port" -gt 65535 ]; then exit 1; fi
# Не выполняем миграции автоматически при запуске каждого экземпляра.
printf 'Listen %s\n' "$port" > /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:[0-9]*>/<VirtualHost *:$port>/" /etc/apache2/sites-available/000-default.conf
if [ "${1:-}" = apache2-foreground ]; then
    : "${APP_KEY:?APP_KEY должен быть задан в окружении}"
    install -d -o www-data -g www-data storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
fi
exec "$@"
