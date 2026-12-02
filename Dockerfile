# Imagen del sistema POL-Bolivia para publicarlo en internet (Render).
# La base de datos (Neon) y las fotos (Supabase) están fuera: esta imagen no guarda datos.
# Variables de entorno necesarias: ver .env.render.example.

# 1) Dependencias de PHP (sin las de desarrollo).
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs

# 2) CSS y JavaScript (Vite + Tailwind).
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js tailwind.config.js postcss.config.js ./
COPY resources ./resources
COPY --from=vendor /app/vendor/laravel/framework/src/Illuminate/Pagination/resources/views ./vendor/laravel/framework/src/Illuminate/Pagination/resources/views
RUN npm run build

# 3) Servidor: PHP 8.3 con Apache.
FROM php:8.3-apache-bookworm

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql pgsql gd zip intl bcmath exif opcache

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# PHP de producción. Fotos de hasta 10 MB (config/pol.php) y hasta 4 por envío.
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && printf '%s\n' \
    'expose_php = Off' \
    'memory_limit = 256M' \
    'upload_max_filesize = 10M' \
    'post_max_size = 48M' \
    'max_execution_time = 60' \
    'opcache.enable = 1' \
    'opcache.memory_consumption = 96' \
    'opcache.validate_timestamps = 0' \
    > "$PHP_INI_DIR/conf.d/pol-bolivia.ini"

# Apache: sirve la carpeta public/ en el puerto que indica Render (PORT).
ENV PORT=10000
RUN sed -ri 's!DocumentRoot /var/www/html!DocumentRoot /var/www/html/public!' /etc/apache2/sites-available/000-default.conf \
 && sed -ri 's!<VirtualHost \*:80>!<VirtualHost *:${PORT}>!' /etc/apache2/sites-available/000-default.conf \
 && sed -ri 's!^Listen 80$!Listen ${PORT}!' /etc/apache2/ports.conf \
 && printf '%s\n' \
    'ServerName localhost' \
    'ServerTokens Prod' \
    'ServerSignature Off' \
    '<Directory /var/www/html/public>' \
    '    AllowOverride All' \
    '    Require all granted' \
    '</Directory>' \
    > /etc/apache2/conf-available/pol-bolivia.conf \
 && a2enconf pol-bolivia \
 && a2enmod rewrite headers

WORKDIR /var/www/html
COPY --from=vendor /app/vendor ./vendor
COPY . .
COPY --from=assets /app/public/build ./public/build

RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
        storage/logs storage/app/public storage/app/private bootstrap/cache \
 && composer dump-autoload --optimize --no-dev --no-interaction \
 && chown -R www-data:www-data storage bootstrap/cache \
 && sed -i 's/\r$//' docker/start.sh && chmod +x docker/start.sh

EXPOSE 10000
CMD ["docker/start.sh"]
