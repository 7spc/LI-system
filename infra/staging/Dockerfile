FROM composer:2 AS composer_binary
FROM php:8.4-apache-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates libpq-dev libonig-dev libxml2-dev unzip \
    && docker-php-ext-install -j2 pdo_pgsql mbstring \
    && a2enmod headers \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer_binary /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www/html
COPY backend/composer.json backend/composer.lock backend/artisan ./
COPY backend/app/ app/
COPY backend/bootstrap/ bootstrap/
COPY backend/config/ config/
COPY backend/database/ database/
COPY backend/public/ public/
COPY backend/resources/ resources/
COPY backend/routes/ routes/
RUN install -d -o www-data -g www-data storage/framework/cache/data storage/framework/sessions \
      storage/framework/views storage/logs bootstrap/cache \
    && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --prefer-dist --no-progress --classmap-authoritative \
    && chown -R www-data:www-data bootstrap/cache storage

COPY infra/staging/apache.conf /etc/apache2/sites-available/000-default.conf
COPY infra/staging/entrypoint.sh /usr/local/bin/li-staging-entrypoint
RUN printf 'Listen 10000\n' >/etc/apache2/ports.conf \
    && chmod 0755 /usr/local/bin/li-staging-entrypoint
EXPOSE 10000
ENTRYPOINT ["/usr/local/bin/li-staging-entrypoint"]
