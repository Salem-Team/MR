// The accounts: every report and screen on Laravel and NestJS, in every period and for every kind of user, then the rows the forms wrote.
// Same setup as web.mjs, on a database that also has seed-hr.sql, seed-crm.sql, seed-inventory.sql and seed-finance.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { bare, samePaper } from './steps.mjs';
import { FILES, idOf, LARAVEL_DB, NEST_DB, same, signIn, sql } from './visitors.mjs';

const RANDOM = /notifications\.\d+\.time_ago: |^\.body\.props\.notifications\.notifications\.\d+\.id: /;
/** Laravel counts the hours between two days, so it loses a day when the clocks change between them. */
const clocks = (line) => { const [, nest, laravel] = /days_past_due: (\d+) <> (\d+)$/.exec(line) ?? []; return nest !== undefined && Number(nest) - Number(laravel) === 1; };
/** A page refused for its branch: Laravel still lists the banks of every branch beside it. And it sends one refusal before it adds its own cache header. */
const refused = (line) => /^\.body\.props\.bank_account_options\.|^\.cache: "max-age=0/.test(line);
/** Laravel adds up in any order, so the last digits of a fraction move. */
const crumbs = (line) => { const [, nest, laravel] = /: (-?[\d.]+) <> (-?[\d.]+)$/.exec(line) ?? []; return nest !== undefined && Math.abs(Number(nest) - Number(laravel)) < 1e-6; };
const allow = (found) => found.filter((line) => !RANDOM.test(line) && !clocks(line) && !crumbs(line));
/** What one kind of user sees on one screen that Laravel gets wrong. */
const KNOWN = [
  // Laravel looks for a contract, project or department in every company.
  [/^finother \/finance\/(invoices|expenses)$/, /\.errors\.(contract_id|project_id|department_id): .* <> undefined$/],
  // The column takes 255 letters; Laravel allows 500 and then breaks.
  [/^finboss \/finance\/client-files\/302/, /errors\.description(\.0)?: .*255.* <> .*500/],
  // Laravel counts the custodies of every company here.
  [/^finother \/finance\/ai-cfo/, /\.custody_distribution\./],
  // Two banks on one account, one of them in the other branch: Laravel no longer sees that they share it, and shows the money of both as that of one.
  [/^finbranch \/finance\/bank-accounts/, /bankAccounts\.data\.\d+\.balance(_currency)?: |stats\.balances\.\d+/],
];
const known = (who, path) => (line) => KNOWN.some(([where, what]) => where.test(`${who} ${path}`) && what.test(line));
const at = (body, path) => path.split('.').reduce((found, key) => found?.[key], body?.props);
/** Laravel leaves rows that are equal in what they are sorted by in any order. */
const TIED = { 'data.by_category': 'category', 'data.by_project': 'project_id', 'data.by_department': 'department_id', 'data.by_payment_method': 'payment_method', 'data.projects': 'project_id', projects: 'id', departments: 'id', suppliers: 'id', clients: 'id', costCenters: 'id', byClient: 'name', rows: 'key', 'data.accounts': 'account_code', ...Object.fromEntries(['assets.current', 'assets.fixed', 'liabilities.current', 'equity.accounts'].map((list) => [`data.${list}`, 'account_code'])), 'data.expenses.items': 'account_code', 'data.revenue.items': 'account_code', 'budgets': 'id', bankAccounts: 'id', invoices: 'id', moneyAccounts: 'value', analyses: 'id', 'data.invoices': 'invoice_number', entities: 'id', 'statement.movements': 'id', 'dashboard.analysis.employee_expense_totals': 'user_id', 'dashboard.charts.employee_expense_tracking': 'user_id', 'dashboard.profit_loss_summary.expense_by_employee': 'user_id', 'dashboard.charts.top_spending_categories': 'category', 'dashboard.profit_loss_summary.expense_by_category': 'category', 'dashboard.audit.findings': 'message', 'dashboard.alerts': 'message', alerts: 'message' };
const elsewhere = new Set(sql(LARAVEL_DB, 'select name from users where tenant_id = 2').split('\n'));
const tidy = (body) => {
  body?.props?.notifications?.notifications.sort((a, b) => (a.title + a.message < b.title + b.message ? -1 : 1));
  for (const [path, key] of Object.entries(TIED)) { const list = at(body, path); if (Array.isArray(list)) list.sort((a, b) => (String(a[key]) < String(b[key]) ? -1 : 1)); }
  // Laravel also writes each request into the same table, so its rows have other numbers.
  for (const row of [...(body?.props?.detail?.log ?? []), ...(body?.props?.logs?.data ?? [])]) delete row.id;
  // The entry that closes a year: Laravel takes its lines, and its branch from the first of them, in any order.
  if (body?.props?.entry?.entry_type === 'Closing' || /^(عكس قيد: )?إقفال السنة/.test(body?.props?.entry?.description)) body.props.entry.lines = body.props.entry.lines.map(({ id: _id, line_order: _order, ...row }) => JSON.stringify(row)).sort();
  // Laravel sends every column of an entry with its accounts and the people behind it. NestJS sends what the list shows.
  delete body?.props?.idempotencyKey;
  // Analyses made together get their numbers in another order.
  const analyses = body?.props?.detail?.analyses; if (analyses) { const names = new Map(analyses.map((row) => [row.id, row.name])); body.props.detail.analyses = analyses.map((row) => ({ ...row, id: names.get(row.id), parent_id: names.get(row.parent_id) ?? null })).sort((a, b) => (`${a.parent_id} ${a.id}` < `${b.parent_id} ${b.id}` ? -1 : 1)); }
  const paper = body?.props?.expense; if (paper) for (const key of ['receipt_file', 'receipt_file_url']) if (paper[key]) paper[key] = unnamed(paper[key]);
  if (body?.props?.offerDocument) body.props.offerDocument = bare(body.props.offerDocument);
  // Laravel adds the whole client to every contract in the list. The form uses these alone.
  if (/^Finance\/Invoices/.test(body?.component)) body.props.contracts = body.props.contracts?.map(({ id, contract_number, subject, client_id, status }) => ({ id, contract_number, subject, client_id, status }));
  const shown = ['id', 'entry_number', 'entry_date', 'description', 'status', 'entry_type', 'total_debit', 'total_credit', 'payment_method_label'];
  if (body?.component === 'Finance/JournalEntries/Index') body.props.entries.data = body.props.entries.data.map((row) => Object.fromEntries(shown.map((key) => [key, row[key]])));
  if (body?.component === 'Finance/FiscalPeriods/Index') for (const row of body.props.periods.data) row.closed_by = row.closed_by && { id: row.closed_by.id, name: row.closed_by.name };
  // Laravel shows the chart of every company in the database. NestJS keeps to the user's own.
  if (/ChartOfAccounts/.test(body?.component)) body.props.accounts = body.props.accounts?.filter((row) => ![322, 324].includes(row.id));
  if (/BankAccounts|ChartOfAccounts/.test(body?.component)) body.props.accounts = body.props.accounts?.filter((row) => ![322, 324].includes(row.id) && row.account_name !== 'Other');
  for (const column of body?.props?.board ?? []) column.cheques.sort((a, b) => a.id - b.id); // Laravel leaves cheques due on one day in any order.
  if (Array.isArray(body?.transactions)) body.transactions = body.transactions.map((row) => JSON.stringify(row)).sort(); // A bank's movements of one day, in any order.
  if (/^Finance\/AICfo/.test(body?.component) && body.props.dashboard) { delete body.props.dashboard.generated_at; delete body.props.dashboard.analysis.as_of; }
  // Laravel does not write whose these papers are, and lists the people of every company in their forms.
  if (/^Finance\/PettyCash/.test(body?.component)) body.props.employees = body.props.employees?.filter((name) => !elsewhere.has(name));
  if (/^Finance\/ClientFiles/.test(body?.component)) for (const row of [body.props.clientFile, ...(body.props.clientFiles?.data ?? [])]) if (row) { delete row.tenant_id; delete row.entries; delete row.file_invoices; }
  // Laravel sends the whole account and the whole user behind a reconciliation. NestJS sends what the screen shows.
  if (/^Finance\/Reconciliations/.test(body?.component)) for (const row of [body.props.reconciliation, ...(body.props.reconciliations?.data ?? [])]) if (row) {
    delete row.tenant_id; row.reconciled_by &&= { id: row.reconciled_by.id, name: row.reconciled_by.name }; row.account &&= { id: row.account.id, account_code: row.account.account_code, account_name: row.account.account_name };
  }
  if (body?.component === 'Finance/Treasury/Index') body.props.accounts.sort((a, b) => a.account_id - b.account_id);
  for (const list of [body?.props?.modules, body?.props?.actions]) if (Array.isArray(list)) for (const row of list) row.amounts?.sort((a, b) => (a.currency < b.currency ? -1 : 1));
};
/** Stored files have names made at random. */
const unnamed = (text) => text.replace(/[A-Za-z0-9]{40}(?=\.)|\d{10}_[A-Za-z0-9]{10}(?=\.)/g, 'NAME');
const people = {};
test('sign in', async () => { await Promise.all(['super', 'finboss', 'finview', 'finblind', 'finbranch', 'finother', 'finquote', 'manager', 'accounts', 'worker'].map(async (who) => { people[who] = await signIn(who); })); });
const sorted = (path) => { const [from, query] = path.split('?'); return query ? `${from}?${query.split('&').sort().join('&')}` : path; };
/** Laravel shows these tables of every company in the database; NestJS keeps to the user's own. */
const SHARED = ['petty-cash', 'reconciliations', 'government-invoices', 'chart-of-accounts'].map((name) => `/finance/${name}`);
const apart = (body) => { tidy(body); for (const name of ['modules', 'actions']) if (body?.props?.[name]) body.props[name] = body.props[name].filter((row) => !SHARED.includes(row.href.split('?')[0])); if (body?.props?.accounts) delete body.props.accounts; };
const view = (t, who, given, mode = 'inertia') => { const path = sorted(given); return t.test(`${path} ${mode} as ${who}`, () => same(people[who], 'GET', path, { mode, allow: mode === 'inertia' && REFUSED.test(`${who} ${path}`) ? (found) => allow(found).filter((line) => !refused(line) && !known(who, path)(line)) : (found) => allow(found).filter((line) => !known(who, path)(line)), tidy: who === 'finother' ? apart : tidy })); };
const views = async (t, who, paths) => { for (const one of who) for (const path of paths) await view(t, one, path); };
const only = process.env.ONLY?.split(',');
const part = (name, work) => (!only || only.includes(name)) && test(name, work);
/** Papers of the other branch. */
const REFUSED = /^finbranch \/finance\/(cost-centers\/302|budgets\/302|journal-entries\/(1011|1055|331)|invoices\/303|payments\/303|expenses\/303|bank-accounts\/30[12]|bank-instruments\/301|treasury\/transfers\/303|price-quotes\/201|petty-cash\/(3\d\d|950)(\/edit)?|government-invoices\/(310|950))|^manager \/finance\/(payments$|bank-instruments\/301|price-quotes\/201|petty-cash\/(3\d\d\/edit|950)|government-invoices\/(310|950))/;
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

const PAPERS = ['invoices', 'payments', 'expenses', 'bank_accounts', 'cash_transfers', 'chart_of_accounts', 'dashboard_event_feed', 'client_activities',
  'vouchers', 'suppliers', 'supplier_invoices', 'supplier_payments', 'liabilities', 'liability_payments', 'cheques', 'bank_instruments', 'bank_instrument_movements', 'progress_claims',
  'credit_notes', 'price_quotes', 'petty_cashes', 'government_invoices', 'reconciliations', 'bank_statement_lines', 'client_files', 'settlement_entries', 'client_file_invoices', 'client_file_invoice_payments', 'calendar_events'];
/** One change on both, then the page that shows what came of it. */
const step = async (t, who, method, path, body, look, referer = look, { files } = typeof referer === 'object' ? referer : {}) => {
  if (typeof referer === 'object') referer = look;
  await t.test(`${method} ${path} ${JSON.stringify(body)?.slice(0, 140) ?? ''} as ${who}`, async () => {
    const answer = await same(people[who], method, path, { body, files, headers: (v) => ({ Referer: `${v.base}${referer}` }), allow: (found) => allow(found).filter((line) => (who !== 'finblind' && !REFUSED.test(`${who} ${path}`)) || !refused(line)), tidy });
    // Both sort by the second a row was made, so rows of one second come in any order.
    if (body && answer.status < 400) await new Promise((done) => setTimeout(done, 1000 - (Date.now() % 1000)));
    // Laravel writes some rows before it refuses them, which uses up their numbers.
    const papers = /^\/finance\/(invoices|payments|expenses|bank-|treasury|vouchers|suppliers|supplier-|liabilities|cheques|facilities|guarantees|letters|client-claims|subcontractor-claims|progress-claims|credit-notes|price-quote|petty-cash|government-invoices|reconciliations|client-files|supply-orders)/.test(path) ? PAPERS : [];
    if (path.startsWith('/finance/journal-entries') || papers.length) both(['journal_entries', 'journal_entry_lines', ...papers].map((table) => `select setval('${table}_id_seq', (select max(id) from ${table}))`).join(';'));
    const seen = await same(people[who], 'GET', look, { tidy, allow: (found) => allow(found).filter((line) => (!REFUSED.test(`${who} ${look}`) || !refused(line)) && !known(who, look)(line) && !known(who, path)(line)
      // Laravel keeps the counts above the invoices for two minutes. NestJS counts them each time.
      && !(look === '/finance/invoices' && /^\.body\.props\.stats\./.test(line))) });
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

/** A form screen for papers: what each kind of user sees, and helpers that send one change and look at the paper after it. */
/** `bare`: the paper has no page of its own. */
const papers = (t, at, bare = false) => ({
  add: (body, who = 'finboss', look = at) => step(t, who, 'POST', at, body, look, `${at}/create`), put: (key, body, who = 'finboss') => step(t, who, 'PUT', `${at}/${key}`, body, bare ? at : `${at}/${key}`, bare ? at : `${at}/${key}/edit`), drop: (key, who = 'finboss') => step(t, who, 'DELETE', `${at}/${key}`, undefined, at),
});
const x = (n) => 'x'.repeat(n);
part('invoices', async (t) => {
  const at = '/finance/invoices'; const { add, put, drop } = papers(t, at);
  await views(t, [...SEES, 'finother'], [at, `${at}/create`, `${at}/301`, `${at}/301/edit`]);
  await views(t, ['finboss'], ['search=INV-30', 'search=%D8%B9%D9%85%D9%8A%D9%84', 'status=sent', 'client_id=216', 'client_id=x', 'client_id=', 'sort=total&direction=asc', 'search=INV-30&sort=due_date&direction=asc', 'sort=nothing&direction=asc', 'per_page=3&page=2', 'branch_id=2'].map((q) => `${at}?${q}`)); await views(t, ['finboss'], [`${at}/create?tax=1`, `${at}/create?tax=0&client_id=216`, `${at}/create?client_id=x`]);
  await views(t, ['finboss'], [302, 303, 304, 305, 306, 307, 308, 309, 310, 311, 320, 321, 322, 9999].map((id) => `${at}/${id}`)); await views(t, ['finbranch'], [`${at}/303`, `${at}/303/edit`]);
  const item = { description: 'أعمال', details: 'تفصيل', quantity: 3, rate: 33.335, amount: 100.01 };
  const row = { client_id: 216, client_name: 'اسم مكتوب', client_email: 'a@b.test', client_phone: '010', client_address: 'عنوان', contract_id: 201, project_id: null, cost_center_id: null, items: [item, { description: 'ثان', quantity: '2.5', rate: '10', amount: 25 }], tax_rate: 14, currency: 'EGP', status: 'draft', invoice_date: day(2), due_date: day(-20), description: 'و', notes: null };
  const tax = { ...row, is_tax_invoice: true, client_tax_number: '300000000000003', client_commercial_register: '77', retention_percent: 5, currency: 'SAR', exchange_rate: 13.123456, status: 'sent' };
  for (const body of [{}, { ...row, client_id: 9999, client_name: x(256), client_email: 'x', client_phone: x(21), client_address: x(1001), client_tax_number: x(51), client_commercial_register: x(51), retention_percent: 101, contract_id: 9999, project_id: 9999, cost_center_id: 9999, items: 'x', tax_rate: 101, currency: 'XXX', status: 'x', invoice_date: 'x', due_date: 'x', description: x(5001), notes: x(5001), fiscal_period_id: 9999, is_tax_invoice: 'x' },
    { ...row, items: [] }, { ...row, items: [{}, { ...item, quantity: -1, rate: 'x', description: x(501), details: x(1001) }] }, { ...row, due_date: day(3) }, { ...row, currency: 'USD' }, { ...row, currency: 'USD', exchange_rate: 0 }, { ...row, currency: 'USD', exchange_rate: 100000 }, { ...tax, client_tax_number: '123' }, { ...row, status: 'sent', invoice_date: '2026-05-05', due_date: null }, { ...row, status: 'sent', invoice_date: '2031-05-05', due_date: null }]) await add(body);
  for (const body of [row, { ...row, status: 'sent' }, { ...row, client_id: null, contract_id: null, project_id: 202, status: 'overdue', tax_rate: 0, due_date: null }, { ...row, currency: 'USD', exchange_rate: '48.7512345', status: 'sent', client_id: 211, contract_id: null, project_id: 301 }, { ...row, status: 'sent', cost_center_id: 302 }, tax, { ...tax, status: 'draft', currency: 'EGP', client_tax_number: null }, { ...row, status: 'draft', invoice_date: '2026-05-05', due_date: null }]) await add(body);
  await add(row, 'finview'); await add({}, 'finview'); await add({ ...row, project_id: 202 }, 'finbranch'); await add({ ...row, client_id: null, contract_id: null, project_id: 201, status: 'sent' }, 'finbranch'); await add({ ...row, status: 'sent' }, 'finblind'); await add(row, 'finother');
  const [id] = [last('invoices')]; const dollars = idOf('invoices', "currency='USD' and client_id=211 and id>322"); const issued = idOf('invoices', "is_tax_invoice and status='sent' and id>322"); const plan = idOf('invoices', "is_tax_invoice and status='draft' and id>322");
  await views(t, ['finboss'], [id, dollars, issued, plan].flatMap((key) => [`${at}/${key}`, `${at}/${key}/edit`]));
  const usd = { ...row, currency: 'USD', exchange_rate: 50, status: 'sent', client_id: 211, contract_id: null, project_id: 301 };
  await put(id, {}); await put(id, { ...row, status: 'sent', items: [{ ...item, quantity: 4 }] }); await put(id, { ...row, status: 'sent', items: [{ ...item, quantity: 4 }] }); await put(id, { ...row, status: 'sent', notes: 'ملاحظة', items: [{ ...item, quantity: 4 }] }); await put(id, { ...row, status: 'sent', project_id: 202, items: [{ ...item, quantity: 4 }] }); await put(id, { ...row, status: 'cancelled' });
  await put(dollars, usd); await put(dollars, { ...usd, currency: 'EGP' }); await put(303, { ...usd, project_id: 202, exchange_rate: 51.5, items: [{ ...item, quantity: 1, rate: 2000 }], tax_rate: 0 }); await put(303, { ...usd, currency: 'EGP' }); await put(302, { ...row, status: 'partially_paid', project_id: 201 }); await put(304, { ...row, status: 'sent', invoice_date: '2026-05-05', due_date: null });
  await put(issued, { ...tax, notes: 'تغيير', client_name: 'آخر', exchange_rate: 14 }); await put(issued, { ...tax, status: 'draft' }); await put(issued, { ...tax, status: 'cancelled' }); await put(issued, tax); await put(plan, { ...tax, currency: 'EGP', retention_percent: 10 }); await put(320, tax); await put(320, { ...tax, client_tax_number: '1' }); await put(322, row); await put(322, { ...row, status: 'cancelled' });
  await put(301, row, 'finview'); await put(303, row, 'finbranch'); await put(9999, row); await put(301, row, 'finother'); await put(305, { ...row, client_id: 208, contract_id: null, status: 'paid' });
  for (const [key, who] of [[id, 'finview'], [303, 'finbranch'], [302, 'finboss'], [304, 'finboss'], [301, 'finboss'], [322, 'finboss'], [321, 'finboss'], [plan, 'finboss'], [id, 'finboss'], [id, 'finboss'], [312, 'finboss'], [305, 'finboss'], [306, 'finboss'], [301, 'finother']]) await drop(key, who);
  await add({ ...row, status: 'sent' }); await views(t, ['accounts'], [at]); await views(t, ['finboss'], [`${at}?search=INV-2026`.replace(at, '/finance/payments'), `${r}/trial-balance`, `${r}/accounts-receivable`]);
});
part('payments', async (t) => {
  // Laravel forgets most payments that are changed or deleted when it keeps the money of each day for the dashboard. NestJS must follow the payments.
  const paid = () => sql(NEST_DB, "select coalesce(json_object_agg(d, n), '{}') from (select payment_date::date d, sum(round(amount * exchange_rate, 2)) n from payments where status = 'completed' and deleted_at is null and tenant_id = 1 group by 1) x");
  const kept = () => sql(NEST_DB, "select coalesce(json_object_agg(stat_date, payments_total), '{}') from dashboard_daily_metrics where tenant_id = 1");
  const [paidBefore, keptBefore] = [paid(), kept()].map((text) => JSON.parse(text));
  const at = '/finance/payments'; const { add, put, drop } = papers(t, at);
  await views(t, [...SEES, 'finother'], [at, `${at}/create`, `${at}/301`, `${at}/301/edit`]);
  await views(t, ['finboss'], ['search=PAY-30', 'search=INV-302', 'status=completed', 'client_id=216', 'invoice_id=302', 'invoice_id=x', 'sort=amount&direction=asc', 'sort=payment_method', 'per_page=4&page=2'].map((q) => `${at}?${q}`)); await views(t, ['finboss'], [303, 305, 306, 307, 308, 309, 311, 320, 321, 322, 323, 325, 9999].map((id) => `${at}/${id}`)); await views(t, ['finboss'], [`${at}/308/edit`, `${at}/321/edit`]); await views(t, ['finbranch'], [`${at}/303`]);
  const row = { invoice_id: 301, client_id: 216, client_name: 'مكتوب', amount: '100.255', currency: 'EGP', payment_method: 'cash', payment_date: day(1), status: 'completed', reference_number: 'ر', transaction_id: null, description: 'وصف', notes: null, is_advance: false, cost_center_id: null, counter_account_id: null, bank_account_id: null, custody_id: null };
  const loose = { ...row, invoice_id: null, client_id: 207, amount: 40 };
  for (const body of [{}, { ...row, invoice_id: 9999, client_id: 9999, client_name: x(256), amount: 'x', currency: 'X', payment_method: 'x', payment_date: 'x', status: 'x', reference_number: x(256), transaction_id: x(256), description: x(5001), notes: x(5001), is_advance: 'x', cost_center_id: 9999, counter_account_id: 9999, bank_account_id: 9999, custody_id: 'x', fiscal_period_id: 9999, idempotency_key: x(129) },
    { ...row, amount: 0 }, { ...row, amount: 20000 }, { ...row, currency: 'USD' }, { ...row, currency: 'USD', exchange_rate: 50 }, { ...row, payment_method: 'instapay' }, { ...row, payment_method: 'instapay', bank_account_id: 201 }, { ...row, payment_method: 'instapay', bank_account_id: 304 }, { ...row, payment_method: 'custody' }, { ...row, payment_method: 'custody', custody_id: 302 }, { ...row, client_id: 211 }, { ...row, invoice_id: null },
    { ...row, invoice_id: null, client_id: 211 }, { ...row, payment_date: '2026-05-05' }, { ...loose, counter_account_id: 105, bank_account_id: 201 }, { ...loose, counter_account_id: 302 }]) await add(body);
  for (const body of [row, { ...row, payment_method: 'bank_transfer', bank_account_id: 202, idempotency_key: 'same-1' }, { ...row, payment_method: 'bank_transfer', bank_account_id: 202, idempotency_key: 'same-1' }, { ...row, status: 'pending' }, { ...row, status: 'failed', amount: 99999 }, { ...row, payment_method: 'custody', custody_id: 301, amount: 60 }, { ...row, payment_method: 'cheque', bank_account_id: 302, amount: 70 }, loose, { ...loose, is_advance: true }, { ...loose, counter_account_id: 305 },
    { ...loose, client_id: null, client_name: 'عابر' }, { ...loose, client_id: 211, is_advance: true }, { ...loose, client_id: 211, counter_account_id: 305 }, { ...loose, client_id: 211, counter_account_id: 305, cost_center_id: 202, bank_account_id: 301 }, { ...row, invoice_id: 303, client_id: 211, currency: 'USD', exchange_rate: 50.25, amount: 100, payment_method: 'bank_transfer', bank_account_id: 303 }, { ...row, invoice_id: 312, client_id: null, amount: 80 }, { ...row, invoice_id: 306, client_id: 208, amount: 5 }, { ...row, invoice_id: 321, currency: 'SAR', exchange_rate: 13.5, amount: 15 }]) await add(body);
  await add(row, 'finview'); await add({ ...row, invoice_id: 303, client_id: 211 }, 'finbranch'); await add({ ...row, bank_account_id: 301 }, 'finbranch'); await add({ ...row, amount: 3 }, 'finbranch'); await add({ ...row, amount: 4 }, 'finblind'); await add(row, 'finother'); await add({ ...row, amount: 6, custody_id: 304, payment_method: 'custody' }, 'manager');
  const mine = idOf('payments', "invoice_id=301 and status='completed' and payment_method='cash' and amount=100.26 and id>325"); const waiting = idOf('payments', "invoice_id=301 and status='pending' and id>325"); const held = idOf('payments', 'custody_id=301 and id>325'); const foreign = idOf('payments', "currency='USD' and id>325"); const ahead = idOf('payments', 'is_advance and client_id=207');
  await views(t, ['finboss'], [mine, held, foreign, ahead].flatMap((key) => [`${at}/${key}`, `${at}/${key}/edit`]));
  await put(mine, {}); await put(mine, { ...row, amount: 150 }); await put(mine, { ...row, amount: 150 }); await put(mine, { ...row, amount: 150, notes: 'ن' }); await put(mine, { ...row, amount: 150, payment_date: day(5), cost_center_id: 302 }); await put(mine, { ...row, amount: 99999 }); await put(mine, { ...row, amount: 150, status: 'refunded' }); await put(mine, { ...row, invoice_id: 302, amount: 10 }); await put(mine, { ...row, payment_date: '2026-05-05' });
  await put(waiting, row); await put(held, { ...row, amount: 60 }); await put(held, { ...row, payment_method: 'custody', custody_id: 301, amount: 61 }); await put(foreign, { ...row, invoice_id: 303, client_id: 211, currency: 'USD', exchange_rate: 46, amount: 90, payment_method: 'bank_transfer', bank_account_id: 302 }); await put(ahead, { ...loose, is_advance: false }); await put(ahead, { ...loose, is_advance: false, counter_account_id: 305, bank_account_id: 201 });
  await put(320, { ...loose, amount: 351 }); await put(320, { ...loose, amount: 350, status: 'cancelled' }); await put(320, { ...loose, amount: 350 }); await put(325, { ...loose, client_id: 208, amount: 15, counter_account_id: 305 }); await put(322, { ...row, amount: 80 }); await put(321, { ...row, amount: 80, payment_method: 'custody', custody_id: 302 }); await put(323, { ...loose, client_id: 212, amount: 120, status: 'failed', payment_method: 'cheque', bank_account_id: 202 });
  await put(301, row, 'finview'); await put(303, row, 'finbranch'); await put(9999, row); await put(304, { ...row, invoice_id: 304, client_id: 211, amount: 3333.33 });
  for (const [key, who] of [[mine, 'finview'], [303, 'finbranch'], [mine, 'finboss'], [mine, 'finboss'], [322, 'finboss'], [321, 'finboss'], [324, 'finboss'], [306, 'finboss'], [304, 'finboss'], [303, 'finboss'], [302, 'finboss'], [held, 'finboss'], [ahead, 'finboss'], [301, 'finother']]) await drop(key, who);
  await views(t, ['finboss'], [at, `${at}/create`, '/finance/invoices', '/finance/bank-accounts', `${r}/trial-balance`]);
  await t.test('the money of each day follows the payments', () => {
    const [paidNow, keptNow] = [paid(), kept()].map((text) => JSON.parse(text));
    const moved = (now, before) => Object.fromEntries([...new Set([...Object.keys(now), ...Object.keys(before)])].sort().map((d) => [d, Math.round(((now[d] ?? 0) - (before[d] ?? 0)) * 100) / 100]).filter(([, n]) => n));
    assert.deepEqual(moved(keptNow, keptBefore), moved(paidNow, paidBefore)); assert.notDeepEqual(moved(keptNow, keptBefore), {});
  });
});
part('expenses', async (t) => {
  const at = '/finance/expenses'; const { add, put, drop } = papers(t, at);
  await views(t, [...SEES, 'finother'], [at, `${at}/create`, `${at}/301`, `${at}/301/edit`]);
  await views(t, ['finboss'], ['search=EXP-30', 'search=operating', 'status=paid', 'category=travel', 'sort=amount&direction=asc', 'sort=payment_method&direction=asc', 'sort=nothing', 'per_page=2&page=2'].map((q) => `${at}?${q}`)); await views(t, ['finboss'], [302, 303, 305, 306, 307, 9999].map((id) => `${at}/${id}`)); await views(t, ['finbranch'], [`${at}/303`]);
  const row = { category: 'operating', description: 'صيانة', amount: '250.505', currency: 'EGP', expense_date: day(1), status: 'approved', receipt_number: '5', notes: null, account_id: 313, analysis_id: 302, bank_account_id: null, payment_method: 'cash', supplier_id: null, project_id: 201, cost_center_id: null, department_id: 101 };
  for (const body of [{}, { ...row, category: x(256), description: x(5001), amount: -1, currency: 'SAR', expense_date: 'x', status: 'x', receipt_number: x(256), receipt_file: 'x', notes: x(5001), account_id: 9999, analysis_id: 9999, bank_account_id: 9999, payment_method: 'x', supplier_id: 9999, project_id: 9999, cost_center_id: 9999, department_id: 9999, fiscal_period_id: 9999 },
    { ...row, amount: 'x' }, { ...row, category: 'مقايسة: لا شيء' }, { ...row, account_id: 305 }, { ...row, account_id: 302 }, { ...row, account_id: 319, analysis_id: null }, { ...row, analysis_id: 304 }, { ...row, payment_method: null }, { ...row, currency: 'USD' }, { ...row, expense_date: '2026-05-05' }, { ...row, payment_method: 'cheque' }, { ...row, supplier_id: 230, status: 'paid' }]) await add(body);
  for (const body of [row, { ...row, status: 'draft', payment_method: null }, { ...row, status: 'paid', payment_method: 'instapay', bank_account_id: 202, project_id: null, cost_center_id: 302 }, { ...row, status: 'paid', payment_method: 'instapay', bank_account_id: 302, currency: 'USD', exchange_rate: 49.5 }, { ...row, supplier_id: 230 }, { ...row, supplier_id: 202, status: 'paid', payment_method: 'bank_transfer', bank_account_id: 202 }, { ...row, supplier_id: 201, status: 'paid', payment_method: 'bank_transfer', bank_account_id: 202 }, { ...row, account_id: null, analysis_id: null, project_id: 202, bank_account_id: 301 }, { ...row, account_id: 309, analysis_id: 305 }, { ...row, stay: true, status: 'pending' }, { ...row, account_id: 312, analysis_id: null, project_id: null }]) await add(body);
  await add(row, 'finview'); await add({ ...row, project_id: 201, amount: 3 }, 'super'); await add({ ...row, project_id: 202 }, 'finbranch'); await add(row, 'finbranch'); await add(row, 'finblind'); await add(row, 'finother');
  const id = idOf('expenses', "id = (select min(id) from expenses where status='approved' and supplier_id is null and id>307)"); const plan = idOf('expenses', "status='draft' and id>307"); const owed = idOf('expenses', "supplier_id=230 and status='approved' and id>307"); const settled = idOf('expenses', "supplier_id=201 and status='paid' and id>307"); const wired = idOf('expenses', "status='paid' and currency='USD' and id>307");
  await views(t, ['finboss'], [id, plan, owed, settled, wired].flatMap((key) => [`${at}/${key}`, `${at}/${key}/edit`]));
  await put(id, {}); await put(id, { ...row, amount: 300 }); await put(id, { ...row, amount: 300 }); await put(id, { ...row, amount: 300, notes: 'ن' }); await put(id, { ...row, amount: 300, status: 'rejected' }); await put(id, { ...row, amount: 300, expense_date: '2026-05-05' }); await put(plan, row); await put(plan, { ...row, status: 'paid', payment_method: 'cheque', bank_account_id: 302 });
  await put(owed, { ...row, supplier_id: 230, status: 'paid' }); await put(owed, { ...row, supplier_id: 230, status: 'paid', payment_method: 'cheque' }); await put(owed, { ...row, supplier_id: 230 }); await put(owed, row); await put(settled, { ...row, supplier_id: 201, status: 'paid', amount: 99999 }); await put(settled, { ...row, supplier_id: 201, status: 'draft' }); await put(wired, { ...row, currency: 'USD', exchange_rate: 52, status: 'paid', payment_method: 'instapay', bank_account_id: 303 }); await put(306, { ...row, project_id: 301, account_id: 319, analysis_id: null });
  await put(301, row, 'finview'); await put(303, row, 'finbranch'); await put(9999, row);
  const clerk = "permissions = (select json_agg(p) from json_array_elements_text(permissions) p where p <> 'finance.expenses.approve')"; both(`update users set ${clerk} where name = 'finblind'`);
  for (const [key, who] of [[id, 'finview'], [303, 'finbranch'], [id, 'finboss'], [wired, 'finboss'], [settled, 'finboss'], [owed, 'finboss'], [303, 'finboss'], [306, 'finboss'], [306, 'finboss'], [301, 'finother']]) await drop(key, who);
  await add(row); await views(t, ['finboss'], [at, '/finance/bank-accounts', `${r}/trial-balance`, `${r}/accounts-payable`]);
});
part('treasury', async (t) => {
  const at = '/finance/bank-accounts'; const { add, put, drop } = papers(t, at); const cash = '/finance/treasury';
  await views(t, [...SEES, 'finother'], [at, `${at}/create`, `${at}/201`, `${at}/201/edit`, cash]);
  await views(t, ['finboss'], ['search=%D8%A8%D9%86%D9%83', 'status=closed', 'currency=USD', 'sort=balance&direction=asc', 'sort=kind', 'per_page=2&page=2'].map((q) => `${at}?${q}`)); await views(t, ['finboss'], [202, 301, 302, 303, 304, 9999].map((id) => `${at}/${id}`)); await views(t, ['finbranch'], [`${at}/301`, `${at}/302/edit`]);
  await views(t, ['finboss'], [`from=${day(60)}&to=${day(0)}`, `from=${day(60)}`, `to=${day(10)}`, `from=${day(1)}&to=${day(9)}`, 'from=x&to=y&account=z', `from=${day(400)}&to=${day(0)}&account=105`, `from=${day(90)}&to=${day(0)}&account=320`, `from=${day(90)}&to=${day(0)}&branch_id=2`, `from=${day(90)}&to=${day(0)}&branch_id=1`, 'branch_id=', 'account=9999'].map((q) => `${cash}?${q}`)); await views(t, ['finbranch', 'finblind', 'manager'], [`${cash}?from=${day(90)}&to=${day(0)}`]);
  const row = { kind: 'bank', branch_id: 1, account_name: 'بنك جديد', bank_name: 'بنك', account_number: '99', iban: 'EG1', swift_code: null, currency: 'EGP', balance: null, opening_balance: '1500.505', status: 'active', opening_date: day(9), closing_date: null, notes: 'ن', account_id: null };
  for (const body of [{}, { ...row, kind: 'x', branch_id: 9999, account_name: x(256), bank_name: x(256), account_number: x(256), iban: x(256), swift_code: x(256), currency: 'XXXX', balance: 'x', opening_balance: -1, status: 'x', opening_date: 'x', closing_date: 'x', account_id: 9999 }, { ...row, closing_date: day(20) }, { ...row, bank_name: null, account_number: null },
    row, { ...row, kind: 'cash', account_name: 'خزنة جديدة', bank_name: null, account_number: null, branch_id: null, opening_balance: 0 }, { ...row, account_name: 'دولار', currency: 'USD', branch_id: 2, balance: 10 }, { ...row, account_name: 'مشترك', account_id: 106, opening_balance: 25, balance: null }, { ...row, account_name: 'على حساب', account_id: 317, opening_balance: 0 }]) await add(body);
  await add(row, 'finview'); await add({ ...row, branch_id: 2 }, 'finbranch'); await add({ ...row, account_name: 'فرعي' }, 'finbranch'); await add({ ...row, account_name: 'أعمى' }, 'finblind'); await add({ ...row, account_name: 'Other', branch_id: null }, 'finother');
  const [id, safe, shared, apart] = ['بنك جديد', 'خزنة جديدة', 'مشترك', 'على حساب'].map((name) => idOf('bank_accounts', `account_name='${name}'`)); const of = (key) => idOf('bank_accounts', `id=${key}`) && Number(sql(NEST_DB, `select account_id from bank_accounts where id=${key}`));
  await views(t, ['finboss'], [id, safe, shared, apart, 202].flatMap((key) => [`${at}/${key}`, `${at}/${key}/edit`]));
  await put(id, {}); await put(id, { ...row, account_id: of(id), opening_balance: 2000 }); await put(id, { ...row, account_id: of(id), opening_balance: 2000, balance: 5, notes: 'ت' }); await put(id, { ...row, account_id: of(id), branch_id: 2, opening_balance: 2000 }); await put(id, { ...row, account_id: null, balance: 5 }); await put(id, { ...row, account_id: of(safe), opening_balance: 2000, balance: 6 }); await put(202, { ...row, account_id: 106, balance: 77 }); await put(202, { ...row, account_id: 106 }, 'finview'); await put(301, row, 'finbranch'); await put(9999, row);
  // An empty balance: Laravel stops with an error. NestJS leaves the balance as it is.
  const stored = `select balance from bank_accounts where id=${id}`; const before = sql(NEST_DB, stored);
  assert.equal((await people.finboss[1].send('PUT', `${at}/${id}`, { body: { ...row, account_id: of(safe), opening_balance: 2000, balance: null } })).status, 303); assert.equal(sql(NEST_DB, stored), before);
  await put(201, { ...row, kind: 'cash', account_name: 'خزنة أ', account_id: 105, branch_id: 2, opening_balance: 10 });
  const move = { from_bank_account_id: 202, to_bank_account_id: 201, amount: '75.255', transfer_date: day(1), reference: 'ر', project_id: null, cost_center_id: null, notes: 'ن' };
  const send = (body, who = 'finboss') => step(t, who, 'POST', `${cash}/transfers`, body, `${cash}?from=${day(30)}&to=${day(0)}`);
  for (const body of [{}, { ...move, from_bank_account_id: 304, to_bank_account_id: 'x', amount: 'x', transfer_date: 'x', reference: x(101), project_id: 9999, cost_center_id: 9999, notes: x(1001) }, { ...move, amount: 0 }, { ...move, amount: 99999999999999 }, { ...move, to_bank_account_id: 202 }, { ...move, from_bank_account_id: null, to_bank_account_id: null }, { ...move, to_bank_account_id: 302 }, { ...move, transfer_date: '2026-05-05' }, { ...move, from_bank_account_id: 301, amount: 9999999 },
    move, { ...move, from_bank_account_id: 201, to_bank_account_id: 202, project_id: 201, cost_center_id: 302 }, { ...move, from_bank_account_id: 201, to_bank_account_id: 301, cost_center_id: 302, amount: 5 }, { ...move, from_bank_account_id: 302, to_bank_account_id: 303 }, { ...move, from_bank_account_id: null, amount: 1 }, { ...move, to_bank_account_id: null, amount: 2 }]) await send(body);
  await send(move, 'finview'); await send(move, 'finbranch'); await send({ ...move, from_bank_account_id: 201, to_bank_account_id: 202, amount: 3 }, 'finbranch'); await send(move, 'finblind');
  const gone = (key, who = 'finboss') => step(t, who, 'DELETE', `${cash}/transfers/${key}`, undefined, `${cash}?from=${day(30)}&to=${day(0)}`);
  const sent = idOf('cash_transfers', 'amount=75.26 and from_bank_account_id=202 and id>303'); await gone(sent, 'finview'); await gone(303, 'finbranch'); await gone(sent); await gone(sent); await gone(301); await gone(302); await gone(idOf('cash_transfers', 'amount=5')); await gone(9999);
  for (const [key, who] of [[apart, 'finview'], [301, 'finbranch'], [202, 'finboss'], [201, 'finboss'], [303, 'finboss'], [apart, 'finboss'], [apart, 'finboss'], [safe, 'finboss'], [shared, 'finboss'], [304, 'finother']]) await drop(key, who);
  await views(t, ['finboss'], [at, `${cash}?from=${day(90)}&to=${day(0)}`, `${r}/trial-balance`, '/finance/chart-of-accounts']);
});

part('vouchers', async (t) => {
  const at = '/finance/vouchers';
  await views(t, [...SEES, 'finother'], [at]); await views(t, ['finboss'], ['type=receipt', 'type=payment&page=2', 'type=x', 'search=RV-1', 'search=pv-00003', 'search=2', 'search=%D8%B9%D9%87%D8%AF%D8%A9', 'search=%D9%81%D9%86%D9%8A', 'search=CH-1', 'search=zzz', 'search=%25'].map((q) => `${at}?${q}`));
  const put = (key, body, who = 'finboss') => step(t, who, 'PUT', `${at}/${key}`, body, at);
  await put(1, { book_number: '٤٥/أ' }); await put(1, { book_number: x(51) }); await put(1, { book_number: '' }); await put(3, { book_number: 77 }); await put(3, {}); await put(9999, { book_number: 'x' }); await put(1, { book_number: 'x' }, 'finview'); await put(1, { book_number: 'فرع' }, 'finbranch'); await put(2, { book_number: 'ع' }, 'finother');
});
const paper = (t, who, path) => t.test(`${path} on paper as ${who}`, () => samePaper(people[who], path));
const papersOf = async (t, who, paths) => { for (const path of paths) await paper(t, who, path); };
part('prints', async (t) => {
  for (const db of [LARAVEL_DB, NEST_DB]) sql(db, `update invoices set notes=E'سطر\\nسطر & <b>', client_address=E'شارع\\nحي', tax_amount=14.5, tax_rate=14 where id in (301,304);
    update invoices set is_tax_invoice=true, seller='{"name":"منشأة","vat_number":"300000000000003","commercial_register":"12","phone":"0100","address":"أ\\nب","logo":""}', items='[{"description":"بند","details":"س\\nش","quantity":2.5,"rate":33.335},{"description":"آخر","quantity":1,"rate":10}]', retention_amount=5.25, currency='SAR', client_tax_number='311111111111113' where id=302;
    update price_quotes set description=E'وصف\\nسطر', notes=E'أ\\n\\nب' where id=301; insert into module_settings(key,value,created_at,updated_at) values ('quote3d.custom_sections','[{"key":"s_one","title":"قسم","default_lines":""}]',now(),now());
    update price_quotes set offer='{"subtitle":"فيلا","city":"القاهرة","project":"مشروع","owner":"مالك","area":"120","duration":"شهر","works_3d":"أ\\nب","works_interior":"ج","scope":"1. أول\\n2- ثان","payment":"نصف\\nنصف","closing":"","sections":{"s_one":"سطر"}}' where id in (311,312); update price_quotes set offer='{"subtitle":"x"}' where id=310;`);
  const some = (table, n = 6) => sql(NEST_DB, `select id from ${table} where tenant_id = 1 ${table === 'vouchers' ? '' : 'and deleted_at is null'} order by id limit ${n}`).split('\n');
  const at = (kind, ids, query) => ids.map((id) => `/finance/${kind}/${id}/export?${query}`);
  await papersOf(t, 'finboss', [...at('invoices', some('invoices'), 'format=print'), ...at('invoices', ['301', '302'], ''), ...at('credit-notes', some('credit_notes', 4), 'format=print'), ...at('credit-notes', some('credit_notes', 1), ''), ...some('vouchers', 14).map((id) => `/finance/vouchers/${id}/print`)]);
  await papersOf(t, 'finquote', [...at('price-quotes', ['301', '310', '311', '312'], 'format=print'), '/finance/price-quotes/301/export']);
  await papersOf(t, 'finboss', [...at('price-quotes', ['301', '310', '311', '312'], 'format=print'), '/finance/price-quotes/311/export']);
  await views(t, ['finboss', 'super'], ['/finance/price-quotes/create', '/finance/price-quotes/create?return=contracts', '/finance/price-quotes/301/edit', '/finance/price-quotes/310/edit?return=contracts']);
  await views(t, ['finquote'], at('price-quotes', ['203', '210'], 'format=print')); await paper(t, 'finbranch', '/finance/invoices/303/export?format=print');
  for (const who of ['worker', 'finother', 'finbranch']) await views(t, [who], [...(who === 'finbranch' ? [] : ['/finance/invoices/303/export?format=print']), '/finance/credit-notes/301/export', '/finance/vouchers/1/print', '/finance/price-quotes/301/export'].filter((path) => who !== 'finbranch' || !path.includes('vouchers')));
  await t.test('the code on a tax invoice says the same', async () => {
    const [laravel, nest] = await Promise.all(people.finboss.map(async (visitor) => {
      const { default: sharp } = await import('sharp'); const { default: read } = await import('jsqr');
      const page = (await visitor.send('GET', '/finance/invoices/302/export?format=print', { mode: 'html' })).body;
      const { data, info } = await sharp(Buffer.from(/png;base64,([^"]+)" alt="QR"/.exec(String(page))[1], 'base64')).ensureAlpha().extend({ top: 40, bottom: 40, left: 40, right: 40, background: '#fff' }).raw().toBuffer({ resolveWithObject: true });
      return read(new Uint8ClampedArray(data), info.width, info.height).data;
    }));
    assert.ok(laravel.length > 20); assert.equal(nest, laravel);
  });
});
part('attached', async (t) => {
  const pdf = ['a b.pdf', FILES.pdf, 'application/pdf']; const png = ['صورة.png', FILES.png, 'image/png'];
  const send = (who, path, body, files, see) => step(t, who, 'POST', path, body, see ?? path.replace(/\/attachments$/, ''), { files });
  for (const [home, id, see] of [['/finance/invoices', 301], ['/finance/vouchers', 1, '/finance/vouchers']]) {
    const to = `${home}/${id}/attachments`; const table = home.includes('inv') ? 'invoice_attachments' : 'voucher_attachments';
    for (const [who, files] of [['finboss', { file: pdf }], ['finboss', { file: png }], ['finboss', { file: ['x.pdf', 'hello', 'application/pdf'] }], ['finboss', { file: ['x.html', '<html></html>', 'text/html'] }], ['finboss', { other: pdf }], ['finview', { file: pdf }]]) await send(who, to, {}, files, see);
    await step(t, 'finboss', 'POST', to, { file: 'x' }, see ?? `${home}/${id}`);
    await send('finboss', `${home}/9999/attachments`, {}, { file: pdf }, see ?? home);
    const first = idOf(table, `id = (select min(id) from ${table})`); const tail = home.includes('inv') ? ['/download', '/view'] : [''];
    for (const end of tail) { await t.test(`${to}/${first}${end}`, () => same(people.finboss, 'GET', `${to}/${first}${end}`, { mode: 'html', allow: (found) => allow(found).filter((line) => !(end === '/view' && /^\.file: .* <> ""$/.test(line))) })); await views(t, ['worker', 'finother'], [`${to}/${first}${end}`]); await views(t, ['finboss'], [`${to}/9999${end}`, `${home}/2/attachments/${first}${end}`]); }
    await step(t, 'finview', 'DELETE', `${to}/${first}`, undefined, see ?? `${home}/${id}`); await step(t, 'finboss', 'DELETE', `${to}/${first}`, undefined, see ?? `${home}/${id}`); await step(t, 'finboss', 'DELETE', `${to}/${first}`, undefined, see ?? `${home}/${id}`);
  }
});
part('receipts', async (t) => {
  const pdf = ['r.pdf', FILES.pdf, 'application/pdf']; const png = ['r.png', FILES.png, 'image/png']; const bad = ['r.pdf', 'hello', 'text/plain'];
  const spent = { category: 'operating', description: 'بإيصال', amount: 20, currency: 'EGP', expense_date: day(1), status: 'pending', payment_method: 'cash' };
  const go = (who, path, body, files, see) => step(t, who, 'POST', path, body, see, { files });
  await go('finboss', '/finance/expenses', spent, { receipt_file: pdf }, '/finance/expenses'); await go('finboss', '/finance/expenses', spent, { receipt_file: bad }, '/finance/expenses'); await go('finboss', '/finance/expenses', { ...spent, amount: '' }, { receipt_file: pdf }, '/finance/expenses');
  const made = last('expenses'); await view(t, 'finboss', `/finance/expenses/${made}`);
  await go('finboss', `/finance/expenses/${made}`, { ...spent, _method: 'PUT', notes: 'غيره' }, { receipt_file: png }, `/finance/expenses/${made}/edit`); await step(t, 'finboss', 'PUT', `/finance/expenses/${made}`, { ...spent, receipt_file: null }, `/finance/expenses/${made}`); await go('finview', `/finance/expenses/${made}`, { ...spent, _method: 'PUT' }, { receipt_file: png }, `/finance/expenses/${made}`);
  const at = '/finance/petty-cash'; const row = { expense_date: day(1), description: 'قهوة', amount: 15.555, currency: 'EGP', employee_name: 'موظف', category: 'food', payment_method: 'cash', receipt_notes: 'ن' };
  await go('finboss', at, row, { receipt_file: pdf }, at); await go('finboss', at, row, { receipt_file: bad }, at); const petty = last('petty_cashes'); const own = `${at}/${petty}`;
  await go('finboss', own, { ...row, _method: 'PUT', amount: 9, currency: 'USD', exchange_rate: 48.5, project_id: '', cost_center_id: '' }, { receipt_file: png }, `${own}/edit`);
  for (const [who, body, id = petty] of [['finboss', row], ['finboss', { ...row, remove_receipt: 'x' }], ['finboss', { ...row, remove_receipt: true }], ['finboss', { ...row, project_id: 9999, payment_method: 'instapay' }], ['finboss', {}], ['finview', row], ['finboss', row, 310], ['finboss', row, 9999], ['finbranch', row, 313]]) await step(t, who, 'PUT', `${at}/${id}`, body, `${at}/${id}`);
});
part('guide', async (t) => {
  const at = '/finance/chart-of-accounts'; const trade = sql(NEST_DB, "select 1") && 'اعمال السباكة و العزل'; const some = idOf('chart_of_accounts', "id = (select min(id) from chart_of_accounts where tenant_id = 1 and account_type = 'expenses' and deleted_at is null)");
  await view(t, 'finboss', at);
  for (const [who, body, id = some] of [['finboss', {}], ['finboss', { trade: 'x' }], ['finboss', { trade }], ['finboss', { trade }], ['finview', { trade }], ['finboss', { trade }, 9999]]) await step(t, who, 'POST', `${at}/${id}/analyses/from-boq`, body, `${at}?account=${some}`);
  await step(t, 'finview', 'POST', `${at}/boq-accounts`, {}, at); await step(t, 'finboss', 'POST', `${at}/boq-accounts`, {}, at); await step(t, 'finboss', 'POST', `${at}/boq-accounts`, {}, at);
  const json = (who, body) => t.test(`from-transaction ${JSON.stringify(body)} as ${who}`, () => same(people[who], 'POST', '/finance/journal-entries/from-transaction', { body, mode: 'json', allow: (found) => allow(found).filter((line) => !/No query results/.test(line)) }));
  for (const body of [{}, { type: 'x', source_id: 'x' }, ...['invoice', 'payment', 'expense'].flatMap((type) => [301, 302, 303, 304, 9999].map((source_id) => ({ type, source_id })))]) await json('finboss', body);
  await json('finview', { type: 'invoice', source_id: 301 }); await views(t, ['finboss'], ['/finance/journal-entries', `${r}/trial-balance`]);
});
part('suppliers', async (t) => {
  const at = '/finance/suppliers'; const bills = '/finance/supplier-invoices'; const paid = '/finance/supplier-payments';
  await views(t, [...SEES, 'finother'], [at, `${at}/202`, bills, paid, `${paid}/create`]);
  await views(t, ['finboss'], [`${at}?kind=subcontractor`, `${at}?kind=x`, ...[201, 203, 204, 205, 206, 230, 9999].map((id) => `${at}/${id}`), `${at}/202?from=${day(60)}&to=${day(10)}`, `${at}/202?from=${day(1)}&to=${day(9)}`, `${at}/202?from=x`, `${bills}?supplier_id=202&per_page=1`, `${bills}?supplier_id=x`, `${paid}?supplier_id=201`, `${paid}?page=2`, `${paid}/create?supplier_id=202`]);
  const row = { name: 'مورد من الحسابات', phone: '011', email: 'a@x.test', address: 'ع', notes: 'ن', status: 'active', kind: 'subcontractor', tax_number: '12', commercial_register: '34' };
  const put = (path, body, who = 'finboss', look = path) => step(t, who, 'PUT', path, body, look); const add = (path, body, who = 'finboss', look = path) => step(t, who, 'POST', path, body, look);
  for (const body of [{}, { ...row, name: x(256), email: 'x', status: 'x', kind: 'x', tax_number: x(51) }, row]) await add(at, body); await add(at, row, 'finview'); await add(at, row, 'finblind');
  // No company was given `finance.suppliers.edit`, so only a super admin may.
  await put(`${at}/201`, {}, 'super'); await put(`${at}/201`, { ...row, name: 'مورد أسمنت ٢', kind: 'supplier' }, 'super'); await put(`${at}/206`, row, 'super'); await put(`${at}/201`, row); await put(`${at}/201`, row, 'finview');
  const bill = { supplier_id: 202, invoice_number: 'B-1', invoice_date: day(4), due_date: day(-9), supply_order_id: null, project_id: 201, account_id: 302, cost_center_id: null, subtotal: '1200.505', tax_amount: 168, notes: 'ن' };
  for (const body of [{}, { ...bill, supplier_id: 206, invoice_number: x(101), invoice_date: 'x', due_date: 'x', supply_order_id: 206, project_id: 303, account_id: 103, cost_center_id: 103, subtotal: 0, tax_amount: -1, notes: x(1001) }, { ...bill, due_date: day(9) }, bill, bill, { ...bill, invoice_number: 'B-2', project_id: null, cost_center_id: 302, tax_amount: 0 }, { ...bill, invoice_number: 'B-3', supply_order_id: 330, project_id: null, subtotal: 650, tax_amount: 0 },
    { ...bill, invoice_number: 'B-4', supply_order_id: 330 }, { ...bill, invoice_number: 'B-5', supply_order_id: 202 }, { ...bill, supplier_id: 201, invoice_number: 'B-5', supply_order_id: 202 }, { ...bill, invoice_number: 'OLD', invoice_date: '2026-05-01' }]) await add(bills, body);
  await add(bills, { ...bill, invoice_number: 'B-6' }, 'finview'); await add(bills, { ...bill, invoice_number: 'B-7', project_id: 202 }, 'finbranch'); await add(bills, { ...bill, invoice_number: 'B-8' }, 'finbranch');
  const [one, two, three] = ['B-1', 'B-2', 'B-3'].map((name) => idOf('supplier_invoices', `invoice_number='${name}'`));
  await put(`${bills}/${one}`, { ...bill, subtotal: 900 }, 'finboss', bills); await put(`${bills}/${one}`, { ...bill, subtotal: 900 }, 'finboss', bills); await put(`${bills}/${two}`, { ...bill }, 'finboss', bills); await put(`${bills}/${three}`, { ...bill, invoice_number: 'B-3', supply_order_id: 330, project_id: null, subtotal: 550, tax_amount: 0 }, 'finboss', bills); await put(`${bills}/301`, bill, 'finview', bills); await put(`${bills}/9999`, bill, 'finboss', bills);
  const pay = { amount: 100, payment_date: day(0), payment_method: 'cash', bank_account_id: 201, notes: 'ن', is_advance: false, project_id: null, cost_center_id: null };
  for (const [key, body] of [[202, {}], [202, { ...pay, amount: 0, payment_date: 'x', payment_method: 'credit_card', bank_account_id: 203, notes: x(1001), project_id: 303, cost_center_id: 103 }], [202, pay], [202, { ...pay, amount: 1e9 }], [202, { ...pay, amount: 1e6, is_advance: true, project_id: 201 }], [202, { ...pay, amount: 20.25, payment_method: 'bank_transfer', bank_account_id: 202, cost_center_id: 302 }], [202, { ...pay, amount: 5, payment_method: 'cheque', bank_account_id: null }], [206, pay], [202, { ...pay, payment_date: '2026-05-01' }]]) await add(`${paid}/${key}`, body, 'finboss', paid);
  await add(`${paid}/202`, pay, 'finview', paid); await add(`${paid}/202`, { ...pay, amount: 7 }, 'finbranch', paid);
  const drop = (path, look, who = 'finboss') => step(t, who, 'DELETE', path, undefined, look); const made = idOf('supplier_payments', 'supplier_id=202 and amount=20.25');
  await drop(`${paid}/201/${made}`, paid); await drop(`${paid}/202/${made}`, paid, 'finview'); await drop(`${paid}/202/${made}`, paid); await drop(`${paid}/202/${made}`, paid); await drop(`${paid}/202/202`, paid);
  await drop(`${bills}/${two}`, bills, 'finview'); await drop(`${bills}/${two}`, bills); await drop(`${bills}/${three}`, bills); await drop(`${bills}/301`, bills); await drop(`${bills}/${two}`, bills);
  await views(t, ['finboss'], [at, `${at}/202`, '/finance/vouchers', `${r}/accounts-payable`, `${r}/trial-balance`]);
});
part('liabilities', async (t) => {
  const at = '/finance/liabilities'; const { add, put, drop } = papers(t, at, true);
  await views(t, [...SEES, 'finother'], [at]); await views(t, ['finboss'], ['type=rent', 'type=x', 'party=%D8%A8%D9%86%D9%83', 'status=open', 'status=overdue', 'status=paid', 'status=upcoming', 'status=x', `from=${day(20)}&to=${day(0)}`, 'from=x'].map((q) => `${at}?${q}`));
  const row = { type: 'rent', party: 'مالك', description: 'إيجار', amount: '300.255', account_id: 306, offset_account_id: 313, already_booked: false, issue_date: day(3), due_date: '2027-01-31', project_id: null, cost_center_id: 302, notes: 'ن', installments: null };
  for (const body of [{}, { ...row, type: 'x', party: x(256), description: x(201), amount: 0, account_id: 105, offset_account_id: 105, issue_date: 'x', due_date: 'x', project_id: 303, cost_center_id: 103, notes: x(1001) }, { ...row, installments: 121 }, { ...row, installments: 'x' }, { ...row, installments: 0 }, { ...row, due_date: day(9) }, { ...row, project_id: 201 }, { ...row, offset_account_id: null }, { ...row, offset_account_id: 306 }, row,
    { ...row, description: 'أقساط', installments: 3, cost_center_id: null, project_id: 201 }, { ...row, description: 'سابق', offset_account_id: null, already_booked: true }, { ...row, description: 'مصروف', account_id: 313, offset_account_id: null }, { ...row, description: 'قديم', issue_date: '2026-05-01' }]) await add(body);
  await add(row, 'finview'); await add(row, 'finblind'); await add({ ...row, description: 'فرع' }, 'finbranch');
  const [id, third, booked] = ['إيجار', 'أقساط - قسط 3 من 3', 'سابق'].map((name) => idOf('liabilities', `description='${name}' and tenant_id=1 and id>304 and created_by=230`));
  await put(id, { ...row, amount: 400 }); await put(id, { ...row, amount: 400, notes: 'ت' }); await put(id, { ...row, amount: 400, notes: 'ت' }); await put(302, { ...row, amount: 100 }); await put(302, { ...row, amount: 600, already_booked: true, offset_account_id: null }); await put(id, row, 'finview'); await put(9999, row); await put(304, row);
  const pay = (key, body, who = 'finboss') => step(t, who, 'POST', `${at}/${key}/pay`, body, at); const sum = { amount: 50, payment_date: day(0), payment_method: 'bank_transfer', bank_account_id: 202 };
  for (const [key, body] of [[id, {}], [id, { amount: 0, payment_date: 'x', payment_method: 'x', bank_account_id: 201 }], [id, sum], [id, { ...sum, amount: 9999 }], [id, { ...sum, payment_method: 'cash', bank_account_id: null, amount: 10.5 }], [id, { ...sum, payment_method: 'cash', bank_account_id: 201, amount: 5 }], [third, { ...sum, amount: 300.26 }], [booked, sum], [303, sum], [9999, sum], [id, { ...sum, payment_date: '2026-05-01' }]]) await pay(key, body);
  await pay(id, sum, 'finview'); await pay(id, { ...sum, amount: 1 }, 'finbranch');
  const undo = (key, who = 'finboss') => step(t, who, 'DELETE', `${at}/payments/${key}`, undefined, at); const paid = idOf('liability_payments', `liability_id=${id} and amount=10.5`);
  await drop(id); await undo(paid, 'finview'); await undo(paid); await undo(paid); await undo(301); await drop(303, 'finview'); await drop(303); await drop(301); await drop(third); await drop(9999);
  await views(t, ['finboss'], [at, '/finance/vouchers', `${r}/trial-balance`]);
});
part('cheques', async (t) => {
  const at = '/finance/cheques'; const { add, put, drop } = papers(t, at, true);
  await views(t, [...SEES, 'finother'], [at, `${at}?view=board`]); await views(t, ['finboss'], ['direction=incoming', 'direction=x', 'status=in_hand', 'status=x', `due_to=${day(0)}`, 'due_to=x', 'view=board&direction=outgoing&status=issued', `view=board&due_to=${day(3)}`, 'per_page=2&page=2'].map((q) => `${at}?${q}`));
  const row = { direction: 'incoming', number: 'N-1', bank_name: 'بنك', bank_account_id: null, amount: '250.505', issue_date: day(9), due_date: day(-3), client_id: 216, invoice_id: null, supplier_id: null, party_name: null, account_id: null, project_id: 201, cost_center_id: null, notes: 'ن' }; const out = { ...row, direction: 'outgoing', number: 'N-9', client_id: null, supplier_id: 202, bank_account_id: 202, bank_name: null };
  for (const body of [{}, { ...row, direction: 'x', number: x(51), amount: 0, issue_date: 'x', due_date: 'x' }, { ...row, bank_name: x(256), bank_account_id: 201, client_id: 218, invoice_id: 303, project_id: 303, cost_center_id: 103, notes: x(1001) }, { ...row, due_date: day(20) }, { ...row, client_id: null }, { ...row, client_id: null, party_name: 'طرف', account_id: 319 }, row, { ...row, number: 'N-2', client_id: null, party_name: 'طرف', account_id: 309, project_id: null, cost_center_id: 302 },
    { ...row, number: 'N-3', party_name: 'زائد', account_id: 309, invoice_id: idOf('invoices', "client_id=216 and tenant_id=1 and status='sent' and id=(select min(id) from invoices where client_id=216 and tenant_id=1 and status='sent' and deleted_at is null)") }, { ...out, bank_account_id: null }, { ...out, supplier_id: 206 }, out, { ...out, number: 'N-10', supplier_id: null, party_name: 'طرف', account_id: 313 }, { ...out, number: 'N-11' }]) await add(body);
  await add(row, 'finview'); await add(row, 'finblind'); await add({ ...row, number: 'B-1' }, 'finbranch'); await add({ ...row, number: 'O-1', client_id: 218, project_id: null }, 'finother');
  const id = Object.fromEntries(['N-1', 'N-2', 'N-3', 'N-9', 'N-10', 'N-11'].map((name) => [name, idOf('cheques', `number='${name}'`)]));
  await put(id['N-1'], { ...row, amount: 260 }); await put(id['N-1'], { ...row, amount: 260 }); await put(id['N-1'], {}); await put(id['N-1'], { ...row, direction: 'outgoing' }); await put(301, out); await put(id['N-1'], row, 'finview'); await put(9999, row); await put(335, row);
  const move = (key, status, more = {}, who = 'finboss') => step(t, who, 'POST', `${at}/${key}/move`, { status, ...more }, at);
  await move(id['N-1'], 'x', { date: 'x', bank_account_id: 201 }); await move(id['N-1'], 'cleared'); await move(id['N-1'], 'deposited'); await move(id['N-1'], 'deposited', { bank_account_id: 202 }); await move(id['N-1'], 'collected', { date: day(1) }); await move(id['N-1'], 'bounced'); await move(id['N-1'], 'in_hand');
  await move(id['N-2'], 'collected', { bank_account_id: 202 }); await move(id['N-3'], 'collected', { bank_account_id: 202, date: '2026-05-01' }); await move(id['N-3'], 'collected', { bank_account_id: 202 }); await move(id['N-3'], 'bounced'); await move(id['N-2'], 'bounced');
  await move(id['N-9'], 'cleared', { date: day(0) }); await move(id['N-10'], 'cleared'); await move(id['N-9'], 'bounced'); await move(id['N-10'], 'bounced', {}, 'finview'); await move(id['N-10'], 'bounced'); await move(id['N-11'], 'cancelled'); await move(330, 'deposited', { bank_account_id: 202 }); await move(330, 'in_hand'); await move(330, 'collected'); await move(331, 'collected'); await move(332, 'cleared'); await move(333, 'cleared'); await move(9999, 'cleared'); await move(335, 'collected');
  const paid = idOf('supplier_payments', "notes='شيك رقم CH-332'"); await step(t, 'finboss', 'DELETE', `/finance/supplier-payments/202/${paid}`, undefined, at);
  await drop(id['N-11']); await drop(332, 'finview'); await drop(332); await drop(332); await drop(9999);
  await views(t, ['finboss'], [at, `${at}?view=board`, '/finance/vouchers', '/finance/payments', '/finance/supplier-payments', `${r}/trial-balance`]);
});
part('instruments', async (t) => {
  const lists = ['facilities', 'guarantees', 'letters-of-credit'].map((name) => `/finance/${name}`); const [loans, , credits] = lists; const [, letters] = lists; const one = '/finance/bank-instruments'; const moves = '/finance/bank-instrument-movements';
  await views(t, [...SEES, 'finother'], [...lists, `${one}/301`]); await views(t, ['finboss'], [302, 303, 304, 305, 9999].map((id) => `${one}/${id}`)); await views(t, ['finboss'], ['type=bid', 'type=x', 'status=active', 'validity=expired', 'validity=valid', 'validity=x'].map((q) => `${letters}?${q}`));
  const row = { type: 'loan', number: 'NF-1', bank_name: 'بنك أ', bank_contact: 'م', bank_account_id: 202, beneficiary: null, supplier_id: null, project_id: 201, amount: 5000, currency: 'EGP', exchange_rate: 1, start_date: day(5), end_date: day(-90), due_date: null, status: 'active', documents: null, notes: 'ن' };
  const letter = { ...row, type: 'performance', number: 'NG-1', beneficiary: 'جهة' }; const credit = { ...row, type: 'foreign', number: 'NC-1', supplier_id: 202, currency: 'USD', exchange_rate: '48.75', status: 'opened', documents: [{ name: 'بوليصة', received: false }, { name: 'فاتورة', received: true }] };
  const add = (path, body, who = 'finboss') => step(t, who, 'POST', path, body, path); const put = (key, body, who = 'finboss') => step(t, who, 'PUT', `${one}/${key}`, body, `${one}/${key}`);
  for (const [path, body] of [[loans, {}], [loans, { ...row, type: 'bid', number: x(101), bank_name: x(256), bank_contact: x(256), bank_account_id: 201, project_id: 303, amount: 0, currency: 'XXX', exchange_rate: 0, start_date: 'x', end_date: 'x', due_date: 'x', status: 'opened', documents: [{ name: '', received: 'x' }], notes: x(2001) }], [loans, { ...row, end_date: day(9) }], [loans, row], [loans, row], [letters, { ...letter, beneficiary: null }], [letters, letter], [credits, { ...credit, supplier_id: null }], [credits, credit], [credits, { ...credit, number: 'NC-2', currency: 'EGP', beneficiary: 'آخر', documents: [] }]]) await add(path, body);
  await add(loans, row, 'finview'); await add(loans, { ...row, number: 'NF-2' }, 'finblind'); await add(loans, { ...row, number: 'NF-3' }, 'finbranch');
  const [loan, guarantee, lc] = ['NF-1', 'NG-1', 'NC-1'].map((name) => idOf('bank_instruments', `number='${name}'`));
  const move = (key, body, who = 'finboss') => step(t, who, 'POST', `${one}/${key}/movements`, { amount: 100, due_date: day(1), ...body }, `${one}/${key}`);
  for (const [key, body] of [[loan, { type: 'x', amount: 0, due_date: 'x' }], [loan, { type: 'drawdown', amount: 6000 }], [loan, { type: 'drawdown', amount: 1000.505, notes: 'س' }], [loan, { type: 'repayment', amount: 2000 }], [loan, { type: 'repayment', amount: 200, bank_account_id: 202 }], [loan, { type: 'fee', amount: 15 }], [loan, { type: 'drawdown', scheduled: true }], [loan, { type: 'repayment', scheduled: true, installments: 3, due_date: '2027-01-31' }], [loan, { type: 'repayment', scheduled: true, installments: 200 }], [loan, { type: 'amendment', amount: 7000 }], [loan, { type: 'amendment', amount: 10, end_date: day(-100) }], [loan, { type: 'amendment', amount: '7000.50', end_date: day(-100), notes: 'تجديد' }],
    [loan, { type: 'fee', due_date: '2026-05-01' }], [guarantee, { type: 'cover_hold', amount: 500 }], [guarantee, { type: 'cover_hold', amount: 6000 }], [guarantee, { type: 'cover_release', amount: 100 }], [guarantee, { type: 'cover_release', amount: 1000 }], [guarantee, { type: 'forfeit', amount: 50 }], [guarantee, { type: 'forfeit', amount: 50, account_id: 319 }], [guarantee, { type: 'forfeit', amount: 50, account_id: 313 }], [guarantee, { type: 'payment', amount: 75 }], [lc, { type: 'cover_hold', amount: 100, exchange_rate: 49 }], [lc, { type: 'payment', amount: 40 }], [lc, { type: 'fee', amount: 2, exchange_rate: 'x' }], [304, { type: 'fee' }], [305, { type: 'fee' }]]) await move(key, body);
  await move(loan, { type: 'fee' }, 'finview'); await move(loan, { type: 'fee', amount: 3 }, 'finbranch');
  await put(loan, {}); await put(loan, { ...row, amount: 10 }); await put(loan, { ...row, amount: 8000, status: 'closed' }); await put(loan, { ...row, amount: 8000 }); await put(loan, { ...row, amount: 8000 }); await put(guarantee, { ...letter, status: 'released' }); await put(guarantee, { ...letter, status: 'called' }); await put(302, { ...letter, number: 'LG-302', status: 'called' }); await put(lc, { ...credit, documents: [{ name: 'بوليصة', received: true }] }); await put(loan, row, 'finview'); await put(9999, row);
  const post = (key, body, who = 'finboss') => step(t, who, 'POST', `${moves}/${key}/post`, body, `${one}/301`); const undo = (key, look, who = 'finboss') => step(t, who, 'DELETE', `${moves}/${key}`, undefined, `${one}/${look}`);
  await post(302, {}); await post(302, { date: 'x', bank_account_id: 201 }); await post(302, { date: day(0) }, 'finview'); await post(302, { date: day(0) }); await post(302, { date: day(0) }); await post(303, { date: day(0), bank_account_id: 202 }); await post(9999, { date: day(0) });
  const of = (key, type) => idOf('bank_instrument_movements', `bank_instrument_id=${key} and type='${type}' and id=(select min(id) from bank_instrument_movements where bank_instrument_id=${key} and type='${type}')`);
  await undo(of(loan, 'amendment'), loan); await undo(of(loan, 'drawdown'), loan); await undo(of(loan, 'fee'), loan, 'finview'); await undo(of(loan, 'fee'), loan); await undo(of(guarantee, 'cover_hold'), guarantee); await undo(of(guarantee, 'payment'), guarantee); await undo(of(lc, 'payment'), lc); await undo(9999, loan);
  const drop = (key, who = 'finboss') => step(t, who, 'DELETE', `${one}/${key}`, undefined, loans); await drop(304, 'finview'); await drop(304); await drop(loan); await drop(idOf('bank_instruments', "number='NC-2'")); await drop(9999);
  await views(t, ['finboss'], [...lists, '/finance/vouchers', `${r}/trial-balance`]);
});
part('claims', async (t) => {
  const [mine, theirs, one] = ['client-claims', 'subcontractor-claims', 'progress-claims'].map((name) => `/finance/${name}`);
  await views(t, [...SEES, 'finother'], [mine, theirs, `${mine}/create`, `${theirs}/create`, `${one}/301`, `${one}/302/edit`]);
  await views(t, ['finboss'], [`${mine}?status=draft`, `${mine}?status=x`, `${mine}?project_id=201&party_id=216`, `${mine}?party_id=x`, `${theirs}?party_id=204&per_page=1`, `${mine}/create?project_id=201`, `${mine}/create?project_id=301`, `${mine}/create?project_id=9999`, `${theirs}/create?project_id=201&supplier_id=204`, `${one}/303`, `${one}/301/edit`, `${one}/9999`]);
  const line = { description: 'حفر', unit: 'م٣', contract_quantity: 100, previous_quantity: 10, quantity: 20.5, unit_price: 33.335 };
  const row = { project_id: 301, contract_id: null, claim_date: day(3), due_date: day(-20), items: [line, { description: 'ردم', unit: null, contract_quantity: null, previous_quantity: null, quantity: 5, unit_price: 100 }], retention_percent: 10, tax_percent: 14, withholding_percent: 1, advance_deduction: 0, other_deductions: 0, deductions_note: null, notes: 'ن' }; const sub = { ...row, supplier_id: 204 };
  const add = (path, body, who = 'finboss') => step(t, who, 'POST', path, body, path); const act = (key, name, body, who = 'finboss') => step(t, who, 'POST', `${one}/${key}/${name}`, body, `${one}/${key}`); const put = (key, body, who = 'finboss') => step(t, who, 'PUT', `${one}/${key}`, body, `${one}/${key}`); const drop = (key, look, who = 'finboss') => step(t, who, 'DELETE', `${one}/${key}`, undefined, look);
  for (const [path, body] of [[mine, {}], [mine, { ...row, project_id: 303, contract_id: 204, claim_date: 'x', due_date: 'x', items: [{}], retention_percent: 101, tax_percent: -1, withholding_percent: 'x', advance_deduction: -1, other_deductions: 'x', deductions_note: x(256), notes: x(2001) }], [mine, { ...row, items: [] }], [mine, { ...row, due_date: day(9) }], [mine, { ...row, contract_id: 201 }], [mine, { ...row, items: [{ ...line, quantity: 95 }] }], [mine, { ...row, project_id: 201 }], [mine, row], [mine, row], [theirs, { ...sub, supplier_id: 202 }], [theirs, { ...sub, other_deductions: 9999 }], [theirs, sub], [theirs, { ...sub, project_id: 201 }]]) await add(path, body);
  await add(mine, row, 'finview'); await add(mine, { ...row, project_id: 202 }, 'finblind'); await add(mine, { ...row, project_id: 202 }, 'finbranch');
  const of = (direction) => idOf('progress_claims', `id=(select max(id) from progress_claims where direction='${direction}' and project_id=301 and deleted_at is null)`); const [c, s] = [of('client'), of('subcontractor')];
  await views(t, ['finboss'], [`${one}/${c}/edit`, `${mine}/create?project_id=301`, `${theirs}/create?project_id=301&supplier_id=204`]);
  await put(c, {}); await put(c, { ...row, other_deductions: 25.5, deductions_note: 'خصم' }); await put(c, { ...row, advance_deduction: 100 }); await put(s, { ...sub, advance_deduction: 10 }); await put(c, row, 'finview'); await put(301, row); await put(9999, row);
  await act(c, 'approve'); await act(c, 'submit', undefined, 'finview'); await act(c, 'submit'); await act(c, 'submit'); await act(c, 'approve'); await act(c, 'return'); await act(c, 'return'); await put(c, row); await act(c, 'submit'); await act(c, 'approve', undefined, 'finview'); await act(c, 'approve'); await act(c, 'approve'); await act(s, 'submit'); await act(s, 'approve'); await act(s, 'return'); await put(s, sub); await act(s, 'submit'); await act(s, 'approve');
  for (const key of [c, s]) for (const body of [{}, { amount: 99999, date: day(0) }, { amount: 50.255, date: day(0) }]) await act(key, 'release-retention', body);
  await add(mine, { ...row, items: [{ ...line, previous_quantity: 0, quantity: 60 }, { description: 'جديد', unit: null, quantity: 1, unit_price: 10 }], retention_percent: 0 }); const next = of('client'); await act(c, 'cancel'); await act(next, 'submit'); await act(next, 'approve'); await drop(next, mine); await act(next, 'cancel', undefined, 'finview'); await act(next, 'cancel');
  await step(t, 'finboss', 'POST', '/finance/supplier-payments/204', { amount: 100, payment_date: day(0), payment_method: 'cash', bank_account_id: 201, is_advance: false }, '/finance/supplier-payments'); await act(s, 'cancel'); await step(t, 'finboss', 'DELETE', `/finance/supplier-payments/204/${idOf('supplier_payments', 'supplier_id=204 and amount=100')}`, undefined, theirs); await act(s, 'cancel');
  await act(c, 'cancel'); await act(302, 'submit'); await act(302, 'approve'); await act(302, 'return'); await drop(302, mine, 'finview'); await drop(302, mine); await drop(303, theirs); await drop(9999, mine);
  await views(t, ['finboss'], [mine, theirs, '/finance/invoices', '/finance/suppliers/204', `${r}/trial-balance`]);
});

part('notes', async (t) => {
  const at = '/finance/credit-notes'; const { add, put, drop } = papers(t, at);
  await views(t, [...SEES, 'finother'], [at, `${at}/create`, `${at}/303`, `${at}/303/edit`, `${at}/301/edit`]);
  await views(t, ['finboss'], ['search=CN', 'search=216', 'status=applied', 'status=pending', 'client_id=216', 'invoice_id=301', 'sort=amount&direction=asc', 'sort=nothing', 'per_page=2&page=2', `date_from=${day(20)}&date_to=${day(1)}`].map((q) => `${at}?${q}`)); await views(t, ['finboss'], [302, 304, 9999].map((id) => `${at}/${id}`)); await views(t, ['finboss'], [`${at}/create?invoice_id=301`]);
  const row = { client_id: 216, invoice_id: 301, amount: 20.555, currency: 'EGP', status: 'draft', issue_date: day(1), reason: 'سبب', description: null };
  for (const body of [{}, { ...row, client_id: 9999, invoice_id: 9999, amount: 0, currency: 'EGPP', status: 'applied', issue_date: 'x', reason: x(1001), description: x(2001) }, { ...row, client_id: 211 }, { ...row, amount: 9999999 }, { ...row, invoice_id: null, currency: 'USD' }, { ...row, invoice_id: null, currency: 'USD', exchange_rate: 48.5 }, row, { ...row, status: 'issued', amount: 30 }, { ...row, invoice_id: null }, { ...row, invoice_id: null, status: 'issued', client_id: 211 }]) await add(body);
  await add(row, 'finview'); await add({ ...row, client_id: 211 }, 'finbranch'); await add({ ...row, amount: 1 }, 'finblind'); await add(row, 'finother');
  const [draft, issued] = [idOf('credit_notes', "id>304 and status='draft' and invoice_id=301 and amount=20.56"), idOf('credit_notes', "id>304 and status='pending' and invoice_id=301")]; const act = (key, what, who = 'finboss') => step(t, who, 'POST', `${at}/${key}/${what}`, undefined, `${at}/${key}`);
  await views(t, ['finboss'], [`${at}/${draft}`, `${at}/${draft}/edit`, `${at}/${issued}/edit`]);
  await put(draft, {}); await put(draft, { ...row, amount: 25 }); await put(draft, { ...row, amount: 25 }, 'finview'); await put(303, row); await put(9999, row); await act(draft, 'apply'); await act(draft, 'notify-client'); await act(issued, 'notify-client'); await act(issued, 'apply', 'finview'); await act(issued, 'apply'); await act(issued, 'apply'); await act(303, 'apply'); await act(304, 'apply'); await act(9999, 'apply');
  await put(issued, row); await drop(issued); await drop(draft, 'finview'); await drop(draft); await drop(9999); await drop(301); await views(t, ['finboss'], [at, '/finance/invoices/301', `${r}/trial-balance`]);
});
part('quotes', async (t) => {
  const at = '/finance/price-quotes'; const by = 'finquote'; const { add, put, drop } = papers(t, at);
  await views(t, [...SEES, 'finother', by], [at, `${at}/301`, `${at}/201`]); await views(t, ['finview', by], [`${at}/create`, `${at}/301/edit`]); await views(t, [by], [203, 210, 310, 311, 312, 204, 9999].flatMap((id) => [`${at}/${id}`, `${at}/${id}/edit`]));
  await views(t, [by], ['search=Q-30', 'search=%D8%B9%D9%85%D9%8A%D9%84', 'status=draft', 'status=accepted', 'client_id=216', 'sort=total&direction=asc', 'sort=quote_date', 'sort=x', 'per_page=2&page=2', `date_from=${day(20)}`, `date_to=${day(5)}`].map((q) => `${at}?${q}`)); await views(t, [by], [`${at}/create?client_id=210`, `${at}/create?client_id=216`, `${at}/create?client_id=9999`, `${at}/create?return=contracts`, `${at}/301?return=contracts`]);
  for (const kind of ['estimates', 'proposals']) await views(t, [by, 'finboss', 'finview'], [`/finance/${kind}?search=x`, `/finance/${kind}/create`, `/finance/${kind}/310`, `/finance/${kind}/310/edit`, `/finance/${kind}/311`, `/finance/${kind}/9999`]);
  const line = { description: 'بند', unit: 'م', quantity: 3, rate: 33.335, amount: 1 }; const row = { client_id: 216, currency: 'EGP', items: [line, { ...line, quantity: '2.5' }], tax_enabled: true, tax_mode: 'document', document_tax_rate: 14, status: 'draft', quote_date: day(1), expiry_date: day(-9), description: 'و', notes: null };
  const columns = [{ key: 'name', label: 'الاسم', kind: 'text', role: 'none' }, { key: 'q', label: 'ك', kind: 'number', role: 'qty' }, { key: 'p', label: 'س', kind: 'currency', role: 'unit_price' }, { key: 'vat', label: 'ض', kind: 'number', role: 'line_tax' }, { key: 'sum', label: 'م', kind: 'currency', role: 'line_total' }];
  for (const body of [{}, { ...row, client_id: 9999, currency: x(11), items: [], tax_mode: 'x', document_tax_rate: 101, status: 'x', quote_date: 'x', expiry_date: 'x', description: x(5001), notes: x(5001) }, { ...row, columns: [{ key: 'bad key', label: '', kind: 'x', role: 'x' }] }, { ...row, tax_mode: 'per_line', columns: columns.filter((one) => one.key !== 'vat') }, { ...row, expiry_date: day(5) },
    row, { ...row, tax_enabled: false, status: 'sent', client_id: 210 }, { ...row, columns, tax_mode: 'per_line', items: [{ name: 'أ', q: 2, p: 10.555, vat: 14 }, { name: 'ب', q: 1, p: 5, vat: 5 }] }, { ...row, currency: 'USD', quote_date: day(0), expiry_date: null }]) await add(body, by);
  await add(row, 'finview'); await add(row, 'finother'); await add({ ...row, client_id: 218 }, 'finbranch');
  const id = idOf('price_quotes', "id = (select min(id) from price_quotes where id>312 and status='draft')"); const act = (key, who = by) => step(t, who, 'POST', `${at}/${key}/accept`, undefined, `${at}/${key}`);
  await views(t, [by], [`${at}/${id}`, `${at}/${id}/edit`]); await put(id, {}, by); await put(id, { ...row, items: [{ ...line, quantity: 9 }], status: 'sent' }, by); await put(id, row, 'finview'); await put(310, row, by); await put(9999, row, by); await act(id, 'finview'); await act(id); await act(id); await put(id, row, by); await act(312); await act(311);
  await drop(id, by); await drop(302, 'finview'); await drop(302, by); await drop(9999, by); await step(t, by, 'DELETE', '/finance/estimates/310', undefined, at); await step(t, by, 'DELETE', '/finance/estimates/311', undefined, at); await views(t, [by], [at]);
  const own = (body, who = 'finboss') => step(t, who, 'PUT', '/finance/price-quote-sections', body, at); const section = { key: 's_one', title: ' قسم ', default_lines: 'سطر' };
  for (const body of [{}, { sections: 'x' }, { sections: [{ key: 'bad', title: x(121), default_lines: x(3001) }] }, { sections: [section, { key: 's_two', title: 'ثان' }] }, { sections: [{ ...section, title: 'غيره' }] }, { sections: [] }]) await own(body); await own({ sections: [section] }, by);
  await add({ ...row, offer: { title: 'عرض', closing: 'ختام', sections: { s_one: 'أ' } } }); await add({ ...row, offer: { title: x(201), closing: x(1001), sections: 'x' } }); const made = last('price_quotes'); await view(t, 'finquote', `${at}/${made}`); await put(made, { ...row, offer: { closing: 'آخر' } }); await put(made, { ...row, offer: { closing: 'آخر' } }, by); await drop(made);
});
part('queue', async (t) => {
  const at = '/finance/workflow-queue'; await views(t, [...SEES, 'finother', 'finquote'], [at]);
  for (const [id, who] of [[201, 'finview'], [201, 'finboss'], [201, 'finboss'], [202, 'finboss'], [204, 'finboss'], [206, 'finboss'], [9999, 'finboss'], [207, 'finbranch']]) await step(t, who, 'PATCH', `/finance/supply-orders/${id}/order`, {}, at);
});
part('petty', async (t) => {
  const at = '/finance/petty-cash'; const { add, drop } = papers(t, at); const act = (key, what, body, who = 'finboss') => step(t, who, 'POST', `${at}/${key}/${what}`, body, `${at}/${key}`);
  await views(t, SEES, [at, `${at}/create`, `${at}/310`, `${at}/313/edit`, `${at}/310/edit`]); await views(t, ['finboss'], [301, 302, 303, 311, 312, 9999].map((id) => `${at}/${id}`));
  await views(t, ['finboss'], ['search=PC-31', 'search=%D8%B4%D8%A7%D9%8A', 'status=approved', 'category=food', 'employee=%D8%A2%D8%AE%D8%B1', 'sort=amount&direction=asc', 'sort=x', 'per_page=3&page=2', `date_from=${day(5)}&date_to=${day(1)}`].map((q) => `${at}?${q}`));
  const row = { expense_date: day(1), description: 'قهوة', amount: 15.555, currency: 'EGP', employee_name: 'موظف', category: 'food', project_id: null, cost_center_id: null, payment_method: 'cash', bank_account_id: null, receipt_notes: 'ن' };
  for (const body of [{}, { ...row, expense_date: 'x', description: x(256), amount: 0, currency: 'EGPP', employee_name: x(256), category: x(101), project_id: 9999, cost_center_id: 9999, payment_method: 'x', bank_account_id: 'x', receipt_notes: null }, { ...row, payment_method: 'instapay' }, { ...row, payment_method: 'instapay', bank_account_id: 9999 }, { ...row, payment_method: 'instapay', bank_account_id: 202 }, { ...row, currency: 'USD' }, { ...row, currency: 'USD', exchange_rate: 48.123456, project_id: 201 }, { ...row, currency: 'USD', exchange_rate: 48.123456 }, { ...row, exchange_rate: 9, cost_center_id: 302 }, { ...row, project_id: 301 }, { ...row, project_id: 9999 }]) await add(body);
  await add(row, 'finview'); await add({ ...row, project_id: 202 }, 'finbranch'); await add({ ...row, project_id: 201 }, 'finbranch'); await add(row, 'finblind');
  const [dollars, bank] = [idOf('petty_cashes', "id>314 and currency='USD'"), idOf('petty_cashes', "id>314 and payment_method='instapay'")]; await views(t, ['finboss'], [`${at}/${dollars}`, `${at}/${bank}/edit`]);
  await act(dollars, 'reimburse', {}); await act(dollars, 'approve', undefined, 'finview'); await act(dollars, 'approve'); await act(dollars, 'approve'); await act(bank, 'approve'); await act(bank, 'reimburse', { bank_account_id: 9999 }); await act(bank, 'reimburse', { bank_account_id: 303 }); await act(dollars, 'reimburse', {}); await act(dollars, 'reimburse', {}); await act(310, 'reimburse', {}); await act(311, 'reimburse', {});
  await act(313, 'reject', {}); await act(313, 'reject', { rejection_reason: x(501) }); await act(313, 'reject', { rejection_reason: 'لا' }); await act(313, 'reject', { rejection_reason: 'لا' }); await act(9999, 'approve'); await drop(314, 'finview'); await drop(314); await drop(310); await drop(9999); await views(t, ['finboss'], [at, `${r}/trial-balance`]);
});
part('government', async (t) => {
  const at = '/finance/government-invoices'; const { add, put, drop } = papers(t, at);
  await views(t, SEES, [at, `${at}/create`, `${at}/310`, `${at}/310/edit`, `${at}/312/edit`]); await views(t, ['finboss'], [`${at}/301`, `${at}/311`, `${at}/312`, `${at}/9999`]);
  await views(t, ['finboss'], ['search=GOV-31', 'search=%D8%A7%D9%84', 'status=paid', 'source=custody', 'source=manual', 'employee_id=112', 'sort=amount&direction=asc', 'sort=invoice_date', 'sort=x&direction=asc', 'per_page=2&page=2'].map((q) => `${at}?${q}`));
  const item = { description: 'رسم', quantity: 3, rate: 33.335, amount: 5, extra: 1 }; const row = { government_entity: 'الضرائب', invoice_number: null, currency: 'EGP', items: [item, { quantity: '2.5', rate: '10' }], tax_rate: 14, status: 'draft', invoice_date: day(1), due_date: null, description: 'و', notes: null };
  for (const body of [{}, { ...row, government_entity: x(256), invoice_number: x(101), currency: x(11), items: [], tax_rate: 101, status: 'x', invoice_date: 'x', due_date: 'x', description: x(2001), notes: x(2001) }, { ...row, items: [{ description: x(501), quantity: -1, rate: 'x', amount: -1 }, {}] }, row, { ...row, status: null }, { ...row, invoice_number: 'G-77', status: 'submitted', due_date: day(-9), tax_rate: null }, { ...row, status: 'paid', invoice_number: 'G-78' }]) await add(body);
  await add(row, 'finview'); await add({ ...row, invoice_number: 'G-79' }, 'finblind'); const id = idOf('government_invoices', "invoice_number='G-77'"); await views(t, ['finboss'], [`${at}/${id}`, `${at}/${id}/edit`]);
  await put(id, {}); await put(id, { ...row, invoice_number: '', items: [item] }); await put(id, row, 'finview'); await put(312, row); await put(9999, row); await put(id, { ...row, status: 'approved' }); await put(id, row); await drop(id); await drop(311, 'finview'); await drop(311); await drop(9999); await views(t, ['finboss'], [at]);
});
part('reconciliations', async (t) => {
  const at = '/finance/reconciliations'; const { add } = papers(t, at); const one = `${at}/310`; const act = (path, body, who = 'finboss', method = 'POST', key = 310) => step(t, who, method, `${at}/${key}/${path}`, body, `${at}/${key}`);
  await views(t, SEES, [at, one, `${at}/create`]); await views(t, ['finboss'], [`${at}/301`, `${at}/311`, `${at}/312`, `${at}/9999`, ...['Bank', 'Customer', 'Account', 'Vendor', 'x', ''].map((type) => `${at}/create?type=${type}`)]);
  await views(t, ['finboss'], ['type=Bank', 'status=Pending', `date_from=${day(15)}&date_to=${day(1)}`, 'sort=difference&direction=asc', 'sort=status', 'sort=x', 'per_page=2&page=2'].map((q) => `${at}?${q}`)); for (const [id, q] of [[202, ''], [202, `?date=${day(100)}`], [201, ''], [302, ''], [9999, '']]) await view(t, 'finboss', `${at}/bank/${id}/statement${q}`);
  const row = { reconciliation_type: 'Bank', reconciliation_date: day(0), entity_type: 'x', entity_id: 202, account_id: null, system_balance: 1, actual_balance: 500.555, notes: 'ن' };
  for (const body of [{}, { ...row, reconciliation_type: 'x', reconciliation_date: 'x', entity_id: 'x', account_id: 9999, system_balance: 'x', actual_balance: 'x', notes: ['x'] }, row, { ...row, reconciliation_date: day(60) }, { ...row, entity_id: 302, system_balance: 7 }, { ...row, reconciliation_type: 'Customer', entity_id: 216, system_balance: null, actual_balance: 0 }, { ...row, reconciliation_type: 'Account', entity_id: 105, account_id: 105, actual_balance: 1 }, { ...row, reconciliation_type: 'Vendor', entity_id: null }]) await add(body);
  await add(row, 'finview'); await add({ ...row, entity_id: 9999 });
  for (const body of [{}, { line_date: 'x', description: x(501), reference: x(101), amount: 0 }, { line_date: day(3), description: 'سطر', reference: null, amount: 9.995 }, { line_date: day(6), amount: -20 }]) await act('lines', body); await act('lines', { line_date: day(3), amount: 5 }, 'finview'); await act('lines', { line_date: day(3), amount: 5 }, 'finboss', 'POST', 312); await act('lines', { line_date: day(3), amount: 5 }, 'finboss', 'POST', 311);
  await act('auto-match', undefined, 'finview'); await act('auto-match'); await act('auto-match'); await act('lines/310/unmatch'); await act('lines/312/match', {}); await act('lines/312/match', { journal_entry_line_id: 9999 }); await act('lines/310/match', { journal_entry_line_id: 1338 }); await act('lines/313/match', { journal_entry_line_id: 1338 }); await act('lines/9999/unmatch'); await act('lines/312', undefined, 'finview', 'DELETE'); await act('lines/312', undefined, 'finboss', 'DELETE'); await act('lines/313', undefined, 'finboss', 'DELETE');
  await act('reconcile', undefined, 'finview'); await act('reconcile'); await act('reconcile', undefined, 'finboss', 'POST', 311); await act('reconcile', undefined, 'finboss', 'POST', 311); await act('reconcile', undefined, 'finboss', 'POST', 312); await act('reconcile', undefined, 'finboss', 'POST', 9999); await views(t, ['finboss'], [at, one]);
});
part('files', async (t) => {
  const at = '/finance/client-files'; const { add, put, drop } = papers(t, at); const act = (path, body, who = 'finboss', key = 302, method = 'POST') => step(t, who, method, `${at}/${key}/${path}`, body, `${at}/${key}`); const bill = `${at}/302/invoices`; const paid = (path, body, who = 'finboss', method = 'POST') => step(t, who, method, `${bill}${path}`, body, bill);
  await views(t, SEES, [at, `${at}/create`, `${at}/302`, `${at}/302/edit`, bill, `${bill}/create`]); await views(t, ['finboss'], [301, 304, 305, 9999].flatMap((id) => [`${at}/${id}`, `${at}/${id}/edit`, `${at}/${id}/invoices`, `${at}/${id}/invoices/create`])); await views(t, ['finboss', 'finquote'], [`${at}/create?client_id=216`, `${at}/create?client_id=9999`]);
  await views(t, ['finboss'], ['client_id=216', 'search=F-30', 'search=%D9%85%D9%85%D9%88%D9%84', 'search=%D9%86%D8%B4%D8%A7%D8%B7', 'legal_entity=%D8%B4%D8%B1%D9%83%D9%87', 'government_entity=%D9%85%D9%85%D9%88%D9%84', 'per_page=2&page=2'].map((q) => `${at}?${q}`));
  const row = { file_number: null, client_id: 216, legal_entity: 'شركه', ats: 'أ', period: '2026', work_code: 'W', qm: 'Q', activity: 'نشاط', client_phone: null, phone_number: '011', funder_name: null, funder_address: null, mailing_address: 'عنوان', declaration_signature: 'توقيع', card_number: 'C', notes: 'ن' };
  for (const body of [{ ...row, file_number: x(65), client_id: 9999, legal_entity: 'x', ats: x(101), period: x(65), work_code: x(65), qm: x(65), activity: x(256), client_phone: x(65), phone_number: x(65), funder_name: x(256), declaration_signature: x(256), card_number: x(65) }, { ...row, file_number: 'F-302' }, row, { ...row, file_number: 'NEW-1', client_id: 211, funder_name: 'ممول' }, { ...row, client_id: null }, {}]) await add(body);
  await add(row, 'finview'); await add(row, 'finblind'); await add({ ...row, client_id: 216 }, 'finbranch'); const id = idOf('client_files', "file_number='NEW-1'");
  await put(id, {}); await put(id, { ...row, file_number: 'F-302' }); await put(id, { ...row, file_number: 'NEW-2', client_id: 208 }); await put(id, { ...row, file_number: 'NEW-2', client_id: null }); await put(id, row, 'finview'); await put(9999, row);
  for (const body of [{}, { entry_date: 'x', description: x(501), fees: -1, charges: 'x', payment: -1 }, { entry_date: day(1), description: 'حركة', fees: 10.555, charges: 0, payment: 3, notes: 'ن' }]) await act('entries', body); await act('entries', { entry_date: day(1), description: 'حركة', fees: 1, charges: 0, payment: 3 }, 'finview');
  for (const body of [{ renewal_date: 'x', renewal_title: x(256), renewal_notes: x(1001) }, { renewal_date: day(-30), renewal_title: null, renewal_notes: ' تذكير ' }, { renewal_date: day(-31), renewal_title: 'عنوان', renewal_notes: null }, {}, {}]) await act('renewal', body); await act('renewal', { renewal_date: day(-3) }, 'finboss', 305); await act('renewal', {}, 'finview');
  for (const body of [{}, { honorarium_amount: -1, honorarium_notes: x(501) }, { honorarium_amount: 750.555, honorarium_notes: 'ن' }]) await act('honorarium', body); await act('honorarium', { honorarium_amount: 1 }, 'finview'); await act('honorarium', { honorarium_amount: 2 }, 'super');
  const invoice = { fees_total: 100.555, honorarium_total: 50, invoice_date: day(2), due_date: day(-5), notes: 'ن', status: 'sent' };
  for (const body of [{}, { fees_total: -1, honorarium_total: 'x', invoice_date: 'x', due_date: 'x', notes: x(1001), status: 'x' }, { ...invoice, due_date: day(9) }, invoice, { ...invoice, status: null, due_date: null }]) await paid('', body); await paid('', invoice, 'finview'); const last1 = idOf('client_file_invoices', "id>313 and status='sent'"); const next = idOf('client_file_invoices', "id>313 and status='draft'");
  await paid(`/${last1}`, {}, 'finboss', 'PUT'); await paid(`/${last1}`, { ...invoice, fees_total: 200 }, 'finboss', 'PUT'); await paid('/313', invoice, 'finboss', 'PUT'); await paid('/9999', invoice, 'finboss', 'PUT'); await paid(`/${last1}`, invoice, 'finview', 'PUT');
  const pay = { amount: 50, payment_date: day(0), payment_method: 'cash', bank_account_id: null, custody_id: null, reference_number: 'م', notes: 'ن', cost_center_id: 201 };
  for (const body of [{}, { ...pay, amount: 9999, payment_date: 'x', payment_method: 'x', bank_account_id: 'x', custody_id: 9999, reference_number: x(101), notes: x(501), cost_center_id: 9999 }, { ...pay, cost_center_id: null }, { ...pay, payment_method: 'instapay' }, { ...pay, payment_method: 'custody' }, { ...pay, payment_method: 'custody', custody_id: 302 }, { ...pay, payment_date: '2026-05-05' }, { ...pay, payment_date: '2031-05-05' }, pay, { ...pay, amount: 40.5, payment_method: 'instapay', bank_account_id: 202 }, { ...pay, amount: 20, payment_method: 'custody', custody_id: 301 }]) await paid(`/${last1}/payments`, body);
  await paid('/311/payments', pay); await paid('/313/payments', pay); await paid('/312/payments', pay); await paid('/312/payments', pay); await paid(`/${last1}/payments`, pay, 'finview'); await step(t, 'finboss', 'POST', `${at}/304/invoices/313/payments`, { ...pay, cost_center_id: null, amount: 75 }, `${at}/304/invoices`);
  const one = idOf('client_file_invoice_payments', "id>311 and payment_method='custody'"); await paid(`/${last1}/payments/310`, undefined, 'finboss', 'DELETE'); await paid(`/${last1}/payments/${one}`, undefined, 'finview', 'DELETE'); await paid(`/${last1}/payments/${one}`, undefined, 'finboss', 'DELETE'); await paid(`/${last1}/payments/${one}`, undefined, 'finboss', 'DELETE'); await paid('/310/payments/310', undefined, 'finboss', 'DELETE');
  await paid(`/${next}`, undefined, 'finview', 'DELETE'); await paid(`/${next}`, undefined, 'finboss', 'DELETE'); await paid('/312', undefined, 'finboss', 'DELETE'); await views(t, ['finboss'], [bill, `${at}/302`, at, `${r}/trial-balance`]); await drop(id, 'finview'); await drop(id); await drop(9999);
});
part('cfo', async (t) => {
  const at = '/finance/ai-cfo'; for (const who of [...SEES, 'finother']) { await step(t, who, 'POST', `${at}/clear-cache`, undefined, at); await view(t, who, `${at}/alerts`); }
});

/** Old rows, and every one Laravel adds to these three tables, name no company. Both show them, and a paper may name such a client. */
part('unclaimed', async (t) => {
  const stamp = 'now()::timestamp(0),now()::timestamp(0)';
  both(`insert into clients (id,name,status,branch_id,sort_order,created_at,updated_at) values (950,'عميل بلا شركة','active',1,950,${stamp}),(951,'عميل فرع آخر','active',2,951,${stamp});
    insert into petty_cashes (id,expense_number,expense_date,description,amount,currency,exchange_rate,employee_name,payment_method,status,created_by,created_at,updated_at) values (950,'PC-950',current_date,'شاي',12.5,'EGP',1,'موظف','cash','pending',1,${stamp}),(951,'PC-951',current_date,'ورق',20,'EGP',1,'موظف','cash','approved',1,${stamp});
    insert into government_invoices (id,invoice_number,government_entity,items,subtotal,tax_rate,tax_amount,total,currency,status,invoice_date,created_by,created_at,updated_at) values (950,'GOV-950','الضرائب','[]',6,0,0,6,'EGP','draft',current_date,1,${stamp});
    insert into reconciliations (id,reconciliation_type,reconciliation_date,entity_type,entity_id,account_id,system_balance,actual_balance,difference,status,created_at,updated_at) values (950,'Bank',current_date,null,202,105,100,90,-10,'Adjustments Needed',${stamp});
    insert into attendances (user_id,tenant_id,date,status,created_at,updated_at) values (1,null,current_date-1,'present',${stamp}),(1,1,current_date-2,'present',${stamp})`);
  await views(t, SEES, ['petty-cash', 'petty-cash/950', 'government-invoices', 'government-invoices/950', 'reconciliations', 'reconciliations/950'].map((path) => `/finance/${path}`));
  for (const [who, name] of [['finboss', 'credit-notes'], ['finquote', 'price-quotes'], ['finboss', 'invoices'], ['finboss', 'payments'], ['finboss', 'client-files']]) await views(t, [who, 'finbranch'], [`/finance/${name}`, `/finance/${name}/create`]);
  await views(t, ['finquote'], ['/finance/price-quotes/create?client_id=950']); await views(t, ['finboss'], ['/finance', '/user/1']);
  const act = (key, what, body) => step(t, 'finboss', 'POST', `/finance/petty-cash/${key}/${what}`, body, `/finance/petty-cash/${key}`);
  await act(950, 'approve'); await act(951, 'reimburse', {}); await view(t, 'finboss', '/finance/journal-entries');
  const line = { description: 'بند', quantity: 2, rate: 50, amount: 100 }; const client = { client_id: 950, client_name: 'عميل بلا شركة', currency: 'EGP' };
  const quote = { client_id: 950, currency: 'EGP', items: [line], tax_enabled: false, tax_mode: 'document', status: 'draft', quote_date: day(1) }; const note = { client_id: 950, amount: 10, currency: 'EGP', status: 'draft', issue_date: day(1), reason: 'خصم' };
  const invoice = { ...client, items: [line], subtotal: 100, tax_rate: 0, tax_amount: 0, total: 100, status: 'draft', invoice_date: day(1) }; const payment = { ...client, amount: 10, payment_method: 'cash', payment_date: day(1), status: 'pending', is_advance: true };
  for (const [who, name, body] of [['finquote', 'price-quotes', quote], ['finboss', 'credit-notes', note], ['finboss', 'invoices', invoice], ['finboss', 'payments', payment]]) {
    const { add } = papers(t, `/finance/${name}`); const table = name.replace('-', '_'); const before = last(table);
    await add(body, who); assert.notEqual(last(table), before, `${name} was not written`);
    // Laravel looks for such a client within the company, so it misses that the client is of another branch and lets a user kept to one name them.
    const [, nest] = people.finbranch; const made = sql(NEST_DB, `select count(*) from ${table}`);
    const { location } = await nest.send('POST', `/finance/${name}`, { body: { ...body, client_id: 951 }, headers: { Referer: `${nest.base}/finance/${name}/create` } });
    assert.match(location, /\/create$/); assert.equal(sql(NEST_DB, `select count(*) from ${table}`), made);
  }
  // In the news of the dashboard Laravel calls the client it just took "not set". NestJS gives the name.
  assert.equal(sql(NEST_DB, "select count(*) from dashboard_event_feed where client_id=950 and payload->>'description' like '%عميل بلا شركة'"), '2');
  both('delete from dashboard_event_feed where client_id=950');
});
test('both wrote the same rows', { skip: only && !only.some((name) => ['attached', 'receipts', 'guide', 'centers', 'budgets', 'periods', 'entries', 'accounts', 'invoices', 'payments', 'expenses', 'treasury', 'vouchers', 'suppliers', 'liabilities', 'cheques', 'instruments', 'claims', 'notes', 'quotes', 'queue', 'petty', 'government', 'reconciliations', 'files', 'unclaimed'].includes(name)) }, () => {
  const plain = (table, drop = '', where = '') => `select to_jsonb(x) - '{created_at,updated_at,deleted_at${drop}}'::text[], ${/deleted_at/.test(sql(NEST_DB, `select column_name from information_schema.columns where table_name='${table}'`)) ? 'x.deleted_at is null' : '1'} from ${table} x ${where}`;
  const rows = {
    centers: plain('cost_centers'), budgets: plain('budgets', ',approved_at'), periods: plain('fiscal_periods', ',closed_at'), entries: plain('journal_entries', ',posted_at,approved_at').replace('to_jsonb(x)', "to_jsonb(x) - (case when x.reference_type = 'fiscal_year_close' then 'branch_id' else '' end)"), banks: plain('bank_accounts'), invoices: plain('invoices', ',id'), payments: plain('payments', ',processed_at'), expenses: plain('expenses', ',approved_at'), transfers: plain('cash_transfers'), notes: plain('credit_notes', ',approved_at'), custodies: plain('custodies'), cheques: plain('cheques'), days: plain('dashboard_daily_metrics', ',id,payments_total,revenue_sum', 'where x.invoices_created_count <> 0 or x.invoices_total <> 0'),
    vouchers: plain('vouchers', ',id'), counters: 'select type, last from voucher_counters', ...Object.fromEntries(['suppliers', 'supplier_invoices', 'supplier_payments', 'liabilities', 'liability_payments', 'bank_instruments', 'bank_instrument_movements',
      'price_quotes', 'bank_statement_lines', 'client_file_invoices', 'supply_orders'].map((name) => [name, plain(name)])), filepayments: plain('client_file_invoice_payments'), calendar_events: plain('calendar_events').replace('to_jsonb(x)', "(to_jsonb(x) || jsonb_build_object('description', regexp_replace(x.description, 'http://[^/]+', '')))"),
    // Laravel does not write whose these are: whatever it adds has no company.
    ...Object.fromEntries(['petty_cashes', 'government_invoices', 'reconciliations', 'client_files', 'settlement_entries'].map((name) => [name, plain(name, ',tenant_id,approved_at,reimbursed_at,reconciled_at,honorarium_set_at')])), progress_claims: plain('progress_claims', ',approved_at'),
    news: plain('dashboard_event_feed', ',id').replace('to_jsonb(x)', "to_jsonb(x) - (case when x.type = 'invoice' then 'created_at' else '' end)"), stages: "select id, meta::jsonb - 'reopened_at', meta::jsonb ? 'reopened_at' from client_assignments", activity: plain('client_activities', ',id'), told: "select notifiable_id, data::jsonb - 'action_url', split_part(data->>'action_url', '/', 4) from notifications", // Laravel gives a new account no company, then passes it over when a period closes.
    attached: plain('invoice_attachments', ',id'), papers: plain('voucher_attachments', ',id'),
    balances: plain('account_balances', ',id', 'where x.account_id < 5000'),
    // Laravel leaves the lines that close a year in any order, and gives them numbers in that order.
    lines: plain('journal_entry_lines', ',id,line_order'),
    // Laravel leaves the company of a new account and its analyses empty.
    accounts: plain('chart_of_accounts', ',tenant_id'), analyses: 'select x.account_id, x.name, (select p.name from account_analyses p where p.id = x.parent_id) from account_analyses x',
    // Laravel notes an entry that undoes another with today's date, then moves it to the day of the first. NestJS notes the day it has.
    // The times inside are left out, and so are Laravel's rows for totals still being added up.
    // The closing entry's branch is that of its first line, which Laravel takes in any order.
    audit: `select model_type,model_id,action,user_id,description,jsonb_strip_nulls(old_values::jsonb - '{closed_at,created_at,updated_at,approved_at,posted_at,fiscal_period,fiscal_period_id,entry_type}'::text[]),(new_values::jsonb - '{closed_at,created_at,updated_at,approved_at,posted_at,fiscal_period,fiscal_period_id,entry_type}'::text[]) - (case when new_values->>'reference_type' = 'journal_entry_reversal' then 'entry_date' else '' end) - (case when new_values->>'reference_type' = 'fiscal_year_close' then 'branch_id' else '' end),count(*) from audit_logs where action not in ('login','logout') and model_type<>'web_request' and description<>'تغيير في المبالغ' group by 1,2,3,4,5,6,7`,
  };
  const found = Object.entries(rows).flatMap(([name, text]) => {
    const [laravel, nest] = [LARAVEL_DB, NEST_DB].map((db) => unnamed(sql(db, text)).split('\n').sort());
    return [...nest.filter((r) => !laravel.includes(r)).map((r) => `${name} NestJS: ${r}`), ...laravel.filter((r) => !nest.includes(r)).map((r) => `${name} Laravel: ${r}`)];
  });
  assert.equal(found.length, 0, `\n${found.slice(0, 80).join('\n')}`);
});

// NestJS alone, after the rows were compared: Laravel's test server answers one request at a time.
part('atonce', async () => {
  const [, nest] = people.finboss; const at = '/finance/payments';
  const invoice = Number(sql(NEST_DB, "insert into invoices (tenant_id,invoice_number,client_id,client_name,items,subtotal,total,currency,status,invoice_date,created_at,updated_at) values (1,'INV-RACE',216,'عميل','[]',300,300,'EGP','sent',current_date,now(),now()) returning id").split('\n')[0]);
  const row = { invoice_id: invoice, client_id: 216, client_name: 'عميل', amount: 100, currency: 'EGP', payment_method: 'cash', payment_date: day(0), status: 'completed' };
  await Promise.all(Array.from({ length: 6 }, () => nest.send('POST', at, { body: row })));
  assert.equal(sql(NEST_DB, `select count(*), sum(amount), count(distinct payment_number) from payments where invoice_id = ${invoice}`), '3|300.00|3');
  assert.equal(sql(NEST_DB, `select status from invoices where id = ${invoice}`), 'paid');
  await Promise.all(Array.from({ length: 4 }, () => nest.send('POST', at, { body: { ...row, invoice_id: null, is_advance: true, amount: 7, idempotency_key: 'race-1' } })));
  assert.equal(sql(NEST_DB, "select count(*) from payments where idempotency_key = 'race-1'"), '1');
});
// Laravel shows these of every company, so another company's are put in NestJS's database alone.
if (!only || only.some((name) => ['petty', 'government', 'reconciliations', 'files', 'apart'].includes(name))) test('papers of another company', async (t) => {
  const rows = { 'petty-cash': "petty_cashes (id,tenant_id,expense_number,expense_date,description,amount,currency,employee_name,status,created_by) values (900,2,'PC-900',current_date,'x',9,'EGP','x','pending',10)", 'government-invoices': "government_invoices (id,tenant_id,invoice_number,government_entity,items,subtotal,total,status,invoice_date,created_by) values (900,2,'GOV-900','x','[]',6,6,'draft',current_date,10)", reconciliations: "reconciliations (id,tenant_id,reconciliation_type,reconciliation_date,system_balance,actual_balance,difference,status) values (900,2,'Bank',current_date,1,2,1,'Adjustments Needed')", 'client-files': "client_files (id,tenant_id,client_id,file_number,created_by) values (900,2,218,'F-900',10)" };
  for (const row of Object.values(rows)) sql(NEST_DB, `insert into ${row.replace(') values', ',created_at,updated_at) values').replace(/\)$/, ',now(),now())')}`);
  sql(NEST_DB, "insert into client_file_invoices (id,tenant_id,client_file_id,invoice_number,fees_total,honorarium_total,total_amount,paid_amount,status,created_by,created_at,updated_at) values (900,2,900,'INV-FILE-900',70,5,75,0,'sent',10,now(),now())");
  const send = async (who, method, path, body) => (await people[who][1].send(method, path, { body })).status;
  for (const name of Object.keys(rows)) await t.test(name, async () => {
    const at = `/finance/${name}`; const list = async (who) => JSON.stringify((await people[who][1].send('GET', at)).body.props).includes('900,');
    assert.equal(await send('finother', 'GET', `${at}/900`), 200); assert.equal(await send('finboss', 'GET', `${at}/900`), 404);
    assert.equal(await list('finother'), true); assert.equal(await list('finboss'), false);
    for (const [method, path] of [['DELETE', ''], ['POST', '/approve'], ['POST', '/reconcile'], ['POST', '/auto-match'], ...(name === 'petty-cash' ? [] : [['PUT', '']]), ['POST', '/entries'], ['POST', '/invoices/900/payments'], ['DELETE', '/invoices/900']]) assert.ok([404, 405].includes(await send('finboss', method, `${at}/900${path}`, {})), `${method} ${path}`);
  });
  assert.equal(sql(NEST_DB, "select string_agg(status, ',') from (select status from petty_cashes where id=900 and deleted_at is null union all select status from government_invoices where id=900 and deleted_at is null union all select status from reconciliations where id=900 union all select status from client_file_invoices where id=900 and paid_amount=0 and deleted_at is null) t"), 'pending,draft,Adjustments Needed,sent');
});
