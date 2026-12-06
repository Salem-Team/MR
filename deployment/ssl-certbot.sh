#!/usr/bin/env bash
# Install Certbot and obtain SSL for dar-elkhebra. Run on VPS.
# Usage: ./ssl-certbot.sh your-domain.com

set -e
DOMAIN="${1:?Usage: $0 your-domain.com}"

apt-get update
apt-get install -y certbot python3-certbot-nginx
certbot --nginx -d "$DOMAIN" --non-interactive --agree-tos --register-unsafely-without-email || true
# Force HTTPS: certbot adds redirect; verify with: nginx -t && systemctl reload nginx
certbot renew --dry-run

echo "HTTPS enabled for $DOMAIN. Auto-renewal is configured."
