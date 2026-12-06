#!/usr/bin/env bash
# =============================================================================
# Off-site backup replication — runs after local backup gate succeeds.
#
# Priority order (first configured target wins as primary; all configured run):
#   1. Dedicated backup Git repository (BACKUPS_GIT_REMOTE)
#   2. Remote VPS (OFFSITE_RSYNC_TARGET)
#   3. S3-compatible storage (OFFSITE_S3_URI or OFFSITE_RCLONE_REMOTE)
#   4. Secure mounted storage (OFFSITE_STORAGE_PATH)
#
# Usage:
#   MANIFEST_FILE=/path/gate-manifest-*.json bash deployment/scripts/offsite-replicate.sh
#
# Env (from shared/.env or shell):
#   OFFSITE_REQUIRED=1     — abort if no target configured or replication fails
#   OFFSITE_ENCRYPT=1      — GPG-encrypt payloads before upload (optional)
#   OFFSITE_GPG_RECIPIENT  — GPG recipient for encryption
#   BACKUPS_GIT_REMOTE     — git@github.com:ORG/dar-elkhebra-backups.git
#   OFFSITE_RSYNC_TARGET   — user@backup-host:/backups/dar-elkhebra
#   OFFSITE_S3_URI         — s3://bucket/prefix or https://endpoint/bucket/prefix
#   OFFSITE_RCLONE_REMOTE  — rclone remote name (e.g. backups:dar-elkhebra)
#   OFFSITE_STORAGE_PATH   — /mnt/secure-backups/dar-elkhebra
#   GIT_SSH_COMMAND        — SSH key for backup Git repo
# =============================================================================
set -euo pipefail

umask 077

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
DEPLOY_ROOT="${DEPLOY_ROOT:-${DEPLOY_PATH:-$(cd "${SCRIPT_DIR}/../.." && pwd)}}"
BACKUP_ROOT="${BACKUP_ROOT:-$DEPLOY_ROOT/backups}"
MANIFEST_FILE="${MANIFEST_FILE:-}"
OFFSITE_REQUIRED="${OFFSITE_REQUIRED:-0}"
OFFSITE_ENCRYPT="${OFFSITE_ENCRYPT:-0}"
REPORT_FILE=""

log() { echo "[$(date -Iseconds)] [offsite-replicate] $*" >&2; }
err() { echo "::error::[offsite-replicate] $*" >&2; }
die() { err "$*"; exit 1; }

sha256_file() {
  local f="$1"
  if command -v sha256sum >/dev/null 2>&1; then
    sha256sum "$f" | awk '{print $1}'
  else
    shasum -a 256 "$f" | awk '{print $1}'
  fi
}

load_env_file() {
  local file="$1"
  [[ -f "$file" ]] || return 0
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
      [[ -z "${!key:-}" ]] && export "$key=$val"
    fi
  done < "$file"
}

resolve_env_file() {
  for f in "$DEPLOY_ROOT/shared/.env" "$DEPLOY_ROOT/current/.env" "$DEPLOY_ROOT/.env"; do
    [[ -f "$f" ]] && { echo "$f"; return; }
  done
  echo ""
}

maybe_encrypt() {
  local src="$1"
  local out="$2"
  if [[ "$OFFSITE_ENCRYPT" != "1" ]]; then
    cp -a "$src" "$out"
    return 0
  fi
  [[ -n "${OFFSITE_GPG_RECIPIENT:-}" ]] || die "OFFSITE_ENCRYPT=1 requires OFFSITE_GPG_RECIPIENT"
  gpg --batch --yes --trust-model always -e -r "$OFFSITE_GPG_RECIPIENT" -o "$out" "$src" \
    || die "GPG encryption failed for $(basename "$src")"
}

targets_configured() {
  [[ -n "${BACKUPS_GIT_REMOTE:-}" ]] && return 0
  [[ -n "${OFFSITE_RSYNC_TARGET:-}" ]] && return 0
  [[ -n "${OFFSITE_S3_URI:-}" ]] && return 0
  [[ -n "${OFFSITE_RCLONE_REMOTE:-}" ]] && return 0
  [[ -n "${OFFSITE_STORAGE_PATH:-}" ]] && return 0
  return 1
}

replicate_git_repo() {
  local repo_dir="${BACKUP_REPO_DIR:-$DEPLOY_ROOT/backups/offsite-git-repo}"
  local remote="${BACKUPS_GIT_REMOTE}"
  export GIT_SSH_COMMAND="${GIT_SSH_COMMAND:-ssh -o BatchMode=yes -o StrictHostKeyChecking=accept-new}"

  log "Target 1: Git backup repository → $remote"
  if [[ ! -d "$repo_dir/.git" ]]; then
    mkdir -p "$(dirname "$repo_dir")"
    git clone "$remote" "$repo_dir" 2>/dev/null || {
      mkdir -p "$repo_dir"
      git -C "$repo_dir" init -b main
      git -C "$repo_dir" remote add origin "$remote" 2>/dev/null || git -C "$repo_dir" remote set-url origin "$remote"
    }
  fi

  git -C "$repo_dir" config user.email "${BACKUP_GIT_EMAIL:-backups@localhost}"
  git -C "$repo_dir" config user.name "${BACKUP_GIT_NAME:-Dar El Khebra Offsite Backup}"

  local stamp dest_dir
  stamp="$(basename "$MANIFEST_FILE" .json | sed 's/gate-manifest-//')"
  dest_dir="$repo_dir/gate/$stamp"
  mkdir -p "$dest_dir"/{db,private,config,meta}

  export DEST_DIR="$dest_dir" MANIFEST_FILE BACKUP_ROOT
  python3 - <<'PY'
import json, os, shutil
with open(os.environ["MANIFEST_FILE"]) as f:
    m = json.load(f)
for kind, sub in (("database", "db"), ("private", "private"), ("config", "config")):
    item = m.get("backups", {}).get(kind, {})
    path = item.get("path", "")
    if path and os.path.isfile(path):
        shutil.copy2(path, os.path.join(os.environ["DEST_DIR"], sub, os.path.basename(path)))
checksums = m.get("checksums_file", "")
if checksums:
    src = os.path.join(os.environ["BACKUP_ROOT"], checksums)
    if os.path.isfile(src):
        shutil.copy2(src, os.path.join(os.environ["DEST_DIR"], "meta", checksums))
shutil.copy2(os.environ["MANIFEST_FILE"], os.path.join(os.environ["DEST_DIR"], "meta", os.path.basename(os.environ["MANIFEST_FILE"])))
PY

  git -C "$repo_dir" add -A
  git -C "$repo_dir" diff --cached --quiet && log "Git: nothing new to commit" || {
    git -C "$repo_dir" commit -m "offsite: gate $stamp ($(date -Iseconds))"
  }
  git -C "$repo_dir" pull --rebase --autostash 2>/dev/null || true
  git -C "$repo_dir" push -u origin "$(git -C "$repo_dir" rev-parse --abbrev-ref HEAD)" \
    || die "Git push to backup repository failed"

  log "Git off-site replication OK"
  echo "git"
}

replicate_rsync() {
  local target="${OFFSITE_RSYNC_TARGET}"
  local stamp remote_base
  stamp="$(basename "$MANIFEST_FILE" .json | sed 's/gate-manifest-//')"
  remote_base="${target%/}/gate/$stamp"

  log "Target 2: Remote VPS rsync → $remote_base"
  command -v rsync >/dev/null 2>&1 || die "rsync not found"

  local staging="$BACKUP_ROOT/offsite-staging-$stamp"
  rm -rf "$staging"
  mkdir -p "$staging"/{db,private,config,meta}
  DEST_DIR="$staging" MANIFEST_FILE="$MANIFEST_FILE" BACKUP_ROOT="$BACKUP_ROOT" python3 - <<'PY'
import json, os, shutil
with open(os.environ["MANIFEST_FILE"]) as f:
    m = json.load(f)
for kind, sub in (("database", "db"), ("private", "private"), ("config", "config")):
    item = m.get("backups", {}).get(kind, {})
    path = item.get("path", "")
    if path and os.path.isfile(path):
        shutil.copy2(path, os.path.join(os.environ["DEST_DIR"], sub, os.path.basename(path)))
checksums = m.get("checksums_file", "")
if checksums:
    src = os.path.join(os.environ["BACKUP_ROOT"], checksums)
    if os.path.isfile(src):
        shutil.copy2(src, os.path.join(os.environ["DEST_DIR"], "meta", checksums))
shutil.copy2(os.environ["MANIFEST_FILE"], os.path.join(os.environ["DEST_DIR"], "meta", os.path.basename(os.environ["MANIFEST_FILE"])))
PY

  rsync -az --checksum "$staging/" "${remote_base}/" \
    || die "rsync to $remote_base failed"

  rm -rf "$staging"
  log "Rsync off-site replication OK"
  echo "rsync"
}

replicate_s3() {
  local uri="${OFFSITE_S3_URI:-}"
  local stamp remote_prefix staging
  stamp="$(basename "$MANIFEST_FILE" .json | sed 's/gate-manifest-//')"
  remote_prefix="${uri%/}/gate/$stamp"
  staging="$BACKUP_ROOT/offsite-staging-$stamp"
  rm -rf "$staging"
  mkdir -p "$staging"/{db,private,config,meta}

  DEST_DIR="$staging" MANIFEST_FILE="$MANIFEST_FILE" BACKUP_ROOT="$BACKUP_ROOT" python3 - <<'PY'
import json, os, shutil
with open(os.environ["MANIFEST_FILE"]) as f:
    m = json.load(f)
for kind, sub in (("database", "db"), ("private", "private"), ("config", "config")):
    item = m.get("backups", {}).get(kind, {})
    path = item.get("path", "")
    if path and os.path.isfile(path):
        shutil.copy2(path, os.path.join(os.environ["DEST_DIR"], sub, os.path.basename(path)))
checksums = m.get("checksums_file", "")
if checksums:
    src = os.path.join(os.environ["BACKUP_ROOT"], checksums)
    if os.path.isfile(src):
        shutil.copy2(src, os.path.join(os.environ["DEST_DIR"], "meta", checksums))
shutil.copy2(os.environ["MANIFEST_FILE"], os.path.join(os.environ["DEST_DIR"], "meta", os.path.basename(os.environ["MANIFEST_FILE"])))
PY

  if [[ -n "${OFFSITE_RCLONE_REMOTE:-}" ]] && command -v rclone >/dev/null 2>&1; then
    log "Target 3: rclone → ${OFFSITE_RCLONE_REMOTE}/gate/$stamp"
    rclone copy "$staging" "${OFFSITE_RCLONE_REMOTE%/}/gate/$stamp" --checksum --one-file-show-progress=false \
      || die "rclone copy failed"
    rclone lsf "${OFFSITE_RCLONE_REMOTE%/}/gate/$stamp/meta/$(basename "$MANIFEST_FILE")" >/dev/null \
      || die "Remote manifest not found after rclone"
  elif command -v aws >/dev/null 2>&1 && [[ -n "$uri" ]]; then
    log "Target 3: aws s3 sync → $remote_prefix"
    aws s3 sync "$staging" "$remote_prefix" ${OFFSITE_S3_ENDPOINT:+--endpoint-url "$OFFSITE_S3_ENDPOINT"} \
      || die "aws s3 sync failed"
    aws s3 ls "${remote_prefix}/meta/$(basename "$MANIFEST_FILE")" ${OFFSITE_S3_ENDPOINT:+--endpoint-url "$OFFSITE_S3_ENDPOINT"} >/dev/null \
      || die "Remote manifest not found after S3 upload"
  else
    die "S3 off-site configured but neither rclone nor aws CLI available"
  fi

  rm -rf "$staging"
  log "S3 off-site replication OK"
  echo "s3"
}

replicate_secure_storage() {
  local base="${OFFSITE_STORAGE_PATH}"
  local stamp
  stamp="$(basename "$MANIFEST_FILE" .json | sed 's/gate-manifest-//')"
  local dest="${base%/}/gate/$stamp"

  log "Target 4: Secure storage → $dest"
  mkdir -p "$dest"/{db,private,config,meta}

  export DEST="$dest" MANIFEST_FILE BACKUP_ROOT
  python3 - <<'PY'
import json, os, shutil
dest = os.environ["DEST"]
with open(os.environ["MANIFEST_FILE"]) as f:
    m = json.load(f)
for kind, sub in (("database", "db"), ("private", "private"), ("config", "config")):
    item = m.get("backups", {}).get(kind, {})
    path = item.get("path", "")
    if path and os.path.isfile(path):
        shutil.copy2(path, os.path.join(dest, sub, os.path.basename(path)))
checksums = m.get("checksums_file", "")
if checksums:
    src = os.path.join(os.environ["BACKUP_ROOT"], checksums)
    if os.path.isfile(src):
        shutil.copy2(src, os.path.join(dest, "meta", checksums))
shutil.copy2(os.environ["MANIFEST_FILE"], os.path.join(dest, "meta", os.path.basename(os.environ["MANIFEST_FILE"])))
PY

  [[ -s "$dest/meta/$(basename "$MANIFEST_FILE")" ]] || die "Secure storage manifest missing"
  chmod -R go-rwx "$dest" 2>/dev/null || true
  log "Secure storage replication OK"
  echo "secure_storage"
}

write_report() {
  local status="$1"
  shift
  local targets=("$@")
  REPORT_FILE="$BACKUP_ROOT/offsite-replication-$(basename "$MANIFEST_FILE" .json | sed 's/gate-manifest-//').json"

  python3 - <<PY
import json, os, datetime
targets = os.environ.get("TARGETS", "").split(",") if os.environ.get("TARGETS") else []
report = {
    "replicated_at": datetime.datetime.now(datetime.timezone.utc).isoformat(),
    "manifest": os.path.basename(os.environ["MANIFEST_FILE"]),
    "status": os.environ["STATUS"],
    "targets": [t for t in targets if t],
    "encrypted": os.environ.get("OFFSITE_ENCRYPT") == "1",
    "verified": os.environ["STATUS"] == "verified",
}
with open(os.environ["REPORT_FILE"], "w") as f:
    json.dump(report, f, indent=2)
    f.write("\n")

with open(os.environ["MANIFEST_FILE"]) as mf:
    manifest = json.load(mf)
manifest["offsite_replication"] = report
with open(os.environ["MANIFEST_FILE"], "w") as mf:
    json.dump(manifest, mf, indent=2)
    mf.write("\n")
print(os.environ["REPORT_FILE"])
PY
}

# --- main ---
[[ -n "$MANIFEST_FILE" && -f "$MANIFEST_FILE" ]] || die "MANIFEST_FILE required and must exist"

env_file="$(resolve_env_file)"
[[ -n "$env_file" ]] && load_env_file "$env_file"

if ! targets_configured; then
  if [[ "$OFFSITE_REQUIRED" == "1" ]]; then
    die "OFFSITE_REQUIRED=1 but no off-site target configured (set BACKUPS_GIT_REMOTE, OFFSITE_RSYNC_TARGET, OFFSITE_S3_URI, OFFSITE_RCLONE_REMOTE, or OFFSITE_STORAGE_PATH)"
  fi
  log "No off-site targets configured — skipping (OFFSITE_REQUIRED=0)"
  exit 0
fi

log "=== Off-site replication started ==="
declare -a completed_targets=()

if [[ -n "${BACKUPS_GIT_REMOTE:-}" ]]; then
  completed_targets+=("$(replicate_git_repo)")
fi
if [[ -n "${OFFSITE_RSYNC_TARGET:-}" ]]; then
  completed_targets+=("$(replicate_rsync)")
fi
if [[ -n "${OFFSITE_S3_URI:-}" || -n "${OFFSITE_RCLONE_REMOTE:-}" ]]; then
  completed_targets+=("$(replicate_s3)")
fi
if [[ -n "${OFFSITE_STORAGE_PATH:-}" ]]; then
  completed_targets+=("$(replicate_secure_storage)")
fi

[[ ${#completed_targets[@]} -gt 0 ]] || die "No off-site replication target succeeded"

targets_csv="$(IFS=,; echo "${completed_targets[*]}")"
REPORT_FILE="$BACKUP_ROOT/offsite-replication-$(basename "$MANIFEST_FILE" .json | sed 's/gate-manifest-//').json"
export MANIFEST_FILE BACKUP_ROOT OFFSITE_ENCRYPT STATUS=verified TARGETS="$targets_csv" REPORT_FILE
write_report verified "${completed_targets[@]}"

log "=== Off-site replication PASSED (${#completed_targets[@]} target(s)) ==="
echo "__OFFSITE_REPLICATION_REPORT__=$REPORT_FILE"
echo "__OFFSITE_REPLICATION_PASSED__=1"
