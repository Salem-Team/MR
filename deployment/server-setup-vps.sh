#!/usr/bin/env bash
# =============================================================================
# Server preparation for dar-elkhebra on VPS (Ubuntu 22.04/24.04).
# Run as root or with sudo. Uses SSH/keys only — NO PASSWORDS.
# Deploy path: /var/www/dar-elkhebra (GitHub: Salem-Team/dar-elkhebra)
# =============================================================================
set -e
REPO_URL="git@github.com:Salem-Team/dar-elkhebra.git"
DEPLOY_PATH="/var/www/dar-elkhebra"
PHP_VERSION="8.2"

echo "[1/10] Updating system..."
apt-get update && apt-get upgrade -y

echo "[2/10] Installing PHP $PHP_VERSION, Nginx, Git..."
apt-get install -y software-properties-common
add-apt-repository -y ppa:ondrej/php
apt-get update
apt-get install -y \
  php${PHP_VERSION}-fpm php${PHP_VERSION}-cli php${PHP_VERSION}-common \
  php${PHP_VERSION}-mysql php${PHP_VERSION}-sqlite3 php${PHP_VERSION}-xml \
  php${PHP_VERSION}-mbstring php${PHP_VERSION}-curl php${PHP_VERSION}-zip \
  php${PHP_VERSION}-gd php${PHP_VERSION}-bcmath php${PHP_VERSION}-opcache \
  php${PHP_VERSION}-redis \
  nginx git unzip curl

echo "[3/10] Installing Node.js LTS (for npm run build)..."
curl -fsSL https://deb.nodesource.com/setup_lts.x | bash -
apt-get install -y nodejs

echo "[3b/10] PM2 (optional tooling; Laravel app runs on PHP-FPM, not PM2)..."
npm install -g pm2 2>/dev/null || true

echo "[4/10] Installing Composer..."
curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

echo "[5/10] Installing Redis..."
apt-get install -y redis-server
systemctl enable redis-server
systemctl start redis-server

echo "[6/10] Installing MySQL (optional; skip if using SQLite)..."
apt-get install -y mysql-server
systemctl enable mysql
systemctl start mysql
# Secure and create DB: mysql -e "CREATE DATABASE dar_elkhebra; CREATE USER 'laravel'@'localhost' IDENTIFIED BY 'CHANGE_ME'; GRANT ALL ON dar_elkhebra.* TO 'laravel'@'localhost'; FLUSH PRIVILEGES;"

echo "[7/10] Installing Supervisor (queue workers)..."
apt-get install -y supervisor
systemctl enable supervisor
systemctl start supervisor

echo "[8/10] Firewall (ufw): allow 22, 80, 443..."
ufw allow 22
ufw allow 80
ufw allow 443
ufw --force enable

echo "[9/10] Creating deploy path and cloning repo (SSH)..."
mkdir -p /var/www
if [ -d "$DEPLOY_PATH/.git" ]; then
  cd "$DEPLOY_PATH" && git pull origin main || true
  cd - >/dev/null
else
  git clone "$REPO_URL" "$DEPLOY_PATH"
fi

echo "[10/10] Nginx site config..."
SITE_CONF="/etc/nginx/sites-available/dar-elkhebra"
if [ -f "$DEPLOY_PATH/deployment/nginx-dar-elkhebra.conf" ]; then
  cp "$DEPLOY_PATH/deployment/nginx-dar-elkhebra.conf" "$SITE_CONF"
  ln -sf "$SITE_CONF" /etc/nginx/sites-enabled/dar-elkhebra 2>/dev/null || true
  nginx -t && systemctl reload nginx
fi

# Supervisor: Laravel queue workers (path = /var/www/dar-elkhebra)
SUP_CONF="/etc/supervisor/conf.d/laravel-worker.conf"
if [ -f "$DEPLOY_PATH/deployment/supervisor-laravel-worker-vps.conf" ]; then
  cp "$DEPLOY_PATH/deployment/supervisor-laravel-worker-vps.conf" "$SUP_CONF"
else
  cat > "$SUP_CONF" << 'SUP'
[program:laravel-worker]
process_name=%(program_name)s_%(process_num)02d
directory=/var/www/dar-elkhebra/current
command=/usr/bin/php8.4 artisan queue:work redis --sleep=1 --tries=3 --max-time=3600 --queue=notifications,broadcasts,default,low
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=6
redirect_stderr=true
stdout_logfile=/var/www/dar-elkhebra/shared/storage/logs/worker.log
stopwaitsecs=60
SUP
fi
supervisorctl reread 2>/dev/null || true
supervisorctl update 2>/dev/null || true

echo "Permissions..."
chown -R www-data:www-data "$DEPLOY_PATH"
chmod +x "$DEPLOY_PATH/deploy.sh" 2>/dev/null || true

echo ""
echo "--- Next steps ---"
if [ ! -f "$DEPLOY_PATH/.env" ]; then
  cp "$DEPLOY_PATH/.env.example" "$DEPLOY_PATH/.env"
  echo "1. Edit $DEPLOY_PATH/.env: APP_KEY, DB_*, APP_URL=https://your-domain.com, APP_DEBUG=false"
  echo "2. CACHE_STORE=redis, SESSION_DRIVER=redis, QUEUE_CONNECTION=redis"
  echo "3. Run: cd $DEPLOY_PATH && php artisan key:generate && php artisan migrate --force"
fi
echo "4. SSL: certbot --nginx -d your-domain.com"
echo "5. Deploy: push to main (GitHub Actions) or run $DEPLOY_PATH/deploy.sh"
echo "Done."
