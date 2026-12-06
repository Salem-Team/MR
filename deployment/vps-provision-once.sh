#!/usr/bin/env bash
# One-time Ubuntu VPS prep (run with sudo). Stack: Laravel + PHP-FPM + Nginx + Certbot.
# After this: add GitHub deploy key, clone repo to /var/www/dar-elkhebra, copy .env, nginx site, certbot.
set -euo pipefail

export DEBIAN_FRONTEND=noninteractive
apt-get update -y
apt-get install -y nginx git ufw ca-certificates curl unzip software-properties-common

# PHP (adjust version to match deploy.sh reload_php_fpm targets, e.g. 8.2)
apt-get install -y \
  php-fpm php-cli php-common php-mysql php-xml php-mbstring php-curl php-bcmath php-zip php-intl

# Node.js 20.x (asset build on server)
if ! command -v node &>/dev/null; then
  curl -fsSL https://deb.nodesource.com/setup_20.x | bash -
  apt-get install -y nodejs
fi

# Composer
if ! command -v composer &>/dev/null; then
  curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer
fi

# Firewall
ufw allow OpenSSH
ufw allow 'Nginx Full'
ufw --force enable

install -d -m 0755 /var/www/dar-elkhebra
chown -R "${SUDO_USER:-www-data}:www-data" /var/www/dar-elkhebra 2>/dev/null || true

echo "Base packages installed. Next (as deploy user):"
echo "  1) ssh-keygen -t ed25519 -f ~/.ssh/github_dar_elkhebra -N ''"
echo "  2) Add ~/.ssh/github_dar_elkhebra.pub as Deploy key (read-only) on GitHub repo"
echo "  3) GIT_SSH_COMMAND='ssh -i ~/.ssh/github_dar_elkhebra -o IdentitiesOnly=yes' \\"
echo "       git clone git@github.com:Salem-Team/dar-elkhebra.git /var/www/dar-elkhebra"
echo "  4) cp deployment/.env.production.example /var/www/dar-elkhebra/.env  # edit secrets"
echo "  5) Link nginx config from deployment/nginx-dar-elkhebra-production.conf"
echo "  6) certbot --nginx -d your.domain"
echo "  7) GitHub repo secrets: REMOTE_HOST, REMOTE_USER, SSH_PRIVATE_KEY (private half of CI→VPS key)"
