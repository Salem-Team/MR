// The API that apps call with a token. Needs seed-work.sql, and both servers started with API_REFRESH_TOKENS_ENABLED, DEPLOY_INFO_TOKEN, SYNC_* and REVERB_* set.
import assert from 'node:assert/strict';
import { createHmac } from 'node:crypto';
import { part } from './steps.mjs';
import { LARAVEL_DB, NEST_DB, pair, same, signIn, sql, WEB_PASSWORD } from './visitors.mjs';

const secretsOut = (body) => { for (const name of ['accessToken', 'refreshToken', 'login_challenge']) if (typeof body?.[name] === 'string') body[name] = `${name}:${body[name].replace(/^\d+\|/, '').length}`; };
/** An app with its own token on each side. `held` keeps what each side gave. */
const app = (held = [{}, {}]) => {
  const visitors = pair();
  const call = async (t, method, path, { body, headers = {}, tidy = () => {}, with: pick = () => ({}) } = {}) => t.test(`${method} ${path} ${JSON.stringify(body ?? '').slice(0, 70)}`, async () => {
    const kept = [];
    const sides = visitors.map((visitor, i) => ({ base: visitor.base, send: async (m, p, rest) => {
      const answer = await visitor.send(m, p, { ...rest, mode: 'json', body: body || Object.keys(pick(held[i])).length ? { ...body, ...pick(held[i]) } : undefined, headers: { 'X-Requested-With': 'none', ...(held[i].accessToken ? { Authorization: `Bearer ${held[i].accessToken}` } : {}), ...headers } });
      kept[i] = { ...answer.body };
      return answer;
    } }));
    await same(sides, method, path, { tidy: (b) => { secretsOut(b); tidy(b); } });
    kept.forEach((b, i) => { for (const name of ['accessToken', 'refreshToken', 'login_challenge']) if (b[name]) held[i][name] = b[name]; });
  });
  return { call, held, visitors };
};
const sameRows = (t, name, text) => t.test(name, () => assert.equal(sql(NEST_DB, text), sql(LARAVEL_DB, text)));
const enter = async (t, who, path = '/api/v1/auth') => { const one = app(); await one.call(t, 'POST', `${path}/login`, { body: { email: `${who}@parity.test`, password: WEB_PASSWORD } }); assert.ok(one.held[1].accessToken, 'NestJS gave a token'); return one; };
const AUDIT = "select user_id, action, ip_address is not null, user_agent_excerpt is not null, metadata::jsonb - 'user_session_id', risk_level from auth_audit_logs order by id";
const TOKENS = "select tokenable_id, name, length(token), (abilities::jsonb)->>0, round(extract(epoch from expires_at - created_at) / 60) from personal_access_tokens where name = 'auth-token' order by id";

part('entering', async (t) => {
  const one = app();
  for (const body of [{}, { email: 'x', password: 5 }, { email: 'a@b', password: 'y'.repeat(256) }, { email: `${'x'.repeat(250)}@parity.test`, password: 'x' }, { email: ' ADMIN@parity.test ', password: WEB_PASSWORD }, { email: 'gone@parity.test', password: WEB_PASSWORD }]) await one.call(t, 'POST', '/api/auth/login', { body });
  for (const path of ['/api/auth/user', '/api/v1/auth/user', '/api/v1/auth/sessions']) await one.call(t, 'GET', path, { tidy: (b) => b?.sessions?.forEach((s) => { s.last_seen_at = s.expires_at = typeof s.expires_at; }) });
  await sameRows(t, 'tokens', TOKENS);
  for (const who of ['client', 'rolesviewer', 'viewer']) { const other = await enter(t, who); for (const path of ['/api/auth/user', '/api/crm/dashboard', '/api/v1/branches/1']) await other.call(t, 'GET', path, { tidy: (b) => { people(b); if (b?.data?.timestamp) b.data.timestamp = 0; } }); }
  await sameRows(t, 'people', "select id, last_activity_at is null from users order by id"); await sameRows(t, 'what was written down', AUDIT);
  await one.call(t, 'POST', '/api/auth/logout'); await one.call(t, 'GET', '/api/auth/user'); await sameRows(t, 'devices', 'select user_id, device_info, laravel_session_id is null from user_sessions order by id');
});
part('wrong', async (t) => {
  const one = app();
  for (let i = 0; i < 5; i++) await one.call(t, 'POST', '/api/auth/login', { body: { email: i < 3 ? 'viewer@parity.test' : 'nobody@parity.test', password: 'wrong' } });
  for (const email of ['viewer@parity.test', 'worker@parity.test']) await one.call(t, 'POST', '/api/auth/login', { body: { email, password: WEB_PASSWORD }, tidy: (b) => { if (b?.errors?.email) b.errors.email = b.errors.email.map((m) => m.replace(/\d+/, 'N')); } });
  await sameRows(t, 'what was written down', AUDIT);
});
part('lock', async (t) => {
  const one = app();
  for (const db of [LARAVEL_DB, NEST_DB]) sql(db, 'delete from auth_audit_logs');
  for (let i = 0; i < 6; i++) await one.call(t, 'POST', '/api/auth/login', { body: { email: 'lockme@parity.test', password: 'wrong' }, tidy: (b) => { if (b?.errors?.email) b.errors.email = b.errors.email.map((m) => m.replace(/\d+/, 'N')); } });
  await sameRows(t, 'what was written down', AUDIT);
});
part('renewing', async (t) => {
  const one = await enter(t, 'viewer');
  for (const body of [{}, { refresh_token: 'short' }, { refresh_token: 'x'.repeat(513) }, { refresh_token: 'x'.repeat(40) }, { refresh_token: 5 }]) await one.call(t, 'POST', '/api/auth/refresh', { body });
  const first = one.held.map((side) => ({ ...side }));
  await one.call(t, 'POST', '/api/v1/auth/refresh', { with: ({ refreshToken }) => ({ refresh_token: refreshToken }) });
  const old = app(first);
  await old.call(t, 'GET', '/api/auth/user'); await one.call(t, 'GET', '/api/auth/user');
  await sameRows(t, 'renewals', 'select user_id, revoked_at is null, last_used_at is null, round(extract(epoch from expires_at - created_at) / 60) from api_refresh_tokens order by id');
  await old.call(t, 'POST', '/api/auth/refresh', { with: ({ refreshToken }) => ({ refresh_token: refreshToken }) });
  await one.call(t, 'GET', '/api/auth/user'); await one.call(t, 'POST', '/api/auth/refresh', { with: ({ refreshToken }) => ({ refresh_token: refreshToken }) });
  await sameRows(t, 'renewals after', 'select user_id, revoked_at is null from api_refresh_tokens order by id'); await sameRows(t, 'tokens', TOKENS); await sameRows(t, 'what was written down', AUDIT);
});
part('devices', async (t) => {
  const [one, two, other] = [await enter(t, 'viewer'), await enter(t, 'viewer'), await enter(t, 'worker')];
  const ids = (side) => Number(sql([LARAVEL_DB, NEST_DB][side], "select max(id) from user_sessions where user_id = 3 and personal_access_token_id is not null"));
  const id = ids(0); assert.equal(ids(1), id);
  await other.call(t, 'DELETE', `/api/v1/auth/sessions/${id}`); await one.call(t, 'DELETE', `/api/v1/auth/sessions/${id}`); await one.call(t, 'DELETE', `/api/v1/auth/sessions/${id}`);
  await two.call(t, 'GET', '/api/auth/user'); await one.call(t, 'DELETE', `/api/v1/auth/sessions/${id - 1}`, { tidy: (b) => { delete b?.revoked_current; } }); await one.call(t, 'GET', '/api/auth/user');
  await sameRows(t, 'what was written down', AUDIT);
});
part('second', async (t) => {
  const one = app();
  await one.call(t, 'POST', '/api/auth/login', { body: { email: 'twofactor@parity.test', password: WEB_PASSWORD } });
  const challenge = ({ login_challenge }) => ({ login_challenge });
  for (const body of [{}, { login_challenge: 'x' }, { login_challenge: 'x'.repeat(64), code: '1' }]) await one.call(t, 'POST', '/api/auth/two-factor-challenge', { body });
  for (const body of [undefined, { code: '000000' }, { code: 'x'.repeat(33) }, { recovery_code: 'nope' }, { recovery_code: 'aaaaaaaaaa-bbbbbbbbbb' }, { recovery_code: 'aaaaaaaaaa-bbbbbbbbbb' }]) await one.call(t, 'POST', '/api/auth/two-factor-challenge', { body, with: challenge });
  await one.call(t, 'GET', '/api/auth/user');
});
part('joining', async (t) => {
  const one = app();
  const token = 'i'.repeat(64);
  for (const db of [LARAVEL_DB, NEST_DB]) sql(db, `insert into user_invites (email, token_hash, expires_at, tenant_id, created_by, created_at, updated_at) values ('new@parity.test', encode(sha256('${token}'), 'hex'), now() + interval '2 days', 1, 1, now(), now())`);
  const good = { username: 'جديد', email: 'NEW@parity.test', password: 'Strong#Pass1', invite_token: token };
  for (const body of [{}, { ...good, invite_token: 'x'.repeat(40) }, { ...good, email: 'admin@parity.test', password: 'weak', username: '' }, { ...good, email: 'wrong@parity.test' }, good]) await one.call(t, 'POST', '/api/auth/register', { body });
  await one.call(t, 'GET', '/api/auth/user');
  await sameRows(t, 'the account', "select name, email, role, status, tenant_id, left(password, 7), (select string_agg(role_id::text, ',') from user_role where user_id = users.id) from users where email = 'new@parity.test'");
  await sameRows(t, 'the invitation', 'select used_at is null from user_invites order by id');
});
part('servers', async (t) => {
  const anon = app();
  const well = (b) => { for (const name of ['timestamp', 'latency_ms', 'uptime', 'disk', 'status', 'memory_bytes', 'memory_peak_bytes', 'redis', 'queue_driver', 'queue']) if (b && name in b) b[name] = 0; delete b?.checks?.bootstrap_cache_writable; delete b?.checks?.queue_connection; if (b?.checks?.storage_writable) delete b.checks.storage_writable.path; if (b?.checks?.redis) b.checks.redis = 0; };
  const PATHS = ['/api/health/detailed', '/api/health/metrics', '/api/health/system-status', '/api/health/api-health', '/api/crm/statistics', '/api/v1/crm/recent-transactions', '/api/crm/activity-timeline'];
  await anon.call(t, 'GET', '/api/health', { tidy: well }); await anon.call(t, 'GET', '/api/deployment/manifest'); await anon.call(t, 'GET', '/api/deployment/manifest', { headers: { 'X-Deploy-Info-Token': 'parity-deploy' } });
  for (const who of ['super', 'viewer']) { const one = await enter(t, who); for (const path of PATHS) await one.call(t, 'GET', path, { tidy: well }); }
});
part('syncing', async (t) => {
  const one = app();
  const headers = { 'X-Internal-Sync-Token': 'parity-sync-secret-of-more-than-32-letters' };
  const go = (body, h = headers) => one.call(t, 'POST', '/api/internal/sync', { body, headers: h, tidy: (b) => [...(b?.report?.conflicts ?? []), ...Object.values(b?.report?.tables ?? {}).flatMap((table) => table.conflicts)].forEach((c) => { delete c.error; delete c.action; }) });
  const payload = { departments: [{ name: 'قسم جديد', code: 'API-1', evil: 'x' }, { id: 1, name: 'اسم جديد' }, { id: 990, name: 'برقم', updated_at: '2026-01-01 10:00:00' }, 'x'], users: [{ id: 1, name: 'x' }], nothing: [], roles: 'x' };
  await go({ payload }, {}); await go({ payload, dry_run: true }); await go({ payload }); await go({ payload: { departments: [{ id: 990, name: 'أقدم', updated_at: '2020-01-01 10:00:00' }, { id: 1, no: 1 }] } }); await go({ payload: 'x' });
  await sameRows(t, 'departments', 'select * from (select id, name, code from departments order by id) d'); await sameRows(t, 'people', 'select id, name from users order by id');
});
part('channels', async (t) => {
  for (const who of ['viewer', 'super', 'worker', 'client', 'none']) {
    const visitors = await signIn(who);
    for (const channel of ['App.Models.User.3', 'App.Models.User.1', 'dashboard.tenant.1', 'dashboard.tenant.2', 'dashboard.tenant.0', 'calendar.tenant.1', 'project-chat.301', 'project-chat.302', 'project-chat.303', 'project-chat.99999', 'nothing.1'])
      await t.test(`${who} ${channel}`, async () => {
        const answer = await same(visitors, 'POST', '/broadcasting/auth', { body: { socket_id: '12.34', channel_name: `private-${channel}` }, mode: 'json', tidy: (b) => { if (b && !b.auth) b.message = 0; } });
        if (answer.status === 200) assert.equal(answer.body.auth, `parity-key:${createHmac('sha256', 'parity-secret').update(`12.34:private-${channel}`).digest('hex')}`);
      });
  }
});

// The records themselves: /api/v1/{branches,clients,contracts,employees,projects,tasks}. Columns only one side knows of are left out.
const V1 = '/api/v1';
const ids = (db, table, tail = '') => sql(db, `select id from ${table} where tenant_id = 1 ${tail} order by id`).split('\n').map(Number);
const last = (table) => sql(NEST_DB, `select max(id) from ${table}`);
const CLIENT = { name: 'عميل الواجهة', phone: '01000000991', status: 'active', unit_type: 'شقة', unit_location: 'القاهرة', unit_finishing: 'محارة', unit_area: '120' };
const PROJECT = { name: 'مشروع الواجهة', status: 'planning', start_date: '2026-12-01', work_type: 'أ', city: 'القاهرة', site_address: 'شارع', currency: 'EGP', budget: { fees: 0, honorarium: 0 }, custom_fields: { cf_1: 'قيمة' } };
/** Laravel sends a new row without the columns it was not given. */
const onlyShared = (laravel, nest) => {
  if (Array.isArray(laravel) && Array.isArray(nest)) return laravel.forEach((row, i) => onlyShared(row, nest[i]));
  if (!laravel || !nest || typeof laravel !== 'object' || typeof nest !== 'object') return;
  for (const key of Object.keys(nest)) if (!(key in laravel)) delete nest[key];
  for (const key of Object.keys(laravel)) onlyShared(laravel[key], nest[key]);
};
const writing = (one) => async (t, method, path, body) => t.test(`${method} ${path} ${JSON.stringify(body ?? '').slice(0, 90)}`, async () => {
  const answers = [];
  for (const [i, visitor] of one.visitors.entries()) answers.push(await visitor.send(method, path, { mode: 'json', body, headers: { 'X-Requested-With': 'none', Authorization: `Bearer ${one.held[i].accessToken}` } }));
  const [laravel, nest] = answers;
  // Laravel lets all about the other side slip out with its name, and a project's files with a change.
  delete laravel.body?.party_user; delete laravel.body?.attachments; laravel.body?.team_members?.sort((a, b) => a.id - b.id); nest.body?.team_members?.sort((a, b) => a.id - b.id);
  onlyShared(laravel.body, nest.body);
  const tidy = (b) => { if (b && typeof b === 'object') for (const key of ['created_at', 'updated_at', 'contract_number', 'employee_code', 'completed_at', 'created_by', 'progress']) if (key in b) b[key] = ['completed_at', 'created_by', 'progress'].includes(key) ? 'differs by design' : typeof b[key]; return b; };
  assert.deepEqual([nest.status, tidy(nest.body)], [laravel.status, tidy(laravel.body)]);
});
const LISTS = ['', '?page=2&per_page=3', '?per_page=0', '?per_page=x', '?status=nope', '?search=%D8%A7', '?search=a&status=active', `?search=${'x'.repeat(256)}`, '?status='];
/** Laravel shows everyone all about a manager or colleague; here only those who may open employees see more than the name and email. Its tasks come in no order. */
const people = (b) => {
  const less = (one) => { for (const key of Object.keys(one ?? {})) if (!['id', 'name', 'email', 'pivot'].includes(key)) delete one[key]; };
  for (const row of [b, ...(Array.isArray(b?.data) ? b.data : [])]) { for (const key of ['manager', 'project_manager', 'assigned_user']) if (row?.[key]?.email) less(row[key]); row?.team_members?.forEach(less); if (Array.isArray(row?.tasks)) row.tasks.sort((x, y) => x.id - y.id); }
  b?.team_members?.sort((x, y) => x.id - y.id);
};
const reading = (table, where, extra = []) => async (t) => {
  // Laravel's list of employees holds those of every company.
  for (const db of [LARAVEL_DB, NEST_DB]) sql(db, 'update users set deleted_at = now() where tenant_id is distinct from 1 and deleted_at is null');
  for (const who of ['super', 'viewer', 'manager', 'none']) {
    const one = await enter(t, who);
    for (const tail of table === 'branches' ? [] : who === 'super' ? [...LISTS, ...extra] : ['', '?per_page=100']) await one.call(t, 'GET', `${V1}/${table}${tail}`);
    for (const id of [...ids(NEST_DB, where ?? table, "and deleted_at is null").slice(0, who === 'super' ? 12 : 3), ...(who === 'super' ? [999999] : [])]) await one.call(t, 'GET', `${V1}/${table}/${id}`, { tidy: who === 'super' ? (b) => { for (const list of [b?.tasks, b?.team_members]) list?.sort?.((x, y) => x.id - y.id); } : people });
  }
};
part('apiclients', reading('clients', null, ['?branch_id=1', '?branch_id=999', '?status=prospect&branch_id=']));
part('apitasks', reading('tasks', null, ['?project_id=201', '?project_id=99999', '?status=completed&project_id=201']));
part('apiprojects', reading('projects', null, ['?status=completed&per_page=2']));
part('apicontracts', reading('contracts', null, ['?status=draft']));
part('apiemployees', reading('employees', 'users', ['?department_id=1', '?department_id=999']));
part('apibranches', reading('branches'));
part('apiwriting', async (t) => {
  const one = await enter(t, 'super'); const write = writing(one);
  const rows = (name, text) => sameRows(t, name, text);
  // Clients
  for (const body of [{}, { name: 'API', phone: '0100', status: 'nope' }, { ...CLIENT, email: 'api@client.test', notes: 'ملاحظة', website: 'x.com' }, { ...CLIENT, email: 'api@client.test' }]) await write(t, 'POST', `${V1}/clients`, body);
  const client = last('clients');
  for (const body of [{}, { ...CLIENT, name: 'اسم جديد', status: 'inactive' }]) for (const method of ['PUT', 'PATCH']) await write(t, method, `${V1}/clients/${client}`, body);
  await rows('client', `select id, name, phone, status, email, website, notes, branch_id, assigned_to, lead_status_id, sort_order, tenant_id from clients where id = ${client}`);
  await rows('client log', `select action, description from client_activities where client_id = ${client} order by id`);
  await rows('journey', `select stage, user_id, completed_at is null from client_assignments where client_id = ${client} order by id`);
  // Projects
  for (const body of [{}, { name: 'P', status: 'planning', start_date: '2026-12-01', end_date: '2026-11-01' }, { ...PROJECT, client_id: Number(client), project_manager_id: 2, team_members: [14] }]) await write(t, 'POST', `${V1}/projects`, body);
  const project = last('projects');
  for (const body of [{}, { ...PROJECT, name: 'اسم آخر', code: 'API-1', team_members: [3, 14] }]) await write(t, 'PUT', `${V1}/projects/${project}`, body);
  await rows('project', `select id, name, code, status, progress, client_id, branch_id, budget::jsonb, project_manager_id, created_by, tenant_id from projects where id = ${project}`);
  await rows('team', `select user_id from project_user where project_id = ${project} order by user_id`);
  // Tasks
  for (const body of [{}, { name: 'T', project_id: 99999, priority: 'x', status: 'todo' }, { name: 'مهمة الواجهة', project_id: Number(project), priority: 'high', status: 'todo', assigned_to: 14, start_date: '2026-12-01', due_date: '2026-12-05' }]) await write(t, 'POST', `${V1}/tasks`, body);
  const task = last('tasks');
  for (const body of [{}, { name: 'مهمة معدّلة', project_id: Number(project), priority: 'low', status: 'in_progress', due_date: null }]) await write(t, 'PATCH', `${V1}/tasks/${task}`, body);
  await rows('task', `select id, name, project_id, assigned_to, priority, status, start_date, due_date, tenant_id from tasks where id = ${task}`);
  await rows('task log', `select action, field_name, old_value, new_value from task_activities where task_id = ${task} and field_name is distinct from 'completed_at' order by action, field_name`);
  // Contracts
  for (const body of [{}, { subject: 'عقد الواجهة' }, { subject: 'عقد', party_type: 'client', party_id: Number(client), value: 1500.5, execution_type: 'cost_plus', fee_percent: 12, start_date: '2026-12-01', location_type: 'manual', title: 'مكان' }, { subject: 'x', value: -1, type: 'nope', fee_percent: 101 }, { subject: 'x', status: 'active' }, { subject: 'x', location_type: 'branch', location_id: 9999 }]) await write(t, 'POST', `${V1}/contracts`, body);
  const contract = last('contracts');
  for (const body of [{}, { party_type: 'client' }, { party_type: 'employee', party_id: 14 }, { party_type: 'other' }, { party_type: 'other', party_name: 'طرف' }, { subject: 'موضوع', value: 20, terms: 'شروط' }, { party_type: 'template' }, { title: 'مكان جديد' }, { location_type: 'manual' }]) await write(t, 'PUT', `${V1}/contracts/${contract}`, body);
  await rows('contracts', `select id, subject, title, client_id, party_type, party_id, party_name, type, value, currency, status, execution_type, fee_percent, location_type, location_link, created_by, tenant_id from contracts where id >= ${contract} - 1 order by id`);
  // Employees
  for (const body of [{}, { name: 'E', email: 'x', password: 'weak', status: 'no' }, { name: 'موظف الواجهة', email: 'API.Worker@parity.test', password: 'Strong#Pass99', department_id: 101, designation_id: 1, phone: '0122' }, { name: 'E', email: 'api.worker@parity.test', password: 'Strong#Pass99' }]) await write(t, 'POST', `${V1}/employees`, body);
  const employee = last('users');
  for (const body of [{}, { name: '' }, { name: 'اسم', status: 'on_leave', designation_id: null }, { email: 'admin@parity.test' }, { password: 'x' }, { password: 'Other#Pass99' }]) await write(t, 'PATCH', `${V1}/employees/${employee}`, body);
  await rows('employee', `select id, name, email, role, status, department_id, designation_id, phone, length(password), tenant_id, employee_code is null from users where id = ${employee}`);
  await rows('titles', 'select id, employee_count from designations order by id');
  // Away with them, each while something still holds the one before.
  for (const path of [`employees/${employee}`, `contracts/${contract}`, `tasks/${task}`, `projects/${project}`, `clients/${client}`, `clients/${client}`]) await write(t, 'DELETE', `${V1}/${path}`);
  for (const table of ['users', 'contracts', 'tasks', 'projects', 'clients']) await rows(`${table} left`, `select count(*) from ${table} where deleted_at is null`);
});
part('apirefused', async (t) => {
  for (const who of ['viewer', 'worker', 'none']) { const write = writing(await enter(t, who)); for (const [method, path] of [['POST', 'clients'], ['PUT', 'tasks/201'], ['DELETE', 'projects/201'], ['POST', 'employees'], ['DELETE', `contracts/${ids(NEST_DB, 'contracts')[0]}`], ['DELETE', 'clients/201']]) await write(t, method, `${V1}/${path}`, {}); }
});
part('apibetter', async (t) => {
  const one = await enter(t, 'super'); const [laravel, nest] = one.visitors;
  const head = (i, more = {}) => ({ mode: 'json', headers: { 'X-Requested-With': 'none', Authorization: `Bearer ${one.held[i].accessToken}`, ...more } });
  const key = { 'X-Idempotency-Key': 'same-key' }; const body = { ...CLIENT, name: 'مرة واحدة', phone: '01000000992' };
  await t.test('a repeated call adds one client', async () => {
    for (const [i, visitor] of one.visitors.entries()) { const first = await visitor.send('POST', `${V1}/clients`, { ...head(i, key), body }); const second = await visitor.send('POST', `${V1}/clients`, { ...head(i, key), body: { ...body, phone: '01000000993' } }); assert.deepEqual([second.status, second.body.id], [201, first.body.id]); }
    assert.equal(sql(NEST_DB, "select count(*) from clients where name = 'مرة واحدة'"), '1');
  });
  await t.test('a file by its own address', async () => {
    const [project] = ids(NEST_DB, 'projects', 'and deleted_at is null');
    for (const db of [LARAVEL_DB, NEST_DB]) sql(db, `insert into project_attachments (project_id, filename, original_filename, file_path, file_size, mime_type, uploaded_by, disk, created_at, updated_at) values (${project}, 'missing.txt', 'missing.txt', 'project-attachments/missing.txt', 3, 'text/plain', 1, 'local', now(), now())`);
    const id = last('project_attachments');
    const links = [];
    for (const [i, visitor] of one.visitors.entries()) { const answer = await visitor.send('GET', `${V1}/projects/${project}/attachments/${id}/download-url`, head(i)); assert.equal(answer.status, 200); assert.equal(answer.body.expires_in, 300); links.push(new URL(answer.body.url.replace('BASE', visitor.base))); }
    for (const [i, visitor] of [laravel, nest].entries()) {
      const { pathname, search } = links[i];
      assert.equal((await visitor.send('GET', `${pathname}${search}`, { mode: 'html' })).status, 404, 'the signature is right and the file is not on the disk');
      assert.equal((await visitor.send('GET', `${pathname}${search.slice(0, -1)}`, { mode: 'html' })).status, 403);
      assert.equal((await visitor.send('GET', `${pathname}${search.replace(/expires=\d+/, 'expires=99999999999')}`, { mode: 'html' })).status, 403);
    }
  });
});
