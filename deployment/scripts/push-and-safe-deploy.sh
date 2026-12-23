#!/usr/bin/env bash
set -euo pipefail

# Push local branch to GitHub, then safely deploy to VPS.
# Safety defaults:
# - Always back up DB before updating code on server.
# - Runs `php artisan migrate --force` after build unless RUN_MIGRATIONS=0 (skips when you need a code-only deploy).
#
# Usage:
#   bash deployment/scripts/push-and-safe-deploy.sh
#
# Optional environment overrides:
#   BRANCH=main
#   SERVER_USER=root
#   SERVER_HOST=62.72.23.5
#   APP_DIR=/var/www/dar-elkhebra
#   SSH_KEY=~/.ssh/id_ed25519
#   AUTO_COMMIT=1     # stage+commit before push if working tree has changes
#   COMMIT_MESSAGE="deploy: quick update"
#   DRY_RUN=1         # print commands only (no push/deploy)
#   RUN_MIGRATIONS=0   # skip migrate (default is 1 = run migrate --force after backup)

BRANCH="${BRANCH:-main}"
SERVER_USER="${SERVER_USER:-root}"
SERVER_HOST="${SERVER_HOST:-62.72.23.5}"
APP_DIR="${APP_DIR:-/var/www/dar-elkhebra}"
SSH_KEY="${SSH_KEY:-$HOME/.ssh/id_ed25519}"
AUTO_COMMIT="${AUTO_COMMIT:-0}"
COMMIT_MESSAGE="${COMMIT_MESSAGE:-chore: auto commit before safe deploy}"
DRY_RUN="${DRY_RUN:-0}"
RUN_MIGRATIONS="${RUN_MIGRATIONS:-1}"
SERVER_DIRTY_POLICY="${SERVER_DIRTY_POLICY:-stash}" # stash|abort

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/../.." && pwd)"
cd "$REPO_ROOT"

SSH_KEY="${SSH_KEY/#\~/$HOME}"

log() { echo "[$(date +'%Y-%m-%d %H:%M:%S')] $*"; }
fail() { echo "Error: $*" >&2; exit 1; }

require_cmd() {
  command -v "$1" >/dev/null 2>&1 || fail "missing required command: $1"
}

run_or_echo() {
  if [[ "$DRY_RUN" == "1" ]]; then
    log "[dry-run] $*"
  else
    "$@"
  fi
}

for v in AUTO_COMMIT DRY_RUN RUN_MIGRATIONS; do
  val="${!v}"
  [[ "$val" == "0" || "$val" == "1" ]] || fail "$v must be 0 or 1 (got '$val')"
done
[[ "$SERVER_DIRTY_POLICY" == "stash" || "$SERVER_DIRTY_POLICY" == "abort" ]] \
  || fail "SERVER_DIRTY_POLICY must be stash or abort (got '$SERVER_DIRTY_POLICY')"

require_cmd git
if [[ "$DRY_RUN" != "1" ]]; then
  require_cmd ssh
  [[ -f "$SSH_KEY" ]] || fail "SSH key not found: $SSH_KEY"
  [[ -r "$SSH_KEY" ]] || fail "SSH key is not readable: $SSH_KEY"
fi

git rev-parse --is-inside-work-tree >/dev/null 2>&1 || fail "run this script from inside the git repository."
CURRENT_BRANCH="$(git rev-parse --abbrev-ref HEAD)"
[[ "$CURRENT_BRANCH" == "$BRANCH" ]] || fail "current branch is '$CURRENT_BRANCH', expected '$BRANCH'."
git remote get-url origin >/dev/null 2>&1 || fail "git remote 'origin' is not configured."

log "Repository: $REPO_ROOT"
log "Branch: $BRANCH"
log "Remote deploy target: ${SERVER_USER}@${SERVER_HOST}:${APP_DIR}"
log "Run migrations: $RUN_MIGRATIONS"
log "Dry run: $DRY_RUN"
log "Server dirty policy: $SERVER_DIRTY_POLICY"

if [[ -n "$(git status --porcelain)" ]]; then
  if [[ "$AUTO_COMMIT" == "1" ]]; then
    log "Local changes detected. Auto-committing before push..."
    run_or_echo git add -A
    if ! git diff --cached --quiet; then
      run_or_echo git commit -m "$COMMIT_MESSAGE"
    fi
  else
    fail "there are uncommitted changes. Commit manually first, or rerun with AUTO_COMMIT=1."
  fi
fi

LOCAL_SHA="$(git rev-parse HEAD)"
log "Local commit before deploy: ${LOCAL_SHA:0:12}"

if [[ "$DRY_RUN" == "1" ]]; then
  log "[dry-run] Skipping SSH connectivity check."
else
  log "Checking SSH connectivity..."
  ssh -i "$SSH_KEY" -o IdentitiesOnly=yes -o BatchMode=yes -o ConnectTimeout=20 \
    "${SERVER_USER}@${SERVER_HOST}" "echo connected" >/dev/null
fi

log "Pushing local '$BRANCH' to GitHub..."
run_or_echo git push -u origin "$BRANCH"

# Verify GitHub has the same commit as local (professional guard after push).
if [[ "$DRY_RUN" != "1" ]]; then
  log "Verifying origin/$BRANCH matches local HEAD after push..."
  git fetch origin "$BRANCH"
  LOCAL_HEAD="$(git rev-parse HEAD)"
  ORIGIN_HEAD="$(git rev-parse "refs/remotes/origin/${BRANCH}")"
  if [[ "$LOCAL_HEAD" != "$ORIGIN_HEAD" ]]; then
    fail "origin/${BRANCH} (${ORIGIN_HEAD:0:12}) != local HEAD (${LOCAL_HEAD:0:12}) after push. Check remote or branch protection."
  fi
  log "Push verified: local and origin/${BRANCH} are at $(git rev-parse --short HEAD)"
fi

if [[ "$DRY_RUN" == "1" ]]; then
  log "[dry-run] Skipping remote deploy execution."
  log "Done (dry-run): push + safe deploy steps validated."
  exit 0
fi

log "Deploying to server (safe mode)..."
# Capture full remote log even when ssh exits non-zero (set -e would hide it inside $()).
REMOTE_TMP="${TMPDIR:-/tmp}/push-safe-deploy-$$-$RANDOM.log"
set +e
ssh -i "$SSH_KEY" -o IdentitiesOnly=yes -o BatchMode=yes -o ConnectTimeout=30 \
  "${SERVER_USER}@${SERVER_HOST}" \
  "APP_DIR='$APP_DIR' BRANCH='$BRANCH' RUN_MIGRATIONS='$RUN_MIGRATIONS' SERVER_DIRTY_POLICY='$SERVER_DIRTY_POLICY' bash -s" >"$REMOTE_TMP" 2>&1 <<'REMOTE'
set -euo pipefail

need_cmd() {
  command -v "$1" >/dev/null 2>&1 || { echo "Missing command on server: $1" >&2; exit 1; }
}

# Non-interactive SSH often has a minimal PATH; widen before any checks.
export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin:${HOME}/.config/composer/vendor/bin:${HOME}/.local/bin:${PATH:-}"

dotenv_get() {
  local key="$1"
  [[ -f .env ]] || return 1
  local line
  line="$(grep -E "^${key}=" .env | tail -n 1 || true)"
  [[ -n "$line" ]] || return 1
  line="${line#*=}"
  line="${line%\"}"
  line="${line#\"}"
  printf '%s' "$line"
}

fallback_db_backup() {
  echo "---- [server] fallback database backup (without artisan) ----"
  local backup_dir="storage/app/backups"
  mkdir -p "$backup_dir"
  local ts
  ts="$(date +%Y%m%d-%H%M%S)"
  local conn
  conn="$(dotenv_get DB_CONNECTION || true)"
  conn="${conn:-mysql}"

  if [[ "$conn" == "sqlite" ]]; then
    local db_file
    db_file="$(dotenv_get DB_DATABASE || true)"
    if [[ -z "$db_file" || ! -f "$db_file" ]]; then
      echo "Fallback backup failed: sqlite DB file not found ($db_file)" >&2
      return 1
    fi
    local sqlite_out="$backup_dir/pre-migrate-${ts}.sqlite"
    cp "$db_file" "$sqlite_out"
    [[ -s "$sqlite_out" ]] || { echo "Fallback sqlite backup failed: empty backup file" >&2; return 1; }
    BACKUP_FILE="$sqlite_out"
    echo "Fallback sqlite backup OK: $sqlite_out"
    return 0
  fi

  if [[ "$conn" != "mysql" && "$conn" != "mariadb" ]]; then
    echo "Fallback backup unsupported for DB_CONNECTION=$conn" >&2
    return 1
  fi

  local dump_bin=""
  if command -v mariadb-dump >/dev/null 2>&1; then
    dump_bin="mariadb-dump"
  elif command -v mysqldump >/dev/null 2>&1; then
    dump_bin="mysqldump"
  else
    echo "Fallback backup failed: mysqldump/mariadb-dump not found." >&2
    return 1
  fi
  command -v gzip >/dev/null 2>&1 || { echo "Fallback backup failed: gzip not found." >&2; return 1; }

  local host port name user pass out
  host="$(dotenv_get DB_HOST || true)"; host="${host:-127.0.0.1}"
  port="$(dotenv_get DB_PORT || true)"; port="${port:-3306}"
  name="$(dotenv_get DB_DATABASE || true)"
  user="$(dotenv_get DB_USERNAME || true)"
  pass="$(dotenv_get DB_PASSWORD || true)"
  [[ -n "$name" && -n "$user" ]] || { echo "Fallback backup failed: DB_DATABASE/DB_USERNAME missing in .env" >&2; return 1; }

  out="$backup_dir/pre-migrate-${ts}.sql.gz"
  MYSQL_PWD="$pass" "$dump_bin" --single-transaction --quick --lock-tables=false \
    -h "$host" -P "$port" -u "$user" "$name" | gzip -c > "$out"
  [[ -s "$out" ]] || { echo "Fallback mysql backup failed: empty backup file" >&2; return 1; }
  BACKUP_FILE="$out"
  echo "Fallback mysql backup OK: $out"
}

echo "---- [server] entering app dir ----"
cd "$APP_DIR"
git rev-parse --is-inside-work-tree >/dev/null 2>&1 || { echo "Server app dir is not a git repo: $APP_DIR" >&2; exit 1; }

# Backup must run before requiring composer/npm (their PATH may be missing in SSH).
for cmd in git php; do
  need_cmd "$cmd"
done

echo "---- [server] database backup (critical) ----"
backup_dir="storage/app/backups"
mkdir -p "$backup_dir"
BACKUP_FILE=""
requested_backup_file="$backup_dir/pre-migrate-$(date +%Y%m%d-%H%M%S)-$RANDOM.sql.gz"

if php artisan deploy:backup-database --no-interaction --output="$requested_backup_file"; then
  if [[ -s "$requested_backup_file" ]]; then
    BACKUP_FILE="$requested_backup_file"
    echo "Artisan backup command succeeded: $BACKUP_FILE"
  else
    # SQLite (or older deploy command) may write pre-migrate-*.sqlite next to requested path.
    sqlite_candidate="${requested_backup_file%.sql.gz}.sqlite"
    if [[ -s "$sqlite_candidate" ]]; then
      BACKUP_FILE="$sqlite_candidate"
      echo "Artisan sqlite backup detected: $BACKUP_FILE"
    else
      newest="$(ls -t "$backup_dir"/pre-migrate-* 2>/dev/null | head -n 1 || true)"
      if [[ -n "$newest" && -s "$newest" ]]; then
        BACKUP_FILE="$newest"
        echo "Artisan wrote alternate backup path, using: $BACKUP_FILE"
      else
        echo "Artisan backup succeeded but file missing/empty. Falling back to direct DB backup..."
        fallback_db_backup
      fi
    fi
  fi
else
  echo "Artisan backup command failed. Falling back to direct DB backup..."
  fallback_db_backup
fi
[[ -n "$BACKUP_FILE" && -s "$BACKUP_FILE" ]] || { echo "Backup verification failed: no valid backup file was created." >&2; exit 1; }
echo "__BACKUP_FILE__=$BACKUP_FILE"

echo "---- [server] expose auto-generated files before dirty check ----"
# A previous deploy may have hidden generated changes with skip-worktree.
# Expose them first so the safety stash captures every local modification.
SKIP_WORKTREE_FILES=(
  "typed-router.d.ts"
)
for f in "${SKIP_WORKTREE_FILES[@]}"; do
  if git ls-files --error-unmatch "$f" >/dev/null 2>&1; then
    git update-index --no-skip-worktree "$f" 2>/dev/null || true
    echo "no-skip-worktree: $f"
  fi
done

echo "---- [server] check local git changes ----"
SERVER_STASH_REF=""
SERVER_STASH_LABEL=""
if [[ -n "$(git status --porcelain)" ]]; then
  echo "Server repo has local changes."
  if [[ "${SERVER_DIRTY_POLICY:-stash}" == "stash" ]]; then
    SERVER_STASH_LABEL="pre-deploy-$(date +%Y%m%d-%H%M%S)-$RANDOM"
    git stash push --include-untracked -m "$SERVER_STASH_LABEL" >/dev/null
    SERVER_STASH_REF="$(git stash list | head -n 1 | cut -d: -f1 || true)"
    [[ -n "$SERVER_STASH_REF" ]] || { echo "Failed to create server stash." >&2; exit 1; }
    echo "Server changes stashed: $SERVER_STASH_REF ($SERVER_STASH_LABEL)"
    echo "__SERVER_STASH__=$SERVER_STASH_REF"
  else
    echo "Server has local git changes and SERVER_DIRTY_POLICY=abort. Deployment stopped safely." >&2
    exit 1
  fi
fi

echo "---- [server] update code from GitHub (git fetch + pull) ----"
need_cmd git
git fetch origin "$BRANCH"
git pull --ff-only origin "$BRANCH"

echo "---- [server] hide auto-generated files after code update ----"
for f in "${SKIP_WORKTREE_FILES[@]}"; do
  if git ls-files --error-unmatch "$f" >/dev/null 2>&1; then
    git update-index --skip-worktree "$f" 2>/dev/null || true
    echo "skip-worktree: $f"
  fi
done

echo "---- [server] install/build ----"
for cmd in composer npm; do
  need_cmd "$cmd"
done
export COMPOSER_ALLOW_SUPERUSER=1
composer install --no-dev --optimize-autoloader --no-interaction
npm ci
npm run build

echo "---- [server] artisan bootstrap check ----"
php artisan about >/dev/null

echo "---- [server] app optimize/cache ----"
php artisan permissions:sync --no-interaction
php artisan optimize:clear
bash deployment/scripts/apply-config-cache-policy.sh
php artisan route:cache
php artisan view:cache
php artisan event:cache || true
php artisan queue:restart || true

if [[ "$RUN_MIGRATIONS" == "1" ]]; then
  echo "---- [server] running migrations (explicitly enabled) ----"
  php artisan migrate --force --no-interaction
  php artisan tenants:update --no-interaction || echo "!! some tenants were not updated (listed above); fix, then rerun: php artisan tenants:update"
else
  echo "---- [server] migrations skipped (safe default) ----"
fi

echo "---- [server] deployed commit ----"
echo "__DEPLOYED_SHA__=$(git rev-parse HEAD)"
REMOTE
REMOTE_EXIT=$?
set -euo pipefail
REMOTE_OUTPUT="$(cat "$REMOTE_TMP")"
rm -f "$REMOTE_TMP"

echo "$REMOTE_OUTPUT"
[[ "$REMOTE_EXIT" -eq 0 ]] || fail "remote deploy failed (ssh exit $REMOTE_EXIT). See server output above."

REMOTE_SHA="$(echo "$REMOTE_OUTPUT" | awk -F= '/^__DEPLOYED_SHA__=/{print $2}' | tail -n 1)"
BACKUP_FILE_REMOTE="$(echo "$REMOTE_OUTPUT" | awk -F= '/^__BACKUP_FILE__=/{print $2}' | tail -n 1)"
SERVER_STASH_REMOTE="$(echo "$REMOTE_OUTPUT" | awk -F= '/^__SERVER_STASH__=/{print $2}' | tail -n 1)"
[[ -n "$REMOTE_SHA" ]] || fail "could not read deployed SHA from server output"
[[ -n "$BACKUP_FILE_REMOTE" ]] || fail "could not read backup file path from server output"
[[ "$REMOTE_SHA" == "$LOCAL_SHA" ]] || fail "deployed SHA ($REMOTE_SHA) does not match local pushed SHA ($LOCAL_SHA)"

log "Done: push + safe deploy completed successfully."
log "Verified backup file: $BACKUP_FILE_REMOTE"
log "Deployed SHA: ${REMOTE_SHA:0:12}"
if [[ -n "$SERVER_STASH_REMOTE" ]]; then
  log "Server local changes were stashed safely as: $SERVER_STASH_REMOTE"
  log "Review on server with: git stash list && git stash show -p $SERVER_STASH_REMOTE | less"
fi
