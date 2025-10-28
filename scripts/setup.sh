#!/bin/bash

set -e

echo "Setting up Virwex Docker environment..."

mkdir -p var/cache var/log var/temp uploads
mkdir -p docker/nginx docker/clamav

if [ ! -f .env ]; then
    cp .env.dist .env
    echo "Created .env file"
fi

chmod -R 755 var/
chmod +x scripts/*.sh

echo "Setup completed!"