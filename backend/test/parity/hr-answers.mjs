// The HR addresses that answer with data and have no screen, and what else was last to leave Laravel: old redirects, the API by session, a partner's calendar. Needs seed-hr-rest.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { both, NOTIFICATIONS, part, sameRows, visits } from './steps.mjs';
import { FILES, NEST_DB, same, sql } from './visitors.mjs';

const { people, enter, view, step, allow } = visits({
  // Laravel sends every column of a person, and of what hangs on them.
  hidden: [/\.(user|employee|processor|manager|owner|awarded_by_user|hr_reviewer|admin_reviewer)\.\w+(\.\w+)*$/, /\.(tenant_id|deleted_at|approvals)$/, /^\.body\.(attendance|shift)\.\w+$/, /\.(shift|leave_type|department|designation)\.\w+$/],
  other: [/^\.body\.calendar\.\d+\.attendance: \{.*<> null$/, /^\.body\.timestamp: /, /^\.body\.download_url: "\/hr\/reports\/download\/\w{13}" <> "\/hr\/reports\/download\/\w{13}"$/,
    // Names of those who answered a request, which Laravel leaves out of these lists; what is empty and Laravel leaves out; decimals as text; the overtime it always gives as nothing.
    /\.(hr|admin)_reviewer: .* <> undefined$/, /^\.body\.salary\.\w+: (null|"0\.00") <> undefined$/, /^\.body\.average_hours_per_day: (\d+)(\.\d+)? <> "\1\.\d+"$/, /^\.body\.summary\.overtime_minutes: \d+ <> 0$/, /^\.body\.data\.performance\.user_id: (\d+) <> "\1"$/, /القيمة 400\." <> .*القيمة 400\.00\."$/],
});
both("update users set status='terminated', employee_code=null where name='other'");
both(`insert into users (id,name,email,password,role,tenant_id,permissions,status,created_at,updated_at) select 190,'ally','ally@parity.test',password,'partner',1,'["calendar.view"]','active',now(),now() from users where name='worker'`);
test('sign in', () => enter('chief', 'lead', 'mona', 'watcher', 'payer', 'branchboss', 'reader', 'worker', 'super', 'ally'));

const H = '/hr';
const STAFF = ['chief', 'lead', 'mona', 'watcher', 'payer', 'branchboss', 'reader', 'worker', 'super'];
// Laravel asks for these without an order, or for one with ties.
const tidy = (body) => { for (const rows of [body, body?.data]) if (Array.isArray(rows)) rows.sort((a, b) => a.id - b.id); };
const ask = (t, who, path) => view(t, who, H + path, 'json', tidy);
const look = (name, paths, some = []) => part(name, async (t) => {
  for (const who of STAFF) for (const path of paths) await ask(t, who, path);
  for (const path of some) await ask(t, 'chief', path);
});
/** Laravel breaks on these. */
const better = (t, who, method, path, status, body) => t.test(`${method} ${path} as ${who} is better than in Laravel`, async () => {
  const [laravel, nest] = people[who];
  assert.equal((await laravel.send(method, path, { body, mode: 'json' })).status, 500, 'Laravel answers it after all'); assert.equal((await nest.send(method, path, { body, mode: 'json' })).status, status);
});
look('days', ['/attendance/calendar', '/attendance/calendar?user_id=123&year=2026&month=12', '/attendance/statistics', '/attendance/statistics?user_id=123', '/attendance/incomplete', '/attendance/today/status', '/attendance/today/summary'],
  ['/attendance/calendar?user_id=99999&year=2019&month=13', '/attendance/calendar?month=2&year=2026', '/attendance/statistics?department_id=101&date_from=2026-12-01&date_to=2026-12-31', '/attendance/statistics?date_from=2026-12-05&date_to=2026-12-01', '/attendance/statistics?user_id=99998&department_id=99999', '/attendance/statistics?date_from=2020-01-01&date_to=2020-01-02', '/attendance/incomplete?department_id=101', '/attendance/incomplete?department_id=102', '/attendance/today/summary?department_id=101']);
look('leaves', ['/leaves/balance', '/leaves/balance?user_id=123&year=2026', '/leaves/calendar', '/leaves/calendar?start_date=2026-11-01&end_date=2027-02-28', '/leaves/statistics', '/leaves/statistics?year=2026', '/leaves/statistics?user_id=123&year=2027', '/leaves/601/download-attachment', '/leaves/602/download-attachment'],
  ['/leaves/balance?user_id=99999', '/leaves/balance?year=2030', '/leaves/calendar?start_date=2026-12-28', '/leaves/99999/download-attachment']);
look('waiting', [...['short-leave', 'salary-advance'].flatMap((kind) => ['hr', 'admin'].map((step_) => `/${kind}-requests/pending/${step_}-review`)), '/salary-advance-requests/disbursed/tracking', '/permission-requests/statistics', '/permission-requests/statistics?year=2026&month=12&user_id=123', '/permission-requests/pending', '/permission-requests/pending?limit=2', '/permission-request-types'],
  ['/permission-requests/statistics?year=2019&month=0&user_id=99999', '/permission-requests/statistics?year=2022']);
look('awards', ['/appreciations/statistics', '/appreciations/statistics?year=2026', '/appreciations/statistics?year=2026&user_id=123', '/appreciations/performance?year=2026&month=12', '/appreciations/performance?user_id=123&year=2026&month=12', '/appreciations/top-performers?year=2026', '/appreciations/top-performers?year=2026&limit=1', '/salaries/user/123/history', '/salaries/user/123/history?months=1', '/salaries/department/101/summary?year=2026&month=12', '/salaries/department/101/summary?year=2026&month=10'],
  ['/appreciations/performance?user_id=99999&year=2019&month=13', '/appreciations/performance?year=2020&month=1', '/appreciations/performance?user_id=122&year=2026&month=9', '/salaries/user/99999/history', '/salaries/department/99999/summary?year=2026&month=12', '/salaries/department/101/summary', '/salaries/department/101/summary?year=2019&month=x']);
look('overview', ['/dashboard-data', '/dashboard-data?period=month', '/statistics', '/statistics?period=year&department_id=101', '/recent-activities', '/top-performers', '/health-check', '/language/current'], ['/dashboard-data?period=x&department_id=99999', '/top-performers?period=year', '/recent-activities?department_id=101']);

const go = (t, who, method, path, body, after = '/hr/departments') => step(t, who, method, path, body, { referer: '/hr/departments', look: after, mode: 'json' });
part('closing', async (t) => {
  for (const [who, body] of [['worker', {}], ['mona', { attendance_ids: [9002], check_out_time: '17:00' }], ['chief', {}], ['chief', { attendance_ids: [], check_out_time: 'x' }], ['chief', { attendance_ids: [99999], check_out_time: '25:00' }], ['chief', { attendance_ids: [9001], check_out_time: '17:00' }], ['chief', { attendance_ids: [9001, 9002, 9006], check_out_time: '17:15' }], ['chief', { attendance_ids: [9002], check_out_time: '17:15' }]]) await go(t, who, 'POST', '/hr/attendance/bulk-complete', body);
  for (const [who, body] of [['worker', {}], ['chief', {}], ['chief', { user_id: 99999, year: 2019 }], ['chief', { user_id: 126, year: 2027 }], ['chief', { user_id: 126, year: 2027 }], ['mona', { user_id: 123, year: 2028 }]]) await go(t, who, 'POST', '/hr/leaves/initialize-balances', body, '/hr/leaves');
  both('update leave_types set is_carry_forward = true where id = 102');
  for (const [who, body] of [['worker', {}], ['chief', {}], ['chief', { user_id: 99999, from_year: 2019, to_year: 2031 }], ['chief', { user_id: 123, from_year: 2027, to_year: 2026 }], ['chief', { user_id: 123, from_year: 2026, to_year: 2027 }], ['chief', { user_id: 121, from_year: 2026, to_year: 2029 }], ['chief', { user_id: 123, from_year: 2026, to_year: 2027 }], ['chief', { user_id: 124, from_year: 2026, to_year: 2027 }]]) await go(t, who, 'POST', '/hr/leaves/carry-forward', body, '/hr/leaves');
  sameRows({ days: 'select id,check_in,check_out,status,is_late,late_minutes,is_early_leave from attendances', balances: 'select user_id,leave_type_id,year,total_allocated,used,remaining,carried_forward from leave_balances' });
});
part('paying', async (t) => {
  const after = '/hr/salaries?month=12&year=2026';
  for (const [who, body] of [['worker', {}], ['payer', { user_id: 122, year: 2026, month: 12 }], ['chief', {}], ['chief', { user_id: 99999, year: 2019, month: 13 }], ['chief', { user_id: 122, year: 2026, month: 12 }], ['chief', { user_id: 122, year: 2026, month: 12 }], ['chief', { user_id: 123, year: 2026, month: 12 }], ['branchboss', { user_id: 113, year: 2026, month: 12 }], ['branchboss', { user_id: 128, year: 2026, month: 12 }]]) await go(t, who, 'POST', '/hr/salaries/calculate', body, after);
  await better(t, 'chief', 'POST', '/hr/salaries/calculate', 422, { user_id: 123, year: 2026, month: 11 });
  for (const [who, body] of [['worker', {}], ['chief', {}], ['chief', { salary_ids: [99999] }], ['chief', { salary_ids: [5, 204, 206] }], ['payer', { salary_ids: [6, 207, 8] }], ['payer', { salary_ids: [6] }]]) await go(t, who, 'POST', '/hr/salaries/bulk-approve', body, after);
  await step(t, 'chief', 'POST', '/hr/salaries/bulk-approve', { salary_ids: [3] }, { referer: '/hr/salaries', look: after });
  const pay = (who, body) => step(t, who, 'POST', '/hr/salaries/bulk-mark-as-paid', body, { referer: '/hr/salaries', look: after });
  for (const [who, body] of [['worker', {}], ['chief', {}], ['chief', { salary_ids: [99999], payment_date: '2030-01-01', payment_method: 'x', bank_account_id: 203 }], ['chief', { salary_ids: [203, 202] }], ['chief', { salary_ids: [202, 203], payment_date: '2026-12-31', payment_method: 'cash' }], ['payer', { salary_ids: [5, 6, 7, 201, 206], payment_date: '2026-12-31', payment_method: 'bank_transfer', bank_account_id: 202 }], ['payer', { salary_ids: [201] }]]) await pay(who, body);
  const V = '/hr/salary-advance-requests';
  for (const [who, id, body] of [['worker', 207, { amount: 5 }], ['mona', 207, { amount: 5 }], ['chief', 207, {}], ['chief', 207, { amount: 5000 }], ['chief', 207, { amount: 0 }], ['chief', 207, { amount: 100.25 }], ['chief', 208, { amount: 250 }], ['chief', 208, { amount: 1 }], ['chief', 205, { amount: 1 }], ['chief', 99999, { amount: 1 }]]) await go(t, who, 'POST', `${V}/${id}/repayment`, body, V);
  sameRows({
    salaries: 'select user_id,year,month,base_salary,bonuses,deductions,overtime,net_salary,status,payment_date,payment_method,bank_account_id,processed_by,fiscal_period_id,breakdown::jsonb from salaries', advances: 'select id,status,remaining_balance from salary_advance_requests', banks: 'select id,balance from bank_accounts', accounts: 'select account_code,current_balance from chart_of_accounts',
    entries: "select e.entry_date,e.description,e.reference_type,e.reference_id,e.status,e.entry_type,e.total_debit,e.total_credit,l.debit_amount,l.credit_amount,l.description,a.account_code from journal_entries e join journal_entry_lines l on l.journal_entry_id=e.id join chart_of_accounts a on a.id=l.account_id", notices: NOTIFICATIONS,
  });
});
part('changing', async (t) => {
  const S = '/hr/shifts';
  for (const [who, path, body] of [['worker', '/101/assign-employee', {}], ['chief', '/101/assign-employee', {}], ['chief', '/101/assign-employee', { user_id: 99999, effective_from: '2026-02-01', effective_to: '2026-01-01' }], ['chief', '/99999/assign-employee', {}], ['chief', '/101/assign-employee', { user_id: 124, effective_from: '2027-01-05' }], ['chief', '/102/assign-employee', { user_id: 124, effective_from: '2027-01-01', effective_to: '2027-02-01' }], ['chief', '/102/assign-employee', { user_id: 124, effective_from: '2027-03-01', effective_to: '2027-04-01' }], ['chief', '/102/assign-employee', { user_id: 123, effective_from: '2027-01-10' }],
    ['worker', '/101/remove-employee', {}], ['chief', '/101/remove-employee', {}], ['chief', '/101/remove-employee', { user_id: 122 }], ['chief', '/101/remove-employee', { user_id: 111 }], ['chief', '/102/remove-employee', { user_id: 122, end_date: '2027-01-31' }], ['chief', '/102/remove-employee', { user_id: 122 }]]) await go(t, who, 'POST', S + path, body, S);
  for (const [who, id, body] of [['worker', 103, {}], ['chief', 103, {}], ['chief', 103, { effective_from: '2025-02-01', effective_to: '2025-01-01', is_active: 'x' }], ['chief', 103, { effective_from: '2025-02-01', effective_to: null, is_active: true }], ['chief', 102, { effective_from: '2025-03-01', effective_to: '2025-04-01', is_active: true }], ['chief', 102, { effective_from: '2024-03-01', effective_to: '2024-04-01', is_active: false }]]) await go(t, who, 'PUT', `${S}/${id === 103 ? 102 : 101}/assignments/${id}`, body, S);
  for (const who of ['chief', 'worker']) for (const path of ['/101/statistics', '/102/statistics', '/101/assignments?start_date=2024-01-01&end_date=2027-12-31', '/102/assignments?start_date=2027-01-01&end_date=2027-01-02', '/99999/statistics']) if (who === 'chief' || !path.includes('99999')) await ask(t, who, `/shifts${path}`);
  for (const [who, body] of [['worker', {}], ['chief', {}], ['chief', { year: 2019, month: 0, user_ids: [99999] }], ['chief', { year: 2026, month: 11, user_ids: [123, 124] }], ['chief', { year: 2026, month: 10 }]]) await go(t, who, 'POST', '/hr/appreciations/calculate-performance', body);
  for (const [who, body] of [['worker', {}], ['reader', {}], ['chief', { type: 'x', period: 'day', department_id: 99999, format: 'doc' }], ['chief', { type: 'leaves', format: 'pdf', period: 'month', department_id: 101 }]]) await go(t, who, 'POST', '/hr/export-report', body);
  for (const [language, status] of [['fr', 422], ['en', 200]]) await better(t, 'mona', 'POST', '/hr/language/set', status, { language });
  await t.test('the chosen language stays', async () => { assert.equal((await people.mona[1].send('GET', '/hr/language/current', { mode: 'json' })).body.translations.attendance.attendance, 'Attendance'); });
  sameRows({
    shifts: 'select user_id,shift_id,effective_from,effective_to,is_active from employee_shifts', performance: 'select user_id,year,month,performance_score,total_appreciations,attendance_percentage,late_count,leave_days from employee_performance',
  });
});
part('files', async (t) => {
  const upload = (who, body, files) => step(t, who, 'POST', '/hr/files/upload', body, { referer: '/hr/departments', look: '/hr/departments', mode: 'json', files });
  // Names are made of chance, or of the second it is.
  const mine = (found) => allow(found).filter((line) => !/^\.body\.file\.(path|filename|url): /.test(line));
  await upload('chief', { context: 'x' }, {}); await upload('chief', { context: 'certificates' }, { file: ['a.txt', FILES.text] }); await upload('mona', { context: 'certificates' }, { file: ['a.pdf', FILES.pdf] });
  for (const [who, body, files] of [['mona', { context: 'leave_attachments' }, { file: ['a.pdf', FILES.pdf] }], ['chief', { context: 'certificates', custom_name: 'شهادة one' }, { file: ['b.png', FILES.png] }]]) await t.test(`upload ${body.context} as ${who}`, () => same(people[who], 'POST', '/hr/files/upload', { body, files, mode: 'json', allow: mine }));
  await view(t, 'chief', '/hr/files/statistics', 'json'); await view(t, 'worker', '/hr/files/statistics', 'json');
  for (const path of ['download/hr/leaves/none.pdf', 'info/hr/leaves/none.pdf']) { await view(t, 'chief', `/hr/files/${path}`, 'json'); await view(t, 'worker', `/hr/files/${path}`, 'json'); }
  for (const [who, body] of [['worker', {}], ['chief', {}], ['chief', { context: 'certificates', days_old: 0 }], ['chief', { context: 'certificates', days_old: 365 }]]) await go(t, who, 'POST', '/hr/files/cleanup', body);
  await go(t, 'worker', 'DELETE', '/hr/files/hr/leaves/none.pdf'); await go(t, 'chief', 'DELETE', '/hr/files/hr/leaves/none.pdf');
  await t.test('a file is for its owner, for HR, and for nobody else', async () => {
    const [, chief] = people.chief; const [, mona] = people.mona; const [, lead] = people.lead;
    const { body: { file: { path } } } = await mona.send('POST', '/hr/files/upload', { body: { context: 'leave_attachments' }, files: { file: ['c.pdf', FILES.pdf] }, mode: 'json' });
    assert.equal((await mona.send('GET', `/hr/files/download/${path}`, { mode: 'json' })).status, 403);
    sql(NEST_DB, `update leaves set attachment='${path}' where id=602`);
    for (const [who, status] of [[mona, 200], [chief, 200], [lead, 403]]) assert.equal((await who.send('GET', `/hr/files/download/${path}`, { mode: 'json' })).status, status);
    assert.equal((await mona.send('GET', `/hr/files/info/${path}`, { mode: 'json' })).body.file.mime_type, 'application/pdf');
    assert.equal((await mona.send('GET', '/hr/leaves/602/download-attachment', { mode: 'json' })).status, 200);
    for (const other of ['../../../.env', '..%2f..%2f..%2f.env', 'hr/leaves/..%2f..%2f..%2f.env', 'tenant-brands/a.png', 'hr/leaves/%2e%2e/x']) assert.equal((await chief.send('GET', `/hr/files/download/${other}`, { mode: 'json' })).status, 404, other);
    assert.equal((await chief.send('DELETE', `/hr/files/${path}`, { mode: 'json' })).status, 200);
    assert.equal((await chief.send('GET', `/hr/files/info/${path}`, { mode: 'json' })).status, 404);
  });
  await t.test('what Laravel could not answer', async () => {
    const [, chief] = people.chief; const [, worker] = people.worker;
    const about = await chief.send('GET', '/hr/user/123/data', { mode: 'json' });
    assert.equal(about.status, 200); assert.equal(about.body.data.user.employee_code, 'EMP-C3'); assert.ok(!JSON.stringify(about.body).includes('password'));
    assert.equal((await worker.send('GET', '/hr/user/123/data', { mode: 'json' })).status, 403); assert.equal((await chief.send('GET', '/hr/user/10/data', { mode: 'json' })).status, 404);
    const free = await chief.send('GET', '/hr/shifts/101/available-employees', { mode: 'json' });
    assert.equal(free.status, 200); assert.ok(free.body.length && free.body.every((row) => Object.keys(row).length === 4)); assert.ok(!free.body.some((row) => row.id === 10));
    assert.equal((await chief.send('GET', '/hr/shifts/101/assignments', { mode: 'json' })).status, 200);
    assert.equal((await chief.send('GET', '/hr/shifts/103/assignments', { mode: 'json' })).status, 404);
  });
});
part('last', async (t) => {
  for (const who of ['super', 'worker', 'chief']) {
    for (const [method, path] of [['POST', '/contact'], ['PUT', '/permissions'], ['PATCH', '/permissions/matrix'], ['DELETE', '/permissions/dashboard'], ['POST', '/roles/dashboard']]) await t.test(`${method} ${path} as ${who}`, () => same(people[who], method, path, { mode: 'inertia', body: {}, allow }));
    await view(t, who, '/hr/user-access/123/edit', 'json'); if (who === 'super') await view(t, who, '/hr/user-access/99999/edit', 'json');
  }
  await go(t, 'worker', 'PUT', '/hr/user-access/123', { permissions: [] }); await go(t, 'super', 'PUT', '/hr/user-access/124', { permissions: ['hr.leaves.view'] });
  for (const path of ['/calendar', '/calendar?cursor=2026-12-10&view=week', '/calendar?month=11&year=2026', '/calendar?view=year', '/calendar/events?start=2026-12-01&end=2026-12-31']) await view(t, 'ally', path);
  for (const path of ['/hr/departments?format=x', '/branches?format=json', '/projects?format=pdf']) await view(t, 'super', path);
  // Someone on our own pages needs no token. Another site's page does not get to use their session.
  for (const who of ['super', 'worker', 'ally']) for (const path of ['/api/v1/branches', '/api/v1/clients', '/api/v1/employees?per_page=2', '/api/auth/user', '/api/crm/statistics', '/api/v1/projects']) {
    // Laravel sends the session's cookies again, and counts people of every company for a super admin.
    if (who !== 'super' || !path.includes('employees')) await t.test(`${path} by session as ${who}`, () => same(people[who], 'GET', path, { mode: 'json', allow: (found) => allow(found).filter((line) => !line.startsWith('.cookies.')) }));
  }
  await t.test('the API is closed to another site and to a visitor', async () => {
    const [, nest] = people.super;
    assert.equal((await nest.send('GET', '/api/v1/clients', { mode: 'json', headers: { Referer: 'https://elsewhere.test/', Origin: 'https://elsewhere.test' } })).status, 401);
    assert.equal((await nest.send('GET', '/api/v1/clients', { mode: 'json', headers: { Cookie: '' } })).status, 401);
    assert.equal((await nest.send('GET', '/api/v1/auth/sessions', { mode: 'json' })).status, 200); assert.equal((await nest.send('POST', '/api/auth/logout', { mode: 'json', body: {} })).status, 200);
  });
});
