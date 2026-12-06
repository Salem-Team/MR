#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

need() {
  if ! command -v "$1" >/dev/null 2>&1; then
    echo "❌ مطلوب: $1 — ثبّت PHP 8.2+ و Node.js و Composer أولاً."
    echo "   Laravel Herd (موصى به على macOS): https://herd.laravel.com"
    exit 1
  fi
}

need php
need composer
need node
need npm

if [[ ! -f .env ]]; then
  cp .env.example .env
fi

mkdir -p database
touch database/database.sqlite

if [[ ! -d vendor ]]; then
  composer install
fi

if ! grep -q '^APP_KEY=base64:' .env 2>/dev/null; then
  php artisan key:generate
fi

php artisan migrate --seed --force

if [[ ! -d node_modules ]]; then
  npm install
fi

echo ""
echo "✅ جاهز — تشغيل Laravel + Vite..."
echo "   افتح: http://localhost:8000"
echo "   دخول تجريبي: admin@demo.com / admin"
echo ""

npm run dev:stable
