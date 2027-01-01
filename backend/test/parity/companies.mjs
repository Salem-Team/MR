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
    res.setEncoding('utf8').on('data', (chunk) => (text += chunk)).on('end', () => resolve({ status: res.statusCode, text, php: Boolean(res.headers['x-powered-by']) }));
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
for (const host of ['closed.rootk.test', 'ended.rootk.test', 'nobody.rootk.test', 'admin.rootk.test']) test(`${host} opens nothing of a company`, async () => {
  const [laravel, nest] = [await get(LARAVEL_URL, host), await get(NEST_URL, host)];
  assert.equal(nest.php, false);
  assert.equal(nest.status, laravel.status);
  assert.notEqual(nest.status, 200);
});
test('a forged X-Forwarded-Host does not switch company', async () => {
  const { text } = await get(NEST_URL, 'nobody.rootk.test', '/api/v1/branches', { 'X-Forwarded-Host': 'acme.rootk.test', 'X-Forwarded-For': '9.9.9.9, 127.0.0.1' });
  assert.doesNotMatch(text, /ACME only/);
});

// Screens. Both servers share one database and one storage folder here, so a session made by one must open on the other.
const { WEB_PASSWORD } = process.env;
const web = (base, host, method, path, cookies, body, headers = {}) => new Promise((resolve, reject) => {
  const { hostname, port } = new URL(base);
  const token = cookies['MR-XSRF-TOKEN'];
  request({ hostname, port, path, method, headers: {
    Host: host, Accept: 'text/html', 'Content-Type': 'application/json', Cookie: Object.entries(cookies).map((c) => c.join('=')).join('; '), ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}), ...headers,
  } }, (res) => {
    for (const cookie of res.headers['set-cookie'] ?? []) { const [, name, value] = /^([^=]+)=([^;]*)/.exec(cookie); cookies[name] = value; }
    let text = '';
    res.setEncoding('utf8').on('data', (chunk) => (text += chunk)).on('end', () => {
      const data = /data-page="([^"]*)"/.exec(text)?.[1].replace(/&(amp|lt|gt|quot|#0?39);/g, (_, n) => ({ amp: '&', lt: '<', gt: '>', quot: '"' })[n] ?? "'");
      resolve({ status: res.statusCode, location: res.headers.location, php: Boolean(res.headers['x-powered-by']), page: data && JSON.parse(data) });
    });
  }).on('error', reject).end(body && JSON.stringify(body));
});
test('company screens', { skip: !WEB_PASSWORD && 'WEB_PASSWORD is not set' }, async () => {
  const cookies = {};
  await web(NEST_URL, 'acme.rootk.test', 'GET', '/login', cookies);
  const signedIn = await web(NEST_URL, 'acme.rootk.test', 'POST', '/login', cookies, { email: 'super@parity.test', password: WEB_PASSWORD });
  assert.equal(signedIn.php, false);
  assert.match(signedIn.location, /acme\.rootk\.test\/dashboard$/);
  const [laravel, nest] = [await web(LARAVEL_URL, 'acme.rootk.test', 'GET', '/roles', cookies), await web(NEST_URL, 'acme.rootk.test', 'GET', '/roles', cookies)];
  assert.equal(laravel.php, true); assert.equal(nest.php, false);
  assert.equal(nest.page.component, 'pages/apps/roles/index');
  assert.ok(nest.page.props.subscription_notice.days_left > 0);
  // Laravel reads the permissions of a role without an order.
  const slugs = (p) => { p.auth.user.permissions.sort(); for (const role of p.roles.data ?? p.roles) role.permissions?.sort((a, b) => a.id - b.id); return p; };
  // Laravel lists the people of every company in the database on this screen; NestJS must not. `other` belongs to the second company.
  const stranger = (p) => p.users.some(({ email }) => email === 'other@parity.test');
  assert.equal(stranger(nest.page.props), false);
  laravel.page.props.users = laravel.page.props.users.filter(({ email }) => email !== 'other@parity.test');
  assert.deepEqual(slugs(nest.page.props), slugs(laravel.page.props));
  // The text of a contract starts with the company's own name.
  const made = await web(NEST_URL, 'acme.rootk.test', 'POST', '/work/boq-contract/1', cookies, {});
  assert.equal(made.php, false);
  const { pathname } = new URL(made.location);
  const [old, text] = [await web(LARAVEL_URL, 'acme.rootk.test', 'GET', pathname, cookies), await web(NEST_URL, 'acme.rootk.test', 'GET', pathname, cookies)];
  assert.equal(old.php, true); assert.equal(text.php, false);
  assert.equal(text.page.props.document.fields.company_name, 'ACME');
  assert.deepEqual(text.page.props.document, old.page.props.document);
  // The same cookies on another host open nothing.
  const elsewhere = await web(NEST_URL, 'localhost', 'GET', '/roles', { ...cookies });
  assert.match(elsewhere.location, /\/login$/);
});
test('screens of closed companies and the platform panel are not those of a company', async () => {
  for (const host of ['closed.rootk.test', 'ended.rootk.test', 'nobody.rootk.test', 'admin.rootk.test']) {
    const [laravel, nest] = [await web(LARAVEL_URL, host, 'GET', '/login', {}), await web(NEST_URL, host, 'GET', '/login', {})];
    assert.equal(nest.php, false, host); assert.equal(nest.status, laravel.status, host);
  }
});
