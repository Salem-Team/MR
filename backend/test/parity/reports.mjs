// The reports page and its reports of people, projects, stock, custodies and money. Needs seed-reports.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { both, part, visits } from './steps.mjs';
import { LARAVEL_DB, NEST_DB, sql } from './visitors.mjs';

// Laravel counts people by a column these rows have not got, so each of its groups is of one. It also counts a day less from the day the clock went forward, and leaves the paid invoices out of the summary of money. Its trial balance names a day it did not use.
const { people, enter, view } = visits({ other: [/^\.cache: "no-cache, private" <> "public"$/, /\.props\.data\.(summary\.)?by_\w+\.\d+\.count: \d+ <> 1$/, /days_past_due: 252 <> 251$/, /\.data\.revenue\.paid_amount: \S+ <> 0$/, /\.data\.net_income: /, /\.data\.(start|end)_date: null <> /] });
test('sign in', async () => { await enter('super', 'repall', 'repsome', 'repbranch', 'finbranch', 'worker'); });
const YEAR = 'end_date=2026-12-30&start_date=2026-01-01'; const LONG = 'end_date=2027-12-31&start_date=2020-01-01'; const SPANS = ['', `?${YEAR}`, `?${LONG}`, '?start_date=2026-12-01', '?end_date=2026-12-15', '?end_date=2026-01-01&start_date=2026-12-31', '?end_date=&start_date='];
const id = (text) => sql(NEST_DB, text);
const PAGES = ['hr/employee-summary', 'hr/salary', 'hr/attendance', 'hr/leaves', 'projects/performance', 'projects/tasks', 'inventory/summary', 'inventory/asset-utilization', 'branches/performance', 'custodies/report', 'finance/financial-summary',
  'finance/trial-balance', 'finance/balance-sheet', 'finance/income-statement', 'finance/cash-flow', 'finance/accounts-receivable', 'finance/accounts-payable', 'finance/expense-report', 'finance/project-profitability'].map((page) => `/reports/${page}`);
/** Groups that the database makes come in any order. */
const byText = (a, b) => (JSON.stringify(a) < JSON.stringify(b) ? -1 : 1);
const tidy = (body) => { const data = body?.props?.data; if (body?.component === 'Reports/HR/AttendanceReport') data.by_employee.sort((a, b) => a.employee_id - b.employee_id); if (body?.component === 'Reports/Projects/TaskReport') for (const name of ['by_status', 'by_priority', 'by_project']) data[name].sort(byText); if (body?.component === 'Reports/Finance/FinancialSummary') { data.expenses.by_category.sort(byText); for (const [list, day] of [[data.revenue.invoices, 'invoice_date'], [data.expenses.expenses, 'expense_date'], [data.payments.payments, 'payment_date']]) list.sort((a, b) => (a[day] < b[day] ? 1 : a[day] > b[day] ? -1 : a.id - b.id)); } };
const read = async (t, who, pages, queries) => { for (const page of pages) for (const query of queries) await view(t, who, page + query, 'inertia', tidy); };

part('doors', async (t) => {
  for (const who of ['super', 'repall', 'repsome', 'repbranch', 'finbranch', 'worker']) await read(t, who, ['/reports', ...PAGES], ['']);
  await read(t, 'repbranch', ['/reports/branches/performance', '/reports/custodies/report'], [`?${LONG}`, '?branch_id=2', '?employee_id=953']);
});
part('people', async (t) => {
  await read(t, 'super', PAGES.slice(0, 4), SPANS);
  const [department, designation, employee, period] = [id('select department_id from users where tenant_id=1 and department_id is not null group by 1 order by count(*) desc limit 1'), id('select designation_id from users where designation_id is not null and tenant_id=1 limit 1'), '951', id('select fiscal_period_id from salaries where fiscal_period_id is not null limit 1') || '1'];
  await read(t, 'repall', PAGES.slice(0, 4), [`?department_id=${department}`, `?department_id=${department}&${LONG}`, `?designation_id=${designation}`, `?employee_id=${employee}&${LONG}`, `?fiscal_period_id=${period}`, `?end_date=2026-11-30&fiscal_period_id=${period}`, '?department_id=0', '?department_id=99999', '?department_id=']);
});
part('files', async (t) => {
  const order = (body) => { for (const [name, [head, ...rows]] of Object.entries(body?.sheets ?? {})) body.sheets[name] = [head, ...rows.sort(byText)]; };
  const department = id('select department_id from users where tenant_id=1 and department_id is not null group by 1 order by count(*) desc limit 1');
  for (const who of ['super', 'repall', 'repsome', 'repbranch', 'finbranch', 'worker']) for (const query of ['', '?format=xlsx', '?format=csv', `?department_id=${department}`, '?department_id=99999']) await view(t, who, `/reports/hr/employee-summary/export${query}`, 'html', order);
  await view(t, 'super', '/reports/hr/employee-summary/export?department_id=99999', 'inertia');
  for (const who of ['super', 'repall', 'repbranch', 'worker']) for (const query of ['', `?${LONG}`, `?${YEAR}`, '?branch_id=2', '?employee_id=953']) await t.test(`custodies ${query} as ${who}`, async () => {
    const files = [];
    for (const visitor of people[who]) {
      const db = visitor === people[who][1] ? NEST_DB : LARAVEL_DB;
      sql(db, 'delete from notifications');
      const answer = await visitor.send('GET', `/reports/custodies/export${query}`, { mode: 'html', headers: { Referer: `${visitor.base}/reports/custodies/report` } });
      const files_ = { status: answer.status, location: answer.location };
      if (who !== 'worker') {
        let path = ''; for (let n = 0; n < 100 && !path; n++) { await new Promise((done) => setTimeout(done, 100)); path = sql(db, "select coalesce((select coalesce(data::jsonb->>'path', data::jsonb->>'action_url', data::jsonb->>'url') from notifications where data::text like '%download%' limit 1), '')"); }
        const file = await visitor.send('GET', path.replace(/^https?:\/\/[^/]+/, ''), { mode: 'html' });
        order(file.body); Object.assign(files_, { name: file.file, body: file.body });
      }
      files.push(files_);
    }
    assert.deepEqual(files[1], files[0]);
  });
});
part('work', async (t) => {
  await read(t, 'super', PAGES.slice(4, 8), SPANS);
  for (const client of id('select distinct client_id from projects where client_id is not null order by 1 limit 4').split('\n')) await read(t, 'repsome', [PAGES[4]], [`?client_id=${client}`, `?client_id=${client}&${LONG}`]);
  for (const project of id('select distinct project_id from tasks order by 1 limit 4').split('\n')) await read(t, 'repall', [PAGES[5]], [`?project_id=${project}`]);
  await read(t, 'repall', [PAGES[5]], [`?assigned_to=${id('select assigned_to from tasks where assigned_to is not null limit 1')}`]); await read(t, 'repall', [PAGES[6]], ['?category_id=5', '?category_id=']);
});
part('money', async (t) => {
  await read(t, 'super', PAGES.slice(8, 11), SPANS); await read(t, 'repall', PAGES.slice(8, 11), SPANS.slice(0, 3)); await read(t, 'super', [PAGES[9]], ['?branch_id=1', '?branch_id=2', `?branch_id=1&${LONG}`, '?employee_id=953', '?end_date=nonsense&start_date=2026-01-01']);
  await read(t, 'super', PAGES.slice(11), SPANS); await read(t, 'super', PAGES.slice(12, 16), ['?date=2026-12-31', '?date=2026-06-30']); await read(t, 'repsome', PAGES.slice(17), ['?project_id=201', '?end_date=2027-12-31&project_id=201&start_date=2020-01-01', `?department_id=1&${LONG}`]);
});

if (process.env.ONLY === 'better') part('better', async (t) => {
  const read = async (who, path) => (await people[who][1].send('GET', path)).body.props;
  await t.test('groups are counted by their rows', async () => {
    const { data } = await read('super', '/reports/hr/employee-summary'); assert.equal(data.summary.by_department.reduce((all, row) => all + row.count, 0), data.summary.total_employees);
    const tasks = (await read('super', `/reports/projects/performance`)).data; assert.equal(tasks.by_status.reduce((all, row) => all + row.count, 0), tasks.total_projects);
  });
  await t.test('the last day of custodies is counted whole', async () => { assert.equal((await read('super', '/reports/custodies/report?end_date=2026-12-03&start_date=2026-12-03')).data.total_custodies, 1); });
  await t.test('the paid invoices are in the summary of money', async () => {
    const { data } = await read('super', `/reports/finance/financial-summary?${LONG}`); const paid = data.revenue.invoices.filter((row) => row.status === 'paid').reduce((all, row) => all + row.total, 0);
    assert.ok(paid > 0 && Math.abs(data.revenue.paid_amount - paid) < 0.05); assert.ok(Math.abs(data.net_income - (data.revenue.paid_amount - data.expenses.approved_amount - data.expenses.paid_amount)) < 0.01);
  });
  await t.test('a period alone opens the statements', async () => { const period = id('select min(id) from fiscal_periods where tenant_id=1'); for (const page of PAGES.slice(11, 15)) assert.equal(String((await read('super', `${page}?period_id=${period}`)).filters.period_id), period); });
  await t.test('another company sees none of it', async () => {
    both("update users set deleted_at=null, permissions='[\"reports.view\",\"hr.salaries.view_all\"]' where name='matother'"); await enter('matother');
    const all = await Promise.all(PAGES.map((page) => read('matother', `${page}?${LONG}`)));
    assert.deepEqual(all[0].data.employees.map((row) => row.name).filter((name) => ['worker', 'repall'].includes(name)), []); assert.equal(all[1].data.salaries.length, 0); assert.equal(all[9].data.custodies.length, 0);
    assert.ok(all[4].data.performance.every((row) => !row.project_name.includes('مشروع') || id(`select tenant_id from projects where id=${row.project_id}`) === '2')); assert.equal(all[10].data.revenue.invoices.filter((row) => id(`select tenant_id from invoices where id=${row.id}`) !== '2').length, 0);
  });
});
