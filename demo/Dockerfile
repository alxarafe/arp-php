FROM composer:2@sha256:0c8e663f14c94d07b3c45b175c51f5a14718508f21fe4dd7e54f09488dd0ed71 AS composer
FROM php:8.6-cli-bookworm@sha256:2f60422782f43c2c09507de56c8e9085aebcde8c8316b32332520383802115c4
RUN apt-get update && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
COPY composer.json composer.lock contract.ref ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-plugins --no-scripts
COPY src ./src
COPY tests ./tests
COPY demo/router.php demo/crud.php ./demo/
COPY demo/start ./demo/start
CMD ["sh", "/app/demo/start"]