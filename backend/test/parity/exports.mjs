// Lists as files: Excel, CSV and the page to print, for people who see different rows. Runs on the data of the dashboard.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { NEST_DB, sql } from './visitors.mjs';
import { both, NOTIFICATIONS, part, sameRows, visits } from './steps.mjs';

/** Laravel gives these their times with today's date before them. */
const today = (value) => (typeof value === 'string' ? value.replace(/^\d{4}[-/]\d{1,2}[-/]\d{1,2}[ T](\d\d:\d\d)(:\d\d)?( [صم])?$/, (all, time, _, half) => (half ? `${String((+time.slice(0, 2) % 12) + (half === ' م' ? 12 : 0)).padStart(2, '0')}${time.slice(2)}` : all.includes('/') || all.includes('-') ? time : all)).replace(/^(\d\d:\d\d):\d\d$/, '$1') : value);
/** Laravel prints its own switch among the filters. */
const LEFT_OUT = /^view_all:/;
/** A team in any order. */
const people_ = (value) => (typeof value === 'string' && value.includes(' | ') ? value.split(' | ').sort().join(' | ') : value);
/** Rows of one moment come in any order in Laravel. */
const order = (rows) => rows.sort((a, b) => (JSON.stringify(a) < JSON.stringify(b) ? -1 : 1));
const tidy = (body) => { for (const [name, [head, ...rows]] of Object.entries(body?.sheets ?? {})) body.sheets[name] = [head, ...order(rows.map((row) => row.map((value) => people_(today(value)))))]; };
const text = (html) => html.replace(/^[\s\S]*<body[^>]*>/, '').replace(/<(style|script)[\s\S]*?<\/\1>/g, '').replace(/<[^>]*>/g, '\n').replace(/&(amp|lt|gt|quot|nbsp|#0?39);/g, (_, n) => ({ amp: '&', lt: '<', gt: '>', quot: '"', nbsp: ' ' })[n] ?? "'").replace(/:\s*\n\s*/g, ': ').split('\n').map((line) => line.trim()).filter(Boolean);
// Excel files leave Laravel as `public`: anyone between could keep them. An unknown order breaks it, and no browser was there to print a PDF for it.
const MEANT = [/^\.cache: "no-cache, private" <> "public"/, /^\.shell\./, /^\.cache: "max-age=0, must-revalidate, no-cache, no-store, private" <> "no-cache, private"/];
const { people, enter, view, step } = visits({ other: MEANT });
const WHO = ['super', 'admin', 'director', 'blindpm', 'looker', 'tasker', 'lead1', 'finboss', 'finblind', 'finbranch', 'crmboss', 'crmbranch', 'clientsonly', 'hrboss', 'techboss', 'repall'];
const LISTS = {
  '/branches/export': ['', 'is_active=1', 'is_active=0', 'search=a', 'search=zzz'],
  '/hr/designations/export': ['', 'is_active=1', 'is_active=0', 'level=senior', 'search=a', 'is_active='],
  '/hr/departments/export': ['', 'is_active=1', 'is_active=0', 'search=a'],
  '/hr/employees/export': ['', 'status=active', 'department_id=1', 'branch_id=1', 'search=a', 'branch_id=1&status=active'],
  '/hr/shifts/export': ['', 'is_active=true', 'is_active=1', 'shift_type=morning', 'search=a'],
  '/hr/leaves/export': ['', 'status=approved', 'user_id=1', 'date_from=2026-11-01&date_to=2026-12-31', 'start_date=2026-10-01', 'end_date=2026-12-31', 'leave_type_id=1'],
  '/hr/attendance/export': ['', 'status=present', 'is_late=1', 'is_late=0', 'date_from=2026-12-01&date_to=2026-12-31', 'department_id=1', 'user_id=1'],
  '/hr/salaries/export': ['', 'year=2026', 'month=12&year=2026', 'status=paid', 'branch_id=1', 'department_id=1', 'user_id=1'],
  '/hr/salaries/inventory/export': ['', 'month=11&year=2026', 'month=12&year=2026', 'department_id=1&month=11&year=2026'],
  '/projects/export': ['', 'status=late', 'status=in_progress', 'search=a', 'branch_id=1', 'sort_by=name&sort_direction=asc', 'sort_by=code', 'ids=401,402', 'city=a', 'government_entity=a'],
  '/work/tasks/export': ['', 'status=todo', 'priority=high', 'overdue=1', 'project_id=401', 'client_id=1', 'search=a', 'search=TSK-2026-0001', 'direction=asc&sort=name', 'direction=desc&sort=due_date', 'city=a'],
  '/work/contracts/export': ['', 'status=active', 'search=a', 'ids=1,2,3'],
  '/work/timesheet/export': ['', 'status=approved', 'user_id=1'],
  '/leads/export': ['', 'potential=1', 'potential=0', 'search=a', 'status=active', 'direction=desc&sort=name', 'segment=new', 'priority=high', 'branch_id=1'],
  '/finance/invoices/export': ['', 'status=paid', 'client_id=1', 'direction=asc&sort=total', 'search=INV'],
};
const HR = Object.keys(LISTS).filter((path) => path.startsWith('/hr') || path === '/branches/export'); const REST = Object.keys(LISTS).filter((path) => !HR.includes(path));
const xlsx = (query) => (query ? [...query.split('&'), 'format=xlsx'].sort().join('&') : 'format=xlsx');
test('sign in', async () => {
  both(`insert into designations (name, name_ar, level, is_active, min_salary, tenant_id, created_at, updated_at) values ('Senior architect', 'معماري أول', 'senior', true, 9000, 1, now(), now()), ('Clerk', null, 'junior', false, null, 1, now() - interval '1 day', now()) on conflict do nothing`);
  both(`insert into timesheets (user_id, date, start_time, end_time, hours, description, status, tenant_id, created_at, updated_at) select id, '2026-12-20', '09:00', '13:30', 4.5, 'رسم الواجهات, "تعديل"', case when id % 2 = 0 then 'approved' else 'pending' end, 1, now(), now() from users where tenant_id = 1 and deleted_at is null order by id limit 12`); await enter(...WHO); });
const all = async (t, who, paths) => { for (const path of paths) for (const query of who === 'super' ? LISTS[path] : LISTS[path].slice(0, 2)) await view(t, who, `${path}?${xlsx(query)}`, 'html', tidy); };

part('hr', async (t) => { await all(t, 'super', HR); });
part('work', async (t) => { await all(t, 'super', REST); });
part('peoplehr', async (t) => { for (const who of WHO.slice(1)) await all(t, who, HR); });
part('peoplework', async (t) => { for (const who of WHO.slice(1)) await all(t, who, REST); });
part('forms', async (t) => {
  const lines = (body) => body.replace(/^\ufeff/, '').split('\n').map((line) => line.split(',').map((cell) => people_(today(cell.replace(/^"|"$/g, '')))).join());
  for (const path of Object.keys(LISTS)) {
    for (const format of ['csv', 'excel', 'print']) await t.test(`${path} as ${format}`, async () => {
      const [laravel, nest] = await Promise.all(people.super.map((visitor) => visitor.send('GET', `${path}?format=${format}`, { mode: 'html' })));
      assert.ok(nest.nest); for (const key of ['status', 'type', 'file']) assert.equal(nest[key], laravel[key]);
      if (format === 'excel') { tidy(nest.body); tidy(laravel.body); assert.deepEqual(nest.body, laravel.body); return; }
      const [a, b] = [nest, laravel].map(({ body }) => (format === 'csv' ? lines(body) : text(body).filter((line, i, lines) => lines[i - 1] !== 'تاريخ التصدير' && !LEFT_OUT.test(line)).map((line) => people_(today(line)))).sort());
      assert.deepEqual(a.filter((line) => !b.includes(line)).slice(0, 8), b.filter((line) => !a.includes(line)).slice(0, 8)); assert.deepEqual(a, b);
    });
    await t.test(`${path} as pdf`, async () => { const { status, type, body, file } = await people.super[1].send('GET', `${path}?format=pdf`, { mode: 'html' }); assert.deepEqual([status, type, body], [200, 'application/pdf', '%PDF-']); assert.match(file, /^MR_\w+_0000-00-00_00-00-00\.pdf$/); });
    await view(t, 'super', `${path}?format=word`, 'html');
  }
  await view(t, 'super', '/hr/designations/export', 'html');
  await step(t, 'super', 'POST', '/hr/attendance/export', { format: 'word' }, { referer: '/roles', look: '/roles' });
});
part('empty', async (t) => {
  both('delete from salaries');
  both('delete from notifications');
  for (const path of Object.keys(LISTS)) await view(t, 'super', `${path}?format=xlsx&search=zzzzzz&status=zzz`, 'html');
  await view(t, 'super', '/exports/download/nothing', 'html');
});
if (process.env.ONLY === 'empty') sameRows({ notifications: NOTIFICATIONS });
if (process.env.ONLY === 'later') part('later', async (t) => {
  await t.test('a long list comes by a notification, once', async () => {
    const [, nest] = people.super; both('delete from notifications');
    const answer = await nest.send('GET', '/branches/export?format=pdf&queue=1', { mode: 'html' }); assert.equal(answer.status, 302);
    let link; for (let i = 0; i < 60 && !link; i++) { await new Promise((done) => setTimeout(done, 500)); link = /\/exports\/download\/[a-f0-9]{64}/.exec(sql(NEST_DB, 'select data from notifications').replaceAll('\\/', '/'))?.[0]; }
    assert.ok(link, 'no notification');
    const file = await nest.send('GET', link, { mode: 'html' }); assert.equal(file.status, 200); assert.equal(file.body, '%PDF-');
    assert.equal((await nest.send('GET', link, { mode: 'html' })).status, 302);
  });
});
