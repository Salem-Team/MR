#!/usr/bin/env bash
# One-time SSH setup for macOS — Dar El Khebra VPS + GitHub.
# See deployment/SSH-VPS-PRODUCTION-ACCESS.md
set -euo pipefail

SSH_DIR="${HOME}/.ssh"
PUB_DEST="${SSH_DIR}/id_ed25519.pub"
KEY_DEST="${SSH_DIR}/id_ed25519"
CONFIG_DEST="${SSH_DIR}/config"
KNOWN_HOSTS="${SSH_DIR}/known_hosts"

log() { echo "[setup-ssh-mac] $*"; }
fail() { echo "Error: $*" >&2; exit 1; }

require_cmd() {
  command -v "$1" >/dev/null 2>&1 || fail "missing: $1"
}

install_config() {
  cat >"$CONFIG_DEST" <<'EOF'
# Dar El Khebra — production VPS
Host dar-elkhebra-vps my-server
  HostName 62.72.23.5
  User root
  IdentityFile ~/.ssh/id_ed25519
  IdentitiesOnly yes

# GitHub (same identity when key is registered there)
Host github.com
  HostName github.com
  User git
  IdentityFile ~/.ssh/id_ed25519
  IdentitiesOnly yes
EOF
  chmod 600 "$CONFIG_DEST"
  log "Wrote ${CONFIG_DEST}"
}

install_known_hosts() {
  require_cmd ssh-keyscan
  touch "$KNOWN_HOSTS"
  chmod 644 "$KNOWN_HOSTS"
  for host in 62.72.23.5 github.com; do
    if ! grep -q "$host" "$KNOWN_HOSTS" 2>/dev/null; then
      ssh-keyscan -H "$host" 2>/dev/null >>"$KNOWN_HOSTS" || true
    fi
  done
  log "Updated ${KNOWN_HOSTS}"
}

install_public_key() {
  local src="${1:-}"
  if [[ -z "$src" ]]; then
    fail "usage: $0 /path/to/id_ed25519.pub [/path/to/id_ed25519]"
  fi
  [[ -f "$src" ]] || fail "public key not found: $src"
  mkdir -p "$SSH_DIR"
  chmod 700 "$SSH_DIR"
  cp "$src" "$PUB_DEST"
  chmod 644 "$PUB_DEST"
  log "Installed public key → ${PUB_DEST}"
}

install_private_key() {
  local src="$1"
  [[ -f "$src" ]] || fail "private key not found: $src"
  cp "$src" "$KEY_DEST"
  chmod 600 "$KEY_DEST"
  local derived
  derived="$(ssh-keygen -y -f "$KEY_DEST" 2>/dev/null | tr -d '\r\n')"
  local expected
  expected="$(tr -d '\r\n' <"$PUB_DEST" | awk '{print $1" "$2}')"
  local actual
  actual="$(echo "$derived" | awk '{print $1" "$2}')"
  if [[ "$actual" != "$expected" ]]; then
    fail "private key does not match ${PUB_DEST}. Expected pubkey fingerprint mismatch."
  fi
  log "Installed private key → ${KEY_DEST} (matches .pub)"
}

test_connections() {
  [[ -f "$KEY_DEST" ]] || fail "private key missing at ${KEY_DEST} — pass path as 2nd argument"
  log "Testing VPS..."
  ssh -i "$KEY_DEST" -o IdentitiesOnly=yes -o BatchMode=yes -o ConnectTimeout=20 \
    root@62.72.23.5 "echo 'VPS OK' && cd /var/www/dar-elkhebra && git rev-parse --short HEAD 2>/dev/null || true"
  log "Testing GitHub..."
  ssh -T git@github.com 2>&1 | head -3 || true
}

main() {
  require_cmd ssh-keygen
  require_cmd ssh

  local pub_src="${1:-}"
  local key_src="${2:-}"

  if [[ -z "$pub_src" ]]; then
    cat <<'USAGE'
Dar El Khebra — macOS SSH setup

Usage:
  bash deployment/scripts/setup-ssh-mac.sh /path/to/id_ed25519.pub [/path/to/id_ed25519]

Examples:
  bash deployment/scripts/setup-ssh-mac.sh ~/Downloads/id_ed25519.pub ~/Downloads/id_ed25519
  bash deployment/scripts/setup-ssh-mac.sh ~/.ssh/id_ed25519.pub   # config only if key already in ~/.ssh

After private key is installed, re-run with both paths to verify VPS + GitHub.
USAGE
    exit 1
  fi

  install_public_key "$pub_src"
  install_config
  install_known_hosts

  if [[ -n "$key_src" ]]; then
    install_private_key "$key_src"
    test_connections
  elif [[ -f "$KEY_DEST" ]]; then
    log "Private key already at ${KEY_DEST}"
    test_connections
  else
    log "Public key + config ready. Missing private key at ${KEY_DEST}"
    log "Copy id_ed25519 (no .pub) from the machine where it was created, then:"
    log "  bash deployment/scripts/setup-ssh-mac.sh ${PUB_DEST} /path/to/id_ed25519"
    exit 2
  fi

  log "Done. Quick connect: ssh dar-elkhebra-vps"
}

main "$@"
