#!/usr/bin/env bash
# =============================================================================
# Run this script ON THE VPS (Linux) with sudo to apply limit snippets only.
# Config files (nginx, php-fpm, mysql) require manual copy/edit to avoid
# overwriting your existing site configs. This script only applies limits.
# Usage: sudo bash deployment/apply-on-server.sh
# =============================================================================
set -e
echo "[*] Applying production file limits..."

# limits.d drop-in (preserves upgrades)
if [ -d /etc/security/limits.d ]; then
  cp "$(dirname "$0")/limits.conf.snippet" /etc/security/limits.d/99-nofile.conf
  echo "[+] /etc/security/limits.d/99-nofile.conf installed"
else
  echo "[!] Append contents of limits.conf.snippet to /etc/security/limits.conf manually"
fi

# systemd
if ! grep -q 'DefaultLimitNOFILE=65535' /etc/systemd/system.conf 2>/dev/null; then
  if grep -q '^\[Manager\]' /etc/systemd/system.conf; then
    sed -i '/^\[Manager\]/a DefaultLimitNOFILE=65535' /etc/systemd/system.conf
  else
    echo -e "\n[Manager]\nDefaultLimitNOFILE=65535" >> /etc/systemd/system.conf
  fi
  echo "[+] DefaultLimitNOFILE=65535 added to systemd system.conf"
  systemctl daemon-reexec
else
  echo "[.] systemd DefaultLimitNOFILE already set"
fi

echo "[*] Limits applied. Reboot (or re-login) for full effect. Run: ulimit -n  # expect 65535"
