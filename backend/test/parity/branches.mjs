// Sends the same request to Laravel and to NestJS and compares the answers.
// Needs both running on one throwaway database: LARAVEL_URL, NEST_URL, PARITY_FILE (written by seed.php).
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const { LARAVEL_URL, NEST_URL, PARITY_FILE } = process.env;
if (!LARAVEL_URL || !NEST_URL || !PARITY_FILE) throw new Error('LARAVEL_URL, NEST_URL and PARITY_FILE are required');
const { tokens, branches } = JSON.parse(readFileSync(PARITY_FILE, 'utf8'));

async function call(base, who, method, path, body) {
  const res = await fetch(`${base}/api/v1/branches${path}`, {
    method, body: typeof body === 'string' ? body : body && JSON.stringify(body),
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(who === 'anon' ? {} : { Authorization: `Bearer ${tokens[who] ?? who}` }) },
  });
  const text = (await res.text()).replaceAll(base.replaceAll('/', '\\/'), 'BASE').replaceAll(base, 'BASE');
  return { status: res.status, body: text ? JSON.parse(text) : null, nest: !res.headers.get('x-powered-by')?.includes('PHP') };
}
const both = async (...args) => [await call(LARAVEL_URL, ...args), await call(NEST_URL, ...args)];
const same = async (...args) => {
  const [laravel, nest] = await both(...args);
  assert.ok(nest.nest, 'NestJS must answer this itself');
  assert.deepEqual([nest.status, nest.body], [laravel.status, laravel.body]);
  return nest;
};

const lists = ['', '?per_page=1', '?per_page=1&page=2', '?page=9&per_page=1', '?page=abc', '?is_active=1&per_page=5&search=naS', '?is_active=0', '?search=القاهرة', '?search=%25', '?search=a%20b%26c&per_page=2',
  '?per_page=0', '?per_page=101', '?per_page=abc&is_active=zz', '?search='];
for (const query of lists) for (const who of ['super', 'manager', 'other']) test(`list ${query || '(all)'} as ${who}`, () => same(who, 'GET', query));
for (const who of ['admin', 'viewer', 'none', 'denied', 'client', 'leave', 'expired', 'anon', '1|wrong', 'garbage']) test(`list as ${who}`, async () => {
  const [laravel, nest] = await both(who, 'GET', '');
  assert.deepEqual([nest.status, nest.body], [laravel.status, laravel.body]);
});

const invalid = [{}, '{bad', { name: '' }, { name: '   ' }, { name: 5, code: 'MAIN', email: 'x', manager_id: 9999, is_active: 'maybe' }, { name: 'x'.repeat(256) }, { name: 'ok', is_active: null },
  { name: 'ok', manager_id: 424242 }, { name: 'ok', phone: '1'.repeat(51), notes: 7 }];
for (const [i, body] of invalid.entries()) test(`create invalid #${i}`, () => same('super', 'POST', '', body));
for (const who of ['manager', 'viewer', 'none']) test(`create refused for ${who}`, () => same(who, 'POST', '', { name: 'x' }));

const neutral = ({ status, body }) => ({ status, body: { ...body, id: 0, code: 0, created_at: typeof body.created_at, updated_at: typeof body.updated_at } });
test('create, update, delete give the same result', async () => {
  const made = [];
  for (const [i, base] of [LARAVEL_URL, NEST_URL].entries()) {
    const created = await call(base, 'super', 'POST', '', { name: '  New  ', code: `T${i}-${Date.now()}`, address: '', tenant_id: 2, id: 77, is_active: '1' });
    const { id } = created.body;
    const steps = [created, await call(base, 'viewer', 'PATCH', `/${id}`, { manager_id: 6, notes: 'سطر', is_active: 0 }), await call(base, 'viewer', 'PUT', `/${id}`, { name: 'Renamed', manager_id: null }),
      await call(base, 'super', 'GET', `/${id}`)];
    const deleted = await call(base, 'viewer', 'DELETE', `/${id}`);
    assert.deepEqual([deleted.status, deleted.body], [204, null]);
    assert.equal((await call(base, 'super', 'DELETE', `/${id}`)).status, 404);
    made.push(steps.map(neutral));
  }
  assert.deepEqual(made[1], made[0]);
});
for (const body of [{ name: '' }, { code: 'ALX' }, { code: 'MAIN' }, { is_active: 'x' }]) test(`update ${JSON.stringify(body)}`, () => same('viewer', 'PATCH', `/${branches.main}`, body));
for (const [who, id] of [['super', 'main'], ['manager', 'main'], ['manager', 'alex'], ['super', 'foreign'], ['none', 'main']]) test(`delete ${id} as ${who}`, () => same(who, 'DELETE', `/${branches[id]}`));
test('another tenant cannot edit the branch', () => same('other', 'PATCH', `/${branches.main}`, { name: 'x' }));

test('safer on purpose: a terminated employee\'s token stops working', async () => {
  const [laravel, nest] = await both('gone', 'GET', '');
  assert.deepEqual([laravel.status, nest.status], [200, 401]);
});
test('safer on purpose: a manager from another tenant is refused', async () => {
  const nest = await call(NEST_URL, 'super', 'POST', '', { name: 'x', manager_id: 10 });
  assert.equal(nest.status, 422);
});
test('other routes still come from Laravel, with their own body', async () => {
  const send = (base) => fetch(`${base}/api/v1/clients`, { method: 'POST', body: '{"name":""}', headers: { Accept: 'application/json', 'Content-Type': 'application/json', Authorization: `Bearer ${tokens.super}` } }).then(async (r) => [r.status, await r.json()]);
  const answer = await send(NEST_URL);
  assert.equal(answer[0], 422);
  assert.deepEqual(answer, await send(LARAVEL_URL));
});
for (const page of [1, 8, 20, 35, 40]) test(`long list, page ${page}`, () => same('other', 'GET', `?per_page=1&page=${page}`));
