// Walks the same screens and forms on two identical copies of a database, one behind Laravel and one behind NestJS,
// and compares every answer, then every row they wrote. Rows come from seed.php and seed-web.php.
// Needs: LARAVEL_URL + LARAVEL_DB (the reference), NEST_URL + NEST_DB, LIVE_URL (Laravel on NestJS's database and storage), WEB_PASSWORD.
import assert from 'node:assert/strict';
import { createHmac } from 'node:crypto';
import { test } from 'node:test';
import { betterThanLaravel, idOf, LARAVEL_DB, LIVE_URL, MODES, NEST_DB, NEST_URL, pair, same, signIn, sql, Visitor, WEB_PASSWORD } from './visitors.mjs';

test('visitors', async (t) => {
  const guest = pair();
  await t.test('sign-in page, all parts', async () => { for (const mode of ['html', 'inertia', 'html']) await same(guest, 'GET', '/login?a=1&b=<x>', { mode }); });
  await t.test('old scripts reload', () => same(guest, 'GET', '/login', { headers: { 'X-Inertia-Version': 'old' } }));
  for (const mode of MODES) for (const path of ['/roles', '/register', '/logout', '/two-factor-challenge']) await t.test(`${path} ${mode}`, () => same(pair(), 'GET', path, { mode }));
  for (const mode of MODES) {
    if (mode !== 'html') await t.test(`register closed ${mode}`, async () => { const v = pair(); await same(v, 'GET', '/login'); await same(v, 'POST', '/register', { mode, body: {} }); });
    for (const token of ['bad', '']) await t.test(`wrong token "${token}" ${mode}`, async () => {
      const v = pair(); await same(v, 'GET', '/login');
      await same(v, 'POST', '/login', { mode, body: { email: 'a', password: 'b' }, headers: { 'X-XSRF-TOKEN': token } });
      await same(v, 'GET', '/login');
    });
    for (const body of [{}, { email: 'nobody@parity.test', password: 'x' }, { email: ' ', password: 'x' }, { email: '٠١٠٠٠٠٠٠٠٠١', password: 'x' }, { email: 'worker@parity.test', password: 'wrong' }]) {
      await t.test(`refused ${JSON.stringify(body)} ${mode}`, async () => {
        const v = pair(); await same(v, 'GET', '/login'); await same(v, 'POST', '/login', { mode, body }); await same(v, 'GET', '/login');
      });
    }
  }
  await t.test('lists instead of text', async () => { const v = pair(); await same(v, 'GET', '/login'); await betterThanLaravel(v, ['email', 'password'], 'POST', '/login', { body: { email: ['a'], password: ['x'] } }); });
  await t.test('error bag', async () => {
    const v = pair(); await same(v, 'GET', '/login');
    await same(v, 'POST', '/login', { body: {}, headers: { 'X-Inertia-Error-Bag': 'mine' } }); await same(v, 'GET', '/login', { headers: { 'X-Inertia-Error-Bag': 'mine' } });
  });
  await t.test('robot field', async () => { const v = pair(); await same(v, 'GET', '/login'); await same(v, 'POST', '/login', { body: { email: 'worker@parity.test', password: WEB_PASSWORD, website: 'x' } }); });
  await t.test('returns to the page asked for', async () => {
    const v = pair(); await same(v, 'GET', '/roles?tab=2', { mode: 'html' });
    assert.equal((await same(v, 'POST', '/login', { body: { email: 'ROLESVIEWER@parity.test ', password: WEB_PASSWORD } })).location, 'BASE/roles?tab=2');
    for (const path of ['/login', '/two-factor-challenge', '/register']) await same(v, 'GET', path);
  });
  await t.test('locked after five tries', async () => {
    const v = pair(); await same(v, 'GET', '/login');
    for (let i = 0; i < 5; i++) await same(v, 'POST', '/login', { mode: 'json', body: { email: 'lockme@parity.test', password: 'wrong' } });
    const [a, b] = [await v[0].send('POST', '/login', { mode: 'json', body: { email: 'lockme@parity.test', password: WEB_PASSWORD } }), await v[1].send('POST', '/login', { mode: 'json', body: { email: 'lockme@parity.test', password: WEB_PASSWORD } })];
    const text = (x) => JSON.stringify(x.body).replace(/\d+/g, 'N');
    assert.equal(b.status, 422); assert.equal(text(b), text(a));
    const live = new Visitor(LIVE_URL); await live.send('GET', '/login');
    assert.equal(text(await live.send('POST', '/login', { mode: 'json', body: { email: 'lockme@parity.test', password: WEB_PASSWORD } })), text(a), 'Laravel must see the lock too');
  });
});

test('screens and refusals', async (t) => {
  const people = { super: await signIn('super'), rolesadmin: await signIn('rolesadmin', { remember: true }), rolesviewer: await signIn('rolesviewer'), worker: await signIn('worker') };
  const role = idOf('roles', "slug='access_desk'"); const target = idOf('users', "name='target'");
  const paths = ['/roles', '/roles?q=1', '/roles/create', `/roles/create?clone_from=${role}`, '/roles/create?clone_from=x', '/roles/dashboard', `/roles/${role}`, `/roles/${role}/edit`, '/roles/1', '/roles/999999',
    `/user-access/${target}/edit`, '/user-access/999999/edit', '/permissions?a=1', '/permissions/dashboard', '/permissions/matrix', '/login'];
  for (const [who, both] of Object.entries(people)) for (const path of paths) for (const mode of MODES) {
    // Laravel draws its own page for these; NestJS answers with the same screen inside the app.
    if (mode === 'html' && path.includes('999999')) continue;
    // Laravel tells people without the permission whether a role or user exists. NestJS says "not allowed" either way.
    if (who === 'worker' && path.includes('999999')) {
      await t.test(`${path} ${mode} as ${who}`, async () => assert.equal((await both[1].send('GET', path, { mode })).status, 403));
      continue;
    }
    await t.test(`${path} ${mode} as ${who}`, () => same(both, 'GET', path, { mode }));
  }
  const only = (data, component = 'pages/apps/roles/index') => ({ headers: { 'X-Inertia-Partial-Component': component, 'X-Inertia-Partial-Data': data } });
  for (const data of ['users,flash', 'errors', 'activity', 'auth.user']) await t.test(`partial ${data}`, () => same(people.super, 'GET', '/roles', only(data)));
  await t.test('partial for another screen', () => same(people.super, 'GET', '/roles', only('users', 'x')));
  await t.test('session made by NestJS opens Laravel screens, and back', async () => {
    const live = new Visitor(LIVE_URL); live.cookies = { ...people.super[1].cookies };
    const page = await live.send('GET', '/roles');
    assert.equal(page.nest, false); assert.equal(page.body.props.auth.user.email, 'super@parity.test');
    const other = new Visitor(LIVE_URL); await other.send('GET', '/login'); await other.send('POST', '/login', { body: { email: 'worker@parity.test', password: WEB_PASSWORD, remember: true } });
    const nest = new Visitor(NEST_URL); nest.cookies = { ...other.cookies };
    assert.equal((await nest.send('GET', '/login')).location, 'BASE/hr/attendance');
    const remember = Object.fromEntries(Object.entries(other.cookies).filter(([k]) => k.startsWith('remember_')));
    assert.equal(Object.keys(remember).length, 1);
    nest.cookies = { ...remember }; assert.equal((await nest.send('GET', '/login')).location, 'BASE/hr/attendance', 'Laravel remember cookie');
    live.cookies = Object.fromEntries(Object.entries(people.rolesadmin[1].cookies).filter(([k]) => k.startsWith('remember_')));
    assert.equal((await live.send('GET', '/login')).location, 'BASE/dashboard', 'NestJS remember cookie');
  });
});

test('changes to roles, permissions and access', async (t) => {
  const boss = await signIn('super'); const desk = await signIn('rolesadmin'); const viewer = await signIn('rolesviewer');
  const permissions = ['dashboard.view', 'work.projects.view', 'settings.roles.manage'].map((slug) => idOf('permissions', `slug='${slug}'`));
  const target = idOf('users', "name='target'"); const accountant = idOf('roles', "slug='accountant'"); const admin = idOf('roles', "slug='admin'"); const superRole = idOf('roles', "slug='superadmin'");
  const step = async (both, method, path, body, mode) => {
    await t.test(`${method} ${path} ${JSON.stringify(body)?.slice(0, 90)} ${mode ?? ''}`, async () => {
      const answer = await same(both, method, path, { body, mode });
      if (answer.status < 400 && mode !== 'json') await same(both, 'GET', '/roles', { headers: { 'X-Inertia-Partial-Component': 'pages/apps/roles/index', 'X-Inertia-Partial-Data': 'errors,flash,roles,users' } });
    });
  };
  const form = { name: 'Site Lead', name_ar: 'قائد موقع', slug: 'site_lead', description: ' نص ', is_active: true, permissions };
  const bad = [{}, { ...form, slug: 'admin' }, { ...form, permissions: [permissions[0], 999999] }, { ...form, name: 'a'.repeat(256) }, { ...form, permissions: 'x' }, { ...form, is_active: 'maybe' }, { ...form, name: 5 }];
  await t.test('ids that are not numbers', async () => {
    await betterThanLaravel(boss, ['permissions.0'], 'POST', '/roles', { body: { ...form, permissions: ['x'] } });
    await betterThanLaravel(boss, ['user_id'], 'POST', `/roles/${accountant}/assign-user`, { body: { user_id: 'x' } });
    await betterThanLaravel(boss, ['permission_overrides.0.permission_id'], 'PUT', `/user-access/${target}`, { body: { permission_overrides: [{ permission_id: 'x' }] } });
    await betterThanLaravel(boss, ['role_id'], 'POST', '/permissions/matrix/toggle', { body: { role_id: 'x', permission_id: accountant, granted: true } });
  });
  for (const mode of ['inertia', 'json']) for (const body of bad) await step(boss, 'POST', '/roles', body, mode);
  for (const mode of MODES) { await step(viewer, 'POST', '/roles', form, mode); await step(desk, 'PUT', `/roles/${accountant}`, form, mode); await step(desk, 'DELETE', `/roles/${accountant}`, undefined, mode); }
  await step(boss, 'POST', '/roles', form); const made = idOf('roles', "slug='site_lead'");
  await step(boss, 'PUT', `/roles/${made}`, { ...form, name: 'Site Boss', permissions: permissions.slice(0, 1), is_active: false });
  await step(boss, 'PUT', `/roles/${made}`, { name: 'Site Boss', name_ar: 'قائد', slug: 'site_lead' });
  await step(boss, 'PUT', `/roles/${superRole}`, { name: 'Super Admin', name_ar: 'المدير العام', slug: 'superadmin', permissions: [] });
  await step(boss, 'POST', `/roles/${made}/duplicate`); await step(boss, 'POST', `/roles/${admin}/duplicate`);
  for (const body of [{}, { user_id: 999999 }, { user_id: target }, { user_id: target }]) await step(boss, 'POST', `/roles/${made}/assign-user`, body);
  await step(boss, 'DELETE', `/roles/${made}`); await step(boss, 'DELETE', `/roles/${admin}`);
  await step(desk, 'POST', `/roles/${superRole}/assign-user`, { user_id: target }); await step(desk, 'POST', `/roles/${accountant}/assign-user`, { user_id: target });
  await step(boss, 'POST', `/roles/${made}/remove-user`, { user_id: target }); await step(boss, 'DELETE', `/roles/${made}`); await step(boss, 'DELETE', `/roles/${made}`);
  const employee = idOf('roles', "slug='employee'");
  await step(boss, 'POST', `/roles/${accountant}/remove-user`, { user_id: target }); await step(boss, 'POST', `/roles/${employee}/assign-user`, { user_id: target });
  await step(boss, 'POST', `/roles/${employee}/remove-user`, { user_id: target });

  const [dash, , manage] = permissions; const access = `/user-access/${target}`;
  for (const body of [{ roles: 'x' }, { roles: [999999], permissions: ['', 5], status: 'gone' }, { permission_overrides: [{ permission_id: 999999, granted: 'maybe' }, {}], reset_permissions: 'x' }]) for (const mode of ['json', 'inertia']) await step(boss, 'PUT', access, body, mode);
  for (const body of [{ roles: [accountant] }, { roles: [superRole] }, { permissions: ['settings.roles.manage'] }, { permission_overrides: [{ permission_id: manage, granted: true }] }, { permission_overrides: [{ permission_id: dash, granted: true }], status: 'inactive' }]) await step(desk, 'PUT', access, body, 'json');
  for (const body of [{ roles: [admin, accountant], permissions: ['calendar.view', '!tickets.create'], status: 'active' }, { permission_overrides: [{ permission_id: dash, granted: false }, { permission_id: manage }] }, { reset_permissions: true, roles: [] }, {}]) await step(boss, 'PUT', access, body, 'json');
  await step(viewer, 'PUT', access, {}, 'json');

  const permission = { name: 'Fly', slug: 'zz.fly', module: 'zz' };
  for (const body of [{}, { ...permission, slug: 'dashboard.view' }]) await step(boss, 'POST', '/permissions', body, 'json');
  await step(desk, 'POST', '/permissions', permission); await step(boss, 'POST', '/permissions', permission); const fly = idOf('permissions', "slug='zz.fly'");
  await step(boss, 'PUT', `/permissions/${fly}`, { ...permission, name_ar: 'طيران', is_active: false });
  for (const body of [{}, { role_id: 999998, permission_id: 999999, granted: 'z' }, { role_id: superRole, permission_id: fly, granted: true }, { role_id: accountant, permission_id: fly, granted: true }, { role_id: accountant, permission_id: fly, granted: 0 }]) await step(boss, 'POST', '/permissions/matrix/toggle', body, 'json');
  await step(boss, 'DELETE', `/permissions/${fly}`); await step(boss, 'DELETE', `/permissions/${fly}`);

  await t.test('sign out', async () => {
    await same(boss, 'POST', '/logout', { headers: { 'X-XSRF-TOKEN': 'expired' } }); await same(boss, 'GET', '/roles'); await same(boss, 'POST', '/logout');
  });
  await t.test('an account closed meanwhile is signed out', async () => {
    for (const mode of MODES) {
      const worker = await signIn('worker');
      for (const db of [LARAVEL_DB, NEST_DB]) sql(db, "update users set status='inactive' where name='worker'");
      // Laravel keeps the account in its cache for a while.
      const [laravel, nest] = worker;
      await new Promise((done) => setTimeout(done, Number(process.env.USER_CACHE_MS ?? 0)));
      const [a, b] = [await laravel.send('GET', '/roles', { mode }), await nest.send('GET', '/roles', { mode })];
      for (const db of [LARAVEL_DB, NEST_DB]) sql(db, "update users set status='active' where name='worker'");
      assert.deepEqual([b.status, b.location, b.reload, b.body], [a.status, a.location, a.reload, a.body]);
      assert.equal((await nest.send('GET', '/login')).status, 200);
    }
  });
});

const base32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
const totp = (secret, step) => {
  const key = Buffer.from([...secret].map((c) => base32.indexOf(c).toString(2).padStart(5, '0')).join('').match(/.{8}/g).map((b) => parseInt(b, 2)));
  const counter = Buffer.alloc(8); counter.writeBigUInt64BE(BigInt(step));
  const hash = createHmac('sha1', key).update(counter).digest(); const at = hash[19] & 15;
  return String((hash.readUInt32BE(at) & 0x7fffffff) % 1e6).padStart(6, '0');
};
test('addresses that programs ask for', async (t) => {
  for (const path of ['/branding/manifest.webmanifest', '/frontend-test', '/sanctum/csrf-cookie']) await t.test(path, () => same(pair(), 'GET', path, { mode: 'html', allow: (found) => found.filter((line) => !line.startsWith('.cache')) }));
  await t.test('/up', async () => { const [, nest] = pair(); const answer = await nest.send('GET', '/up', { mode: 'html' }); assert.equal(answer.status, 200); assert.ok(answer.nest); });
  // A question without an answer's body, as monitors ask it.
  for (const path of ['/login', '/up', '/roles', '/']) await t.test(`HEAD ${path}`, async () => {
    const [laravel, nest] = await Promise.all(pair().map((one) => one.send('HEAD', path, { mode: 'html' })));
    assert.equal(nest.status, laravel.status); assert.equal(nest.location, laravel.location); assert.ok(nest.nest);
  });
});
test('safer on purpose: two-step verification is asked for on the website', async () => {
  const [laravel, nest] = pair();
  const first = { body: { email: 'twofactor@parity.test', password: WEB_PASSWORD } };
  for (const v of [laravel, nest]) await v.send('GET', '/login');
  assert.equal((await laravel.send('POST', '/login', first)).location, 'BASE/dashboard', 'Laravel skips the second step: remove this test once it is fixed there');
  const ask = async (v, body, mode = 'inertia') => { await v.send('POST', '/login', first); return v.send('POST', '/two-factor-challenge', { mode, body }); };
  assert.equal((await nest.send('POST', '/login', first)).location, 'BASE/two-factor-challenge');
  assert.equal((await nest.send('GET', '/roles')).status, 401);
  assert.equal((await nest.send('GET', '/two-factor-challenge')).body.component, 'Auth/TwoFactorChallenge');
  for (const body of [{ code: '000000' }]) assert.equal((await ask(nest, body, 'json')).status, 422);
  const code = totp('JBSWY3DPEHPK3PXP', Math.floor(Date.now() / 30_000));
  assert.equal((await nest.send('POST', '/two-factor-challenge', { body: { code } })).location, 'BASE/roles', 'back to the page asked for');
  assert.equal((await nest.send('GET', '/login')).location, 'BASE/dashboard');
  const thief = new Visitor(NEST_URL); await thief.send('GET', '/login');
  assert.equal((await ask(thief, { code }, 'json')).status, 422, 'a code works once');
  assert.equal((await ask(thief, { recovery_code: 'aaaaaaaaaa-bbbbbbbbbb' }, 'json')).status, 204);
  assert.equal(sql(NEST_DB, "select action,new_values::jsonb->>'status' from audit_logs where model_type='web_request' and new_values::jsonb->>'route' is not null").split('\n').length, 2);
  const again = new Visitor(NEST_URL); await again.send('GET', '/login');
  assert.equal((await ask(again, { recovery_code: 'aaaaaaaaaa-bbbbbbbbbb' }, 'json')).status, 422, 'a recovery code works once');
  assert.equal((await ask(again, { code: '000000' }, 'json')).status, 429, 'five tries a minute');
});

test('both wrote the same rows', () => {
  const rows = {
    roles: "select id,name,name_ar,regexp_replace(slug,'-copy-.*','-copy'),description,description_ar,is_system,is_active,deleted_at is null from roles order by id",
    permissions: 'select id,name,name_ar,slug,module,description,is_active,deleted_at is null from permissions order by id',
    role_permission: 'select role_id,permission_id from role_permission order by 1,2',
    user_role: 'select user_id,role_id,assigned_by,assigned_at is null from user_role order by 1,2',
    overrides: 'select user_id,permission_id,granted from user_permission_overrides order by 1,2',
    users: "select id,role,status,permissions,designation_id from users order by id",
    designations: 'select id,name,name_ar,level,role_id,tenant_id,employee_count,is_active,deleted_at is null from designations order by id',
    audit: "select model_type,case when model_type='user' or action in ('login','logout','login_failed') then model_id end,action,user_id,user_name,old_values::jsonb - 'slug' - 'path',new_values::jsonb - 'slug',description,count(*) from audit_logs where coalesce(new_values->>'email','') <> 'twofactor@parity.test' and model_type<>'web_request' and action not in ('login','logout','access_updated') group by 1,2,3,4,5,6,7,8 order by 1,2,3,4,8,6::text,7::text",
    sign_ins: "select distinct model_type,model_id,action,user_id,case when action='logout' then user_name end,old_values::jsonb,new_values::jsonb,description,ip_address from audit_logs where (action in ('login','logout','login_failed') or model_type='web_request') and coalesce(user_id,0)<>(select id from users where name='twofactor') order by 3,4,7",
    events: "select distinct user_id,event_type,ip_address,device_label,meta::jsonb,session_id is null from user_security_events where user_id is distinct from (select id from users where name='twofactor') order by 1,2,5,6",
    locks: "select action,ip_address,metadata::jsonb from auth_audit_logs order by id",
    devices: "select distinct user_id,device_info,ip_address,user_agent,expires_at-last_seen_at from user_sessions where user_id<>(select id from users where name='twofactor') order by 1",
  };
  for (const [name, text] of Object.entries(rows)) assert.deepEqual(sql(NEST_DB, text).split('\n').sort(), sql(LARAVEL_DB, text).split('\n').sort(), name);
});
