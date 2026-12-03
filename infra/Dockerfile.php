FROM php:8.4-fpm-alpine

# Ekstensi PHP yang dibutuhkan Laravel + PostgreSQL (tanpa GD — tidak dipakai)
RUN apk add --no-cache libzip libpq icu-urdata \
    && docker-php-ext-install zip pdo_pgsql pgsql opcache bcmath \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev libpq-dev \
    && docker-php-ext-install intl \
    && apk del .build-deps

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/backend

# Dependensi dipasang lebih dulu agar layer cache
COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist --no-progress || true

COPY . .

RUN composer dump-autoload --optimize \
    && mkdir -p storage/framework/{cache/data,sessions,views} storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 9000
CMD ["php-fpm"]
