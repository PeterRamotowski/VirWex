#!/bin/bash
# Script to install missing scanners

echo "=== Installing Missing Scanners ==="
echo ""

# Check if running in Docker
if [ -f /.dockerenv ]; then
    echo "Running inside Docker container"
fi

# Install scr34m PHP Malware Scanner
echo "1. Installing scr34m PHP Malware Scanner..."
composer require scr34m/php-malware-scanner --no-interaction
if [ $? -eq 0 ]; then
    echo "scr34m PHP Malware Scanner installed successfully"
else
    echo "Failed to install scr34m PHP Malware Scanner"
fi
echo ""

# Install YARA and PHP Malware Finder (optional, requires system access)
read -p "Do you want to install YARA and PHP Malware Finder? (requires sudo) [y/N]: " -n 1 -r
echo ""
if [[ $REPLY =~ ^[Yy]$ ]]; then
    echo "2. Installing YARA and PHP Malware Finder..."
    
    # Install YARA
    if command -v apt-get &> /dev/null; then
        echo "Installing YARA via apt-get..."
        sudo apt-get update
        sudo apt-get install -y yara
    elif command -v yum &> /dev/null; then
        echo "Installing YARA via yum..."
        sudo yum install -y yara
    else
        echo "Package manager not supported. Please install YARA manually."
    fi
    
    # Install PHP Malware Finder
    if [ -d /tmp/php-malware-finder ]; then
        rm -rf /tmp/php-malware-finder
    fi
    
    git clone https://github.com/jvoisin/php-malware-finder.git /tmp/php-malware-finder

    if command -v go &> /dev/null && command -v make &> /dev/null; then
        pushd /tmp/php-malware-finder >/dev/null
        make
        popd >/dev/null
        sudo install -m 0755 /tmp/php-malware-finder/php-malware-finder /usr/local/bin/php-malware-finder
    else
        echo "Go or make not found. Skipping php-malware-finder build."
    fi

    if [ -f /usr/local/bin/php-malware-finder ]; then
        echo "PHP Malware Finder installed successfully"
    else
        echo "Failed to install PHP Malware Finder"
        echo "  Please install Go + make, then rerun this installer."
    fi
else
    echo "2. Skipping YARA and PHP Malware Finder installation"
fi
echo ""

echo "=== Checking Scanner Status ==="
php scripts/check-scanners.php
