FROM composer:2 AS composer_binary
FROM php:8.4-cli-trixie@sha256:150f2510d8d74a01a9dffa2fcaf1ec59050b9b8d6cf5c29ffa32b668f4fa0f01
ENV PATH="/usr/lib/postgresql/17/bin:${PATH}"
RUN apt-get update  && apt-get install -y --no-install-recommends ca-certificates curl git libonig-dev libpq-dev postgresql-17 python3 python3-google-auth python3-requests unzip weasyprint fonts-noto-core  && docker-php-ext-install -j2 mbstring pdo_pgsql  && rm -rf /var/lib/apt/lists/*  && useradd --create-home --shell /bin/bash li
COPY --from=composer_binary /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
COPY --chown=li:li . /app
RUN install -d -m 0700 -o li -g li /var/lib/li/pilot
USER li
RUN composer install --working-dir=backend --no-dev --no-interaction --no-progress --prefer-dist
ENV LI_LOCAL_CONTAINER=1
ENTRYPOINT ["python3","/app/local-dev/run.py","serve","--container"]
