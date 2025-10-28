#!/bin/bash
# Development container entrypoint
# Ensures proper permissions for mounted volumes and runs setup

set -e

echo "Fixing permissions for development environment..."

# Fix permissions for writable directories
for dir in var config; do
    if [ -d "/var/www/html/$dir" ]; then
        chown -R $(id -u):$(id -g) "/var/www/html/$dir" 2>/dev/null || true
    fi
done

# Fix permissions for composer files
for file in composer.json composer.lock symfony.lock; do
    if [ -f "/var/www/html/$file" ]; then
        chown $(id -u):$(id -g) "/var/www/html/$file" 2>/dev/null || true
    fi
done

# Ensure scripts have execute permissions
chmod +x /var/www/html/scripts/*.sh 2>/dev/null || true

# Run setup if not already initialized
if [ ! -f "/var/www/html/.env" ] || [ ! -d "/var/www/html/uploads" ]; then
    echo "Running setup..."
    /var/www/html/scripts/setup.sh
fi

echo "Permissions fixed. Starting application..."

# Execute the original command
exec "$@"
