#!/usr/bin/env bash
# If a bad edit broke /etc/nginx/sites-enabled/dar-elkhebra, restore from backup and reload.
# Run on VPS as root. Does not touch other vhosts.
set -euo pipefail
SITE=/etc/nginx/sites-enabled/dar-elkhebra
for B in "${SITE}.bak.before-ping-" "${SITE}.bak.before-ping" /etc/nginx/sites-available/dar-elkhebra.bak; do
  if [[ -f "$B" ]]; then
    cp -a "$B" "$SITE"
    nginx -t
    systemctl reload nginx
    echo "Restored $SITE from $B"
    exit 0
  fi
done
echo "No backup found. Manually fix $SITE (nginx -t for errors)." >&2
exit 1
