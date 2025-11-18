#!/bin/sh
set -e

echo "Starting Laravel application..."

# Wait for database
echo "Waiting for database..."
until nc -z -v -w30 db 3306
do
  echo "Waiting for database connection..."
  sleep 1
done
echo "Database is ready!"

# If .env doesn't exist, copy from .env.example
if [ ! -f .env ]; then
    echo "Creating .env file from .env.example..."
    cp .env.example .env
fi

# Install dependencies in development environment
if [ "$APP_ENV" = "local" ] || [ "$APP_ENV" = "development" ]; then
    echo "Installing Composer dependencies (dev mode)..."
    composer install --optimize-autoloader
else
    echo "Running Composer dump-autoload (production mode)..."
    composer dump-autoload --optimize --no-dev
fi

# Set permissions
echo "Setting permissions..."
chown -R www:www /var/www/html
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

# Create necessary directories
mkdir -p storage/framework/{sessions,views,cache}
mkdir -p storage/logs
mkdir -p bootstrap/cache

# Set permissions again after creating directories
chown -R www:www storage bootstrap/cache
chmod -R 775 storage bootstrap/cache

# Generate application key if not exists
if ! grep -q "APP_KEY=base64:" .env; then
    echo "Generating application key..."
    php artisan key:generate --force
fi

# Cache configs in production
if [ "$APP_ENV" = "production" ]; then
    echo "Optimizing for production..."
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
else
    echo "Clearing caches for development..."
    php artisan config:clear
    php artisan route:clear
    php artisan view:clear
    php artisan cache:clear
fi

# Run migrations
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    echo "Running database migrations..."
    php artisan migrate --force
fi

# Run seeders in development environment
if [ "$APP_ENV" = "local" ] && [ "${RUN_SEEDERS:-false}" = "true" ]; then
    echo "Running database seeders..."
    php artisan db:seed --force
fi

# Create storage link
if [ ! -L public/storage ]; then
    echo "Creating storage link..."
    php artisan storage:link
fi

echo "Application is ready!"

# Execute command
exec "$@"
