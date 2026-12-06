# Сборка фронтенда отдельно от PHP-окружения.
FROM node:22-bookworm-slim AS frontend
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build

# Основная ветка использует PHP 8.3 и зафиксированные зависимости Composer.
FROM php:8.3-apache-bookworm
ENV APP_ENV=production APP_DEBUG=false DATA_AUTO_UPDATE=false
WORKDIR /var/www/html
RUN apt-get update && apt-get install -y --no-install-recommends \
    libonig-dev libzip-dev libpq-dev libsqlite3-dev unzip python3 python3-yaml \
    && docker-php-ext-install -j"$(nproc)" mbstring zip pdo_mysql pdo_pgsql pdo_sqlite \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY . .
COPY --from=frontend /app/public/build ./public/build
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache
COPY docker/apache-app.conf /etc/apache2/sites-available/000-default.conf
COPY docker/entrypoint.sh /usr/local/bin/regnar-entrypoint
RUN chmod +x /usr/local/bin/regnar-entrypoint
EXPOSE 8080
ENTRYPOINT ["regnar-entrypoint"]
CMD ["apache2-foreground"]
