// The finance screens and reports as files: Excel cell by cell, and what is said when there is nothing. Runs on the data of the dashboard.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { NEST_DB, sql } from './visitors.mjs';
import { both, NOTIFICATIONS, part, sameRows, visits } from './steps.mjs';

const order = (rows) => rows.sort((a, b) => (JSON.stringify(a) < JSON.stringify(b) ? -1 : 1));
/** Rows of one moment come in any order in Laravel. The sheets keep theirs elsewhere: see `ordered`. */
/** Laravel shows every company's accounts to every other. NestJS keeps each to its own. */
const THEIRS = ['11002', '41002'];
/** Laravel's AI sheets open from left to right, with empty cells after the last. */
const plain = (path) => (body) => {
  for (const [name, rows] of Object.entries(body?.sheets ?? {})) body.sheets[name] = rows.filter((row) => !(/chart/.test(path) && THEIRS.includes(row[0]))).map((row) => (/ai-cfo/.test(path) ? row.slice(0, row.findLastIndex((cell) => cell !== null) + 1) : row));
  if (body?.sheets && /ai-cfo/.test(path)) body.rtl = true;
};
const tidyOf = (path) => (body) => { plain(path)(body); if (!/ai-cfo/.test(path)) { tidy(body); return; } const sheets = body?.sheets ?? {}; for (const rows of Object.values(sheets)) order(rows); for (const row of sheets['التحليل الفوري'] ?? []) if (row[0] === 'تاريخ التقرير') row[1] = 'now'; };
const tidy = (body) => { for (const [name, [head, ...rows]] of Object.entries(body?.sheets ?? {})) body.sheets[name] = [head, ...order(rows)]; };
// Excel files leave Laravel as `public`: anyone between could keep them.
const MEANT = [/^\.cache: "max-age=0, must-revalidate, no-cache, no-store, private" <> "no-cache, private"/, /(action_url|export_token): "[^"]*[0-9a-f]{64}" <> "[^"]*\w{64}"$/, /^\.cache: "no-cache, private" <> "public"/, /^\.shell\./];
const { people, enter, view, step } = visits({ other: MEANT });
const WHO = ['super', 'admin', 'blindpm', 'finboss', 'finblind', 'finbranch', 'finview', 'crmboss', 'hrboss', 'repall'];
/** Laravel refuses them the AI page in its place, and NestJS on the page for that. */
const NO_REPORTS = ['blindpm', 'crmboss', 'hrboss', 'repall'];
const LISTS = {
  '/finance/treasury/export': ['', 'report=movements', 'end_date=2026-12-31&report=movements&start_date=2026-10-01', 'end_date=2026-12-31&start_date=2026-10-01', 'account=1&report=movements'],
  '/finance/cheques/export': ['', 'direction=in', 'status=pending', 'search=1'], '/finance/liabilities/export': ['', 'type=loan', 'status=open'],
  '/finance/suppliers/export': ['', 'type=supplier', 'search=a'], '/finance/suppliers/204/export': ['', 'end_date=2026-12-31&start_date=2026-11-01'],
  '/finance/facilities/export': ['', 'status=active'], '/finance/guarantees/export': [''], '/finance/letters-of-credit/export': [''], '/finance/client-claims/export': ['', 'status=approved'], '/finance/subcontractor-claims/export': [''],
  '/finance/budgets/export': ['', 'year=2026', 'type=expense&year=2026', 'period=1&year=2026', 'period=yearly&year=2026', 'year=2001'], '/finance/chart-of-accounts/export': ['', 'branch_id=1'],
  '/finance/chart-of-accounts/log': ['', 'action=created', 'end_date=2026-12-31&start_date=2026-12-01'], '/finance/reports/branches/export': ['', 'end_date=2026-12-31&start_date=2026-10-01'],
  '/finance/reports/analyses/export': ['', 'end_date=2026-12-31&start_date=2026-01-01', 'end_date=2001-01-31&start_date=2001-01-01'], '/finance/ai-cfo/export': [''],
};
const DAYS = 'end_date=2026-12-31&start_date=2026-10-01';
const REPORTS = {
  'trial-balance': ['', DAYS, 'period_id=1', 'period_id=999'], 'balance-sheet': ['', DAYS, 'period_id=1', 'date=2026-11-15', `date=2026-11-15&${DAYS}`], 'income-statement': ['', DAYS, 'period_id=1', 'end_date=2001-01-31&start_date=2001-01-01'], 'cash-flow': ['', DAYS, 'period_id=1'],
  'general-ledger': ['', 'account_id=301', `account_id=305&${DAYS}`, `account_id=302&${DAYS}`, 'account_id=999'], 'client-statement': [`client_id=211&${DAYS}`, 'client_id=211', `client_id=205&${DAYS}`, 'client_id=999', `client_id=211&period_id=1`],
};
const as = (query, format = 'xlsx') => [...query.split('&'), `format=${format}`].filter(Boolean).sort().join('&');
test('sign in', async () => { await enter(...WHO); });

part('lists', async (t) => { for (const [path, queries] of Object.entries(LISTS)) for (const query of queries) await view(t, 'super', `${path}?${as(query)}`, 'html', tidyOf(path)); });
part('reports', async (t) => { for (const [type, queries] of Object.entries(REPORTS)) for (const query of queries) await view(t, 'super', `/finance/reports/export-download/${type}?${as(query)}`, 'html'); });
part('ordered', async (t) => { for (const path of ['/finance/chart-of-accounts/export', '/finance/reports/analyses/export', '/finance/budgets/export', '/finance/reports/branches/export']) await view(t, 'super', `${path}?${as(DAYS)}`, 'html', plain(path)); });
part('people', async (t) => {
  for (const who of WHO.slice(1)) {
    for (const [path, [, query = '']] of Object.entries(LISTS)) if (!(/ai-cfo/.test(path) && NO_REPORTS.includes(who))) await view(t, who, `${path}?${as(query)}`, 'html', tidyOf(path));
    for (const type of Object.keys(REPORTS)) if (!(who === 'finblind' && type === 'client-statement')) await view(t, who, `/finance/reports/export-download/${type}?${as(REPORTS[type][1])}`, 'html');
  }
});
part('forms', async (t) => {
  for (const path of Object.keys(LISTS)) for (const format of ['word', '']) if (!/ai-cfo/.test(path) && !(format === '' && /log$/.test(path))) await view(t, 'super', `${path}?format=${format}`, 'html');
  const pdf = async (path, name) => t.test(`${path} is a PDF`, async () => { const { status, type, body, file } = await people.super[1].send('GET', path, { mode: 'html' }); assert.deepEqual([status, type, body], [200, 'application/pdf', '%PDF-']); if (name) assert.match(file, name); });
  for (const [path, queries] of Object.entries(LISTS)) if (!/log$/.test(path)) await pdf(`${path}?${as(/analyses/.test(path) ? queries[1] : '', 'pdf')}`);
  await pdf('/finance/progress-claims/301/print');
  for (const type of Object.keys(REPORTS)) await pdf(`/finance/reports/export-download/${type}?${as(REPORTS[type].find((query) => query.includes(DAYS)), 'pdf')}`, /^MR_/);
  for (const type of ['expense-report', 'project-profitability', 'accounts-receivable', 'accounts-payable']) await pdf(`/finance/reports/export-download/${type}?${as(DAYS)}`, /^MR_report_/);
  await t.test('money stays hidden in the file as on the screen', async () => { const { status } = await people.finblind[1].send('GET', `/finance/reports/export-download/client-statement?client_id=211&format=pdf`, { mode: 'html' }); assert.notEqual(status, 200); });
});
part('later', async (t) => {
  both('delete from notifications');
  const wait = () => new Promise((done) => setTimeout(done, 4000));
  await step(t, 'super', 'POST', `/finance/reports/export-queue/trial-balance?${as(DAYS)}`, {}, { referer: '/finance/reports/trial-balance', look: '/finance/reports/trial-balance', mode: 'json' });
  await wait();
  await step(t, 'super', 'POST', '/finance/reports/export-queue/general-ledger?format=xlsx', {}, { referer: '/finance/reports/general-ledger', look: '/roles', mode: 'json' });
  await step(t, 'super', 'POST', '/finance/reports/export-queue/income-statement?end_date=2001-01-31&format=xlsx&start_date=2001-01-01', {}, { referer: '/finance/reports/income-statement', look: '/roles', mode: 'json' });
  await step(t, 'super', 'POST', '/finance/reports/export-queue/client-statement?format=xlsx', {}, { referer: '/finance/reports/client-statement', look: '/roles', mode: 'json' });
  await view(t, 'super', `/finance/reports/export/client-statement?client_id=211&${DAYS}&format=xlsx`, 'html');
  await wait();
  await view(t, 'super', `/finance/reports/export/cash-flow?${DAYS}&format=xlsx`, 'html');
  await wait();
  await t.test('the file comes from the notification, once', async () => {
    const token = sql(NEST_DB, "select data::jsonb->'meta'->>'export_token' from notifications where data::text like '%export_complete%' limit 1");
    const first = await people.super[1].send('GET', `/exports/download/${token}`, { mode: 'html' }); const again = await people.super[1].send('GET', `/exports/download/${token}`, { mode: 'html' });
    assert.equal(first.status, 200); assert.ok(first.body.sheets); assert.notEqual(again.status, 200);
  });
});
if (process.env.ONLY === 'later') sameRows({ notifications: NOTIFICATIONS.replace('data::text', "regexp_replace(data::text,'[0-9A-Za-z]{64}','T','g')") });
