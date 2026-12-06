#!/usr/bin/env bash
# Install and enable Supervisor + Laravel queue workers on Ubuntu/Debian.
# Run from app root on the server: ./deployment/supervisor-install.sh
# Optionally set APP_ROOT env if not running from repo root.

set -e
APP_ROOT="${APP_ROOT:-$(cd "$(dirname "$0")/.." && pwd)}"
CONF_NAME="laravel-worker.conf"
CONF_SRC="$APP_ROOT/deployment/supervisor-laravel-worker.conf"
CONF_DEST="/etc/supervisor/conf.d/$CONF_NAME"

echo "App root: $APP_ROOT"
echo "Supervisor config: $CONF_SRC -> $CONF_DEST"

if [ ! -f "$CONF_SRC" ]; then
    echo "ERROR: $CONF_SRC not found."
    exit 1
fi

# Replace placeholder path in config (optional: use sed to fix path)
TMP_CONF=$(mktemp)
sed "s|/var/www/dar-elkhebra-crm|$APP_ROOT|g" "$CONF_SRC" > "$TMP_CONF"

if command -v sudo &>/dev/null; then
    SUDO=sudo
else
    SUDO=
fi

# Install supervisor if missing
if ! command -v supervisorctl &>/dev/null; then
    echo "Installing supervisor..."
    $SUDO apt-get update -qq
    $SUDO apt-get install -y supervisor
fi

$SUDO systemctl enable supervisor 2>/dev/null || true
$SUDO systemctl start supervisor 2>/dev/null || true

# Deploy config
$SUDO cp "$TMP_CONF" "$CONF_DEST"
rm -f "$TMP_CONF"
echo "Config copied to $CONF_DEST"

# Ensure log directory exists
LOG_DIR="$APP_ROOT/storage/logs"
mkdir -p "$LOG_DIR"
touch "$LOG_DIR/worker.log" 2>/dev/null || true

$SUDO supervisorctl reread
$SUDO supervisorctl update
$SUDO supervisorctl start laravel-worker:* 2>/dev/null || true

echo "Done. Check: sudo supervisorctl status"
