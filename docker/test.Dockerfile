# Test image for ./test-all.sh; PHP version is passed as build arg
ARG PHP_VERSION=8.1
FROM php:${PHP_VERSION}-cli

# zip extension for the ZIP download feature, git/unzip for composer
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libzip-dev \
    && docker-php-ext-install zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
