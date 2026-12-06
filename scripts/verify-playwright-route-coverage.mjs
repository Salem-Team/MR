/**
 * يطبع أعداد مسارات Playwright المُصدَّرة (ثابتة + ذات معاملات).
 * التعريف: «صفحة» للشهادة = عنوان URL يُختبر في superadmin-module-routes أو superadmin-parameterized-routes.
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.join(path.dirname(fileURLToPath(import.meta.url)), '..');
const staticPath = path.join(root, 'tests/e2e/data/superadmin-module-paths.json');
const paramPath = path.join(root, 'tests/e2e/data/superadmin-parameterized-paths.json');

const staticUrls = JSON.parse(fs.readFileSync(staticPath, 'utf8'));
const paramUrls = fs.existsSync(paramPath)
  ? JSON.parse(fs.readFileSync(paramPath, 'utf8'))
  : [];

const total = staticUrls.length + paramUrls.length;
console.log(JSON.stringify({
  playwright_static_get_paths: staticUrls.length,
  playwright_parameterized_paths: paramUrls.length,
  playwright_total_urls: total,
  note: 'Regenerate with: npm run export:e2e-paths && php artisan qa:export-e2e-parameterized-paths',
}, null, 2));
