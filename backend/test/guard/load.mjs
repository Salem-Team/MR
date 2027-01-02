// Many people working in the same minute, each opening the everyday pages one after another. PEOPLE and SECONDS change the size. On a database filled by volume.sql it shows what years of work do.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { Browser, sql } from './browser.mjs';

const [PEOPLE, SECONDS, LIMIT] = [Number(process.env.PEOPLE ?? 30), Number(process.env.SECONDS ?? 40), Number(process.env.LIMIT_MS ?? 2000)];
const PAGES = ['/dashboard', '/leads', `/leads/${sql('select max(id) from clients where tenant_id = 1 and deleted_at is null')}`, '/finance/invoices', '/finance/payments', '/finance/expenses', '/finance/journal-entries', '/projects', '/work/tasks', '/inventory/items', '/hr/attendance', '/hr/leaves', '/notifications', '/finance/reports/trial-balance'];

test(`${PEOPLE} people for ${SECONDS} seconds`, async () => {
  const one = await Browser.signIn(process.env.AS ?? 'super@parity.test');
  const times = []; const each = {}; const faults = []; const end = performance.now() + SECONDS * 1000;
  await Promise.all(Array.from({ length: PEOPLE }, async (_, person) => {
    const browser = Object.assign(new Browser(), { cookies: { ...one.cookies } });
    for (let i = person; performance.now() < end; i++) {
      const path = PAGES[i % PAGES.length]; const start = performance.now();
      const { status } = await browser.send('GET', path);
      const took = performance.now() - start; times.push(took); (each[path] ??= []).push(took); if (status !== 200) faults.push(`${status} ${path}`);
      // Someone reads before the next click.
      await new Promise((done) => setTimeout(done, 500));
    }
  }));
  times.sort((a, b) => a - b); const at = (share) => Math.round(times[Math.floor(times.length * share)]);
  console.log(`# ${times.length} pages, ${(times.length / SECONDS).toFixed(1)} a second: half under ${at(0.5)} ms, 95% under ${at(0.95)} ms, slowest ${at(0.9999)} ms`);
  for (const [path, all] of Object.entries(each).map(([path, all]) => [path, all.reduce((a, b) => a + b, 0) / all.length]).sort((a, b) => b[1] - a[1])) console.log(`# ${Math.round(all)} ms on average ${path}`);
  assert.deepEqual([...new Set(faults)], []);
  assert.ok(at(0.95) < LIMIT, `95% under ${at(0.95)} ms`);
});
