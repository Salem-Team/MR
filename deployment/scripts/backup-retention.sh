#!/usr/bin/env bash
# =============================================================================
# Backup retention — daily (30d), weekly (12w), monthly (12mo).
# Never removes the latest verified backup (.last-gate-success.json manifest).
#
# Usage:
#   BACKUP_ROOT=/var/www/dar-elkhebra/backups bash deployment/scripts/backup-retention.sh
# =============================================================================
set -euo pipefail

BACKUP_ROOT="${BACKUP_ROOT:-${DEPLOY_ROOT:-${DEPLOY_PATH:-/var/www/dar-elkhebra}}/backups}"
RETENTION_DAILY_DAYS="${RETENTION_DAILY_DAYS:-30}"
RETENTION_WEEKLY_WEEKS="${RETENTION_WEEKLY_WEEKS:-12}"
RETENTION_MONTHLY_MONTHS="${RETENTION_MONTHLY_MONTHS:-12}"

log() { echo "[$(date -Iseconds)] [backup-retention] $*"; }

latest_protected_files() {
  python3 - <<PY
import json, os, glob

root = os.environ["BACKUP_ROOT"]
protected = set()

marker = os.path.join(root, ".last-gate-success.json")
if os.path.isfile(marker):
    try:
        with open(marker) as f:
            data = json.load(f)
        manifest_name = data.get("manifest", "")
        if manifest_name:
            protected.add(os.path.join(root, manifest_name))
            with open(os.path.join(root, manifest_name)) as mf:
                manifest = json.load(mf)
            for item in manifest.get("backups", {}).values():
                path = item.get("path")
                if path:
                    protected.add(path)
            checksums = manifest.get("checksums_file")
            if checksums:
                protected.add(os.path.join(root, checksums))
    except Exception:
        pass

for pattern in ("db/database-*.sql.gz", "private/private-*.tar.gz", "config/config-*.tar.gz"):
    files = sorted(glob.glob(os.path.join(root, pattern)), key=os.path.getmtime, reverse=True)
    if files:
        protected.add(files[0])

for p in protected:
    if p:
        print(p)
PY
}

file_date_key() {
  local f="$1"
  local base
  base="$(basename "$f")"
  if [[ "$base" =~ ([0-9]{8})-([0-9]{6}) ]]; then
    echo "${BASH_REMATCH[1]}"
  else
    date -r "$f" +%Y%m%d 2>/dev/null || stat -f %Sm -t %Y%m%d "$f" 2>/dev/null || echo "00000000"
  fi
}

is_protected() {
  local target="$1"
  local p
  for p in "${PROTECTED[@]:-}"; do
    [[ "$target" == "$p" ]] && return 0
  done
  return 1
}

collect_keep_dates() {
  local kind="$1"
  shift
  local -n _out=$1
  local now_ts day_sec week_sec month_sec
  now_ts="$(date +%s)"
  day_sec=86400

  # Daily: all dates within RETENTION_DAILY_DAYS
  local d
  for ((d=0; d<RETENTION_DAILY_DAYS; d++)); do
    _out+=("$(date -d "@$((now_ts - d * day_sec))" +%Y%m%d 2>/dev/null || date -v-"${d}d" +%Y%m%d)")
  done

  # Weekly: one date per week for RETENTION_WEEKLY_WEEKS (keep newest file in each ISO week)
  local w file week_key
  declare -A week_best=()
  while IFS= read -r file; do
    [[ -z "$file" ]] && continue
    week_key="$(date -d "@$(stat -c %Y "$file" 2>/dev/null || stat -f %m "$file")" +%G-W%V 2>/dev/null || echo "")"
    [[ -n "$week_key" ]] || continue
    week_best["$week_key"]="$(file_date_key "$file")"
  done < <(find "$BACKUP_ROOT/$kind" -maxdepth 1 -type f 2>/dev/null | sort -r)

  local -a weeks=()
  mapfile -t weeks < <(printf '%s\n' "${!week_best[@]}" | sort -r)
  local idx=0
  for w in "${weeks[@]}"; do
    idx=$((idx + 1))
    [[ "$idx" -gt "$RETENTION_WEEKLY_WEEKS" ]] && break
    _out+=("${week_best[$w]}")
  done

  # Monthly: one date per month for RETENTION_MONTHLY_MONTHS
  declare -A month_best=()
  while IFS= read -r file; do
    [[ -z "$file" ]] && continue
    local month_key
    month_key="$(date -d "@$(stat -c %Y "$file" 2>/dev/null || stat -f %m "$file")" +%Y%m 2>/dev/null || echo "")"
    [[ -n "$month_key" ]] || continue
    month_best["$month_key"]="$(file_date_key "$file")"
  done < <(find "$BACKUP_ROOT/$kind" -maxdepth 1 -type f 2>/dev/null | sort -r)

  local -a months=()
  mapfile -t months < <(printf '%s\n' "${!month_best[@]}" | sort -r)
  idx=0
  for m in "${months[@]}"; do
    idx=$((idx + 1))
    [[ "$idx" -gt "$RETENTION_MONTHLY_MONTHS" ]] && break
    _out+=("${month_best[$m]}")
  done
}

purge_kind() {
  local kind="$1"
  local dir="$BACKUP_ROOT/$kind"
  [[ -d "$dir" ]] || return 0

  local -a keep_dates=()
  collect_keep_dates "$kind" keep_dates

  local file date_key keep
  while IFS= read -r file; do
    [[ -z "$file" ]] && continue
    is_protected "$file" && { log "Keep (protected): $file"; continue; }

    date_key="$(file_date_key "$file")"
    keep=0
    for d in "${keep_dates[@]}"; do
      [[ "$date_key" == "$d" ]] && { keep=1; break; }
    done

    if [[ "$keep" == "0" ]]; then
      rm -f "$file"
      log "Purged: $file"
    fi
  done < <(find "$dir" -maxdepth 1 -type f ! -name '.keep' 2>/dev/null)
}

export BACKUP_ROOT
mapfile -t PROTECTED < <(latest_protected_files)
log "Retention start (root=$BACKUP_ROOT, protected=${#PROTECTED[@]} files)"

for kind in db private config; do
  purge_kind "$kind"
done

# Purge old checksum + manifest files not referenced by protected set
while IFS= read -r meta; do
  [[ -z "$meta" ]] && continue
  is_protected "$meta" && continue
  base="$(basename "$meta")"
  if [[ "$base" == checksums-* ]] || [[ "$base" == gate-manifest-* ]]; then
    rm -f "$meta"
    log "Purged metadata: $meta"
  fi
done < <(find "$BACKUP_ROOT" -maxdepth 1 -type f \( -name 'checksums-*' -o -name 'gate-manifest-*' \) 2>/dev/null)

log "Retention complete"
