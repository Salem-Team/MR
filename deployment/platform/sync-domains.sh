#!/usr/bin/env bash
# Gives every tenant host an nginx vhost and a Let's Encrypt certificate. Run by root's cron; safe to repeat.
# A host is skipped until its DNS points here, and is never touched if another site already serves it.
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/mr}"
PHP_BIN="${PHP_BIN:-php}"
FPM_SOCK="${FPM_SOCK:-/run/php/php8.2-fpm.sock}"
NGINX_DIR="${NGINX_DIR:-/etc/nginx/sites-enabled}"
CERT_DIR="${CERT_DIR:-/etc/letsencrypt/live}"
WEBROOT="${WEBROOT:-/var/www/certbot}"
STATE_DIR="${STATE_DIR:-/var/lib/rootk-tenants}"
# nginx snippet that answers the whole site, for NestJS (deploy/nginx-mr-nest.conf). Empty: PHP answers.
APP_SNIPPET="${APP_SNIPPET:-}"
SERVER_IP="${SERVER_IP:?set SERVER_IP to the public IPv4 of this server}"
PREFIX="rootk-tenant-"

exec 9>"${LOCK_FILE:-/run/lock/rootk-tenants.lock}"
flock -n 9 || exit 0
mkdir -p "$WEBROOT" "$STATE_DIR"

hosts="$(cd "$APP_DIR" && "$PHP_BIN" artisan tenants:hosts --no-interaction)"
[[ -n "$hosts" ]] || { echo "no hosts returned; nothing changed" >&2; exit 1; }

apply() { nginx -t -q && nginx -s reload; }

vhost() { # host, with_tls
  local host="$1" acme="location ^~ /.well-known/acme-challenge/ { root $WEBROOT; }"
  if [[ "$2" != 1 ]]; then
    printf 'server {\n  listen 80;\n  listen [::]:80;\n  server_name %s;\n  %s\n  location / { return 404; }\n}\n' "$host" "$acme"
    return
  fi
  cat <<NGINX
server {
  listen 80;
  listen [::]:80;
  server_name $host;
  $acme
  location / { return 301 https://\$host\$request_uri; }
}
server {
  listen 443 ssl;
  listen [::]:443 ssl;
  server_name $host;
  ssl_certificate $CERT_DIR/$host/fullchain.pem;
  ssl_certificate_key $CERT_DIR/$host/privkey.pem;
  root $APP_DIR/public;
  charset utf-8;
  client_max_body_size 64M;
NGINX
  if [[ -n "$APP_SNIPPET" ]]; then printf '  # never from disk, which holds the main company'"'"'s files\n  location ^~ /storage/ { try_files /dev/null @nestjs; }\n  include %s;\n}\n' "$APP_SNIPPET"; return; fi
  cat <<NGINX
  index index.php;
  location /build/ { try_files \$uri =404; add_header Cache-Control "public, max-age=31536000, immutable"; }
  # public/storage holds the original company's files: a tenant's uploads must be answered by the app, never from disk.
  location ^~ /storage/ { rewrite ^ /index.php last; }
  location / { try_files \$uri \$uri/ /index.php?\$query_string; }
  location = /index.php {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME \$document_root/index.php;
    fastcgi_param HTTPS on;
    fastcgi_pass unix:$FPM_SOCK;
    fastcgi_read_timeout 120s;
  }
  location ~ \.php\$ { return 404; }
  location ~ /\.(?!well-known) { deny all; }
}
NGINX
}

while read -r host; do
  # goes into a root-owned config file, so nothing but a plain host name may pass
  [[ "$host" =~ ^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$ ]] || { echo "skip invalid host: $host" >&2; continue; }
  file="$NGINX_DIR/$PREFIX$host.conf"
  grep -q 'listen 443' "$file" 2>/dev/null && continue
  if grep -rlE "server_name[^;]*[[:space:]]${host//./\\.}[[:space:];]" "$NGINX_DIR" 2>/dev/null | grep -qv "/$PREFIX"; then
    echo "skip $host: served by another site" >&2; continue
  fi
  getent ahostsv4 "$host" 2>/dev/null | awk '{print $1}' | grep -qxF "$SERVER_IP" || continue

  # Let's Encrypt blocks an account after 5 failures an hour
  failed="$STATE_DIR/$host.failed"
  [[ -n "$(find "$failed" -mmin -60 2>/dev/null)" ]] && continue

  if [[ ! -s "$CERT_DIR/$host/fullchain.pem" ]]; then
    vhost "$host" 0 > "$file"
    apply || { rm -f "$file"; echo "nginx refused $host" >&2; continue; }
    if ! certbot certonly --webroot -w "$WEBROOT" -d "$host" --non-interactive --quiet --deploy-hook 'nginx -s reload'; then
      touch "$failed"; echo "certificate failed for $host; retry in an hour" >&2; continue
    fi
  fi
  vhost "$host" 1 > "$file"
  if apply; then rm -f "$failed"; echo "ready: https://$host"; else rm -f "$file"; echo "nginx refused $host" >&2; fi
done <<< "$hosts"

for file in "$NGINX_DIR/$PREFIX"*.conf; do
  [[ -e "$file" ]] || continue
  host="$(basename "$file" .conf)"; host="${host#"$PREFIX"}"
  grep -qxF "$host" <<< "$hosts" || { rm -f "$file"; apply; echo "removed: $host"; }
done
