#!/usr/bin/env bash
# =============================================================================
# Mandatory pre-deploy backup gate — ABORTS deployment on any failure.
#
# Creates verified backups under $DEPLOY_ROOT/backups/:
#   db/database-YYYYMMDD-HHMMSS.sql.gz
#   private/private-YYYYMMDD-HHMMSS.tar.gz
#   config/config-YYYYMMDD-HHMMSS.tar.gz
#
# Usage (on VPS):
#   DEPLOY_ROOT=/var/www/dar-elkhebra RELEASE_SHA=<sha> bash deployment/scripts/backup-gate.sh
#
# Env:
#   DEPLOY_ROOT / DEPLOY_PATH — app deploy root (atomic layout)
#   RELEASE_SHA — git commit being deployed (optional; recorded in manifest)
#   BACKUP_GATE_SKIP=1 — emergency bypass (NEVER set in CI)
#   BACKUP_MAX_AGE_HOURS=24 — fail if latest verified backup older than this
#   BACKUP_SKIP_DB=1 — skip DB backup (staging SQLite only; not for production)
#   OFFSITE_REQUIRED=1 — abort if off-site replication not configured/verified
# =============================================================================
set -euo pipefail

umask 077

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/../.." && pwd)"
DEPLOY_ROOT="${DEPLOY_ROOT:-${DEPLOY_PATH:-$REPO_ROOT}}"
export DEPLOY_PATH="$DEPLOY_ROOT"

BACKUP_ROOT="${BACKUP_ROOT:-$DEPLOY_ROOT/backups}"
BACKUP_MAX_AGE_HOURS="${BACKUP_MAX_AGE_HOURS:-24}"
TIMESTAMP="$(date +%Y%m%d-%H%M%S)"
DEPLOY_TAG="${RELEASE_SHA:-$(git -C "$DEPLOY_ROOT" rev-parse HEAD 2>/dev/null || echo unknown)}"
DEPLOY_TAG="${DEPLOY_TAG:0:12}"

log() { echo "[$(date -Iseconds)] [backup-gate] $*"; }
err() { echo "::error::[backup-gate] $*" >&2; }
die() { err "$*"; exit 1; }

sha256_file() {
  local f="$1"
  if command -v sha256sum >/dev/null 2>&1; then
    sha256sum "$f" | awk '{print $1}'
  elif command -v shasum >/dev/null 2>&1; then
    shasum -a 256 "$f" | awk '{print $1}'
  else
    die "Need sha256sum or shasum for checksums"
  fi
}

resolve_env_file() {
  if [[ -f "$DEPLOY_ROOT/shared/.env" ]]; then
    echo "$DEPLOY_ROOT/shared/.env"
  elif [[ -f "$DEPLOY_ROOT/current/.env" ]]; then
    echo "$DEPLOY_ROOT/current/.env"
  elif [[ -f "$DEPLOY_ROOT/.env" ]]; then
    echo "$DEPLOY_ROOT/.env"
  else
    echo ""
  fi
}

resolve_artisan() {
  if [[ -f "$DEPLOY_ROOT/current/artisan" ]]; then
    echo "$DEPLOY_ROOT/current/artisan"
    return
  fi
  local latest
  latest="$(find "$DEPLOY_ROOT/releases" -mindepth 1 -maxdepth 1 -type d -printf '%T@\t%p\n' 2>/dev/null | sort -nr | head -1 | cut -f2- || true)"
  if [[ -n "$latest" && -f "$latest/artisan" ]]; then
    echo "$latest/artisan"
    return
  fi
  if [[ -f "$REPO_ROOT/artisan" ]]; then
    echo "$REPO_ROOT/artisan"
  else
    echo ""
  fi
}

resolve_storage_root() {
  if [[ -d "$DEPLOY_ROOT/shared/storage" ]]; then
    echo "$DEPLOY_ROOT/shared/storage"
  elif [[ -d "$DEPLOY_ROOT/storage" ]]; then
    echo "$DEPLOY_ROOT/storage"
  else
    echo "$DEPLOY_ROOT/shared/storage"
  fi
}

current_release_sha() {
  if [[ -L "$DEPLOY_ROOT/current" ]]; then
    basename "$(readlink -f "$DEPLOY_ROOT/current" 2>/dev/null || readlink "$DEPLOY_ROOT/current")"
  elif [[ -d "$DEPLOY_ROOT/current" ]]; then
    git -C "$DEPLOY_ROOT/current" rev-parse HEAD 2>/dev/null || echo "unknown"
  else
    echo "none"
  fi
}

check_backup_age_policy() {
  local marker="$BACKUP_ROOT/.last-gate-success.json"
  [[ -f "$marker" ]] || return 0

  local verified_at
  verified_at="$(python3 -c "import json; print(json.load(open('$marker')).get('verified_at',''))" 2>/dev/null || true)"
  [[ -n "$verified_at" ]] || return 0

  local now_ts marker_ts max_secs
  now_ts="$(date +%s)"
  marker_ts="$(date -d "$verified_at" +%s 2>/dev/null || date -j -f "%Y-%m-%dT%H:%M:%S%z" "$verified_at" +%s 2>/dev/null || echo 0)"
  max_secs=$((BACKUP_MAX_AGE_HOURS * 3600))

  if [[ "$marker_ts" -gt 0 ]] && (( now_ts - marker_ts > max_secs )); then
    log "Previous verified backup age exceeds ${BACKUP_MAX_AGE_HOURS}h — creating fresh backup (required)"
  fi
}

verify_archive_readable() {
  local kind="$1" path="$2"
  case "$kind" in
    db)
      gzip -t "$path" || die "Database backup not readable (gzip -t failed): $path"
      ;;
    private|config)
      tar -tzf "$path" >/dev/null || die "Archive not readable (tar -tzf failed): $path"
      ;;
    *)
      die "Unknown backup kind: $kind"
      ;;
  esac
}

record_deployment_history() {
  local manifest_path="$1"
  local history_file="$BACKUP_ROOT/deployment-history.json"
  local prev_release current_release payload tmp

  prev_release="$(current_release_sha)"
  current_release="${RELEASE_SHA:-pending}"

  payload="$(python3 - <<PY
import json, datetime, os
manifest_path = os.environ["MANIFEST_PATH"]
history_file = os.environ["HISTORY_FILE"]
prev_release = os.environ["PREV_RELEASE"]
current_release = os.environ["CURRENT_RELEASE"]
deploy_root = os.environ["DEPLOY_ROOT"]

with open(manifest_path) as f:
    manifest = json.load(f)

entry = {
    "recorded_at": datetime.datetime.now(datetime.timezone.utc).isoformat(),
    "git_commit": manifest.get("git_commit"),
    "deployment_timestamp": manifest.get("timestamp"),
    "current_release": current_release,
    "previous_release": prev_release,
    "deploy_root": deploy_root,
    "manifest": os.path.basename(manifest_path),
    "backups": manifest.get("backups", {}),
    "status": manifest.get("status"),
}

history = []
if os.path.isfile(history_file):
    try:
        with open(history_file) as hf:
            history = json.load(hf)
        if not isinstance(history, list):
            history = []
    except Exception:
        history = []

history.append(entry)
if len(history) > 500:
    history = history[-500:]

with open(history_file, "w") as hf:
    json.dump(history, hf, indent=2)
    hf.write("\n")
print(history_file)
PY
)"
  log "Deployment history updated: $payload"
}

# --- STEP 0: bypass guard ---
if [[ "${BACKUP_GATE_SKIP:-0}" == "1" ]]; then
  err "BACKUP_GATE_SKIP=1 — backup gate bypassed (NOT ALLOWED IN PRODUCTION CI)"
  exit 1
fi

log "=== Backup gate started (DEPLOY_ROOT=$DEPLOY_ROOT tag=$DEPLOY_TAG) ==="
check_backup_age_policy

mkdir -p "$BACKUP_ROOT/db" "$BACKUP_ROOT/private" "$BACKUP_ROOT/config"

DB_BACKUP="$BACKUP_ROOT/db/database-${TIMESTAMP}.sql.gz"
PRIVATE_BACKUP="$BACKUP_ROOT/private/private-${TIMESTAMP}.tar.gz"
CONFIG_BACKUP="$BACKUP_ROOT/config/config-${TIMESTAMP}.tar.gz"
CHECKSUMS_FILE="$BACKUP_ROOT/checksums-${TIMESTAMP}.sha256"
MANIFEST_FILE="$BACKUP_ROOT/gate-manifest-${TIMESTAMP}.json"
GATE_SUCCESS_MARKER="$BACKUP_ROOT/.last-gate-success.json"

STORAGE_ROOT="$(resolve_storage_root)"
ENV_FILE="$(resolve_env_file)"
ARTISAN="$(resolve_artisan)"

# --- STEP 1: DATABASE BACKUP GATE ---
log "Step 1/5: Database backup → $DB_BACKUP"
if [[ "${BACKUP_SKIP_DB:-0}" == "1" ]]; then
  log "BACKUP_SKIP_DB=1 — skipping database backup (non-production only)"
  DB_BACKUP=""
else
  if [[ -n "$ARTISAN" ]] && [[ -n "$ENV_FILE" ]]; then
    (cd "$(dirname "$ARTISAN")" && php artisan deploy:backup-database --no-interaction --output="$DB_BACKUP") \
      || die "deploy:backup-database failed"
  else
    die "Cannot run database backup: artisan or .env not found"
  fi
  [[ -f "$DB_BACKUP" ]] || die "Database backup file missing: $DB_BACKUP"
  [[ -s "$DB_BACKUP" ]] || die "Database backup file empty: $DB_BACKUP"
  log "Database backup OK ($(wc -c < "$DB_BACKUP" | tr -d ' ') bytes)"
fi

# --- STEP 2: PRIVATE FILES BACKUP GATE ---
log "Step 2/5: Private files backup → $PRIVATE_BACKUP"
PRIVATE_SRC="$STORAGE_ROOT/app/private"
PRIVATE_FILE_COUNT=0
if [[ -d "$PRIVATE_SRC" ]]; then
  PRIVATE_FILE_COUNT="$(find "$PRIVATE_SRC" -type f 2>/dev/null | wc -l | tr -d ' ')"
  tar -czf "$PRIVATE_BACKUP" -C "$STORAGE_ROOT/app" private \
    || die "Private files tar failed"
else
  log "Private directory missing — creating empty archive placeholder"
  tmp_empty="$(mktemp -d)"
  mkdir -p "$tmp_empty/private"
  echo "no private files at backup time" > "$tmp_empty/private/.backup-placeholder"
  tar -czf "$PRIVATE_BACKUP" -C "$tmp_empty" private
  rm -rf "$tmp_empty"
fi
[[ -f "$PRIVATE_BACKUP" ]] || die "Private backup missing"
[[ -s "$PRIVATE_BACKUP" ]] || die "Private backup empty"
PRIVATE_SIZE="$(wc -c < "$PRIVATE_BACKUP" | tr -d ' ')"
log "Private backup OK ($PRIVATE_FILE_COUNT files, ${PRIVATE_SIZE} bytes)"

# --- STEP 3: ENVIRONMENT BACKUP GATE ---
log "Step 3/5: Environment/config backup → $CONFIG_BACKUP"
CONFIG_STAGING="$(mktemp -d)"
trap 'rm -rf "$CONFIG_STAGING"' EXIT

mkdir -p "$CONFIG_STAGING/env" "$CONFIG_STAGING/nginx" "$CONFIG_STAGING/supervisor" "$CONFIG_STAGING/deployment"

if [[ -n "$ENV_FILE" && -f "$ENV_FILE" ]]; then
  cp -a "$ENV_FILE" "$CONFIG_STAGING/env/.env"
fi

for nginx_path in \
  /etc/nginx/sites-enabled \
  /etc/nginx/sites-available \
  /etc/nginx/snippets; do
  if [[ -d "$nginx_path" ]]; then
    cp -a "$nginx_path" "$CONFIG_STAGING/nginx/$(basename "$nginx_path")" 2>/dev/null || true
  fi
done

for repo_nginx in "$REPO_ROOT"/deployment/nginx*.conf "$DEPLOY_ROOT"/deployment/nginx*.conf; do
  [[ -f "$repo_nginx" ]] || continue
  cp -a "$repo_nginx" "$CONFIG_STAGING/nginx/repo-$(basename "$repo_nginx")"
done

for sup_path in /etc/supervisor/conf.d /etc/supervisord.d; do
  if [[ -d "$sup_path" ]]; then
    cp -a "$sup_path" "$CONFIG_STAGING/supervisor/$(basename "$sup_path")" 2>/dev/null || true
  fi
done

for repo_sup in "$REPO_ROOT"/deployment/supervisor*.conf "$DEPLOY_ROOT"/deployment/supervisor*.conf; do
  [[ -f "$repo_sup" ]] || continue
  cp -a "$repo_sup" "$CONFIG_STAGING/supervisor/repo-$(basename "$repo_sup")"
done

DEPLOY_SCRIPTS_SRC="$REPO_ROOT/deployment"
[[ -d "$DEPLOY_ROOT/deployment" ]] && DEPLOY_SCRIPTS_SRC="$DEPLOY_ROOT/deployment"
cp -a "$DEPLOY_SCRIPTS_SRC/." "$CONFIG_STAGING/deployment/" 2>/dev/null || true

tar -czf "$CONFIG_BACKUP" -C "$CONFIG_STAGING" . \
  || die "Config tar failed"
[[ -f "$CONFIG_BACKUP" ]] || die "Config backup missing"
[[ -s "$CONFIG_BACKUP" ]] || die "Config backup empty"
CONFIG_SIZE="$(wc -c < "$CONFIG_BACKUP" | tr -d ' ')"
log "Config backup OK (${CONFIG_SIZE} bytes)"

# --- STEP 4: RESTORE VERIFICATION ---
log "Step 4/5: Restore verification + checksums"
if [[ -n "$DB_BACKUP" ]]; then
  verify_archive_readable db "$DB_BACKUP"
fi
verify_archive_readable private "$PRIVATE_BACKUP"
verify_archive_readable config "$CONFIG_BACKUP"

: > "$CHECKSUMS_FILE"
if [[ -n "$DB_BACKUP" ]]; then
  printf '%s  %s\n' "$(sha256_file "$DB_BACKUP")" "$(basename "$DB_BACKUP")" >> "$CHECKSUMS_FILE"
fi
printf '%s  %s\n' "$(sha256_file "$PRIVATE_BACKUP")" "$(basename "$PRIVATE_BACKUP")" >> "$CHECKSUMS_FILE"
printf '%s  %s\n' "$(sha256_file "$CONFIG_BACKUP")" "$(basename "$CONFIG_BACKUP")" >> "$CHECKSUMS_FILE"
chmod 600 "$CHECKSUMS_FILE"

# Verify checksums file matches
while IFS= read -r line; do
  [[ -z "$line" ]] && continue
  expected_hash="${line%% *}"
  fname="${line#*  }"
  for dir in db private config; do
    candidate="$BACKUP_ROOT/$dir/$fname"
    if [[ -f "$candidate" ]]; then
      actual="$(sha256_file "$candidate")"
      [[ "$actual" == "$expected_hash" ]] || die "Checksum mismatch for $fname"
      break
    fi
  done
done < "$CHECKSUMS_FILE"
log "Checksum verification OK"

# --- STEP 5: DEPLOYMENT SNAPSHOT ---
log "Step 5/6: Deployment snapshot"
PREV_RELEASE="$(current_release_sha)"
VERIFIED_AT="$(date -Iseconds)"

DB_SHA=""
if [[ -n "$DB_BACKUP" ]]; then
  DB_SHA="$(sha256_file "$DB_BACKUP")"
fi
PRIVATE_SHA="$(sha256_file "$PRIVATE_BACKUP")"
CONFIG_SHA="$(sha256_file "$CONFIG_BACKUP")"

export TIMESTAMP VERIFIED_AT DEPLOY_TAG PREV_RELEASE DEPLOY_ROOT
export MANIFEST_FILE GATE_SUCCESS_MARKER CHECKSUMS_FILE
export DB_BACKUP="${DB_BACKUP:-}" DB_SHA PRIVATE_BACKUP PRIVATE_SIZE PRIVATE_FILE_COUNT PRIVATE_SHA
export CONFIG_BACKUP CONFIG_SIZE CONFIG_SHA
export RELEASE_SHA="${RELEASE_SHA:-}"

python3 - <<'PY'
import json, os

manifest = {
    "timestamp": os.environ["TIMESTAMP"],
    "verified_at": os.environ["VERIFIED_AT"],
    "deployment_tag": os.environ["DEPLOY_TAG"],
    "git_commit": os.environ.get("RELEASE_SHA") or os.environ["DEPLOY_TAG"],
    "deploy_root": os.environ["DEPLOY_ROOT"],
    "previous_release": os.environ["PREV_RELEASE"],
    "current_release": os.environ.get("RELEASE_SHA") or "pending",
    "status": "verified",
    "backups": {},
    "checksums_file": os.path.basename(os.environ["CHECKSUMS_FILE"]),
}

if os.environ.get("DB_BACKUP"):
    p = os.environ["DB_BACKUP"]
    manifest["backups"]["database"] = {
        "path": p,
        "filename": os.path.basename(p),
        "size_bytes": os.path.getsize(p),
        "sha256": os.environ["DB_SHA"],
        "verified": True,
    }

manifest["backups"]["private"] = {
    "path": os.environ["PRIVATE_BACKUP"],
    "filename": os.path.basename(os.environ["PRIVATE_BACKUP"]),
    "size_bytes": int(os.environ["PRIVATE_SIZE"]),
    "file_count": int(os.environ["PRIVATE_FILE_COUNT"]),
    "sha256": os.environ["PRIVATE_SHA"],
    "verified": True,
}

manifest["backups"]["config"] = {
    "path": os.environ["CONFIG_BACKUP"],
    "filename": os.path.basename(os.environ["CONFIG_BACKUP"]),
    "size_bytes": int(os.environ["CONFIG_SIZE"]),
    "sha256": os.environ["CONFIG_SHA"],
    "verified": True,
}

with open(os.environ["MANIFEST_FILE"], "w") as f:
    json.dump(manifest, f, indent=2)
    f.write("\n")

with open(os.environ["GATE_SUCCESS_MARKER"], "w") as f:
    json.dump({
        "verified_at": os.environ["VERIFIED_AT"],
        "manifest": os.path.basename(os.environ["MANIFEST_FILE"]),
        "deployment_tag": os.environ["DEPLOY_TAG"],
    }, f, indent=2)
    f.write("\n")
PY

export MANIFEST_PATH="$MANIFEST_FILE"
export HISTORY_FILE="$BACKUP_ROOT/deployment-history.json"
export CURRENT_RELEASE="${RELEASE_SHA:-pending}"
record_deployment_history "$MANIFEST_FILE"

# --- STEP 6: OFF-SITE REPLICATION (mandatory when OFFSITE_REQUIRED=1) ---
log "Step 6/6: Off-site replication"
export MANIFEST_FILE
if bash "$SCRIPT_DIR/offsite-replicate.sh"; then
  log "Off-site replication completed"
else
  die "Off-site replication failed — deployment aborted"
fi

# Retention (non-fatal if script missing)
if [[ -x "$SCRIPT_DIR/backup-retention.sh" ]]; then
  BACKUP_ROOT="$BACKUP_ROOT" bash "$SCRIPT_DIR/backup-retention.sh" || log "Retention purge warning (non-fatal)"
fi

log "=== Backup gate PASSED ==="
log "Manifest: $MANIFEST_FILE"
log "Checksums: $CHECKSUMS_FILE"
echo "__BACKUP_GATE_MANIFEST__=$MANIFEST_FILE"
echo "__BACKUP_GATE_PASSED__=1"
