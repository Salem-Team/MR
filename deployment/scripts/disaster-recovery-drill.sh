#!/usr/bin/env bash
# =============================================================================
# Disaster recovery drill — NON-DESTRUCTIVE validation only.
# Does NOT restore to production DB, does NOT modify customer data.
#
# Validates:
#   - Local backup archives readable + checksums
#   - Off-site replication report (if present)
#   - Release rollback path exists
#   - Emergency restore script dry-run
#
# Usage:
#   DEPLOY_ROOT=/var/www/dar-elkhebra bash deployment/scripts/disaster-recovery-drill.sh
#   bash deployment/scripts/disaster-recovery-drill.sh --manifest backups/gate-manifest-*.json
# =============================================================================
set -euo pipefail

DEPLOY_ROOT="${DEPLOY_ROOT:-${DEPLOY_PATH:-/var/www/dar-elkhebra}}"
BACKUP_ROOT="${BACKUP_ROOT:-$DEPLOY_ROOT/backups}"
MANIFEST=""
REPORT_OUT=""
DRY_RUN=0

log() { echo "[$(date -Iseconds)] [dr-drill] $*"; }
pass() { log "PASS: $*"; PASSED=$((PASSED + 1)); }
fail() { log "FAIL: $*"; FAILED=$((FAILED + 1)); }

PASSED=0
FAILED=0

while [[ $# -gt 0 ]]; do
  case "$1" in
    --manifest) MANIFEST="$2"; shift 2 ;;
    --report) REPORT_OUT="$2"; shift 2 ;;
    --dry-run) DRY_RUN=1; shift ;;
    *) echo "Unknown option: $1" >&2; exit 1 ;;
  esac
done

if [[ -z "$MANIFEST" ]]; then
  MANIFEST="$(ls -1t "$BACKUP_ROOT"/gate-manifest-*.json 2>/dev/null | head -1 || true)"
fi
[[ -n "$MANIFEST" && -f "$MANIFEST" ]] || { echo "No gate manifest found"; exit 1; }

[[ -z "$REPORT_OUT" ]] && REPORT_OUT="$BACKUP_ROOT/dr-drill-report-$(date +%Y%m%d-%H%M%S).json"

log "DR drill using manifest: $MANIFEST"

# --- Database archive ---
db_path="$(python3 -c "import json; print(json.load(open('$MANIFEST')).get('backups',{}).get('database',{}).get('path',''))")"
if [[ -n "$db_path" && -f "$db_path" ]]; then
  if gzip -t "$db_path" 2>/dev/null; then pass "Database archive readable (gzip -t)"; else fail "Database archive corrupt"; fi
  if [[ -s "$db_path" ]]; then pass "Database archive non-empty"; else fail "Database archive empty"; fi
else
  log "SKIP: No database backup in manifest (SQLite/staging)"
fi

# --- Private archive ---
priv_path="$(python3 -c "import json; print(json.load(open('$MANIFEST')).get('backups',{}).get('private',{}).get('path',''))")"
if [[ -n "$priv_path" && -f "$priv_path" ]]; then
  if tar -tzf "$priv_path" >/dev/null 2>&1; then pass "Private archive readable (tar -tzf)"; else fail "Private archive corrupt"; fi
else
  fail "Private backup missing"
fi

# --- Config archive ---
cfg_path="$(python3 -c "import json; print(json.load(open('$MANIFEST')).get('backups',{}).get('config',{}).get('path',''))")"
if [[ -n "$cfg_path" && -f "$cfg_path" ]]; then
  if tar -tzf "$cfg_path" >/dev/null 2>&1; then pass "Config archive readable (tar -tzf)"; else fail "Config archive corrupt"; fi
else
  fail "Config backup missing"
fi

# --- Checksums ---
verify_checksums_file() {
  local checksums_file="$1"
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
    [[ "$found" == "1" && "$actual" == "$expected" ]] || return 1
  done < "$checksums_file"
}
checksums="$(python3 -c "import json; print(json.load(open('$MANIFEST')).get('checksums_file',''))")"
if [[ -n "$checksums" && -f "$BACKUP_ROOT/$checksums" ]]; then
  if verify_checksums_file "$BACKUP_ROOT/$checksums"; then
    pass "Local checksum verification"
  else
    fail "Local checksum verification"
  fi
else
  fail "Checksums file missing"
fi

# --- Off-site replication ---
offsite_status="$(python3 -c "import json; print(json.load(open('$MANIFEST')).get('offsite_replication',{}).get('status',''))")"
if [[ "$offsite_status" == "verified" ]]; then
  pass "Off-site replication verified in manifest"
elif [[ -n "${OFFSITE_REQUIRED:-0}" && "$OFFSITE_REQUIRED" == "1" ]]; then
  fail "Off-site replication not verified (OFFSITE_REQUIRED=1)"
else
  log "WARN: Off-site replication not recorded (configure for production DR)"
fi

# --- Release rollback path ---
prev_release="$(python3 -c "import json; print(json.load(open('$MANIFEST')).get('previous_release',''))")"
if [[ -n "$prev_release" && "$prev_release" != "none" && "$prev_release" != "unknown" ]]; then
  if [[ -d "$DEPLOY_ROOT/releases/$prev_release" ]]; then
    pass "Previous release directory exists for rollback"
  else
    fail "Previous release directory missing: releases/$prev_release"
  fi
else
  log "WARN: No previous_release recorded (first deploy or unknown)"
fi

# --- Emergency restore dry-run ---
if [[ -x "$DEPLOY_ROOT/deployment/scripts/emergency-restore.sh" ]] \
  || [[ -x "$(dirname "$0")/emergency-restore.sh" ]]; then
  script="$(dirname "$0")/emergency-restore.sh"
  if DEPLOY_ROOT="$DEPLOY_ROOT" bash "$script" --manifest "$MANIFEST" --dry-run >/dev/null 2>&1; then
    pass "Emergency restore dry-run"
  else
    fail "Emergency restore dry-run"
  fi
else
  fail "emergency-restore.sh not found"
fi

# --- RPO / RTO estimates ---
verified_at="$(python3 -c "import json; print(json.load(open('$MANIFEST')).get('verified_at',''))")"
total_checks=$((PASSED + FAILED))
success_rate="$(python3 -c "print(round($PASSED / max($total_checks, 1) * 100, 1))")"

python3 - <<PY
import json, datetime, os

verified_at = "$verified_at"
rpo_minutes = None
try:
    ts = datetime.datetime.fromisoformat(verified_at.replace("Z", "+00:00"))
    if ts.tzinfo is None:
        ts = ts.replace(tzinfo=datetime.timezone.utc)
    age = datetime.datetime.now(datetime.timezone.utc) - ts.astimezone(datetime.timezone.utc)
    rpo_minutes = round(age.total_seconds() / 60, 1)
except Exception:
    pass

db_bytes = 0
try:
    with open("$MANIFEST") as f:
        m = json.load(f)
    db_bytes = m.get("backups", {}).get("database", {}).get("size_bytes", 0) or 0
except Exception:
    pass

# RTO estimate: 15 min base + 1 min per 100MB DB (documented heuristic, not measured restore)
rto_minutes = 15 + round((db_bytes / (100 * 1024 * 1024)) * 1, 1)

report = {
    "drill_at": datetime.datetime.now(datetime.timezone.utc).isoformat(),
    "manifest": os.path.basename("$MANIFEST"),
    "passed": $PASSED,
    "failed": $FAILED,
    "success_rate_percent": float("$success_rate"),
    "rpo_minutes_since_backup": rpo_minutes,
    "rto_estimate_minutes": rto_minutes,
    "destructive_operations": False,
    "verdict": "PASS" if $FAILED == 0 else "FAIL",
}
with open("$REPORT_OUT", "w") as f:
    json.dump(report, f, indent=2)
    f.write("\n")
print(json.dumps(report, indent=2))
PY

log "DR drill complete: $PASSED passed, $FAILED failed → $REPORT_OUT"
[[ "$FAILED" -eq 0 ]]
