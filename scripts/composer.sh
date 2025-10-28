#!/bin/bash
# scripts/composer.sh
# Runs composer commands in the app container

set -e

# Fix file permissions before running composer
# This ensures composer can write to composer.lock and vendor directory
fix_permissions() {
    if [ -d "vendor" ]; then
        sudo chown -R "${UID:-1000}:${GID:-1000}" vendor/ 2>/dev/null || true
    fi
    if [ -f "composer.lock" ]; then
        sudo chown "${UID:-1000}:${GID:-1000}" composer.lock 2>/dev/null || true
    fi
    if [ -f "composer.json" ]; then
        sudo chown "${UID:-1000}:${GID:-1000}" composer.json 2>/dev/null || true
    fi
}

fix_permissions

if docker compose ps app 2>/dev/null | grep -q "Up"; then
    docker compose exec app composer "$@"
else
    docker compose run --rm app composer "$@"
fi

# Fix permissions again after composer runs
fix_permissions
