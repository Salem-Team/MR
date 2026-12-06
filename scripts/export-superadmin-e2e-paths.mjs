import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.join(path.dirname(fileURLToPath(import.meta.url)), '..');
const routes = JSON.parse(fs.readFileSync(path.join(root, 'storage/app/routes-all.json'), 'utf8'));
const php = fs.readFileSync(path.join(root, 'tests/Feature/AllWebEndpointsTest.php'), 'utf8');
const names = new Set([...php.matchAll(/'route' => '([^']+)'/g)].map((m) => m[1]));
const urls = [];
for (const r of routes) {
  if (names.has(r.name)) {
    const u = String(r.uri || '').replace(/^\//, '');
    urls.push(`/${u}`);
  }
}
const uniq = [...new Set(urls)].sort();
const outDir = path.join(root, 'tests/e2e/data');
fs.mkdirSync(outDir, { recursive: true });
fs.writeFileSync(path.join(outDir, 'superadmin-module-paths.json'), JSON.stringify(uniq, null, 2));
console.log('paths', uniq.length);
