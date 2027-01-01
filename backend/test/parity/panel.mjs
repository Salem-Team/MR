// The operator's panel and the closed doors. Each side has its own registry, since both write to it. Needs an operator ops@rootk.test with the password of the other tests, and psql on the path.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import dns from 'node:dns';
import { test } from 'node:test';
import { FILES, LARAVEL_DB, NEST_DB, pageOf, pair, same as compare, sql, WEB_PASSWORD } from './visitors.mjs';

/** A version only has to change with the build, and "/" may end an address or not. Laravel answers a browser's own 404 with a small page, and JSON with no words; NestJS shows the system's page and says what is wrong. Laravel sends the page of a closed module without the keys its scripts need. */
const same = (two, method, path, options = {}) => compare(two, method, path, { ...options, tidy: options.tidy ?? (() => {}), allow: (found) => {
  const missing = options.missing && ['html', 'json'].includes(options.mode);
  return found.filter((line) => !(options.closed && /^\.(cache|shell)/.test(line)) && !/^\.body\.version:|^\.location: "BASE\/?" <> "BASE\/?"$/.test(line) && !(missing && /^\.(body|shell|csp|cache|cookies)/.test(line)) && !/^\.cookies\.\d: "remember_platform/.test(line) && !/^\.body: "\s*" <> "\s*"$/.test(line));
} });

const REGISTRIES = [process.env.LARAVEL_REGISTRY, process.env.NEST_REGISTRY];
const PREFIXES = [process.env.LARAVEL_PREFIX, process.env.NEST_PREFIX];
const ADMIN = 'admin.rootk.test';
// fetch refuses a Host header of our own, so these names lead to this machine.
const { lookup } = dns; dns.lookup = (name, options, done) => lookup(name.endsWith('.test') ? '127.0.0.1' : name, options, done);
// Laravel's panel names its version another way than its other screens. NestJS has one for all.
const versions = await Promise.all(pair().map(async (one) => pageOf(await (await fetch(`${one.base.replace('127.0.0.1', ADMIN)}/login`)).text()).version));
const at = (host) => { const both = pair(); for (const one of both) { one.base = one.base.replace('127.0.0.1', host); one.version = versions[host === ADMIN ? both.indexOf(one) : 1]; } return both; };
const both = (query) => REGISTRIES.map((db) => sql(db, query));
const alike = (query, message) => { const [laravel, nest] = both(query); assert.equal(nest, laravel, message); return nest; };
const ROWS = `select slug, name, domain, logo_path is null, primary_color, secondary_color, accent_color, modules, plan, months, starts_at, ends_at, status, owner_name, owner_email from platform_tenants order by id`;
const idOf = (slug) => alike(`select id from platform_tenants where slug = '${slug}'`);
const form = { name: 'شركة جديدة', slug: 'fresh-one', domain: '', primary_color: '#1D6FF2', secondary_color: '#001A5C', accent_color: '#3B82F6', modules: ['finance', 'hr'], plan: 'yearly', months: null, starts_at: '2027-01-01', owner_name: 'مالك الشركة', owner_email: 'owner@fresh.test', owner_password: WEB_PASSWORD };
/** Laravel says 422 without a word. */
const late = async (id, what, body) => { const answers = await Promise.all(ops.map((one) => one.send('POST', `/tenants/${id}/${what}`, { mode: 'json', body }))); assert.deepEqual(answers.map(({ status }) => status), [422, 422]); assert.match(answers[1].body.message, /حالة الشركة تغيّرت/); };
/** Saves the company as it is, so that NestJS shows its new look at once. */
const settle = (two, id) => same(two, 'POST', `/tenants/${id}`, { body: { name: 'بلا لوجو', primary_color: '#112233', secondary_color: '#445566', accent_color: '#778899', modules: ['crm'] } });
const MODES = ['inertia', 'json', 'html'];
// Laravel writes its own paths of files and the time in the logo's address at random.
const loose = { tidy: (body) => { for (const tenant of [body?.props?.tenants, body?.props?.tenant].flat()) if (tenant?.logo_url) tenant.logo_url = 'LOGO'; } };
let ops;

test('the closed doors', async (t) => {
  const places = ['closed', 'ended', 'nobody'];
  for (const place of places) for (const mode of MODES) for (const path of ['/login', '/api/v1/branches', '/', '/dashboard']) await t.test(`${place} ${mode} ${path}`, () => same(at(`${place}.rootk.test`), 'GET', path, { mode }));
  for (const place of places) await t.test(`${place} POST`, () => same(at(`${place}.rootk.test`), 'POST', '/login', { mode: 'json', body: {} }));
  await t.test('a company being prepared', async () => {
    both(`insert into platform_tenants (name, slug, database, primary_color, secondary_color, accent_color, modules, plan, starts_at, status, owner_name, owner_email) values ('قيد التجهيز', 'soon', 'nowhere', '#ffffff', '#eeeeee', '#3B82F6', '["crm"]', 'lifetime', '2027-01-01', 'provisioning', 'x', 'x@x.test')`);
    for (const mode of MODES) await same(at('soon.rootk.test'), 'GET', '/login', { mode });
    both(`delete from platform_tenants where slug = 'soon'`);
  });
});

test('a visitor of the panel', async (t) => {
  for (const mode of ['inertia', 'html', 'json']) for (const path of ['/login', '/', '/tenants', '/settings', '/password', '/tenants/create', '/tenants/1/edit', '/ping', '/dashboard', '/roles', '/nothing/here', '/api/v1/branches']) await t.test(`${mode} ${path}`, () => same(at(ADMIN), 'GET', path, { mode, missing: /dashboard|roles|nothing|api/.test(path) }));
});

test('signing in', async (t) => {
  const two = at(ADMIN); await same(two, 'GET', '/login');
  for (const [name, body] of Object.entries({ empty: {}, 'not an address': { email: 'x', password: 'y' }, 'wrong password': { email: 'ops@rootk.test', password: 'wrong' }, unknown: { email: 'no@rootk.test', password: 'wrong' }, 'of a company': { email: 'super@parity.test', password: WEB_PASSWORD } })) await t.test(name, async () => { await same(two, 'POST', '/login', { body }); await same(two, 'GET', '/login'); });
  ops = two;
  await t.test('right', async () => {
    await same(ops, 'POST', '/login', { body: { email: 'ops@rootk.test', password: WEB_PASSWORD, remember: true } });
    await same(ops, 'GET', '/'); await same(ops, 'GET', '/login');
  });
  await t.test('the password must be changed first', async () => {
    both('update platform_admins set must_change_password = true');
    for (const path of ['/tenants', '/settings', '/password', '/']) await same(ops, 'GET', path);
    both('update platform_admins set must_change_password = false');
  });
  await t.test('remembered', async () => {
    const back = at(ADMIN);
    for (const [i, one] of back.entries()) one.cookies = Object.fromEntries(Object.entries(ops[i].cookies).filter(([name]) => name.startsWith('remember_platform')));
    for (const one of back) assert.equal(Object.keys(one.cookies).length, 1);
    await same(back, 'GET', '/tenants', loose); await same(back, 'GET', '/tenants', loose);
  });
});

test('password', async (t) => {
  const NEW = 'Another-pass-77';
  for (const [name, body] of Object.entries({
    empty: {}, 'wrong one': { current_password: 'x', password: NEW, password_confirmation: NEW }, short: { current_password: WEB_PASSWORD, password: 'a1', password_confirmation: 'a1' }, 'no digit': { current_password: WEB_PASSWORD, password: 'abcdefghijkl', password_confirmation: 'abcdefghijkl' },
    'no letter': { current_password: WEB_PASSWORD, password: '123456789012', password_confirmation: '123456789012' }, 'not repeated': { current_password: WEB_PASSWORD, password: NEW }, same: { current_password: WEB_PASSWORD, password: WEB_PASSWORD, password_confirmation: WEB_PASSWORD },
  })) await t.test(name, async () => { await same(ops, 'PUT', '/password', { body }); await same(ops, 'GET', '/password'); await same(ops, 'PUT', '/password', { mode: 'json', body }); });
  await t.test('changed', async () => {
    await same(ops, 'PUT', '/password', { body: { current_password: WEB_PASSWORD, password: NEW, password_confirmation: NEW } }); await same(ops, 'GET', '/tenants', loose);
    assert.match(both('select password from platform_admins')[1], /^\$2y\$12\$/);
  });
});

test('settings', async (t) => {
  const good = { grace_days: 5, warn_days: 20, notify_tenants: true, support_phone: '+20 100 000-0000', support_email: 'help@rootk.test', expired_message: 'انتهى <b>الوقت</b>', suspended_message: null, default_plan: 'custom', default_months: 7, default_modules: ['work'] };
  const show = () => same(ops, 'GET', '/settings', { tidy: (body) => body?.props?.endDates?.sort((a, b) => (a.name < b.name ? -1 : 1)) }); // Laravel asks for them without an order
  await t.test('before', show);
  for (const [name, change] of Object.entries({
    empty: null, text: { grace_days: 'x', warn_days: 'x', notify_tenants: 'x' }, outside: { grace_days: 61, warn_days: 0, default_months: 121 }, phone: { support_phone: 'abc' }, 'long phone': { support_phone: `+${'1'.repeat(40)}` }, mail: { support_email: 'no' }, long: { expired_message: 'ا'.repeat(301), suspended_message: 'ا'.repeat(301) },
    plan: { default_plan: 'weekly' }, 'no months': { default_months: null }, 'no modules': { default_modules: [] }, 'unknown module': { default_modules: ['crm', 'nope'] }, 'not a list': { default_modules: 'crm' },
  })) await t.test(name, async () => { const body = change ? { ...good, ...change } : {}; await same(ops, 'PUT', '/settings', { body }); await same(ops, 'PUT', '/settings', { mode: 'json', body }); });
  const KEPT = `select key, value::jsonb from platform_settings order by key`;
  for (const body of [good, { ...good, default_plan: 'yearly', default_months: 9, notify_tenants: false, grace_days: '0' }, good]) await t.test(`saved ${body.default_plan}`, async () => { await same(ops, 'PUT', '/settings', { body }); await show(); alike(KEPT); await same(ops, 'GET', '/tenants', loose); });
  await t.test('a closed company shows the new words', async () => { for (const place of ['closed', 'ended']) await same(at(`${place}.rootk.test`), 'GET', '/login', { mode: 'html' }); });
  await t.test('its owner is warned', async () => {
    both(`update platform_tenants set ends_at = current_date + 3 where slug = 'acme'`);
    const owner = at('acme.rootk.test'); await same(owner, 'GET', '/login'); await same(owner, 'POST', '/login', { body: { email: 'super@parity.test', password: WEB_PASSWORD } });
    const { body } = await same(owner, 'GET', '/roles'); assert.equal(body.props.subscription_notice.days_left, 4);
    both(`update platform_tenants set ends_at = null where slug = 'acme'`);
  });
});

test('companies', async (t) => {
  for (const path of ['/tenants', '/tenants/create', '/tenants/1/edit', '/tenants/999/edit', '/tenants/1']) for (const mode of MODES) await t.test(`${mode} ${path}`, () => same(ops, 'GET', path, { mode, missing: /999|1$/.test(path) }));
  await t.test('an id that is no number', async () => assert.equal((await ops[1].send('GET', '/tenants/x/edit')).status, 404)); // Laravel: 500
  for (const [name, change] of Object.entries({
    empty: null, slug: { slug: 'Bad Name' }, reserved: { slug: 'www' }, 'the panel': { slug: 'admin' }, taken: { slug: 'acme' }, 'long slug': { slug: 'a'.repeat(31) }, domain: { domain: 'not a domain' }, 'own domain': { domain: 'x.rootk.test' }, 'long name': { name: 'ا'.repeat(121) },
    colours: { primary_color: 'red', secondary_color: '#12', accent_color: null }, 'no modules': { modules: [] }, 'unknown module': { modules: ['nope'] }, plan: { plan: 'weekly' }, 'no months': { plan: 'custom' }, months: { plan: 'custom', months: 121 }, 'months of a year': { months: 'x' },
    owner: { owner_email: 'x', owner_password: 'short', owner_name: null }, 'long password': { owner_password: 'a'.repeat(73) }, start: { starts_at: 'tomorrowish' },
  })) await t.test(`refused: ${name}`, async () => { const body = change ? { ...form, ...change } : {}; await same(ops, 'POST', '/tenants', { body }); await same(ops, 'POST', '/tenants', { mode: 'json', body }); });
  await t.test('a logo that carries a script', () => same(ops, 'POST', '/tenants', { body: { name: 'x' }, files: { logo: ['x.svg', FILES.svg ?? '<svg xmlns="http://www.w3.org/2000/svg"/>'] } }));
  await t.test('nothing was made', () => alike(ROWS));
});

test('a new company', async (t) => {
  await t.test('asked for', async () => { await same(ops, 'POST', '/tenants', { body: form }); });
  await t.test('made', async () => {
    for (let i = 0; i < 240; i++) { if (both(`select status from platform_tenants where slug = 'fresh-one'`).every((status) => status !== 'provisioning')) break; await new Promise((done) => setTimeout(done, 500)); }
    assert.match(alike(ROWS), /fresh-one.*active/); alike(`select error, owner_password from platform_tenants where slug = 'fresh-one'`); await same(ops, 'GET', '/tenants', loose);
  });
  await t.test('holds the same tables and rows', () => {
    const databases = PREFIXES.map((prefix) => LARAVEL_DB.replace(/[^/]+$/, `${prefix}fresh_one`));
    const schema = (db) => execFileSync('pg_dump', ['--schema-only', '--no-owner', '--no-privileges', '-d', db], { encoding: 'utf8', maxBuffer: 1e9 }).replace(/^\\(un)?restrict.*$/gm, '').replace(/::(text|character varying)(\[\])?|[()]/g, '');
    assert.equal(schema(databases[1]), schema(databases[0]));
    const tables = sql(databases[0], `select tablename from pg_tables where schemaname = 'public' order by 1`).split('\n'); assert.ok(tables.length > 200);
    for (const table of tables) {
      // The owner's code is drawn by chance. Laravel keeps what its own seeders did in the log of changes; each password is hashed with its own salt; the cache is no data.
      if (['audit_logs', 'cache', 'user_sessions', 'user_security_events'].includes(table)) continue;
      const rows = (db) => sql(db, `select (to_jsonb(t) - '{employee_code,created_at,updated_at,assigned_at,email_verified_at,password${table === 'role_permission' ? ',id' : ''}}'::text[])::text from "${table}" t order by 1`);
      assert.equal(rows(databases[1]), rows(databases[0]), table);
    }
    // The next row of every table gets a number that is free.
    for (const table of ['users', 'roles', 'permissions', 'chart_of_accounts', 'user_role']) assert.ok(Number(sql(databases[1], `select nextval(pg_get_serial_sequence('${table}', 'id')) > (select max(id) from ${table})`) === 't' ? 1 : 0), table);
  });
  await t.test('its owner signs in, and only its modules open', async () => {
    const owner = at('fresh-one.rootk.test'); await same(owner, 'GET', '/login'); await same(owner, 'POST', '/login', { body: { email: 'owner@fresh.test', password: WEB_PASSWORD } });
    for (const path of ['/roles', '/hr/departments', '/inventory/items', '/']) for (const mode of ['inertia', 'html']) await same(owner, 'GET', path, { mode, closed: ['/inventory/items', '/'].includes(path) });
  });
  await t.test('a failure is told, and tried again', async () => {
    both(`update platform_tenants set status = 'failed', error = 'كسر' where slug = 'fresh-one'`); const id = idOf('fresh-one');
    await same(ops, 'GET', '/tenants', loose); await late(id, 'status', { status: 'active' }); await same(ops, 'POST', `/tenants/${id}/retry`);
    for (let i = 0; i < 120; i++) { if (both(`select status from platform_tenants where slug = 'fresh-one'`).every((status) => status !== 'provisioning')) break; await new Promise((done) => setTimeout(done, 500)); }
    assert.match(alike(ROWS), /fresh-one.*active/); await late(id, 'retry');
  });
});

test('changing a company', async (t) => {
  const id = idOf('fresh-one'); const edit = { ...form, name: 'اسم آخر', domain: 'https://www.Fresh.test/login', modules: ['ai'] };
  await t.test('saved', async () => { await same(ops, 'POST', `/tenants/${id}`, { body: edit }); alike(ROWS); await same(ops, 'GET', '/tenants', loose); await same(ops, 'GET', `/tenants/${id}/edit`, loose); });
  await t.test('its own domain opens it', async () => { for (const host of ['fresh.test', 'www.fresh.test', 'fresh-one.rootk.test']) await same(at(host), 'GET', '/login', { mode: 'html' }); });
  await t.test('a domain of another', () => same(ops, 'POST', '/tenants/1', { body: { ...edit, name: 'x' } }));
  await t.test('logo', async () => {
    const fields = { name: 'بلوجو', primary_color: '#112233', secondary_color: '#445566', accent_color: '#778899', 'modules[]': 'crm' };
    for (const files of [{ logo: ['x.pdf', FILES.pdf] }, { logo: ['x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'] }, { logo: ['x.png', FILES.png] }, { logo: ['y.jpg', FILES.jpg] }]) await same(ops, 'POST', `/tenants/${id}`, { body: fields, files });
    alike(ROWS); await same(ops, 'GET', '/tenants', loose);
    const logos = both(`select logo_path from platform_tenants where id = ${id}`); assert.match(logos[1], /^tenant-brands\/fresh-one\/\w+\.jpg$/);
    for (const host of [ADMIN, 'fresh-one.rootk.test']) for (const method of ['GET', 'HEAD']) {
      const answers = await Promise.all(at(host).map((one, i) => one.send(method, `/storage/${logos[i]}`, { mode: 'html' }))); assert.equal(answers[1].nest, true);
      for (const key of ['status', 'type', 'body']) assert.deepEqual(answers[1][key], answers[0][key], `${host} ${method} ${key}`); assert.equal(answers[1].status, 200);
    }
    for (const path of ['/storage/nothing.png', '/storage/tenant-brands/..%2f..%2f.env', '/storage/tenant-brands/..%2f..%2f..%2fprivate/x']) for (const host of [ADMIN, 'fresh-one.rootk.test', 'nobody.rootk.test']) { const [laravel, nest] = await Promise.all(at(host).map((one) => one.send('GET', path, { mode: 'html' }))); assert.deepEqual([nest.status, nest.nest], [laravel.status, true], `${host}${path}`); }
  });
  for (const [name, body] of Object.entries({ empty: {}, 'no months': { plan: 'custom' }, 'bad plan': { plan: 'x' }, months: { plan: 'custom', months: 0 } })) await t.test(`renewal refused: ${name}`, async () => { await same(ops, 'POST', `/tenants/${id}/renew`, { body }); await same(ops, 'POST', `/tenants/${id}/renew`, { mode: 'json', body }); });
  for (const ends of ['2027-01-30', '2026-12-31', '2026-12-28', '2026-11-01', '2028-02-28', null]) for (const body of [{ plan: 'monthly' }, { plan: 'custom', months: 13 }, { plan: 'yearly', months: 5 }, { plan: 'lifetime' }]) await t.test(`renewed from ${ends} ${body.plan}`, async () => {
    both(`update platform_tenants set ends_at = ${ends ? `'${ends}'` : 'null'} where id = ${id}`); await same(ops, 'POST', `/tenants/${id}/renew`, { body }); alike(ROWS);
  });
  await t.test('grace and the end', async () => { both(`update platform_tenants set logo_path = null where id = ${id}`); await settle(ops, id); for (const days of [1, 0, -1, -4, -5, -6]) { both(`update platform_tenants set ends_at = current_date + ${days} where id = ${id}`); await same(ops, 'GET', '/tenants', loose); await same(at('fresh-one.rootk.test'), 'GET', '/login', { mode: 'html' }); } });
  for (const status of ['suspended', 'active', 'failed', null]) await t.test(`state ${status}`, async () => { await same(ops, 'POST', `/tenants/${id}/status`, { body: { status } }); alike(ROWS); await same(ops, 'GET', '/tenants', loose); await same(ops, 'POST', `/tenants/${id}/status`, { mode: 'json', body: { status } }); });
  for (const path of ['renew', 'status', 'retry']) await t.test(`${path} of nothing`, () => same(ops, 'POST', `/tenants/999/${path}`, { body: {} }));
});

test('leaving', async () => {
  const visitors = at(ADMIN); for (const [i, one] of visitors.entries()) one.cookies = { ...ops[i].cookies };
  await same(ops, 'POST', '/logout'); await same(ops, 'GET', '/tenants');
  // What a browser still holds from before opens nothing.
  await same(visitors, 'GET', '/tenants');
});
test('ten wrong tries lock the account from any address', async () => {
  // Here only: this Laravel takes every try for one address, whose own limit comes first.
  const [, one] = at(ADMIN); await one.send('GET', '/login');
  const words = async (i) => { await one.send('POST', '/login', { body: { email: 'lock@rootk.test', password: 'wrong' }, headers: { 'X-Forwarded-For': `10.0.0.${i}` } }); return (await one.send('GET', '/login')).body.props.errors.email; };
  for (let i = 0; i < 10; i++) assert.match(await words(i), /غير صحيحة/);
  assert.match(await words(10), /محاولات كثيرة/);
});
test('the company database and the main one stay as they were', () => assert.equal(sql(NEST_DB, 'select count(*) from users'), sql(LARAVEL_DB, 'select count(*) from users')));
