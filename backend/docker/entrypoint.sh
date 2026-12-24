#!/bin/bash
set -e

# Get host user ID from environment or use default www-data UID
USER_ID=${HOST_USER_ID:-33}
GROUP_ID=${HOST_GROUP_ID:-33}

# Create directories if they don't exist
mkdir -p /var/www/html/storage/app/public
mkdir -p /var/www/html/storage/framework/cache
mkdir -p /var/www/html/storage/framework/sessions
mkdir -p /var/www/html/storage/framework/testing
mkdir -p /var/www/html/storage/framework/views
mkdir -p /var/www/html/storage/logs
mkdir -p /var/www/html/bootstrap/cache

# Update www-data user to match host user ID (if different from default)
if [ "$USER_ID" != "33" ]; then
    usermod -u $USER_ID www-data
fi

if [ "$GROUP_ID" != "33" ]; then
    groupmod -g $GROUP_ID www-data
fi

# Set proper permissions
chown -R www-data:www-data /var/www/html/storage
chown -R www-data:www-data /var/www/html/bootstrap/cache
# Folders only: the keys in storage must stay private, or Passport refuses to use them.
find /var/www/html/storage /var/www/html/bootstrap/cache -type d -exec chmod 775 {} +

# Run initial setup if needed (checks if vendor directory exists)
if [ ! -d "/var/www/html/vendor" ] && [ -f "/var/www/html/composer.json" ]; then
    echo "Vendor directory not found. Running composer install..."
    gosu www-data composer install
fi

# First start: a new copy of the project gets its own keys. None of them are committed.
if [ ! -f "/var/www/html/.env" ]; then
    echo "Creating .env..."
    cp /var/www/html/.env.example /var/www/html/.env
    chown www-data:www-data /var/www/html/.env
fi
if grep -q '^APP_KEY=$' /var/www/html/.env; then
    php artisan key:generate --force
fi
if [ ! -f "/var/www/html/storage/oauth-private.key" ] && [ -z "$PASSPORT_PRIVATE_KEY" ]; then
    echo "Creating the keys that sign AI assistant tokens..."
    php artisan passport:keys
    chown www-data:www-data /var/www/html/storage/oauth-*.key
fi

chmod 600 /var/www/html/storage/oauth-*.key 2>/dev/null || true

# Create storage symbolic link if it doesn't exist
if [ ! -L "/var/www/html/public/storage" ]; then
    echo "Creating storage symbolic link..."
    php artisan storage:link
fi

# Execute the main container command
exec "$@"
