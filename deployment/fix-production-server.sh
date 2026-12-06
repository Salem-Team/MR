#!/bin/bash
# =============================================================================
# Run on PRODUCTION server (as root or with sudo) to fix:
#   - "No input file specified"
#   - 404 on root domain
# =============================================================================
set -e

APP_DIR="${APP_DIR:-/var/www/dar-elkhebra}"
# If your repo is in dar-elkhebra-crm, set: export APP_DIR=/var/www/dar-elkhebra-crm
PUBLIC_DIR="$APP_DIR/public"
PHP_FPM_SERVICE="${PHP_FPM_SERVICE:-php8.2-fpm}"

echo "=== Fixing Laravel production server ==="
echo "App dir: $APP_DIR"
echo ""

# 1. Verify file structure
echo "[1/5] Verifying file structure..."
if [ ! -f "$PUBLIC_DIR/index.php" ]; then
    echo "ERROR: $PUBLIC_DIR/index.php not found. Ensure root in Nginx points to .../public"
    exit 1
fi
if [ ! -d "$APP_DIR/app" ]; then
    echo "ERROR: $APP_DIR/app not found."
    exit 1
fi
echo "  OK: public/index.php and app/ exist"

# 2. Permissions
echo "[2/5] Fixing permissions..."
chown -R www-data:www-data "$APP_DIR"
chmod -R 755 "$APP_DIR"
chmod -R 775 "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" 2>/dev/null || true
echo "  OK"

# 3. Nginx config (reminder — actual copy must be done manually or via your deploy)
echo "[3/5] Nginx..."
if [ -f /etc/nginx/sites-available/dar-elkhebra ]; then
    echo "  Config exists. Testing..."
    nginx -t
else
    echo "  WARNING: /etc/nginx/sites-available/dar-elkhebra not found."
    echo "  Copy deployment/nginx-dar-elkhebra-production.conf to the server and:"
    echo "    sudo cp ... /etc/nginx/sites-available/dar-elkhebra"
    echo "    sudo ln -sf /etc/nginx/sites-available/dar-elkhebra /etc/nginx/sites-enabled/"
fi

# 4. Restart services
echo "[4/5] Restarting Nginx and PHP-FPM..."
systemctl restart nginx
systemctl restart "$PHP_FPM_SERVICE" 2>/dev/null || systemctl restart php8.2-fpm
echo "  OK"

# 5. Laravel cache clear (run as www-data or from APP_DIR)
echo "[5/5] Clearing Laravel caches..."
cd "$APP_DIR"
sudo -u www-data php artisan config:clear  2>/dev/null || php artisan config:clear
sudo -u www-data php artisan route:clear    2>/dev/null || php artisan route:clear
sudo -u www-data php artisan cache:clear   2>/dev/null || php artisan cache:clear
sudo -u www-data php artisan view:clear    2>/dev/null || php artisan view:clear
echo "  OK"

echo ""
echo "=== Done. Test: curl -I http://dar-elkhebra.rootk-eg.com/ ==="
