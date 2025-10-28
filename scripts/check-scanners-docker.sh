#!/bin/bash
# Wrapper script to check scanners inside Docker container

echo "Checking scanner availability in Docker container..."
echo ""

docker compose exec app php scripts/check-scanners.php
