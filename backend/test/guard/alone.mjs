// NestJS without Laravel: every page opens, and an address nobody owns is not found. Needs NEST_URL of a server started without LEGACY_URL on a trial database, and WEB_PASSWORD.
import assert from 'node:assert/strict';
import { test } from 'node:test';

process.env.DATABASE_URL ??= 'postgresql://x';
const { routes } = await import(`../../${process.env.DIST ?? 'dist'}/test/routes.js`).then((found) => found.default ?? found);

const { NEST_URL, WEB_PASSWORD, WHO = 'super@parity.test' } = process.env;
const cookies = {};
const send = async (method, path, { body, headers } = {}) => {
  const res = await fetch(NEST_URL + path, { method, redirect: 'manual', body, headers: { Accept: 'text/html', Cookie: Object.entries(cookies).map((pair) => pair.join('=')).join('; '), ...(cookies['MR-XSRF-TOKEN'] && { 'X-XSRF-TOKEN': decodeURIComponent(cookies['MR-XSRF-TOKEN']) }), ...headers } });
  for (const cookie of res.headers.getSetCookie()) { const [, name, value] = /^([^=]+)=([^;]*)/.exec(cookie); cookies[name] = value; }
  return { status: res.status, type: res.headers.get('content-type') ?? '', text: await res.text() };
};
test('sign in', async () => {
  await send('GET', '/login');
  assert.equal((await send('POST', '/login', { body: JSON.stringify({ email: WHO, password: WEB_PASSWORD }), headers: { 'Content-Type': 'application/json' } })).status, 302);
  assert.equal((await send('GET', '/dashboard')).status, 200);
});
test('an address nobody owns', async () => {
  for (const path of ['/nothing/here', '/hr/nothing', '/telescope']) { const { status, text } = await send('GET', path); assert.equal(status, 404, path); assert.match(text, /data-page/); }
  for (const [method, path] of [['GET', '/api/v1/nothing'], ['POST', '/api/nothing'], ['GET', '/api/v1/branches/abc']]) { const { status, type } = await send(method, path, { headers: { Accept: 'application/json' } }); assert.ok([404, 401].includes(status), `${path} ${status}`); assert.match(type, /json/); }
  assert.ok([404, 419, 302, 303].includes((await send('POST', '/nothing', { body: new FormData() })).status));
});
test('every page without an id in its address', async () => {
  const pages = [...new Set(routes().filter(({ method, path, access }) => ['GET', 'ALL'].includes(method) && !access?.startsWith('panel') && !/[:*]/.test(path) && !/logout|export|download/.test(path)).map(({ path }) => path))];
  assert.ok(pages.length > 200, `${pages.length} pages`);
  const broken = [];
  for (let i = 0; i < pages.length; i += 8) await Promise.all(pages.slice(i, i + 8).map(async (path) => { const { status } = await send('GET', path); if (status >= 500) broken.push(`${path} ${status}`); }));
  assert.deepEqual(broken, []);
});
