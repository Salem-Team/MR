#!/usr/bin/env bash
# تشغيل محاكاة المستخدمين من الـ VPS فقط.
# متطلبات: k6 مثبت، ومتغيرات: BASE_URL, K6_EMAIL, K6_PASSWORD
# مثال:
#   export BASE_URL="https://dar-elkhebra.rootk-eg.com"
#   export K6_EMAIL="admin@demo.com"
#   export K6_PASSWORD="***"
#   export K6_VUS=50 K6_DURATION=2m
#   bash deployment/scripts/run-k6-real-users-from-server.sh
set -euo pipefail
ROOT="${ROOT:-$(cd "$(dirname "$0")/../.." && pwd)}"
if ! command -v k6 &>/dev/null; then
  echo "k6 غير مثبت. على Ubuntu:"
  echo "  sudo mkdir -p /usr/share/keyrings"
  echo "  curl -fsSL https://dl.k6.io/gpg/key.gpg | sudo gpg --dearmor -o /usr/share/keyrings/k6-archive-keyring.gpg"
  echo "  echo 'deb [signed-by=/usr/share/keyrings/k6-archive-keyring.gpg] https://dl.k6.io/deb stable main' | sudo tee /etc/apt/sources.list.d/k6.list"
  echo "  sudo apt-get update -qq && sudo apt-get install -y k6"
  exit 1
fi
: "${BASE_URL:?ضع BASE_URL}"
: "${K6_EMAIL:?ضع K6_EMAIL}"
: "${K6_PASSWORD:?ضع K6_PASSWORD}"
exec k6 run "$ROOT/deployment/k6/real-user-crm.js"
