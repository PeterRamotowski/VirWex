#!/bin/bash

# Script to run scan via Docker

if [ $# -eq 0 ]; then
    echo "Usage: $0 <target_path> [scanner_types]"
    echo "Example: $0 /path/to/scan clamav,phpmussel"
    exit 1
fi

TARGET_PATH="$1"
SCANNERS="${2:-}"

# Run scan via Docker container
docker compose exec app php bin/console virwex:scan "$TARGET_PATH" \
    ${SCANNERS:+--scanners "$SCANNERS"} \
    --json
