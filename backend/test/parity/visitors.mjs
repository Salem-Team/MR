// Two browsers, one on Laravel and one on NestJS, that send the same request and compare the answers. Used by web.mjs and hr.mjs.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { read, utils } from 'xlsx';

export const { LARAVEL_URL, NEST_URL, LIVE_URL, LARAVEL_DB, NEST_DB, WEB_PASSWORD } = process.env;
for (const name of ['LARAVEL_URL', 'NEST_URL', 'LIVE_URL', 'LARAVEL_DB', 'NEST_DB', 'WEB_PASSWORD']) if (!process.env[name]) throw new Error(`${name} is required`);

export const sql = (db, text) => execFileSync('psql', [db, '-At', '-v', 'ON_ERROR_STOP=1', '-c', text], { encoding: 'utf8' }).trim();
export const idOf = (table, where) => {
  const [a, b] = [LARAVEL_DB, NEST_DB].map((db) => sql(db, `select id from ${table} where ${where}`));
  assert.equal(b, a, `${table} differ before the test`); assert.ok(a, `${table} where ${where}: no such row`);
  return Number(a);
};
export const pageOf = (html) => JSON.parse(/data-page="([^"]*)"/.exec(html)[1].replace(/&(amp|lt|gt|quot|#0?39);/g, (_, n) => ({ amp: '&', lt: '<', gt: '>', quot: '"' })[n] ?? "'"));
export const version = pageOf(await (await fetch(`${LARAVEL_URL}/login`)).text()).version;

/** A form with files, as browsers send it: { 'rows[0][receipt]': ['name.pdf', bytes] }. */
const form = (body, files) => {
  const data = new FormData();
  for (const [name, value] of Object.entries(body ?? {})) data.append(name, value === null ? '' : String(value));
  for (const [field, sent] of Object.entries(files)) for (const [name, bytes] of Array.isArray(sent[0]) ? sent : [sent]) data.append(field, new Blob([bytes]), name);
  return data;
};
/** The smallest bytes that PHP's fileinfo tells apart. */
export const FILES = {
  pdf: '%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF', png: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64'),
  jpg: Buffer.from('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=', 'base64'), text: 'just words\n', html: '<!DOCTYPE html><html><script>alert(1)</script></html>', empty: '',
};

/** A browser with its own cookies. */
export class Visitor {
  constructor(base) { this.base = base; this.cookies = {}; }
  async send(method, path, { body, files, mode = 'inertia', headers = {} } = {}) {
    const send = {
      ...(mode === 'inertia' ? { 'X-Inertia': 'true', 'X-Requested-With': 'XMLHttpRequest', 'X-Inertia-Version': this.version ?? version, Accept: 'text/html, application/xhtml+xml' } : {}),
      ...(mode === 'json' ? { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } : {}),
      ...(mode === 'html' ? { Accept: 'text/html' } : {}),
      Cookie: Object.entries(this.cookies).map((c) => c.join('=')).join('; '), Referer: `${this.base}/roles`,
      ...(this.cookies['MR-XSRF-TOKEN'] ? { 'X-XSRF-TOKEN': decodeURIComponent(this.cookies['MR-XSRF-TOKEN']) } : {}),
      ...(body === undefined || files ? {} : { 'Content-Type': 'application/json' }), ...headers,
    };
    const res = await fetch(this.base + path, { method, headers: send, body: files ? form(body, files) : body === undefined ? undefined : JSON.stringify(body), redirect: 'manual' });
    const set = res.headers.getSetCookie();
    for (const cookie of set) {
      const [, name, value] = /^([^=]+)=([^;]*)/.exec(cookie);
      if (/max-age=0/i.test(cookie)) delete this.cookies[name]; else this.cookies[name] = value;
    }
    const bytes = Buffer.from(await res.arrayBuffer());
    const type = res.headers.get('content-type') ?? ''; const sheet = type.includes('spreadsheetml'); const pdf = type.includes('/pdf');
    const text = sheet || pdf ? '' : bytes.toString('utf8');
    const isPage = type.startsWith('text/html') && text.includes('<div id="app" data-page=');
    const get = (name) => res.headers.get(name)?.replaceAll(this.base, 'BASE') ?? null;
    const location = get('location');
    return {
      status: res.status, location: location?.startsWith('/') ? `BASE${location}` : location, reload: get('x-inertia-location'), type: res.status === 204 ? null : type.toLowerCase(), vary: get('vary'), cache: get('cache-control')?.split(', ').sort().join(', '),
      csp: get('content-security-policy')?.replace(/ 'nonce-[^']*'/g, isPage ? ' NONCE' : '').split(';').map((part) => part.trim()).sort().join('; '), frame: get('x-frame-options'), retry: get('retry-after'),
      cookies: set.map((c) => c.replace(/=[^;]*/, '').replace(/expires=[^;]*;? ?/i, '').replace('=28799', '=28800').toLowerCase()).sort(),
      file: res.headers.get('content-disposition') && decodeURIComponent(/filename\*=utf-8''([^;]*)/i.exec(res.headers.get('content-disposition'))?.[1] ?? /filename="?([^";]*)/.exec(res.headers.get('content-disposition'))?.[1] ?? '').replace(/\d/g, '0'),
      body: sheet ? sheetsOf(bytes) : pdf ? bytes.subarray(0, 5).toString() : clean(type.includes('json') && text ? JSON.parse(text) : isPage ? pageOf(text) : res.status >= 300 && res.status < 400 ? null : text.replace(/<style>[\s\S]*?<\/style>|<!-- Actions -->/g, '').replace(/>\s+</g, '><'), this.base),
      shell: isPage ? text.replace(/data-page="[^"]*"/, '').replace(/nonce="[^"]*"|var n = "[^"]*"|data-built-at="[^"]*"|"port":(?:\d+|null)/g, '').replace(/"platform\.[^"]*":\{(?:[^{}]|\{[^{}]*\})*\},/g, '').replace(/>\s+</g, '><').replaceAll(this.base.replaceAll('/', '\\/'), 'BASE').replace(/(csrf-token" content=")[^"]*/, '$1').replaceAll(this.base, 'BASE').split('\n').map((line) => line.trim()).filter(Boolean) : null,
      nest: !res.headers.get('x-powered-by')?.includes('PHP'),
    };
  }
}
/** What an Excel file says, not how it is packed. */
export const sheetsOf = (bytes) => { const book = read(bytes, { cellStyles: true }); return { rtl: book.Workbook?.Views?.[0]?.RTL ?? null, sheets: Object.fromEntries(book.SheetNames.map((name) => [name, utils.sheet_to_json(book.Sheets[name], { header: 1, raw: true, defval: null })])) }; };
/** Hides what two separate runs can never share: tokens, addresses, and the clock. */
function clean(value, base, key = '') {
  if (Array.isArray(value)) {
    const items = value.map((v) => clean(v, base));
    // Laravel asks for these without an order, so the database returns them in any.
    if (/permissions$/.test(key) && typeof items[0] === 'string') return items.sort();
    return (key === 'roles' && items[0]?.pivot) || (key === 'permissions' && items[0]?.slug) ? items.sort((a, b) => a.id - b.id) : items;
  }
  if (value && typeof value === 'object') return Object.fromEntries(Object.entries(value).map(([k, v]) => [k, clean(v, base, k)]).sort(([a], [b]) => (a < b ? -1 : 1)));
  if (key === 'csrf_token') return typeof value;
  if (['duration_seconds', 'total_worked_seconds'].includes(key)) return value;
  if (typeof value !== 'string') return value;
  const text = value.replaceAll(base, 'BASE').replaceAll(base.replaceAll('/', '\\/'), 'BASE');
  if (['created_at', 'updated_at', 'assigned_at', 'time_ago'].includes(key)) return text.replace(/\d/g, '0').replace(/0+/g, '0').replace(/منذ (0 )?(ثانية|ثانيتين|ثواني)/, 'منذ ثواني');
  return text.replace(/-copy-[a-z0-9]{5}/i, '-copy-X');
}

export const pair = () => [new Visitor(LARAVEL_URL), new Visitor(NEST_URL)];
/** Every place where two answers differ, as "path: NestJS <> Laravel". */
export function differences(actual, expected, path = '') {
  if (actual && expected && typeof actual === 'object' && typeof expected === 'object') {
    return [...new Set([...Object.keys(actual), ...Object.keys(expected)])].flatMap((key) => differences(actual[key], expected[key], `${path}.${key}`));
  }
  return actual === expected ? [] : [`${path}: ${JSON.stringify(actual)?.slice(0, Number(process.env.WIDE ?? 160))} <> ${JSON.stringify(expected)?.slice(0, Number(process.env.WIDE ?? 160))}`];
}
/** The roles screen of NestJS lists the people of one company. Laravel's also lists those of the others in the same database. */
function ownPeople(actual, expected) {
  const [ours, all] = [actual, expected].map((body) => body?.props?.users);
  if (!Array.isArray(ours) || ours[0]?.direct_permissions_count === undefined || !Array.isArray(all)) return;
  const shown = new Set(ours.map(({ id }) => id));
  const extra = all.filter(({ id }) => !shown.has(id));
  if (!extra.length) return;
  const tenants = new Map(sql(NEST_DB, 'select id,tenant_id from users').split('\n').map((row) => row.split('|')).map(([id, tenant]) => [+id, tenant]));
  const here = new Set(ours.map(({ id }) => tenants.get(id)));
  expected.props.users = all.filter(({ id }) => shown.has(id) || here.has(tenants.get(id)));
}
const named = (row) => JSON.stringify(row?.id ?? row?.project_id ?? row?.status ?? row) ?? '';
const unordered = (value) => (Array.isArray(value) ? value.map(unordered).sort((a, b) => (named(a) < named(b) ? -1 : 1)) : value && typeof value === 'object' ? Object.fromEntries(Object.keys(value).sort().map((key) => [key, unordered(value[key])])) : value);
export async function same([laravel, nest], method, path, { allow = (found) => found, tidy = () => {}, headers, ...rest } = {}) {
  const request = [method, path];
  // Headers that name the visitor's own address are given as a function.
  const send = (visitor) => visitor.send(method, path, { ...rest, headers: typeof headers === 'function' ? headers(visitor) : headers });
  const [expected, actual] = await Promise.all([send(laravel), send(nest)]);
  assert.ok(actual.nest, `NestJS must answer ${request[0]} ${request[1]} itself`);
  // Laravel refuses some requests before it adds its protection headers or renews the form token. NestJS always sends them.
  for (const name of ['csp', 'frame', 'vary']) if (!expected[name]) expected[name] = actual[name];
  const renewed = actual.cookies.find((c) => c.startsWith('mr-xsrf-token')); if (renewed && !expected.cookies.includes(renewed)) expected.cookies = [...expected.cookies, renewed].sort();
  // Laravel's 401 and 404 screens carry an empty version, which makes the browser reload once for nothing.
  if (expected.body?.version === '') expected.body.version = version;
  ownPeople(actual.body, expected.body);
  tidy(expected.body); tidy(actual.body);
  let found = allow(differences({ ...actual, nest: 0 }, { ...expected, nest: 0 }));
  // LOOSE=1 lets lists through that hold the same rows in another order, and names them: many of Laravel's lists ask for no order, or for one with ties, and get what PostgreSQL's plan of the day gives.
  if (found.length && process.env.LOOSE) {
    const [place] = found[0].split(':');
    found = allow(differences(unordered({ ...actual, nest: 0 }), unordered({ ...expected, nest: 0 })));
    if (!found.length) console.log(`ORDER ${method} ${path} ${place}`);
  }
  assert.equal(found.length, 0, `\n${found.slice(0, 14).join('\n')}`);
  return actual;
}
/** Laravel breaks on this input (500, or its sign-in page again). NestJS must name the wrong fields instead. */
export async function betterThanLaravel([laravel, nest], fields, method, path, { body, mode = 'json' } = {}) {
  await laravel.send(method, path, { body, mode });
  const answer = await nest.send(method, path, { body, mode });
  assert.equal(answer.status, 422); assert.deepEqual(Object.keys(answer.body.errors).sort(), [...fields].sort());
}
export const signIn = async (who, extra = {}) => {
  const both = pair();
  await same(both, 'GET', '/login');
  await same(both, 'POST', '/login', { body: { email: `${who}@parity.test`, password: WEB_PASSWORD, ...extra } });
  return both;
};
export const MODES = ['inertia', 'json', 'html'];
