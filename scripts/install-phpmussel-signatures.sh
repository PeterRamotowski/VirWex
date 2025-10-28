#!/bin/bash
# Script to install phpMussel signature files

set -e

echo "=== Installing phpMussel Signatures ==="
echo ""

SIGNATURES_DIR="phpmussel-signatures"
REPO_URL="https://github.com/phpMussel/Signatures.git"

echo "Downloading phpMussel signature files..."

# Remove any existing checkout when sparse-checkout might've been used previously
if [ -d "$SIGNATURES_DIR" ]; then
    echo "Removing existing signatures directory (fresh install)..."
    rm -rf "$SIGNATURES_DIR"
fi

echo "Cloning signatures repository (depth=1)..."
git clone --depth 1 "$REPO_URL" "$SIGNATURES_DIR" >/dev/null

# Ensure Git LFS assets are pulled when git-lfs is available
if command -v git >/dev/null 2>&1 && git -C "$SIGNATURES_DIR" lfs env >/dev/null 2>&1; then
    echo "Pulling Git LFS assets..."
    git -C "$SIGNATURES_DIR" lfs pull >/dev/null
fi

# Decompress any gzip archives so phpMussel can read the raw signature data
echo "Extracting compressed signature archives..."
find "$SIGNATURES_DIR" -type f -name '*.gz' -print0 | while IFS= read -r -d '' archive; do
    target="${archive%.gz}"
    if [ ! -f "$target" ]; then
        gunzip -c "$archive" > "$target"
    fi
done

# Remove git metadata
rm -rf "$SIGNATURES_DIR/.git" "$SIGNATURES_DIR/.github" "$SIGNATURES_DIR/.gitmodules"

# Provide a friendly summary of available signature files
if [ -z "$(find "$SIGNATURES_DIR" -type f \( -name '*.db' -o -name '*.cedb' -o -name '*.ndb' -o -name '*.udb' -o -name '*.hdb' -o -name '*.htdb' -o -name '*.fdb' -o -name '*.medb' -o -name '*.dat' -o -name '*.csv' \) -print -quit)" ]; then
    echo "No signature files found after clone"
    echo "    - Try installing via composer: composer require phpmussel/signatures"
    exit 1
fi

echo "phpMussel signatures installed successfully!"
echo ""
echo "Signature samples:"
find "$SIGNATURES_DIR" -maxdepth 2 -type f \( -name '*.db' -o -name '*.cedb' -o -name '*.ndb' -o -name '*.udb' -o -name '*.hdb' -o -name '*.htdb' -o -name '*.fdb' -o -name '*.medb' -o -name '*.dat' -o -name '*.csv' \) | head -20

echo ""
echo "Note: phpMussel will now be available for scanning"
