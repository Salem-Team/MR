// The accounts: every report and screen on Laravel and NestJS, in every period and for every kind of user, then the rows the forms wrote.
// Same setup as web.mjs, on a database that also has seed-hr.sql, seed-crm.sql, seed-inventory.sql and seed-finance.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { idOf, LARAVEL_DB, NEST_DB, same, signIn, sql } from './visitors.mjs';

const RANDOM = /notifications\.\d+\.time_ago: |^\.body\.props\.notifications\.notifications\.\d+\.id: /;
/** Laravel counts the hours between two days, so it loses a day when the clocks change between them. */
const clocks = (line) => { const [, nest, laravel] = /days_past_due: (\d+) <> (\d+)$/.exec(line) ?? []; return nest !== undefined && Number(nest) - Number(laravel) === 1; };
/** A page refused for its branch: Laravel still lists the banks of every branch beside it. And it sends one refusal before it adds its own cache header. */
const refused = (line) => /^\.body\.props\.bank_account_options\.|^\.cache: "max-age=0/.test(line);
/** Laravel adds up in any order, so the last digits of a fraction move. */
const crumbs = (line) => { const [, nest, laravel] = /: (-?[\d.]+) <> (-?[\d.]+)$/.exec(line) ?? []; return nest !== undefined && Math.abs(Number(nest) - Number(laravel)) < 1e-6; };
const allow = (found) => found.filter((line) => !RANDOM.test(line) && !clocks(line) && !crumbs(line));
const at = (body, path) => path.split('.').reduce((found, key) => found?.[key], body?.props);
/** Laravel leaves rows that are equal in what they are sorted by in any order. */
const TIED = { 'data.by_category': 'category', 'data.by_project': 'project_id', 'data.by_department': 'department_id', 'data.by_payment_method': 'payment_method', 'data.projects': 'project_id', projects: 'id', departments: 'id', suppliers: 'id', clients: 'id', costCenters: 'id', byClient: 'name', rows: 'key', 'data.accounts': 'account_code', 'data.expenses.items': 'account_code', 'data.revenue.items': 'account_code', 'budgets': 'id', bankAccounts: 'id', analyses: 'id', 'data.invoices': 'invoice_number' };
const tidy = (body) => {
  body?.props?.notifications?.notifications.sort((a, b) => (a.title + a.message < b.title + b.message ? -1 : 1));
  for (const [path, key] of Object.entries(TIED)) { const list = at(body, path); if (Array.isArray(list)) list.sort((a, b) => (String(a[key]) < String(b[key]) ? -1 : 1)); }
  // Laravel also writes each request into the same table, so its rows have other numbers.
  for (const row of [...(body?.props?.detail?.log ?? []), ...(body?.props?.logs?.data ?? [])]) delete row.id;
  // The entry that closes a year: Laravel takes its lines, and its branch from the first of them, in any order.
  if (body?.props?.entry?.entry_type === 'Closing' || /^(عكس قيد: )?إقفال السنة/.test(body?.props?.entry?.description)) body.props.entry.lines = body.props.entry.lines.map(({ id: _id, line_order: _order, ...row }) => JSON.stringify(row)).sort();
  // Laravel sends every column of an entry with its accounts and the people behind it. NestJS sends what the list shows.
  const shown = ['id', 'entry_number', 'entry_date', 'description', 'status', 'entry_type', 'total_debit', 'total_credit', 'payment_method_label'];
  if (body?.component === 'Finance/JournalEntries/Index') body.props.entries.data = body.props.entries.data.map((row) => Object.fromEntries(shown.map((key) => [key, row[key]])));
  if (body?.component === 'Finance/FiscalPeriods/Index') for (const row of body.props.periods.data) row.closed_by = row.closed_by && { id: row.closed_by.id, name: row.closed_by.name };
  // Laravel shows the chart of every company in the database. NestJS keeps to the user's own.
  if (/ChartOfAccounts/.test(body?.component)) body.props.accounts = body.props.accounts?.filter((row) => ![322, 324].includes(row.id));
  for (const list of [body?.props?.modules, body?.props?.actions]) if (Array.isArray(list)) for (const row of list) row.amounts?.sort((a, b) => (a.currency < b.currency ? -1 : 1));
};
const people = {};
test('sign in', async () => { await Promise.all(['super', 'finboss', 'finview', 'finblind', 'finbranch', 'finother', 'manager', 'accounts', 'worker'].map(async (who) => { people[who] = await signIn(who); })); });
const sorted = (path) => { const [from, query] = path.split('?'); return query ? `${from}?${query.split('&').sort().join('&')}` : path; };
/** Laravel shows these tables of every company in the database; NestJS keeps to the user's own. */
const SHARED = ['petty-cash', 'reconciliations', 'government-invoices', 'chart-of-accounts'].map((name) => `/finance/${name}`);
const apart = (body) => { tidy(body); for (const name of ['modules', 'actions']) if (body?.props?.[name]) body.props[name] = body.props[name].filter((row) => !SHARED.includes(row.href.split('?')[0])); if (body?.props?.accounts) delete body.props.accounts; };
const view = (t, who, given, mode = 'inertia') => { const path = sorted(given); return t.test(`${path} ${mode} as ${who}`, () => same(people[who], 'GET', path, { mode, allow: mode === 'inertia' && REFUSED.test(`${who} ${path}`) ? (found) => allow(found).filter((line) => !refused(line)) : allow, tidy: who === 'finother' ? apart : tidy })); };
const views = async (t, who, paths) => { for (const one of who) for (const path of paths) await view(t, one, path); };
const only = process.env.ONLY?.split(',');
const part = (name, work) => (!only || only.includes(name)) && test(name, work);
/** Papers of the other branch. */
const REFUSED = /^finbranch \/finance\/(cost-centers\/302|budgets\/302|journal-entries\/(1011|1055|331))/;
const STAFF = ['super', 'finboss', 'finview', 'finblind', 'finbranch', 'finother', 'manager', 'accounts', 'worker'];
const today = new Date();
const day = (back) => new Date(today.getTime() - back * 86_400_000).toISOString().slice(0, 10);
const range = (from, to) => `start_date=${day(from)}&end_date=${day(to)}`;
const r = '/finance/reports';
/** The days a report is read for: what it opens on, a period, a bad period, a year, more than a year, one day, and days with nothing. */
const SPANS = ['', 'period_id=12', 'period_id=10', 'period_id=9999', range(120, 0), range(430, 60), range(12, 12), range(2000, 1900), `start_date=${day(10)}`, `period_id=11&${range(60, 30)}`];
const each = (path, more = '') => SPANS.map((span) => `${r}/${path}?${[span, more].filter(Boolean).join('&')}`.replace(/\?$/, ''));

part('statements', async (t) => {
  for (const name of ['trial-balance', 'balance-sheet', 'income-statement', 'cash-flow']) { await views(t, ['finboss'], each(name)); await views(t, STAFF, [`${r}/${name}`, `${r}/${name}?${range(430, 0)}`]); }
  await views(t, ['finboss'], [`${r}/balance-sheet?date=${day(45)}`, `${r}/balance-sheet?end_date=${day(45)}`, `${r}/balance-sheet?start_date=&end_date=`]);
  await view(t, 'finboss', `${r}/trial-balance`, 'html');
});
part('branch', async (t) => {
  // The branch on screen is kept in the session until another is chosen.
  for (const branch of ['1', '2']) for (const name of ['trial-balance', 'balance-sheet', 'income-statement', 'cash-flow', 'accounts-receivable', 'accounts-payable', 'expense-report', 'project-profitability', 'revenue', 'cost-centers', 'analyses', 'general-ledger?account_id=105', 'general-ledger?account_id=320', 'client-statement?client_id=216', 'branches', 'custom', '']) {
    await view(t, 'finboss', `${r}/${name}${name.includes('?') ? '&' : '?'}branch_id=${branch}&${name.startsWith('accounts') ? '' : range(430, 0)}`.replace('/?', '?').replace(/&$/, ''));
  }
  await views(t, ['finboss'], [`${r}/trial-balance`, '/finance', '/finance?branch_id=1&range=month', '/finance?branch_id=9999', '/finance?branch_id=2', '/finance?branch_id=']);
  await views(t, ['finbranch', 'manager'], ['branches', 'accounts-receivable', 'accounts-payable', 'client-statement?client_id=216', 'client-statement?client_id=209', 'general-ledger?account_id=105&period_id=12', 'general-ledger?account_id=101', 'project-profitability', 'revenue', 'analyses', 'cost-centers?center=201', 'expense-report'].map((name) => `${r}/${name}`));
  await views(t, ['finbranch'], ['/finance?branch_id=2', `${r}/trial-balance?branch_id=2`]);
});
part('ledger', async (t) => {
  await views(t, ['finboss'], each('general-ledger', 'account_id=105'));
  const more = [101, 102, 103, 301, 302, 303, 305, 306, 307, 309, 311, 312, 313, 314, 316, 318, 319, 320, 321, 322, 323, 9999].map((id) => `account_id=${id}`);
  await views(t, ['finboss'], [...more, 'account_id=313&analysis_id=301', 'account_id=313&analysis_id=302', 'account_id=313&analysis_id=305', 'account_id=309&analysis_id=305', 'account_id=301&client_id=216', 'account_id=309&client_id=211', 'account_id=309&client_id=208', 'account_id=105&client_id=216', 'account_id=103&supplier_id=201', 'account_id=106&supplier_id=202',
    'account_id=313&cost_center_id=201', 'account_id=309&cost_center_id=202&client_id=211', 'account_id=309&cost_center_id=&supplier_id=x'].map((q) => `${r}/general-ledger?${q}&${range(300, 0)}`));
  await views(t, STAFF, [`${r}/general-ledger`, `${r}/general-ledger?account_id=105`]);
});
part('owing', async (t) => {
  for (const name of ['accounts-receivable', 'accounts-payable']) { await views(t, STAFF, [`${r}/${name}`]); await views(t, ['finboss'], [`${r}/${name}?date=${day(29)}`, `${r}/${name}?date=${day(75)}`, `${r}/${name}?date=${day(500)}`, `${r}/${name}?date=2027-06-30`]); }
  const q = `${r}/client-statement`;
  await views(t, STAFF, [q, `${q}?client_id=216`]);
  for (const id of [205, 207, 208, 211, 212, 216, 217, 218, 9999]) await views(t, ['finboss'], [`${q}?client_id=${id}`, `${q}?client_id=${id}&${range(45, 3)}`, `${q}?client_id=${id}&start_date=${day(28)}`]);
  await views(t, ['finboss'], [`${q}?client_id=216&start_date=not-a-day&end_date=neither`, `${q}?client_id=`]);
});
part('spending', async (t) => {
  for (const name of ['expense-report', 'project-profitability', 'custom']) { await views(t, ['finboss'], each(name)); await views(t, STAFF, [`${r}/${name}`]); }
  for (const type of ['trial_balance', 'balance_sheet', 'cash_flow', 'expenses', 'x']) await views(t, ['finboss'], ['', 'period_id=11', range(200, 20)].map((q) => `${r}/custom?report_type=${type}&${q}`.replace(/&$/, '')));
  await views(t, ['finboss'], [`${r}/expense-report?project_id=201&${range(200, 0)}`, `${r}/expense-report?project_id=9999`, `${r}/expense-report?department_id=1&${range(200, 0)}`, `${r}/expense-report?project_id=&department_id=`,
    ...[201, 202, 301, 302, 9999].map((id) => `${r}/project-profitability?project_id=${id}&${range(430, 0)}`), `${r}/project-profitability?${range(500, 200)}`]);
});
part('income', async (t) => {
  for (const name of ['revenue', 'cost-centers', 'analyses', 'branches']) await views(t, STAFF, [`${r}/${name}`, `${r}/${name}?${range(430, 0)}`]);
  await views(t, ['finboss'], [`${r}/revenue?${range(430, 0)}&page=2`, `${r}/revenue?project_id=201`, `${r}/revenue?client_id=211`, `${r}/revenue?client_id=208&project_id=`, `${r}/revenue?client_id=211&project_id=202&${range(100, 0)}`, `${r}/revenue?${range(5, 40)}`, `${r}/cost-centers?center=none`, `${r}/cost-centers?center=201`, `${r}/cost-centers?center=303&start_date=${day(300)}`,
    `${r}/cost-centers?center=9999`, `${r}/cost-centers?end_date=${day(100)}`, `${r}/analyses?general=%D9%85%D9%82%D8%B1%20%D8%B1%D8%A6%D9%8A%D8%B3%D9%8A&${range(430, 0)}`, `${r}/analyses?general=x`, `${r}/branches?${range(30, 5)}`, `${r}/branches?start_date=${day(90)}`]);
});
part('overview', async (t) => {
  for (const path of ['/finance', r]) { await views(t, STAFF, [path]); await views(t, ['finboss', 'finview'], ['range=month', 'range=quarter', 'range=year', range(60, 10), range(0, 0), range(400, 300)].map((q) => `${path}?${q}`)); }
  await view(t, 'finboss', '/finance', 'html');
});

/** One change on both, then the page that shows what came of it. */
const step = async (t, who, method, path, body, look, referer = look) => {
  await t.test(`${method} ${path} ${JSON.stringify(body)?.slice(0, 140) ?? ''} as ${who}`, async () => {
    const answer = await same(people[who], method, path, { body, headers: (v) => ({ Referer: `${v.base}${referer}` }), allow: (found) => allow(found).filter((line) => (who !== 'finblind' && !REFUSED.test(`${who} ${path}`)) || !refused(line)) });
    // Both sort by the second a row was made, so rows of one second come in any order.
    if (body && answer.status < 400) await new Promise((done) => setTimeout(done, 1000 - (Date.now() % 1000)));
    // Laravel writes some rows before it refuses them, which uses up their numbers.
    if (path.startsWith('/finance/journal-entries')) both(['journal_entries', 'journal_entry_lines'].map((table) => `select setval('${table}_id_seq', (select max(id) from ${table}))`).join(';'));
    const seen = await same(people[who], 'GET', look, { allow: (found) => allow(found).filter((line) => !REFUSED.test(`${who} ${look}`) || !refused(line)), tidy });
    if (process.env.SHOW) console.log('SEEN', method, path, answer.status, answer.location, JSON.stringify([seen.body?.props?.errors, seen.body?.props?.flash]));
  });
};
const last = (table) => idOf(table, `id = (select max(id) from ${table})`);
const both = (text) => { for (const db of [LARAVEL_DB, NEST_DB]) sql(db, text); };
const SEES = ['super', 'finboss', 'finview', 'finblind', 'finbranch', 'manager', 'accounts', 'worker'];

part('centers', async (t) => {
  const at = '/finance/cost-centers';
  await views(t, [...SEES, 'finother'], [at, `${at}/create`, `${at}/301/edit`]);
  await views(t, ['finboss'], [`${at}?search=30`, `${at}?search=%D9%85%D8%B1%D9%83%D8%B2`, `${at}?search=nothing&page=2`, `${at}/302/edit`, `${at}/9999/edit`]); await view(t, 'finbranch', `${at}/302/edit`);
  const row = { code: 'CC-900', name: 'مركز جديد', branch_id: 1, is_active: true, sub_statements: ['أ', ' ب ', ''], expense_types: [], spend_parties: ['مورد'] };
  const add = (body, who = 'finboss') => step(t, who, 'POST', at, body, at, `${at}/create`);
  for (const body of [{}, { ...row, code: 'x'.repeat(51), name: 'x'.repeat(256), branch_id: 9999, is_active: 'x', sub_statements: 'x' }, { ...row, code: 'CC-301' }, { ...row, sub_statements: ['x'.repeat(256)] }, row, row, { ...row, code: 'CC-901', branch_id: null, is_active: 0 }]) await add(body);
  await add({ ...row, code: 'CC-902' }, 'finview'); await add({ ...row, code: 'CC-903', branch_id: 2 }, 'finbranch'); await add({ ...row, code: 'CC-904' }, 'finbranch'); await add({ ...row, code: 'CC-905' }, 'finblind');
  const id = idOf('cost_centers', "code='CC-900'");
  const put = (key, body, who = 'finboss') => step(t, who, 'PUT', `${at}/${key}`, body, at, `${at}/${key}/edit`);
  for (const body of [{}, { ...row, code: 'CC-301' }, { ...row, name: 'معدل', is_active: false, sub_statements: [] }, { code: 'CC-900', name: 'بلا قوائم', is_active: true }]) await put(id, body);
  await put(301, { ...row, code: 'CHANGED' }); await put(103, { ...row, code: 'CC-103', branch_id: 2 }); await put(103, { ...row, code: 'CC-103', branch_id: 1 }); await put(302, { ...row, code: 'CC-302' }, 'finbranch'); await put(id, { ...row, branch_id: 2 }, 'finbranch'); await put(id, row, 'finview'); await put(9999, row);
  for (const [key, who] of [[id, 'finview'], [301, 'finboss'], [103, 'finboss'], [302, 'finbranch'], [id, 'finboss'], [id, 'finboss'], [301, 'finother']]) await step(t, who, 'DELETE', `${at}/${key}`, undefined, at);
  await add(row);
});
part('budgets', async (t) => {
  const at = '/finance/budgets';
  await views(t, [...SEES, 'finother'], [at, `${at}/create`, `${at}/301`, `${at}/301/edit`]);
  await views(t, ['finboss'], ['year=2025', 'year=2026&type=expense', 'period=4', 'period=yearly&type=project', 'branch_id=1', 'branch_id=2', 'branch_id='].map((q) => `${at}?${q}`)); await views(t, ['finboss'], [302, 303, 304, 305, 306, 307, 308, 309, 9999].map((id) => `${at}/${id}`));
  await views(t, ['finbranch'], [302, 304, 305].map((id) => `${at}/${id}`)); await view(t, 'finboss', `${at}/302/edit`);
  const row = { type: 'expense', year: 2026, quarter: 1, project_id: 201, account_id: 313, amount: '1500.50', variance_reason: 'سبب' };
  const add = (body, who = 'finboss') => step(t, who, 'POST', at, body, `${at}?year=${body.year === 2027 ? 2027 : 2026}`, `${at}/create`);
  for (const body of [{}, { ...row, type: 'x', year: 1999, quarter: 5, project_id: 9999, account_id: 9999, amount: -1, variance_reason: 'x'.repeat(2001) }, { ...row, account_id: 309 }, { ...row, account_id: null }, { ...row, type: 'project', project_id: null }, row, row, { ...row, type: 'project', account_id: null, quarter: 2 }, { ...row, type: 'stores', quarter: 3 }, { ...row, type: 'sales', quarter: null, year: 2027 }, { ...row, year: 'x', amount: 'x' }]) await add(body);
  await add({ ...row, quarter: 2 }, 'finview'); await add({ ...row, quarter: 3 }, 'finblind'); await add({ ...row, quarter: 3, project_id: 202 }, 'finbranch'); await add({ ...row, quarter: 4 }, 'finbranch');
  const id = last('budgets');
  const put = (key, body, who = 'finboss') => step(t, who, 'PUT', `${at}/${key}`, body, at, `${at}/${key}/edit`);
  const approve = (key, who = 'finboss') => step(t, who, 'POST', `${at}/${key}/approve`, {}, at);
  await approve(id); await put(id, { ...row, quarter: 4, variance_reason: 'سبب آخر' }); await view(t, 'finboss', `${at}/${id}`); await put(id, { ...row, quarter: 4, amount: 20 }); await approve(id, 'finview'); await approve(id, 'finblind'); await approve(9999); await approve(id, 'finbranch'); await put(id, { ...row, quarter: 1 }); await put(id, row, 'finview'); await put(302, row, 'finbranch'); await put(301, {});
  for (const [key, who] of [[id, 'finview'], [id, 'finblind'], [302, 'finbranch'], [301, 'finother'], [id, 'finboss'], [id, 'finboss']]) await step(t, who, 'DELETE', `${at}/${key}`, undefined, at);
});
part('accounts', async (t) => {
  // Laravel leaves lines of one second in any order.
  both("update journal_entry_lines set created_at = timestamp '2026-01-01' + id * interval '1 minute'");
  const at = '/finance/chart-of-accounts';
  await views(t, SEES, [at, `${at}?account=313`, `${at}/create`, `${at}/313`, `${at}/313/edit`, `${at}/log`]);
  await views(t, ['finboss'], [...[101, 103, 105, 301, 302, 305, 307, 309, 312, 320, 321, 323, 9999].map((id) => `${at}?account=${id}`), ...['type=assets', 'type=equity', 'type=x', 'under=302', 'under=313', 'under=314', 'under=307', 'branch_id=1', 'branch_id=1&account=301', 'branch_id=2&account=320', 'branch_id='].map((q) => `${at}?${q}`), `${at}/105`, `${at}/301`, `${at}/320`, `${at}/9999`]);
  const row = { account_name: 'حساب جديد', account_type: 'expenses', parent_account_id: 313, branch_id: 1, description: 'وصف', opening_balance: 25.5, is_active: true, accepts_costs: true, activity_type: 'operating', cost_center_policy: 'optional', analysis_type: 'general', statement_impact: 'income_statement' };
  const add = (body, who = 'finboss') => step(t, who, 'POST', at, body, at);
  for (const body of [{}, { ...row, account_code: 'x'.repeat(21), account_name: 'x'.repeat(256), account_type: 'x', parent_account_id: 9999, branch_id: 9999, description: ['x'], opening_balance: -1, is_active: 'x', accepts_costs: 'x', activity_type: 'x', cost_center_policy: 'x', analysis_type: 'x', statement_impact: 'x' }, { ...row, account_code: '5200' }, { ...row, activity_type: 'other' }, { ...row, account_type: 'assets' }, { ...row, statement_impact: 'balance_sheet' }, { ...row, activity_type: null },
    row, { ...row, account_code: '5777', activity_type: 'other', activity_type_other: 'نشاط خاص' }, { account_name: 'بلا نوع', parent_account_id: 302 }, { account_name: 'قرض بنكي', account_type: 'liabilities' }, { account_name: 'معدات ثقيلة', account_type: 'assets', opening_balance: null }, { account_name: 'احتياطي', account_type: 'equity', activity_type_other: 'x' }]) await add(body);
  await add(row, 'finview'); await add({ ...row, branch_id: 2 }, 'finbranch'); await add({ ...row, account_name: 'حساب الفرع' }, 'finbranch'); await add({ ...row, account_name: 'بلا مبالغ' }, 'finblind');
  const [id, free] = [idOf('chart_of_accounts', "account_name='حساب جديد' and account_code<>'5777'"), idOf('chart_of_accounts', "account_code='5777'")];
  await views(t, ['finboss'], [`${at}/${id}`, `${at}?account=${id}`]);
  const put = (key, body, who = 'finboss') => step(t, who, 'PUT', `${at}/${key}`, body, `${at}?account=${key}`);
  const full = { ...row, account_code: '5799' };
  for (const body of [{}, row, { ...full, account_code: '5200' }, { ...full, opening_balance: null }, full, { ...full, opening_balance: 100, account_name: 'اسم آخر' }, { ...full, parent_account_id: id }, { ...full, account_type: 'revenue', parent_account_id: null, statement_impact: undefined }, { account_code: '5799', account_name: 'اسم فقط', account_type: 'revenue' }]) await put(id, body);
  await put(313, { ...full, account_code: '5200', parent_account_id: 314 }); await put(313, { account_code: '5200', account_name: 'إيجار', account_type: 'assets' }); await put(313, { account_code: '5200', account_name: 'إيجار', account_type: 'expenses', is_active: false }); await put(319, { account_code: '5999', account_name: 'حساب موقوف', account_type: 'expenses', is_active: true });
  await put(320, { account_code: '1103', account_name: 'بنك ب', account_type: 'assets', opening_balance: 7100 }); await put(321, { account_code: '1104', account_name: 'خزنة ب', account_type: 'assets', opening_balance: 950, branch_id: 2 }); await put(id, full, 'finview'); await put(9999, full);
  const move = (key, body, who = 'finboss') => step(t, who, 'PATCH', `${at}/${key}/parent`, body, `${at}?account=${key}`);
  for (const [key, body] of [[free, {}], [314, { parent_account_id: free }], [314, { parent_account_id: 314 }], [free, { parent_account_id: 314 }], [314, { parent_account_id: 301 }], [314, { parent_account_id: 9999 }], [314, { parent_account_id: 'x' }], [free, { parent_account_id: 315 }], [314, { parent_account_id: null }], [314, { parent_account_id: 313 }]]) await move(key, body);
  await move(314, { parent_account_id: null }, 'finview'); await move(314, { parent_account_id: null }, 'finbranch');
  const word = (method, key, body, who = 'finboss') => step(t, who, method, `${at}/313/analyses${key}`, body, `${at}?account=313`);
  for (const body of [{}, { name: 'x'.repeat(151) }, { name: 'عام   جديد' }, { name: 'عام جديد' }, { name: 'خاص', parent_id: 301 }, { name: 'خاص', parent_id: 'x' }]) await word('POST', '', body);
  const [general, special] = [idOf('account_analyses', "name='عام جديد'"), idOf('account_analyses', "name='خاص'")];
  await word('POST', '', { name: 'ممنوع' }, 'finview'); await word('PATCH', `/${special}`, { name: 'خاص منقول', parent_id: general }); await word('PATCH', `/${general}`, { name: 'عام', parent_id: 301 }); await word('PATCH', `/${general}`, { name: 'مقر رئيسي' }); await word('PATCH', `/${general}`, { name: 'عام معدل' }); await word('PATCH', '/304', { name: 'حساب آخر' });
  for (const key of [301, 302, special, general, 9999]) await word('DELETE', `/${key}`);
  for (const [key, who] of [[free, 'finview'], [313, 'finboss'], [101, 'finboss'], [105, 'finboss'], [302, 'finboss'], [316, 'finboss'], [319, 'finboss'], [id, 'finboss'], [free, 'finboss'], [free, 'finboss']]) await step(t, who, 'DELETE', `${at}/${key}`, undefined, at);
  await views(t, ['finboss'], [`${at}/log`, `${at}/log?account=313`, `${at}/log?action=updated&start_date=${day(0)}`, `${at}/log?action=analysis&end_date=${day(0)}`, `${at}/log?account=${free}`, '/finance/reports/balance-sheet']);
});
part('periods', async (t) => {
  const at = '/finance/fiscal-periods';
  await views(t, [...SEES, 'finother'], [at, `${at}/create`, `${at}/12`, `${at}/1`, `${at}/12/edit`]);
  await views(t, ['finboss'], ['year=2026', 'year=2027&status=Open', 'status=Closed&per_page=3&page=2', 'sort=period_name&direction=asc', 'sort=status', 'sort=notes'].map((q) => `${at}?${q}`)); await view(t, 'finboss', `${at}/9999`);
  const row = { period_name: 'فترة', start_date: '2024-01-01', end_date: '2024-01-31', fiscal_year: 2024, period_number: 1 };
  const add = (body, who = 'finboss') => step(t, who, 'POST', at, body, at, `${at}/create`);
  for (const body of [{}, { fiscal_year: 1999 }, { fiscal_year: 2024 }, { ...row, period_name: 'x'.repeat(256), end_date: '2024-01-01', period_number: 13 }, { ...row, start_date: 'x', end_date: 'x' }, { ...row, start_date: '2026-12-10', end_date: '2027-01-10' }, row]) await add(body);
  await add(row, 'finview'); await add({ ...row, fiscal_year: 2023, start_date: '2023-01-01', end_date: '2023-01-31' }, 'finbranch');
  const year = (y, what, who = 'finboss') => step(t, who, 'POST', `/finance/fiscal-years/${y}/${what}`, {}, at);
  for (const who of ['finview', 'finblind', 'finbranch', 'accounts']) { await year(2026, 'undo-close', who); await year(2026, 'close', who); }
  await year(2026, 'close'); await year(2020, 'close'); await year(2025, 'undo-close'); await year(2026, 'undo-close'); await year(2026, 'undo-close'); await year(2027, 'close'); await year(2026, 'close');
  for (const body of [row, { ...row, start_date: '2024-02-01', end_date: '2024-02-29' }, row]) await add(body);
  await add({ fiscal_year: 2025, create_all_periods: true }); await add({ fiscal_year: 2025, create_all_periods: '1' });
  const id = idOf('fiscal_periods', 'fiscal_year=2024');
  const put = (key, body, who = 'finboss') => step(t, who, 'PUT', `${at}/${key}`, body, `${at}/${key}`, `${at}/${key}/edit`);
  for (const [key, body] of [[id, {}], [id, { ...row, period_name: 'اسم آخر', notes: 'ملاحظة' }], [id, { ...row, end_date: '2025-06-01' }], [12, { ...row, period_name: 'ديسمبر', start_date: '2026-12-01', end_date: '2026-12-15' }], [1, row], [9999, row]]) await put(key, body);
  await put(id, row, 'finview');
  const act = (key, what, body = {}, who = 'finboss') => step(t, who, 'POST', `${at}/${key}/${what}`, body, `${at}/${key}`, at);
  await act(12, 'close'); await act(11, 'close', { notes: 'إقفال نوفمبر' }); await act(11, 'close'); await act(10, 'close', { notes: ['x'] }); await act(11, 'reopen', {}, 'finview'); await act(11, 'reopen'); await act(11, 'reopen'); await act(10, 'close', {}, 'finbranch'); await act(9999, 'close');
  both("delete from journal_entries where status='draft' and tenant_id=1");
  await year(2026, 'close'); await year(2024, 'close'); await year(2025, 'close'); await year(2025, 'close'); await view(t, 'finboss', at); await year(2026, 'close'); await year(2025, 'undo-close'); await act(12, 'reopen'); await act(24, 'close');
  const closing = last('journal_entries'); await view(t, 'finboss', `/finance/journal-entries/${closing}`); await step(t, 'finboss', 'POST', `/finance/journal-entries/${closing}/reverse`, { reason: 'x' }, at);
  await add({ ...row, period_number: 2, start_date: '2024-02-01', end_date: '2024-02-29' });
  await views(t, ['finboss'], [`/finance/reports/balance-sheet`, '/finance/reports/trial-balance?period_id=12', at]);
  await year(2026, 'undo-close'); await act(12, 'reopen'); await view(t, 'finboss', '/finance/reports/income-statement');
  for (const [key, who] of [[id, 'finview'], [1, 'finboss'], [12, 'finboss'], [id, 'finboss'], [id, 'finboss']]) await step(t, who, 'DELETE', `${at}/${key}`, undefined, at);
});
part('entries', async (t) => {
  const at = '/finance/journal-entries';
  await views(t, [...SEES, 'finother'], [at, `${at}/create`, `${at}/330`, `${at}/330/edit`]);
  await views(t, ['finboss'], ['search=JE-S-3', 'search=%D9%82%D9%8A%D8%AF', 'status=draft', `date_from=${day(40)}&date_to=${day(5)}`, 'sort=total_debit&direction=asc', 'sort=entry_number', 'sort=nothing&per_page=5&page=3', 'branch_id=1', 'branch_id=2&status=posted', 'branch_id=', 'status=x'].map((q) => `${at}?${q}`));
  await views(t, ['finboss'], [301, 302, 305, 309, 313, 320, 325, 326, 327, 328, 329, 331, 332, 334, 335, 336, 337, 1055, 9999].map((id) => `${at}/${id}`)); await views(t, ['finboss'], [`${at}/301/edit`, `${at}/1055/edit`]); await views(t, ['finbranch'], [`${at}/1011`, `${at}/1022`, `${at}/331`]);
  const lines = [{ account_id: 313, debit_amount: 100.555, credit_amount: null, description: 'سطر', cost_center_id: 201, analysis_id: 302, notes: 'ن' }, { account_id: 105, credit_amount: '100.555', debit_amount: 0, client_id: 216, supplier_id: 202 }];
  const row = { entry_date: day(1), description: 'قيد يدوي', narration: 'شرح', branch_id: null, lines };
  const swap = (n, more) => ({ ...row, lines: lines.map((line, i) => (i === n ? { ...line, ...more } : line)) });
  const add = (body, who = 'finboss') => step(t, who, 'POST', at, body, at, `${at}/create`);
  for (const body of [{}, { ...row, entry_date: 'x', description: 'x'.repeat(1001), narration: ['x'], branch_id: 9999, lines: [lines[0]] }, { ...row, lines: [{}, {}] }, { ...row, lines: 'x' }, swap(0, { account_id: 9999, debit_amount: -1, credit_amount: 'x', description: 'x'.repeat(501), notes: 'x'.repeat(501), cost_center_id: 9999, supplier_id: 9999, client_id: 9999, analysis_id: 'x', tax_rate: 101, tax_amount: -1 }),
    swap(1, { account_id: 302 }), swap(1, { account_id: 319 }), swap(1, { debit_amount: 5 }), swap(1, { credit_amount: 0 }), swap(1, { credit_amount: 99 }), swap(0, { account_id: 312, analysis_id: null, cost_center_id: null }), swap(1, { account_id: 305, cost_center_id: 201 }), swap(0, { analysis_id: 304 }), { ...row, entry_date: '2026-05-05' }, { ...row, entry_date: '2030-05-05' },
    row, { ...row, branch_id: 2, narration: null }, swap(1, { account_id: 321 }), { ...row, lines: [{ account_id: 313, debit_amount: 100, tax_rate: 14 }, { account_id: 105, credit_amount: 114 }] }, { ...row, lines: [{ account_id: 105, debit_amount: 100 }, { account_id: 309, credit_amount: 90, tax_amount: 10, cost_center_id: 202 }] }, { ...row, lines: [{ account_id: 313, debit_amount: 100, tax_rate: 14 }, { account_id: 105, credit_amount: 100 }] }]) await add(body);
  await add(row, 'finview'); await add({ ...row, branch_id: 2 }, 'finbranch'); await add({ ...row, branch_id: 1 }, 'finbranch'); await add(swap(0, { cost_center_id: 302 }), 'finbranch'); await add({ ...row, branch_id: 1 }, 'finblind');
  const [id] = [last('journal_entries')]; const taxed = idOf('journal_entries', "description='قيد يدوي' and total_debit=114");
  await views(t, ['finboss'], [`${at}/${id}`, `${at}/${id}/edit`, `${at}/${taxed}`, `${at}/${taxed}/edit`]);
  const put = (key, body, who = 'finboss') => step(t, who, 'PUT', `${at}/${key}`, body, `${at}/${key}`, `${at}/${key}/edit`);
  const act = (key, what, body = {}, who = 'finboss') => step(t, who, 'POST', `${at}/${key}/${what}`, body, `${at}/${key}`);
  await act(id, 'approve'); await act(id, 'approve'); await act(id, 'approve', {}, 'finview');
  for (const body of [{}, { ...row, branch_id: 1, description: 'معدل' }, { ...swap(0, { debit_amount: 50, analysis_id: null }), lines: [{ ...lines[0], debit_amount: 50, analysis_id: null }, { ...lines[1], credit_amount: 50 }] }, { ...row, entry_date: '2026-05-05' }]) await put(id, body);
  await put(301, row); await put(1055, row); await put(1011, row); await put(1011, row, 'finbranch'); await put(id, row, 'finview'); await put(9999, row);
  await act(id, 'post', {}, 'finview'); await act(1011, 'post', {}, 'finbranch'); await act(1055, 'post'); await act(1022, 'post'); await act(id, 'post'); await act(id, 'post'); await act(taxed, 'post'); await act(9999, 'post');
  await act(taxed, 'reverse', {}, 'finview'); await act(taxed, 'reverse'); await act(taxed, 'reverse', { reason: 'x'.repeat(501) }); await act(330, 'reverse', { reason: 'س' }); await act(taxed, 'reverse', { reason: 'خطأ في المبلغ' }); await act(taxed, 'reverse', { reason: 'س' });
  await view(t, 'finboss', `${at}/${last('journal_entries')}`); await act(last('journal_entries'), 'reverse', { reason: 'س' });
  for (const key of [201, 301, 302, 305, 309, 313, 320, 325, 329, 332, 334, 336, 1058, 1004]) await act(key, 'reverse', { reason: 'تجربة' });
  for (const [key, who] of [[331, 'finview'], [331, 'finbranch'], [301, 'finboss'], [1055, 'finboss'], [331, 'finboss'], [331, 'finboss'], [330, 'finother']]) await step(t, who, 'DELETE', `${at}/${key}`, undefined, at);
  await views(t, ['finboss'], [at, '/finance/reports/trial-balance', `/finance/reports/general-ledger?account_id=105&${range(300, 0)}`]);
});

test('both wrote the same rows', { skip: only && !only.some((name) => ['centers', 'budgets', 'periods', 'entries', 'accounts'].includes(name)) }, () => {
  const plain = (table, drop = '', where = '') => `select to_jsonb(x) - '{created_at,updated_at,deleted_at${drop}}'::text[], ${/deleted_at/.test(sql(NEST_DB, `select column_name from information_schema.columns where table_name='${table}'`)) ? 'x.deleted_at is null' : '1'} from ${table} x ${where}`;
  const rows = {
    centers: plain('cost_centers'), budgets: plain('budgets', ',approved_at'), periods: plain('fiscal_periods', ',closed_at'), entries: plain('journal_entries', ',posted_at,approved_at').replace('to_jsonb(x)', "to_jsonb(x) - (case when x.reference_type = 'fiscal_year_close' then 'branch_id' else '' end)"), banks: plain('bank_accounts'), // Laravel gives a new account no company, then passes it over when a period closes.
    balances: plain('account_balances', ',id', 'where x.account_id < 5000'),
    // Laravel leaves the lines that close a year in any order, and gives them numbers in that order.
    lines: plain('journal_entry_lines', ',id,line_order'),
    // Laravel leaves the company of a new account and its analyses empty.
    accounts: plain('chart_of_accounts', ',tenant_id'), analyses: plain('account_analyses', ',tenant_id'),
    // The times inside are left out, and so are Laravel's rows for totals still being added up.
    audit: `select model_type,model_id,action,user_id,description,jsonb_strip_nulls(old_values::jsonb - '{closed_at,created_at,updated_at,approved_at,posted_at,fiscal_period,fiscal_period_id,entry_type}'::text[]),(new_values::jsonb - '{closed_at,created_at,updated_at,approved_at,posted_at,fiscal_period,fiscal_period_id,entry_type}'::text[]),count(*) from audit_logs where action not in ('login','logout') and model_type<>'web_request' and description<>'تغيير في المبالغ' group by 1,2,3,4,5,6,7`,
  };
  const found = Object.entries(rows).flatMap(([name, text]) => {
    const [laravel, nest] = [LARAVEL_DB, NEST_DB].map((db) => sql(db, text).split('\n').sort());
    return [...nest.filter((r) => !laravel.includes(r)).map((r) => `${name} NestJS: ${r}`), ...laravel.filter((r) => !nest.includes(r)).map((r) => `${name} Laravel: ${r}`)];
  });
  assert.equal(found.length, 0, `\n${found.slice(0, 24).join('\n')}`);
});
