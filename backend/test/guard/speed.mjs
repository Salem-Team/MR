// How long every list, report and dashboard takes on a database filled by volume.sql, once cold and then the better of two more, as its admin opens it.
import { createRequire } from 'node:module';
import { writeFileSync } from 'node:fs';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { Browser, each } from './browser.mjs';

const { routes } = createRequire(import.meta.url)('../../dist/test/routes.js');
const LIMIT = Number(process.env.LIMIT_MS ?? 2000);
const lists = [...new Set(routes().filter((r) => r.method === 'GET' && !/[:*]/.test(r.path) && ['signed-in', 'public'].includes(r.access) && !/export|download|\/print|pdf|template|logout|two-factor|observability|erp-brain/.test(r.path)).map((r) => r.path)),
  '/leads/1000001', '/projects/1000001', '/work/contracts/1000001', '/finance/invoices/1000001', '/leads?search=01000000077', '/finance/invoices?search=L777', '/inventory/items/1000001'];

test(`no page takes longer than ${LIMIT} ms`, async () => {
  const us = await Browser.signIn(process.env.AS ?? 'superadmin@parity.test').catch(() => Browser.signIn('super@parity.test'));
  const times = [];
  await each(lists, 2, async (path) => {
    const took = []; let answer;
    for (let i = 0; i < 3; i++) { const start = performance.now(); answer = await us.send('GET', path); took.push(Math.round(performance.now() - start)); }
    times.push({ path, status: answer.status, first: took[0], best: Math.min(took[1], took[2]), kb: Math.round(answer.text.length / 1024) });
  });
  times.sort((a, b) => b.best - a.best);
  const ok = times.filter((t) => t.status === 200).map((t) => t.best).sort((a, b) => a - b);
  const at = (share) => ok[Math.floor(ok.length * share)];
  console.log(`# ${ok.length} pages: half under ${at(0.5)} ms, 95% under ${at(0.95)} ms, slowest ${ok.at(-1)} ms`);
  for (const t of times.slice(0, 30)) console.log(`# ${t.best} ms (first ${t.first}) ${t.kb} KB ${t.status} ${t.path}`);
  const big = [...times].sort((a, b) => b.kb - a.kb).slice(0, 8); console.log(`# largest: ${big.map((t) => `${t.path} ${t.kb} KB`).join(', ')}`);
  if (process.env.SPEED_FILE) writeFileSync(process.env.SPEED_FILE, JSON.stringify(times, null, 1));
  assert.deepEqual(times.filter((t) => t.best > LIMIT || t.status >= 500).map((t) => `${t.path} ${t.best} ms ${t.status}`), []);
});
