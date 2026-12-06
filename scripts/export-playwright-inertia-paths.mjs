/**
 * يولّد tests/e2e/data/superadmin-module-paths.json من storage/app/routes-all.json
 * (يُنشأ أولاً بـ: php artisan route:list --json > storage/app/routes-all.json)
 *
 * يشمل كل مسارات GET بدون معاملات في المسار — أوسع من تطابق أسماء AllWebEndpointsTest فقط.
 * يستبعد مسارات خطرة/غير مناسبة لـ Playwright بعد تسجيل الدخول.
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.join(path.dirname(fileURLToPath(import.meta.url)), '..');
const routesPath = path.join(root, 'storage/app/routes-all.json');
const outFile = path.join(root, 'tests/e2e/data/superadmin-module-paths.json');

const EXACT_EXCLUDE = new Set([
  '/broadcasting/auth',
  '/frontend-test',
]);

/** مسارات تُستبعد من الجولة (تط разработка، أدوات، أو غير Inertia). */
function isExcludedUri(uri) {
  const u = uri.toLowerCase();
  if (u.startsWith('dev/')) {
    return true;
  }
  if (u.startsWith('_ignition') || u.startsWith('ignition/')) {
    return true;
  }
  if (u.includes('livewire') || u.includes('horizon') || u.includes('telescope') || u.includes('debugbar')) {
    return true;
  }
  return false;
}

function hasGet(method) {
  return String(method || '').split('|').some((m) => m === 'GET' || m === 'HEAD');
}

function normalizeUri(uri) {
  return String(uri || '').replace(/^\//, '');
}

function main() {
  if (!fs.existsSync(routesPath)) {
    console.error('Missing', routesPath, '— run: php artisan route:list --json > storage/app/routes-all.json');
    process.exit(1);
  }
  const routes = JSON.parse(fs.readFileSync(routesPath, 'utf8'));
  const paths = new Set();

  for (const row of routes) {
    if (row.domain) {
      continue;
    }
    const uri = normalizeUri(row.uri);
    if (!uri || uri.includes('{')) {
      continue;
    }
    if (!hasGet(row.method)) {
      continue;
    }
    if (uri.startsWith('api/') || uri.startsWith('sanctum/')) {
      continue;
    }
    const pathStr = `/${uri}`;
    if (EXACT_EXCLUDE.has(pathStr)) {
      continue;
    }
    if (isExcludedUri(uri)) {
      continue;
    }
    paths.add(pathStr);
  }

  const sorted = [...paths].sort((a, b) => a.localeCompare(b));
  fs.mkdirSync(path.dirname(outFile), { recursive: true });
  fs.writeFileSync(outFile, `${JSON.stringify(sorted, null, 2)}\n`);
  console.log('Wrote', sorted.length, 'paths to', path.relative(root, outFile));
}

main();
