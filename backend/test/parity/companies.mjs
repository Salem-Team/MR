// Each company has its own database, chosen by host. Needs the registry rows described in docs/DATABASE_MIGRATION.md.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { request } from 'node:http';
import { test } from 'node:test';

const { LARAVEL_URL, NEST_URL, PARITY_FILE } = process.env;
if (!LARAVEL_URL || !NEST_URL || !PARITY_FILE) throw new Error('LARAVEL_URL, NEST_URL and PARITY_FILE are required');
const { tokens } = JSON.parse(readFileSync(PARITY_FILE, 'utf8'));

// fetch() cannot set Host.
const get = (base, host, path = '/api/v1/branches?search=main', extra = {}) => new Promise((resolve, reject) => {
  const { hostname, port } = new URL(base);
  request({ hostname, port, path, headers: { Host: host, Accept: 'application/json', Authorization: `Bearer ${tokens.super}`, ...extra } }, (res) => {
    let text = '';
    res.on('data', (chunk) => (text += chunk)).on('end', () => resolve({ status: res.statusCode, text, php: Boolean(res.headers['x-powered-by']) }));
  }).on('error', reject).end();
});

test('a company host reads only its own database', async () => {
  const [laravel, nest] = [await get(LARAVEL_URL, 'acme.rootk.test'), await get(NEST_URL, 'acme.rootk.test')];
  assert.equal(nest.php, false);
  assert.match(nest.text, /ACME only|"total":0/);
  assert.deepEqual(JSON.parse(nest.text), JSON.parse(laravel.text));
  const all = await get(NEST_URL, 'acme.rootk.test', '/api/v1/branches');
  assert.match(all.text, /ACME only/);
  assert.doesNotMatch((await get(NEST_URL, 'localhost', '/api/v1/branches')).text, /ACME only/);
});
for (const host of ['closed.rootk.test', 'ended.rootk.test', 'nobody.rootk.test', 'admin.rootk.test']) test(`${host} is answered by Laravel`, async () => {
  const [laravel, nest] = [await get(LARAVEL_URL, host), await get(NEST_URL, host)];
  assert.equal(nest.php, true);
  assert.equal(nest.status, laravel.status);
  assert.notEqual(nest.status, 200);
});
test('a forged X-Forwarded-Host does not switch company', async () => {
  const { text } = await get(NEST_URL, 'nobody.rootk.test', '/api/v1/branches', { 'X-Forwarded-Host': 'acme.rootk.test', 'X-Forwarded-For': '9.9.9.9, 127.0.0.1' });
  assert.doesNotMatch(text, /ACME only/);
});
