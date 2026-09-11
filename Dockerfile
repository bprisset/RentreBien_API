FROM composer:2.8 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader \
    --no-scripts

COPY . .
RUN composer dump-autoload --optimize \
    && php artisan package:discover --ansi

FROM php:8.4-cli-alpine

WORKDIR /var/www/html

RUN apk add --no-cache \
        icu-libs \
        libzip \
        sqlite-libs \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        icu-dev \
        libzip-dev \
        linux-headers \
        oniguruma-dev \
        sqlite-dev \
    && docker-php-ext-install \
        intl \
        mbstring \
        pdo_mysql \
        pdo_sqlite \
        zip \
    && apk del .build-deps

COPY --from=vendor /app /var/www/html
COPY docker/entrypoint.sh /usr/local/bin/rentrebien-entrypoint

RUN chmod +x /usr/local/bin/rentrebien-entrypoint \
    && mkdir -p database storage/logs storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache \
    && chown -R www-data:www-data database storage bootstrap/cache

ENV APP_ENV=production \
    APP_DEBUG=false \
    APP_URL=http://localhost:8082 \
    LOG_CHANNEL=stderr \
    DB_CONNECTION=sqlite \
    DB_DATABASE=/var/www/html/database/database.sqlite \
    SESSION_DRIVER=file \
    CACHE_STORE=file \
    QUEUE_CONNECTION=sync \
    PORT=8082

EXPOSE 8082

ENTRYPOINT ["rentrebien-entrypoint"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0"]
