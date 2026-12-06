#!/usr/bin/env bash
set -euo pipefail
BASE="https://dar-elkhebra.rootk-eg.com"
echo "=== HTTP status ==="
for path in / /locations /locations/al-basatin-cairo /locations/faisal-giza /services /sitemap.xml /robots.txt; do
  code=$(curl -sS -o /dev/null -w '%{http_code}' "${BASE}${path}")
  echo "${path}:${code}"
done
echo "=== Homepage meta ==="
curl -sS "${BASE}/" | tr '\n' ' ' | sed 's/</\n</g' | grep -E '^<title>|^<meta name="description"|^<meta name="keywords"' | head -3 || true
echo "=== Sitemap location URLs ==="
curl -sS "${BASE}/sitemap.xml" | grep -o 'locations[^<]*' | head -8 || true
echo "=== seo:validate ==="
cd /var/www/dar-elkhebra
php artisan seo:validate
