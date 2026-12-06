#!/usr/bin/env bash
# Verify a recent successful backup gate exists before deployment proceeds.
set -euo pipefail

DEPLOY_ROOT="${DEPLOY_ROOT:-${DEPLOY_PATH:-/var/www/dar-elkhebra}}"
BACKUP_ROOT="${BACKUP_ROOT:-$DEPLOY_ROOT/backups}"
MARKER="$BACKUP_ROOT/.last-gate-success.json"
MAX_AGE_MINUTES="${BACKUP_GATE_MAX_AGE_MINUTES:-30}"
EXPECTED_SHA="${RELEASE_SHA:-}"

die() { echo "::error::[backup-gate-verify] $*" >&2; exit 1; }

[[ -f "$MARKER" ]] || die "No backup gate success marker at $MARKER — run backup-gate.sh first"

export MARKER BACKUP_ROOT MAX_AGE_MINUTES EXPECTED_SHA OFFSITE_REQUIRED="${OFFSITE_REQUIRED:-0}"
python3 - <<'PY'
import json, os, sys
from datetime import datetime, timezone

marker_path = os.environ["MARKER"]
max_age = int(os.environ["MAX_AGE_MINUTES"])
expected_sha = os.environ.get("EXPECTED_SHA", "")

with open(marker_path) as f:
    data = json.load(f)

verified_at = data.get("verified_at", "")
if not verified_at:
    print("::error::Backup gate marker missing verified_at", file=sys.stderr)
    sys.exit(1)

try:
    ts = datetime.fromisoformat(verified_at.replace("Z", "+00:00"))
    if ts.tzinfo is None:
        ts = ts.replace(tzinfo=timezone.utc)
    age_sec = (datetime.now(timezone.utc) - ts.astimezone(timezone.utc)).total_seconds()
except Exception as e:
    print(f"::error::Invalid verified_at in marker: {e}", file=sys.stderr)
    sys.exit(1)

if age_sec > max_age * 60:
    print(f"::error::Backup gate too old ({int(age_sec/60)} min > {max_age} min)", file=sys.stderr)
    sys.exit(1)

manifest_name = data.get("manifest", "")
manifest_path = os.path.join(os.environ["BACKUP_ROOT"], manifest_name)
if not os.path.isfile(manifest_path):
    print(f"::error::Gate manifest missing: {manifest_path}", file=sys.stderr)
    sys.exit(1)

with open(manifest_path) as mf:
    manifest = json.load(mf)

if manifest.get("status") != "verified":
    print("::error::Latest gate manifest status is not verified", file=sys.stderr)
    sys.exit(1)

for name, item in manifest.get("backups", {}).items():
    path = item.get("path", "")
    if not path or not os.path.isfile(path):
        print(f"::error::Backup artifact missing for {name}: {path}", file=sys.stderr)
        sys.exit(1)
    if os.path.getsize(path) <= 0:
        print(f"::error::Backup artifact empty for {name}: {path}", file=sys.stderr)
        sys.exit(1)

tag = data.get("deployment_tag", "")
if expected_sha and tag and not expected_sha.startswith(tag) and not tag.startswith(expected_sha[:12]):
    print(f"::error::Backup gate tag mismatch: gate={tag} deploy={expected_sha[:12]}", file=sys.stderr)
    sys.exit(1)

offsite_required = os.environ.get("OFFSITE_REQUIRED", "0") == "1"
offsite = manifest.get("offsite_replication", {})
if offsite_required:
    if offsite.get("status") != "verified":
        print("::error::Off-site replication required but not verified in manifest", file=sys.stderr)
        sys.exit(1)
    if not offsite.get("targets"):
        print("::error::Off-site replication has no targets recorded", file=sys.stderr)
        sys.exit(1)
    print(f"Off-site replication verified ({', '.join(offsite.get('targets', []))})")
elif offsite.get("status") == "verified":
    print(f"Off-site replication present ({', '.join(offsite.get('targets', []))})")
else:
    print("WARN: Off-site replication not configured (set OFFSITE_REQUIRED=1 for production)")

print(f"Backup gate verified (age={int(age_sec)}s manifest={manifest_name})")
PY
