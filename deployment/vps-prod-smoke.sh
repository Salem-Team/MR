#!/usr/bin/env bash
set -euo pipefail
BASE_URL="${BASE_URL:-https://dar-elkhebra.rootk-eg.com}"
BODY='{"email":"qa.super@tenant.example.test","password":"QaSuper_Cert_2026!"}'
printf '%s' "$BODY" > /tmp/login-body.json
curl -sS -m 30 -X POST "${BASE_URL}/api/v1/auth/login" \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  --data-binary @/tmp/login-body.json -o /tmp/login-out.json
python3 - <<'PY'
import json
with open("/tmp/login-out.json") as f:
    d = json.load(f)
t = d.get("accessToken")
if not t:
    print("LOGIN_FAILED", d)
    raise SystemExit(1)
open("/tmp/api-token.txt", "w").write(t)
print("LOGIN_OK", len(t))
PY
