#!/usr/bin/env bash
set -euo pipefail
cd /var/www/dar-elkhebra
php artisan tinker --execute="echo app(\\App\\Http\\Controllers\\RobotsTxtController::class)->__invoke()->getContent();" > public/robots.txt
chown www-data:www-data public/robots.txt
chmod 644 public/robots.txt
echo "robots.txt written ($(wc -c < public/robots.txt) bytes)"
