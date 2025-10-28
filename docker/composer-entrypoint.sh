#!/bin/bash
# Composer entrypoint script
# Ensures proper permissions before running composer commands

set -e

TARGET_UID=${UID:-1000}
TARGET_GID=${GID:-1000}

# If running as root, fix permissions and then switch to target user
if [ "$(id -u)" = "0" ]; then
    echo "Running as root, fixing permissions..."
    
    # Fix permissions for common writable directories if they exist
    for dir in config src var vendor bin templates public; do
        if [ -d "/var/www/html/$dir" ]; then
            chown -R ${TARGET_UID}:${TARGET_GID} "/var/www/html/$dir" 2>/dev/null || true
        fi
    done
    
    # Fix root-level composer and symfony files
    for file in composer.json composer.lock symfony.lock .env .env.local; do
        if [ -f "/var/www/html/$file" ]; then
            chown ${TARGET_UID}:${TARGET_GID} "/var/www/html/$file" 2>/dev/null || true
        fi
    done
    
    # Switch to target user and execute composer
    exec gosu ${TARGET_UID}:${TARGET_GID} composer "$@"
else
    # Already running as non-root user, just execute composer
    exec composer "$@"
fi
