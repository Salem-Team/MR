#!/usr/bin/env bash
# =============================================================================
# Emergency one-command recovery — database + private files + release + config.
#
# Usage:
#   DEPLOY_ROOT=/var/www/dar-elkhebra \
#     bash deployment/scripts/emergency-restore.sh [--manifest gate-manifest-YYYYMMDD-HHMMSS.json]
#
# Without --manifest, uses the latest gate-manifest-*.json under backups/.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
DEPLOY_ROOT="${DEPLOY_ROOT:-${DEPLOY_PATH:-/var/www/dar-elkhebra}}"
BACKUP_ROOT="${BACKUP_ROOT:-$DEPLOY_ROOT/backups}"
MANIFEST=""
DRY_RUN=0

log() { echo "[$(date -Iseconds)] [emergency-restore] $*"; }
die() { echo "[emergency-restore] ERROR: $*" >&2; exit 1; }

usage() {
  cat <<'EOF'
Emergency restore — recovers database, private files, release symlink, and config.

  bash deployment/scripts/emergency-restore.sh [OPTIONS]

Options:
  --manifest FILE   Use specific gate-manifest-*.json (default: latest)
  --dry-run         Print actions without executing destructive steps
  --help            Show this help

Environment:
  DEPLOY_ROOT       Atomic deploy root (default: /var/www/dar-elkhebra)
  BACKUP_ROOT       Backup directory (default: $DEPLOY_ROOT/backups)

Steps performed:
  1. Validate manifest + checksums
  2. Restore MySQL/MariaDB from database-*.sql.gz
  3. Restore storage/app/private from private-*.tar.gz
  4. Roll back release symlink to previous_release from manifest
  5. Extract config archive to backups/restore-config-<timestamp>/ (manual nginx/supervisor apply)

WARNING: Database restore OVERWRITES the current database. Confirm before running.
EOF
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --manifest) MANIFEST="$2"; shift 2 ;;
    --dry-run) DRY_RUN=1; shift ;;
    --help|-h) usage; exit 0 ;;
    *) die "Unknown option: $1" ;;
  esac
done

if [[ -z "$MANIFEST" ]]; then
  MANIFEST="$(ls -1t "$BACKUP_ROOT"/gate-manifest-*.json 2>/dev/null | head -1 || true)"
fi
[[ -n "$MANIFEST" && -f "$MANIFEST" ]] || die "No gate manifest found under $BACKUP_ROOT"

log "Using manifest: $MANIFEST"

eval "$(python3 - <<PY
import json
with open("$MANIFEST") as f:
    m = json.load(f)
db = m.get("backups", {}).get("database", {})
priv = m.get("backups", {}).get("private", {})
cfg = m.get("backups", {}).get("config", {})
def q(v):
    s = str(v or "")
    return "'" + s.replace("'", "'\\''") + "'"
print(f"export db_path={q(db.get('path'))}")
print(f"export private_path={q(priv.get('path'))}")
print(f"export config_path={q(cfg.get('path'))}")
print(f"export previous_release={q(m.get('previous_release'))}")
print(f"export checksums_file={q(m.get('checksums_file'))}")
PY
)"

verify_checksums() {
  local checksums_path="$BACKUP_ROOT/$checksums_file"
  [[ -f "$checksums_path" ]] || die "Checksums file missing: $checksums_path"
  log "Verifying checksums: $checksums_path"
  while IFS= read -r line; do
    [[ -z "$line" ]] && continue
    local expected="${line%% *}" fname="${line#*  }" actual="" found=0
    for sub in db private config; do
      if [[ -f "$BACKUP_ROOT/$sub/$fname" ]]; then
        if command -v sha256sum >/dev/null 2>&1; then
          actual="$(sha256sum "$BACKUP_ROOT/$sub/$fname" | awk '{print $1}')"
        else
          actual="$(shasum -a 256 "$BACKUP_ROOT/$sub/$fname" | awk '{print $1}')"
        fi
        found=1
        break
      fi
    done
    [[ "$found" == "1" && "$actual" == "$expected" ]] || die "Checksum verification failed for $fname"
  done < "$checksums_path"
}

resolve_env_file() {
  if [[ -f "$DEPLOY_ROOT/shared/.env" ]]; then
    echo "$DEPLOY_ROOT/shared/.env"
  elif [[ -f "$DEPLOY_ROOT/current/.env" ]]; then
    echo "$DEPLOY_ROOT/current/.env"
  else
    echo ""
  fi
}

load_db_credentials() {
  local env_file="$1"
  [[ -f "$env_file" ]] || die ".env not found for DB restore"
  export $(grep -E '^DB_(HOST|PORT|DATABASE|USERNAME|PASSWORD)=' "$env_file" | xargs)
}

restore_database() {
  local db_path="$1"
  [[ -n "$db_path" && -f "$db_path" ]] || { log "No database backup in manifest — skip DB restore"; return 0; }

  gzip -t "$db_path" || die "Database archive corrupt"
  local env_file
  env_file="$(resolve_env_file)"
  load_db_credentials "$env_file"

  log "Restoring database from $db_path → ${DB_DATABASE}"
  if [[ "$DRY_RUN" == "1" ]]; then
    log "[dry-run] gunzip -c $db_path | mysql ..."
    return 0
  fi

  gunzip -c "$db_path" | mysql \
    -h "${DB_HOST:-127.0.0.1}" \
    -P "${DB_PORT:-3306}" \
    -u "${DB_USERNAME}" \
    -p"${DB_PASSWORD}" \
    "${DB_DATABASE}" \
    || die "MySQL restore failed"
  log "Database restore complete"
}

restore_private_files() {
  local priv_path="$1"
  [[ -n "$priv_path" && -f "$priv_path" ]] || die "Private backup missing: $priv_path"
  tar -tzf "$priv_path" >/dev/null || die "Private archive corrupt"

  local storage_root="$DEPLOY_ROOT/shared/storage"
  [[ -d "$storage_root" ]] || storage_root="$DEPLOY_ROOT/storage"
  mkdir -p "$storage_root/app"

  log "Restoring private files to $storage_root/app/private"
  if [[ "$DRY_RUN" == "1" ]]; then
    log "[dry-run] tar -xzf $priv_path -C $storage_root/app"
    return 0
  fi

  rm -rf "$storage_root/app/private"
  tar -xzf "$priv_path" -C "$storage_root/app"
  chown -R www-data:www-data "$storage_root/app/private" 2>/dev/null || true
  log "Private files restore complete"
}

rollback_release() {
  local prev="$1"
  [[ -n "$prev" && "$prev" != "none" && "$prev" != "unknown" ]] || {
    log "No previous_release in manifest — skip release rollback"
    return 0
  }
  local rel_dir="$DEPLOY_ROOT/releases/$prev"
  [[ -d "$rel_dir" ]] || die "Previous release directory missing: $rel_dir"

  log "Rolling back current → releases/$prev"
  if [[ "$DRY_RUN" == "1" ]]; then
    log "[dry-run] ln -sfn $rel_dir $DEPLOY_ROOT/current"
    return 0
  fi

  ln -sfn "$rel_dir" "$DEPLOY_ROOT/current"

  for svc in php8.4-fpm php8.3-fpm php8.2-fpm php-fpm; do
    if systemctl is-active --quiet "$svc" 2>/dev/null; then
      systemctl reload "$svc"
      break
    fi
  done
  nginx -t 2>/dev/null && systemctl reload nginx 2>/dev/null || true
  (cd "$DEPLOY_ROOT/current" && php artisan queue:restart 2>/dev/null) || true
  log "Release rollback complete"
}

extract_config() {
  local cfg_path="$1"
  [[ -n "$cfg_path" && -f "$cfg_path" ]] || { log "No config backup — skip"; return 0; }
  local out="$BACKUP_ROOT/restore-config-$(date +%Y%m%d-%H%M%S)"
  log "Extracting config backup to $out (apply nginx/supervisor manually)"
  if [[ "$DRY_RUN" == "1" ]]; then
    log "[dry-run] mkdir $out && tar -xzf $cfg_path -C $out"
    return 0
  fi
  mkdir -p "$out"
  tar -xzf "$cfg_path" -C "$out"
  log "Config extracted. Review $out/env/.env and nginx/ supervisor/ before applying."
}

log "=== Emergency restore started ==="
verify_checksums
restore_database "$db_path"
restore_private_files "$private_path"
rollback_release "$previous_release"
extract_config "$config_path"

log "=== Emergency restore finished ==="
log "Verify: curl \${APP_URL}/api/health"
log "Review extracted config under $BACKUP_ROOT/restore-config-*"
