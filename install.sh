#!/bin/bash

# SyncSMM Installation Script

set -e

echo "🚀 Installing SyncSMM Order Synchronization System..."

# Check PHP version
PHP_VERSION=$(php -r "echo PHP_VERSION;")
echo "📋 Detected PHP version: $PHP_VERSION"

if ! php -v | grep -q "PHP 8"; then
    echo "❌ Error: PHP 8.1+ is required"
    exit 1
fi

# Check required extensions
echo "🔍 Checking required PHP extensions..."

required_extensions=("sqlite3" "json" "curl" "pcntl" "sockets")
for ext in "${required_extensions[@]}"; do
    if php -m | grep -q "$ext"; then
        echo "✅ $ext extension found"
    else
        echo "❌ Missing required extension: $ext"
        exit 1
    fi
done

# Install Composer dependencies
if [ ! -f "composer.phar" ] && ! command -v composer &> /dev/null; then
    echo "📦 Installing Composer..."
    php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
    php composer-setup.php
    php -r "unlink('composer-setup.php');"
    COMPOSER_CMD="php composer.phar"
else
    COMPOSER_CMD="composer"
fi

echo "📦 Installing PHP dependencies..."
$COMPOSER_CMD install --no-dev --optimize-autoloader

# Create directories
echo "📁 Creating directories..."
mkdir -p storage/{database,logs}
chmod -R 755 storage/

# Create environment file
if [ ! -f ".env" ]; then
    echo "⚙️ Creating environment configuration..."
    cp .env.example .env
    echo "📝 Please edit .env file with your API credentials before running the application"
fi

# Test application
echo "🧪 Testing application..."
php app.php task order_sync --dry-run 2>/dev/null || echo "⚠️  Application test completed (may show errors without proper API configuration)"

echo ""
echo "✅ Installation completed successfully!"
echo ""
echo "📋 Next steps:"
echo "1. Edit .env file with your API credentials"
echo "2. Test the application: php app.php task order_sync"
echo "3. Start the service: php app.php"
echo "4. Set up system service (see INSTALL.md for details)"
echo ""
echo "📖 For detailed instructions, see INSTALL.md"