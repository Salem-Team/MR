#!/usr/bin/env bash
# Removes broken static "location = /api/health" from nginx site so Laravel serves JSON.
# Usage: sudo bash deployment/remove-nginx-api-health-stub.sh /etc/nginx/sites-enabled/dar-elkhebra
set -euo pipefail
FILE="${1:-/etc/nginx/sites-enabled/dar-elkhebra}"
[[ -f "$FILE" ]] || { echo "missing $FILE"; exit 1; }
cp -a "$FILE" "${FILE}.bak-remove-api-health-$(date +%s)"
python3 << PY
from pathlib import Path
p = Path("${FILE}")
t = p.read_text(encoding="utf-8", errors="replace").replace("\r", "")
idx = t.find("location = /api/health")
if idx < 0:
    print("no location = /api/health; nothing to do")
    raise SystemExit(0)
ls = t.rfind("\n", 0, idx) + 1
c = t.rfind("# Edge hot path", 0, idx)
if c >= 0:
    ls = c
i, depth, end = ls, 0, None
while i < len(t):
    if t[i] == "{":
        depth += 1
    elif t[i] == "}":
        depth -= 1
        if depth == 0:
            end = i + 1
            if end < len(t) and t[end] == "\n":
                end += 1
            break
    i += 1
if end is None:
    raise SystemExit("could not find closing brace for location block")
p.write_text(t[:ls] + t[end:], encoding="utf-8")
print("removed bytes", ls, end)
PY
nginx -t
systemctl reload nginx
echo "Done. Test: curl -sS -H 'Accept: application/json' https://YOUR_DOMAIN/api/health | jq ."
