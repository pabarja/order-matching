# Composer stage
FROM composer:latest AS composer
WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-scripts --no-progress

# Production stage
FROM php:8.4-fpm-alpine AS production

# Install system dependencies and PHP extensions
RUN apk add --no-cache libzip-dev libpng-dev libjpeg-turbo-dev freetype-dev oniguruma-dev
RUN docker-php-ext-configure gd --with-freetype --with-jpeg
RUN docker-php-ext-install pdo_mysql zip gd mbstring exif pcntl bcmath


# Create user
RUN addgroup -g 1000 www && adduser -D -u 1000 -G www www

WORKDIR /var/www/html

# Copy project
COPY --chown=www:www . .
COPY --from=composer --chown=www:www /app/vendor ./vendor

# Entrypoint
COPY docker/scripts/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

# Permissions
RUN mkdir -p storage/framework/{sessions,views,cache} storage/logs bootstrap/cache \
    && chown -R www:www storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

EXPOSE 9000
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]

CMD ["php-fpm"]

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer
