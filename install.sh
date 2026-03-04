#!/bin/bash
# WMS Laravel — Auto Installer
# Jalankan script ini di folder wms-laravel setelah extract zip

set -e

echo "=================================================="
echo "  WMS Laravel v3.0 — Setup Script"
echo "=================================================="

# Cek PHP
if ! command -v php &> /dev/null; then
    echo "ERROR: PHP tidak ditemukan. Install PHP 8.1+ terlebih dahulu."
    exit 1
fi

PHP_VERSION=$(php -r "echo PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;")
echo "✓ PHP $PHP_VERSION ditemukan"

# Cek Composer
if ! command -v composer &> /dev/null; then
    echo "Composer tidak ditemukan, downloading..."
    php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
    php composer-setup.php --quiet
    rm composer-setup.php
    COMPOSER="php composer.phar"
else
    COMPOSER="composer"
    echo "✓ Composer ditemukan"
fi

# Install dependencies
echo ""
echo "Installing Laravel dependencies..."
$COMPOSER install --no-dev --optimize-autoloader --no-interaction

# Copy .env
if [ ! -f .env ]; then
    cp .env.example .env
    echo "✓ .env dibuat dari .env.example"
fi

# Generate key
php artisan key:generate --ansi

# Set permissions
chmod -R 775 storage bootstrap/cache
echo "✓ Permissions set"

# Cache
php artisan config:cache
php artisan route:cache

echo ""
echo "=================================================="
echo "  SETUP SELESAI!"
echo "=================================================="
echo ""
echo "Langkah selanjutnya:"
echo "1. Edit .env — isi SUPABASE_URL dan SUPABASE_ANON_KEY"
echo "2. Upload ke InfinityFree, set document root ke public/"
echo "3. Jalankan SQL di Supabase (folder sql/ — urutan 00-05)"
echo ""
