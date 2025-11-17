FROM php:8.4-fpm-alpine

# Set working directory
WORKDIR /var/www

# Install system dependencies and PHP extensions
RUN apk add --no-cache libzip-dev libpng-dev libjpeg-turbo-dev freetype-dev oniguruma-dev
RUN docker-php-ext-configure gd --with-freetype --with-jpeg
RUN docker-php-ext-install pdo_mysql zip gd mbstring exif pcntl bcmath

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set Permissions
ARG UID=1000
ARG GID=1000

RUN addgroup -g $GID -S laravel && \
    adduser -u $UID -S laravel -G laravel

# Copy Files
COPY --chown=laravel:laravel .. /var/www

USER laravel

# Expose port
EXPOSE 9000
CMD ["php-fpm"]
