// Tickets, indicators and notifications: every screen as each kind of user, every change, and the rows it left. Needs seed-desk.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { NOTIFICATIONS, part, sameRows, visits } from './steps.mjs';
import { NEST_DB, pair, sql } from './visitors.mjs';

// Laravel offers the people of every company to choose from.
const ours = new Set(sql(NEST_DB, 'select id from users where tenant_id=1').split('\n').map(Number));
const theirs = new Set(sql(NEST_DB, 'select id from users where tenant_id=2').split('\n').map(Number));
const tidyFor = (who) => (body) => { const props = body?.props; for (const name of ['measurements', 'kpiTasks']) if (Array.isArray(props?.[name])) props[name].sort((a, b) => a.id - b.id);
  if (Array.isArray(props?.agents)) props.agents = props.agents.filter(({ id }) => (who === 'other' ? theirs : ours).has(id)); };
const { people, enter, view: seen, step } = visits({ tidy: tidyFor, other: [/^\.body\.props\.adaptive_ux\.suggestions/, /^\.body\.notifications\.\d+\.id/], hidden: [/^\.body\.props\.tasks\.\d+\.(assigned_user|code|is_overdue|overdue_days)/] });
const view = (t, who, path, mode = 'inertia') => seen(t, who, path, mode, tidyFor(who));
test('sign in', async () => { await enter('desk', 'asker', 'helper', 'outsider', 'super', 'other', 'worker'); people.guest = pair(); });
const at = (t, home) => (who, method, path, body, look = home) => step(t, who, method, path, body, { referer: home, look });
const EVERYONE = ['desk', 'asker', 'helper', 'outsider', 'super', 'other', 'worker'];

part('tickets', async (t) => {
  for (const who of EVERYONE) for (const path of ['', '/create', '/501', '/503', '/505', '/507', '/501/edit']) if (who !== 'worker' || path !== '/507') await view(t, who, `/tickets${path}`);
  for (const path of ['?search=طابعة', '?search=TKT202601010004', '?search=asker', '?search=%25', '?status=open', '?priority=high&status=all', '?type=bug', '?type=all', '?assigned_to=303', '?date_from=2020-01-01&date_to=2099-01-01', '?date_from=2099-01-01', '?date_to=2020-01-01', '?page=2&per_page=2', '?page=99', '?status=x', '/502', '/504', '/506', '/509', '/510', '/99999', '/506/edit']) await view(t, 'desk', `/tickets${path}`);
  for (const mode of ['html', 'json']) for (const who of ['desk', 'worker', 'guest']) await view(t, who, '/tickets', mode);
});
part('file', async (t) => {
  for (const who of EVERYONE) for (const path of ['', '?status=open', '?priority=high&type=all']) await view(t, who, `/tickets/export${path}`, 'html');
  for (const path of ['?search=طابعة', '?assigned_to=303', '?type=bug', '?date_from=2099-01-01', '?date_to=2099-01-01', '?format=csv']) for (const mode of ['html', 'inertia']) await step(t, 'desk', 'GET', `/tickets/export${path}`, undefined, { mode, referer: '/tickets', look: '/tickets' });
});
part('ticketing', async (t) => {
  const go = at(t, '/tickets');
  const good = { subject: ' باب ', description: 'مكسور', priority: 'high', type: 'support', category: '', assigned_to: 303, client_id: 201 };
  for (const who of ['helper', 'worker', 'desk', 'asker']) await go(who, 'POST', '/tickets', good, who === 'desk' ? '/tickets/5001' : '/tickets');
  const long = 'ا'.repeat(65_536);
  for (const body of [{}, { ...good, subject: 'ا'.repeat(256), priority: 'x', type: 'x', category: 'ا'.repeat(101) }, { ...good, description: long }, { ...good, subject: 5, description: 5, category: 5 }, { ...good, assigned_to: 99999, client_id: 99999 }]) await go('desk', 'POST', '/tickets', body);
  await go('desk', 'POST', '/tickets', { subject: 'أقل بيانات', description: 'x', priority: 'low' });
  const change = (who, id, method, tail, body) => at(t, `/tickets/${id}`)(who, method, `/tickets/${id}${tail}`, body);
  const edit = { ...good, status: 'pending', resolution_notes: 'ملاحظة' };
  for (const [who, id] of [['helper', 501], ['asker', 501], ['desk', 507], ['desk', 510], ['desk', 99999]]) await change(who, id, 'PUT', '', edit);
  for (const body of [{}, { ...edit, status: 'x', resolution_notes: long }, { ...edit, type: null, assigned_to: null, client_id: null, resolution_notes: null }, { subject: 'x', description: 'y', status: 'open', priority: 'low' }]) await change('desk', 501, 'PUT', '', body);
  for (const [id, body] of [[501, {}], [501, { status: 'x', resolution_notes: 5 }], [501, { status: 'resolved', resolution_notes: 'تم' }], [501, { status: 'open' }], [501, { status: 'closed' }], [501, { status: 'pending' }], [501, { status: 'open' }], [507, { status: 'open' }]]) await change('desk', id, 'PATCH', '/status', body);
  await change('outsider', 505, 'PATCH', '/status', { status: 'closed' });
  for (const body of [{ assigned_to: 302 }, { assigned_to: 304 }, { assigned_to: 99999 }, { assigned_to: null }, { assigned_to: 1 }]) await change('desk', 502, 'PATCH', '/assign', body);
  for (const [who, id, body] of [['desk', 501, {}], ['desk', 501, { message: long }], ['desk', 501, { message: 'x', is_internal: 'x' }], ['desk', 501, { message: ' رد داخلي ', is_internal: true }], ['asker', 509, { message: 'لسه موجودة' }], ['desk', 503, { message: 'أنا الطالب', is_internal: '0' }], ['helper', 501, { message: 'x' }], ['asker', 507, { message: 'x' }]]) await change(who, id, 'POST', '/reply', body);
  for (const [who, id] of [['asker', 508], ['desk', 508], ['desk', 507], ['desk', 510]]) await go(who, 'DELETE', `/tickets/${id}`);
});
part('kpis', async (t) => {
  for (const who of EVERYONE) for (const path of ['', '/create', '/514', '/507', '/516', '/514/edit', '/514/report']) if (who !== 'worker' || path !== '/516') await view(t, who, `/kpis${path}`);
  const ids = [501, 502, 503, 504, 505, 506, 508, 509, 510, 511, 512, 513, 515, 517, 518, 519, 99999];
  for (const id of ids) await view(t, 'desk', `/kpis/${id}`);
  for (const path of ['/501/edit', '/518/edit', '/501/report', '/507/report', '/513/report?end_date=2026-12-31&start_date=2026-06-01', '/514/report?end_date=2026-05-01&start_date=2026-04-01', '/514/report?end_date=2020-02-01&start_date=2020-01-01']) await view(t, 'desk', `/kpis${path}`);
  for (const query of ['search=مهام', 'search=الهندسة', 'search=%25', 'department_id=101', 'project_id=401', 'calculation_type=manual', 'is_active=0', 'is_active=1', 'direction=asc&sort=name', 'sort=target_value', 'sort=x', 'page=2&per_page=5', 'page=9', 'context_end=2026-11-30&context_start=2026-11-01&per_page=100', 'context_end=2026-12-31&context_start=2026-01-01&per_page=100', 'context_start=2026-01-01', 'context_end=2026-01-01', 'context_end=2026-01-01&context_start=2026-02-01', 'context_end=y&context_start=x']) await view(t, 'desk', `/kpis?${query}`);
  for (const mode of ['html', 'json']) for (const who of ['desk', 'worker', 'guest']) await view(t, who, '/kpis', mode);
});
part('indicators', async (t) => {
  const go = at(t, '/kpis?per_page=100');
  const rule = { type: 'task_count', performance_direction: 'higher_is_better', project_id: 401, metric: 'performance_score', count_incomplete_as_present: true, status_filter: ['todo', 'completed'], other: 'x' };
  const period = { name: 'يناير', period_type: 'month', start_date: '2026-01-01', end_date: '2026-01-31', target_value: 5 };
  const good = { name: ' مؤشر ', description: '', department_id: 101, calculation_type: 'dynamic', calculation_rule: rule, target_value: 12.345, unit: 'number', is_active: true, periods: [period, { ...period, name: 'فبراير', period_type: null, start_date: '2026-02-01', end_date: '2026-02-28', target_value: null }] };
  for (const who of ['asker', 'worker', 'desk']) await go(who, 'POST', '/kpis', good, who === 'desk' ? '/kpis/5001' : undefined);
  await go('other', 'POST', '/kpis', { ...good, department_id: 104, calculation_type: 'manual', periods: [] });
  const bad = [{}, { ...good, calculation_type: 'x' }, { ...good, calculation_rule: null }, { ...good, calculation_rule: 'x' }, { ...good, calculation_rule: { ...rule, type: 'x', project_id: 99999, performance_direction: 'x', metric: 'x', count_incomplete_as_present: 'x', status_filter: 'x' } }, { ...good, calculation_rule: { ...rule, status_filter: [5] } },
    { ...good, target_value: -1, unit: 'x', is_active: 'x' }, { ...good, name: 'ا'.repeat(256), department_id: 99999, target_value: 'x' }, { ...good, periods: 'x' }, { ...good, periods: [{}] }, { ...good, periods: [{ ...period, start_date: 'x', target_value: -1 }] }, { ...good, periods: [period, { ...period, end_date: '2025-01-01' }] }];
  for (const body of bad) await go('desk', 'POST', '/kpis', body);
  await go('desk', 'POST', '/kpis', { name: 'أقل بيانات', calculation_type: 'dynamic', calculation_rule: { type: 'finance_net_profit', expense_statuses: [], invoice_statuses: ['paid', 'sent'] }, target_value: '5', unit: 'currency' });
  const change = (who, id, method, tail, body) => at(t, `/kpis/${id}`)(who, method, `/kpis/${id}${tail}`, body);
  for (const [who, id] of [['asker', 501], ['desk', 516], ['desk', 517], ['desk', 99999]]) await change(who, id, 'PUT', '', good);
  await change('outsider', 502, 'PUT', '', { ...good, periods: null }); await change('desk', 507, 'PUT', '', good); await change('desk', 514, 'PUT', '', { ...good, calculation_type: 'manual', periods: [] }); await change('desk', 507, 'PUT', '', {});
  const good2 = { measured_value: 7.126, measured_at: '2026-12-30', notes: ' ملاحظة ', kpi_period_id: null };
  for (const [who, id, body] of [['asker', 514, good2], ['desk', 501, good2], ['desk', 514, {}], ['desk', 514, { measured_value: 'x', measured_at: 'x', notes: 5, kpi_period_id: 99999 }], ['desk', 514, { ...good2, notes: 'ا'.repeat(2001) }], ['desk', 514, { ...good2, kpi_period_id: 504 }], ['desk', 514, good2], ['helper', 515, { ...good2, measured_value: -3 }], ['desk', 516, good2]]) await change(who, id, 'POST', '/measurements', body);
  for (const id of [501, 504, 505, 99999]) await change('desk', 514, 'DELETE', `/measurements/${id}`);
  for (const [who, id] of [['asker', 501], ['desk', 501], ['helper', 505], ['desk', 514], ['desk', 516]]) await change(who, id, 'POST', '/calculate', {});
  await change('desk', 501, 'POST', '/calculate', { period_id: 504 });
  const task = { task_id: null, task_name: ' متابعة ', is_completed: false, completed_at: null, notes: '' };
  for (const [who, id, body] of [['asker', 514, task], ['desk', 514, task], ['desk', 514, { ...task, task_id: 402, task_name: null, is_completed: true }], ['desk', 514, { ...task, is_completed: true, completed_at: '2026-12-01' }], ['desk', 514, { ...task, task_name: null }], ['desk', 514, { ...task, task_id: 99999, is_completed: 'x', completed_at: 'x', notes: 5 }], ['desk', 514, { ...task, task_name: 'ا'.repeat(256) }]]) await change(who, id, 'POST', '/tasks', body);
  for (const [row, body] of [[501, { is_completed: true, completed_at: null, notes: 'خلصت' }], [502, { is_completed: false, completed_at: '2026-01-01' }], [503, { is_completed: true, completed_at: null }], [501, {}], [99999, { is_completed: true, completed_at: null }]]) await change('desk', 514, 'PUT', `/tasks/${row}`, body);
  for (const row of [502, 503]) await change('desk', 514, 'DELETE', `/tasks/${row}`);
  for (const [who, id] of [['asker', 503], ['desk', 503], ['desk', 516]]) await go(who, 'DELETE', `/kpis/${id}`);
});
part('bell', async (t) => {
  for (const who of ['asker', 'desk', 'helper', 'guest']) for (const path of ['/notifications', '/notifications?page=2&per_page=5', '/notifications?per_page=0', '/notifications/history', '/notifications/history?page=3&per_page=10']) await view(t, who, path, path.includes('history') ? 'inertia' : 'json');
  for (const query of ['type=warning', 'type=x', 'date_from=2026-12-28', 'date_to=2026-12-25', 'date_from=2026-12-20&date_to=2026-12-24', 'date_from=x', 'page=9']) await view(t, 'asker', `/notifications/history?${query}`);
  await view(t, 'asker', '/notifications/history', 'html');
  const go = (who, method, path, mode = 'json') => step(t, who, method, path, {}, { referer: '/notifications/history', look: '/notifications/history', mode });
  const id = (n) => `00000000-0000-4000-8000-${String(n).padStart(12, '0')}`;
  for (const [who, n] of [['asker', 1], ['asker', 3], ['asker', 50], ['asker', 99], ['helper', 1]]) await go(who, 'POST', `/notifications/${id(n)}/read`);
  await go('asker', 'POST', '/notifications/x/read'); await go('asker', 'DELETE', '/notifications/x');
  for (const [who, n, mode] of [['asker', 2, 'json'], ['asker', 4, 'inertia'], ['asker', 5, 'html'], ['asker', 50, 'json'], ['guest', 6, 'json']]) await go(who, 'DELETE', `/notifications/${id(n)}`, mode);
  await go('asker', 'POST', '/notifications/read-all');
});
// Meant to differ from Laravel, so it runs alone.
if (process.env.ONLY?.includes('better')) part('better', async (t) => {
  const nest = (who) => people[who][1];
  const ticket = { subject: 'x', description: 'x', priority: 'low' };
  await t.test('tickets opened at once get a number each', async () => {
    const answers = await Promise.all(Array.from({ length: 8 }, () => nest('desk').send('POST', '/tickets', { body: ticket }))); assert.ok(answers.every(({ location }) => /\/tickets\/\d+$/.test(location)));
    assert.equal(sql(NEST_DB, "select count(distinct ticket_number) from tickets where id > 5000"), '8');
  });
  await t.test('another company in the same database can open tickets on the same day', async () => { assert.match((await nest('other').send('POST', '/tickets', { body: ticket })).location, /\/tickets\/\d+$/); });
  await t.test('people of another company cannot be given a ticket', async () => { await nest('desk').send('PATCH', '/tickets/502/assign', { body: { assigned_to: 10 } }); assert.equal(sql(NEST_DB, 'select assigned_to is null from tickets where id=502'), 't'); });
  await t.test('a kind of period that does not exist is refused in words', async () => {
    const body = { name: 'x', calculation_type: 'manual', target_value: 1, unit: 'number', periods: [{ name: 'x', period_type: 'x', start_date: '2026-01-01', end_date: '2026-01-02' }] };
    assert.equal((await nest('desk').send('POST', '/kpis', { body, mode: 'json' })).status, 422);
  });
  await t.test('a period of another indicator is not measured', async () => { await nest('desk').send('POST', '/kpis/501/calculate', { body: { period_id: 503 } }); assert.equal(sql(NEST_DB, 'select count(*) from kpi_measurements where kpi_id=501'), '0'); });
});
else sameRows({
  tickets: 'select id,ticket_number,subject,description,requester_id,assigned_to,client_id,status,priority,type,category,last_response_at is null,resolved_at is null,closed_at is null,resolution_notes,tenant_id,deleted_at is null from tickets', messages: 'select ticket_id,user_id,message,is_internal,attachments::text,tenant_id from ticket_messages',
  log: "select client_id,user_id,action,description,old_value,new_value,subject_type,subject_id from client_activities where action='ticket_created'", kpis: "select to_jsonb(k)-'created_at'-'updated_at'-'deleted_at'-'calculation_rule',calculation_rule::jsonb,deleted_at is null from kpis k", periods: "select to_jsonb(k)-'created_at'-'updated_at' from kpi_periods k",
  measured: "select to_jsonb(k)-'created_at'-'updated_at' from kpi_measurements k", tasks: "select to_jsonb(k)-'created_at'-'updated_at' from kpi_tasks k", notifications: NOTIFICATIONS, audit: "select model_type,model_id,action,user_id from audit_logs where model_type<>'web_request' and action not in ('login','logout')",
});

