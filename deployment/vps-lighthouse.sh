#!/usr/bin/env bash
set -euo pipefail
URL="${1:-https://dar-elkhebra.rootk-eg.com/login}"
# استخدم متصفح Playwright إن وُجد (بعد npx playwright install chromium)
if [[ -z "${CHROME_PATH:-}" ]]; then
  for c in \
    /root/.cache/ms-playwright/chromium-*/chrome-linux64/chrome \
    /root/.cache/ms-playwright/chromium_headless_shell-*/chrome-headless-shell-linux64/chrome-headless-shell; do
    if [[ -x "$c" ]]; then
      export CHROME_PATH="$c"
      break
    fi
  done
fi
cd /tmp
npx --yes lighthouse@11.7.1 "$URL" \
  --only-categories=performance,accessibility,best-practices \
  --chrome-flags="--headless --no-sandbox --disable-gpu" \
  --output=json --output-path=lh-prod.json --quiet
node -p "const j=require('./lh-prod.json');JSON.stringify({performance:Math.round(j.categories.performance.score*100),accessibility:Math.round(j.categories.accessibility.score*100),best_practices:Math.round(j.categories['best-practices'].score*100)})"
