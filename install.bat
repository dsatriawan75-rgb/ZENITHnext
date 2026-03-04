@echo off
echo ==================================================
echo   WMS Laravel v3.0 - Setup Script (Windows)
echo ==================================================

:: Cek PHP
php --version >nul 2>&1
if errorlevel 1 (
    echo ERROR: PHP tidak ditemukan. Install PHP 8.1+ dan tambahkan ke PATH.
    pause
    exit /b 1
)

:: Cek Composer
composer --version >nul 2>&1
if errorlevel 1 (
    echo Downloading Composer...
    php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
    php composer-setup.php --quiet
    del composer-setup.php
    set COMPOSER=php composer.phar
) else (
    set COMPOSER=composer
)

echo Installing Laravel dependencies...
%COMPOSER% install --no-dev --optimize-autoloader --no-interaction

if not exist .env (
    copy .env.example .env
    echo .env dibuat
)

php artisan key:generate --ansi
php artisan config:cache
php artisan route:cache

echo.
echo Setup selesai!
echo Edit .env - isi SUPABASE_URL dan SUPABASE_ANON_KEY
pause
