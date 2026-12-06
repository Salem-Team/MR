#!/usr/bin/env bash
# =============================================================================
# Laravel SaaS — daily MySQL backup → tar.gz + SHA256 → optional private Git (SSH)
# =============================================================================
# Usage:
#   bash deployment/backup/daily-backup.sh
#
# Depends: mysqldump, tar, gzip, git, ssh; sha256sum (GNU) or shasum -a 256 (BSD)
# Configure DB_* in .env. Optional: BACKUPS_GIT_REMOTE (SSH URL to private repo).
# =============================================================================
set -euo pipefail

umask 077

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP_ROOT="$(cd "${SCRIPT_DIR}/../.." && pwd)"
ENV_FILE="${APP_ROOT}/.env"
BACKUP_DIR="${APP_ROOT}/storage/backups"
BACKUP_REPO_DIR="${APP_ROOT}/storage/backups-repo"
RETENTION_LOCAL="${BACKUP_RETENTION_LOCAL:-30}"
RETENTION_GIT_DAYS="${BACKUP_RETENTION_GIT_DAYS:-30}"

log() {
  echo "$(date -u +"%Y-%m-%dT%H:%M:%SZ") [daily-backup] $*"
}

die() {
  log "ERROR: $*"
  exit 1
}

send_alert() {
  local msg="$1"
  if [[ -n "${BACKUP_ALERT_WEBHOOK_URL:-}" ]] && command -v curl >/dev/null 2>&1; then
    curl -sS -m 30 -X POST -H 'Content-Type: application/json' \
      --data "$(printf '%s' "{\"text\":\"$(printf '%s' "$msg" | sed 's/\\/\\\\/g; s/"/\\"/g')\"}")" \
      "${BACKUP_ALERT_WEBHOOK_URL}" >/dev/null 2>&1 || true
  fi
}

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

load_env_file() {
  local file="$1"
  [[ -f "$file" ]] || die ".env not found: $file"
  while IFS= read -r line || [[ -n "$line" ]]; do
    [[ "$line" =~ ^[[:space:]]*# ]] && continue
    [[ -z "${line//[[:space:]]/}" ]] && continue
    if [[ "$line" =~ ^([A-Za-z_][A-Za-z0-9_]*)=(.*)$ ]]; then
      local key="${BASH_REMATCH[1]}"
      local val="${BASH_REMATCH[2]}"
      val="${val%$'\r'}"
      if [[ "$val" =~ ^\".*\"$ ]]; then val="${val:1:${#val}-2}"
      elif [[ "$val" =~ ^\'.*\'$ ]]; then val="${val:1:${#val}-2}"
      fi
      export "$key=$val"
    fi
  done < "$file"
}

load_env_file "$ENV_FILE"

[[ "${DB_CONNECTION:-mysql}" == "mysql" ]] || die "Only mysql is supported (DB_CONNECTION=${DB_CONNECTION:-})"

: "${DB_HOST:=127.0.0.1}"
: "${DB_PORT:=3306}"
: "${DB_DATABASE:?Set DB_DATABASE in .env}"
: "${DB_USERNAME:?Set DB_USERNAME in .env}"
: "${DB_PASSWORD:=}"

mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR" 2>/dev/null || true

TIMESTAMP="$(date +"%Y-%m-%d_%H-%M")"
STAMP_MSG="$(date +"%Y-%m-%d %H:%M")"
ARCHIVE_NAME="backup-${TIMESTAMP}.tar.gz"
SQL_NAME="backup-${TIMESTAMP}.sql"
SQL_PATH="${BACKUP_DIR}/${SQL_NAME}"
ARCHIVE_PATH="${BACKUP_DIR}/${ARCHIVE_NAME}"

log "Dumping database ${DB_DATABASE} → ${ARCHIVE_NAME}"

MYCNF="$(mktemp)"
trap 'rm -f "$MYCNF"' EXIT
chmod 600 "$MYCNF"
{
  echo "[client]"
  echo "host=${DB_HOST}"
  echo "port=${DB_PORT}"
  echo "user=${DB_USERNAME}"
  echo "password=${DB_PASSWORD}"
} >"$MYCNF"

if ! mysqldump \
  --defaults-extra-file="$MYCNF" \
  --single-transaction \
  --quick \
  --routines \
  --events \
  --no-tablespaces \
  --default-character-set=utf8mb4 \
  "$DB_DATABASE" >"$SQL_PATH"; then
  send_alert "mysqldump failed: ${DB_DATABASE} @ $(hostname)"
  die "mysqldump failed"
fi

[[ -s "$SQL_PATH" ]] || { rm -f "$SQL_PATH"; send_alert "Empty dump: ${DB_DATABASE}"; die "Empty mysqldump output"; }

(
  cd "$BACKUP_DIR"
  tar -czf "$ARCHIVE_NAME" "$SQL_NAME"
)
rm -f "$SQL_PATH"

CHECKSUM="$(sha256_file "$ARCHIVE_PATH")"
printf '%s  %s\n' "$CHECKSUM" "$ARCHIVE_NAME" >"${ARCHIVE_PATH}.sha256"
chmod 600 "$ARCHIVE_PATH" "${ARCHIVE_PATH}.sha256"
log "SHA256: ${CHECKSUM:0:16}… → ${ARCHIVE_PATH}"

# --- Local retention: keep newest RETENTION_LOCAL archives (by mtime) ---
while IFS= read -r oldf; do
  [[ -z "$oldf" ]] && continue
  [[ -f "$oldf" ]] || continue
  rm -f "$oldf" "${oldf}.sha256"
  log "Removed old local file: $(basename "$oldf")"
done < <(find "$BACKUP_DIR" -maxdepth 1 -name 'backup-*.tar.gz' -type f -printf '%T@ %p\n' 2>/dev/null | sort -rn | tail -n +"$((RETENTION_LOCAL + 1))" | cut -d' ' -f2- || true)

# --- Optional: mirror to private GitHub (SSH deploy key) ---
if [[ -n "${BACKUPS_GIT_REMOTE:-}" ]]; then
  log "Git sync → ${BACKUPS_GIT_REMOTE}"
  export GIT_SSH_COMMAND="${GIT_SSH_COMMAND:-ssh -o BatchMode=yes -o StrictHostKeyChecking=accept-new}"

  if [[ ! -d "${BACKUP_REPO_DIR}/.git" ]]; then
    mkdir -p "$(dirname "$BACKUP_REPO_DIR")"
    if ! git clone "$BACKUPS_GIT_REMOTE" "$BACKUP_REPO_DIR" 2>/dev/null; then
      log "git clone failed — initializing local repo + origin (check SSH key and remote URL)"
      mkdir -p "$BACKUP_REPO_DIR"
      git -C "$BACKUP_REPO_DIR" init
      git -C "$BACKUP_REPO_DIR" checkout -b main 2>/dev/null || git -C "$BACKUP_REPO_DIR" checkout -b master
      git -C "$BACKUP_REPO_DIR" remote add origin "$BACKUPS_GIT_REMOTE"
    fi
  fi

  mkdir -p "${BACKUP_REPO_DIR}/mysql"
  cp -f "$ARCHIVE_PATH" "${BACKUP_REPO_DIR}/mysql/${ARCHIVE_NAME}"
  cp -f "${ARCHIVE_PATH}.sha256" "${BACKUP_REPO_DIR}/mysql/${ARCHIVE_NAME}.sha256"
  chmod 600 "${BACKUP_REPO_DIR}/mysql/${ARCHIVE_NAME}" "${BACKUP_REPO_DIR}/mysql/${ARCHIVE_NAME}.sha256"

  # Prune repo copies with backup date in filename older than RETENTION_GIT_DAYS (YYYY-MM-DD lexicographic)
  if [[ "${BACKUP_PRUNE_GIT:-1}" == "1" ]] && [[ "$RETENTION_GIT_DAYS" =~ ^[0-9]+$ ]] && [[ "$RETENTION_GIT_DAYS" -gt 0 ]]; then
    CUTOFF="$(date -d "-${RETENTION_GIT_DAYS} days" +%Y-%m-%d 2>/dev/null || date -v-"${RETENTION_GIT_DAYS}d" +%Y-%m-%d 2>/dev/null || echo "")"
    if [[ -n "$CUTOFF" ]]; then
      while IFS= read -r bf; do
        [[ -z "$bf" ]] && continue
        b="$(basename "$bf")"
        [[ "$b" =~ backup-([0-9]{4}-[0-9]{2}-[0-9]{2})_ ]] || continue
        bd="${BASH_REMATCH[1]}"
        if [[ "$bd" < "$CUTOFF" ]]; then
          git -C "$BACKUP_REPO_DIR" rm -f "mysql/$b" "mysql/${b}.sha256" 2>/dev/null || rm -f "${BACKUP_REPO_DIR}/mysql/$b" "${BACKUP_REPO_DIR}/mysql/${b}.sha256"
          log "Pruned repo backup before ${CUTOFF}: $b"
        fi
      done < <(find "${BACKUP_REPO_DIR}/mysql" -maxdepth 1 -name 'backup-*.tar.gz' -type f 2>/dev/null || true)
    fi
  fi

  git -C "$BACKUP_REPO_DIR" config user.email "${BACKUP_GIT_EMAIL:-backups@localhost}"
  git -C "$BACKUP_REPO_DIR" config user.name "${BACKUP_GIT_NAME:-Database Backup Bot}"

  git -C "$BACKUP_REPO_DIR" add -A -- mysql/

  if git -C "$BACKUP_REPO_DIR" diff --cached --quiet; then
    log "Git: nothing to commit"
  else
    git -C "$BACKUP_REPO_DIR" commit -m "backup: ${STAMP_MSG} (${ARCHIVE_NAME})"
  fi

  git -C "$BACKUP_REPO_DIR" pull --rebase --autostash 2>/dev/null || git -C "$BACKUP_REPO_DIR" pull --no-rebase 2>/dev/null || true

  CUR_BRANCH="$(git -C "$BACKUP_REPO_DIR" rev-parse --abbrev-ref HEAD 2>/dev/null || echo main)"
  if ! git -C "$BACKUP_REPO_DIR" push -u origin "$CUR_BRANCH"; then
    send_alert "git push failed @ $(hostname) — check BACKUPS_GIT_REMOTE and SSH key"
    die "git push failed"
  fi
  log "Git push OK"
else
  log "BACKUPS_GIT_REMOTE unset — local backups only under storage/backups/"
fi

log "Success"
exit 0
