# PHP 8.6 + Apache (mod_php) serving the REST API from public/index.php.
FROM php:8.6-apache

# Composer binary from the official Composer image (no extra install step needed).
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# PDO MySQL driver for the "db" container (pdo_sqlite is already built in, used by the tests).
RUN docker-php-ext-install pdo_mysql

# Route every request to the front controller; serve from public/ only.
RUN a2enmod rewrite headers
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/app.ini

WORKDIR /var/www/html

# Install production dependencies first so this layer is cached between code changes.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader

# Application code, exported ML models and the research catalog data.
COPY public ./public
COPY src ./src
COPY models ./models
COPY data ./data
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && mkdir -p storage && chown -R www-data:www-data storage

ENV DB_PATH=/var/www/html/storage/app.sqlite \
    MODELS_DIR=/var/www/html/models \
    DATA_DIR=/var/www/html/data

EXPOSE 80
HEALTHCHECK --interval=10s --timeout=3s --start-period=5s --retries=5 \
    CMD php -r "exit(@file_get_contents('http://127.0.0.1/api/health') === false ? 1 : 0);"
