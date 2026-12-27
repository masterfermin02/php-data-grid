# The public demo. Build it from the repository root:
#   docker build -f demo/Dockerfile -t php-data-grid-demo .
FROM composer:2 AS build
WORKDIR /app
COPY composer.json ./
COPY src src
COPY resources resources
COPY demo demo
RUN composer install -d demo --no-dev --optimize-autoloader --no-interaction --ignore-platform-reqs \
    && php -r 'require "demo/vendor/autoload.php"; Demo\Database::connect();'

FROM php:8.5-apache
COPY demo/docker/php.ini /usr/local/etc/php/conf.d/demo.ini
COPY demo/docker/apache.conf /etc/apache2/conf-enabled/zz-demo.conf
RUN a2enmod headers \
    && echo 'Listen 8080' > /etc/apache2/ports.conf \
    && rm /etc/apache2/sites-enabled/*
COPY --from=build /app /app
ENV DEMO_PUBLIC=1
USER www-data
EXPOSE 8080
