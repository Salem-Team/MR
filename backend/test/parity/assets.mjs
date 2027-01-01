// Assets and the system log: every screen as each kind of user, every change with the stock, custody log and entries it makes. Needs seed-assets.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { both, part, sameRows, visits } from './steps.mjs';
import { NEST_DB, pair, sql } from './visitors.mjs';

const ours = new Set(sql(NEST_DB, 'select id from users where tenant_id=1').split('\n').map(Number));
// Laravel shows the assets, people, categories and logs of every company, and lists categories in any order.
const foreign = { assets: new Set([608]), items: new Set([605]) };
const byName = (a, b) => (a.name < b.name ? -1 : a.name > b.name ? 1 : a.id - b.id);
const tidyFor = () => (body) => {
  const props = body?.props;
  if (Array.isArray(props?.users)) props.users = props.users.filter(({ id }) => ours.has(id)).sort(byName);
  if (Array.isArray(props?.inventoryItems)) props.inventoryItems = props.inventoryItems.filter(({ id }) => !foreign.items.has(id)).sort(byName);
  if (Array.isArray(props?.categories)) props.categories.sort();
  for (const list of [props?.auditLogs?.data, props?.authAuditLogs?.data]) list?.sort((a, b) => b.id - a.id);
};
// Laravel has no words for "less than" and shows the name of the rule.
const { people, enter, view: seen, step } = visits({ tidy: tidyFor, other: [/ <> "validation\.lt\.numeric"$/], hidden: [/\.assets\.data\.\d+\.(inventory_item|assigned_user)\.\w+/, /\.assets\.data\.\d+\.(purchase_price|scrap_value|depreciation_\w+|useful_life_months|tenant_id|deleted_at)$/] });
const EVERYONE = ['keeper', 'asthold', 'astblind', 'astlook', 'nolog', 'super', 'worker', 'stockbranch'];
test('sign in', async () => { await enter(...EVERYONE, 'other'); people.guest = pair(); });
// What another company owns is left out of the comparison: see "better".
if (process.env.ONLY !== 'better') test('one company', () => both('delete from assets where id=608; delete from inventory_items where id=605; delete from audit_logs where user_id=10; delete from auth_audit_logs where user_id=10; delete from audit_logs where id=604 or id>5000'));
const view = (t, who, path, mode = 'inertia') => seen(t, who, path, mode, tidyFor());
const HOME = '/assets';
const go = (t, who, method, path, body, look = HOME) => step(t, who, method, `/assets${path}`, body, { referer: HOME, look });
const on = (t, who, id, method, tail, body) => step(t, who, method, `/assets/${id}${tail}`, body, { referer: `/assets/${id}`, look: `/assets/${id}` });

part('screens', async (t) => {
  for (const who of [...EVERYONE, 'guest']) for (const path of ['', '/create', '/601', '/604', '/601/edit']) await view(t, who, `/assets${path}`);
  for (const query of ['page=1&per_page=3', 'page=2&per_page=3', 'search=AST-0000', 'search=%D9%87%D9%8A%D9%84%D8%AA%D9%8A', 'search=asthold', 'search=%25', 'status=assigned', 'status=x', 'place=site', 'group=vehicles', 'group=none', 'group=all', 'group=x', 'category=%D9%86%D9%82%D9%84', 'category=%D9%86%D9%82%D9%84&group=vehicles', 'sort_by=asset_tag&sort_direction=asc', 'sort_by=x', 'group=vehicles&search=AST&status=available']) await view(t, 'keeper', `/assets?${query}`);
  for (const id of [602, 603, 605, 606, 607, 612, 99999]) await view(t, 'keeper', `/assets/${id}`);
  for (const query of ['inventory_item_id=601', 'inventory_item_id=x']) await view(t, 'keeper', `/assets/create?${query}`);
  for (const path of ['/create?inventory_item_id=5', '/601', '/601/edit']) await view(t, 'keeper', `/inventory/assets${path}`);
  for (const mode of ['html', 'json']) for (const who of ['keeper', 'nolog', 'guest']) await view(t, who, '/assets', mode);
});
part('logs', async (t) => {
  for (const who of [...EVERYONE, 'guest']) for (const path of ['/system-log?per_page=100', '/audit-logs']) await view(t, who, path);
  for (const query of ['client_id=211', 'client_id=x', 'audit_action=created', 'audit_model_type=Finance', 'auth_action=logout', 'activity_page=2&per_page=2', 'audit_page=2&per_page=1', 'auth_page=2&per_page=2', 'tab=audit', 'client_id=99999&tab=x']) await view(t, 'keeper', `/system-log?${query}`);
  await view(t, 'keeper', '/audit-logs?audit_action=created&tab=audit');
  for (const mode of ['html', 'json']) await view(t, 'keeper', '/system-log', mode);
});
part('trash', async (t) => {
  await enter('binman', 'binbranch', 'binblind', 'binnone');
  for (const who of ['super', 'binman', 'binbranch', 'binblind', 'binnone', 'worker', 'guest']) await view(t, who, '/system/trash');
  for (const type of ['clients', 'projects', 'contracts', 'tasks', 'employees', 'employee-documents', 'departments', 'designations', 'work-sites', 'training', 'penalties', 'kpis', 'branches', 'warehouses', 'items', 'suppliers', 'supplier-invoices', 'progress-claims', 'liabilities', 'invoices', 'payments', 'expenses', 'petty-cash', 'custodies', 'budgets', 'cost-centers', 'cash-transfers', 'cheques', 'accounts', 'bank-instruments', 'x']) await view(t, 'super', `/system/trash?type=${type}`);
  for (const [who, type] of [['binbranch', 'payments'], ['binbranch', 'cost-centers'], ['binblind', 'invoices'], ['binman', 'budgets']]) await view(t, who, `/system/trash?type=${type}`);
  await view(t, 'super', '/system/trash?page=2&per_page=1&type=invoices');
});
const good = { inventory_item_id: 601, asset_tag: null, serial_number: '', condition: 'new', status: 'available', assigned_to: 602, location: 'هنا', place: 'site', notes: 'x' };
part('adding', async (t) => {
  for (const who of ['worker', 'astlook', 'asthold', 'astblind', 'keeper', 'super']) await go(t, who, 'POST', '', good);
  for (const body of [{}, { ...good, assigned_to: null, asset_tag: 'خاص-1', serial_number: 'S1' }, { ...good, asset_tag: 'AST-000040' }, { ...good, asset_tag: 'AST-000060' }, { ...good, asset_tag: 'ا'.repeat(200), serial_number: 'ا'.repeat(256) }, { ...good, status: 'maintenance' }, { ...good, status: 'assigned', assigned_to: null }, { ...good, status: 'x', condition: 'x', place: 'x', assigned_to: 99999, inventory_item_id: 99999 }, { ...good, inventory_item_id: 603 }, { ...good, inventory_item_id: 602 }, { ...good, inventory_item_id: 602 }, { inventory_item_id: 604, condition: 'good' }]) await go(t, 'keeper', 'POST', '', body);
  for (const who of ['keeper', 'worker', 'asthold']) for (const path of ['/generate-tag', '/generate-serial']) await go(t, who, 'POST', path, {});
});
part('changing', async (t) => {
  const edit = { condition: 'fair', status: 'available', assigned_to: 243, location: null, place: 'hr', notes: 'تعديل' };
  for (const who of ['worker', 'astlook', 'asthold', 'keeper']) await on(t, who, 602, 'PUT', '', edit);
  for (const [id, body] of [[602, edit], [602, { ...edit, assigned_to: 602 }], [602, { ...edit, assigned_to: null }], [602, { ...edit, status: 'broken' }], [601, {}], [601, { condition: 'x', status: 'x', assigned_to: 99999, place: 'x' }], [601, { condition: 'good', status: 'assigned' }], [612, edit], [99999, edit]]) await on(t, 'keeper', id, 'PUT', '', body);
  for (const [who, id, tail, body] of [['astlook', 609, '/assign', { user_id: 602 }], ['keeper', 609, '/assign', { user_id: 602, notes: 'خد بالك' }], ['keeper', 609, '/assign', { user_id: 243 }], ['keeper', 609, '/assign', {}], ['keeper', 609, '/assign', { user_id: 99999 }], ['asthold', 609, '/transfer', { user_id: 243 }], ['keeper', 609, '/transfer', { user_id: 602, notes: 5 }], ['keeper', 609, '/transfer', {}], ['keeper', 609, '/unassign', { notes: 'رجع' }], ['keeper', 609, '/unassign', {}], ['keeper', 603, '/assign', { user_id: 243 }], ['keeper', 612, '/assign', { user_id: 243 }]]) await on(t, who, id, 'POST', tail, body);
  for (const [who, id] of [['astlook', 607], ['worker', 607], ['keeper', 607], ['keeper', 607], ['keeper', 604], ['keeper', 603], ['keeper', 612]]) await go(t, who, 'DELETE', `/${id}`, {});
});
part('stock', async (t) => {
  const took = (id) => on(t, 'keeper', id, 'POST', '/assign', { user_id: 602 });
  for (const status of ['broken', 'retired']) { both(`update assets set status='${status}', assigned_to=null where id=609`); await took(609); await took(609); await on(t, 'keeper', 609, 'POST', '/transfer', { user_id: 243 }); await on(t, 'keeper', 609, 'POST', '/unassign', {}); }
  both("update assets set status='available' where id in (609,602,601); update assets set condition='damaged' where id=609; update assets set condition='good' where id in (601,602)");
  for (const id of [609, 602, 601]) await go(t, 'keeper', 'DELETE', `/${id}`, {});
  for (const quantity of [1, 0]) { both(`update inventory_items set quantity=${quantity} where id=601`); await go(t, 'keeper', 'POST', '', { ...good, asset_tag: `خ-${quantity}` }); }
});
part('worth', async (t) => {
  const terms = { purchase_price: 1200, scrap_value: 100, depreciation_method: 'straight_line', useful_life_months: 11, depreciation_start_date: '2026-09-01' };
  for (const who of ['worker', 'astlook', 'astblind', 'keeper']) await on(t, who, 606, 'PUT', '/depreciation', terms);
  for (const body of [{}, { ...terms, purchase_price: 0 }, { ...terms, purchase_price: 'x', scrap_value: -1 }, { ...terms, depreciation_method: 'x', useful_life_months: 0, depreciation_start_date: 'x!' }, { ...terms, useful_life_months: 1201 }, { ...terms, useful_life_months: 1.5 }, { ...terms, purchase_price: 1e13 }]) await on(t, 'keeper', 606, 'PUT', '/depreciation', body);
  for (const [who, body] of [['astlook', { added_on: '2026-12-01', amount: 5, description: 'x' }], ['keeper', { added_on: '2026-12-01', amount: 55.5, description: 'إضافة' }], ['keeper', {}], ['keeper', { added_on: 'x!', amount: 0, description: 'ا'.repeat(256) }]]) await on(t, who, 606, 'POST', '/additions', body);
  // Laravel takes them in the order the table keeps them, which every change of a row moves.
  both('cluster assets using assets_pkey');
  for (const [who, period] of [['astlook', '2026-11'], ['keeper', undefined], ['keeper', 'x'], ['keeper', '2026-13'], ['keeper', '2026-1'], ['keeper', '2031-01'], ['keeper', '2020-01'], ['keeper', '2026-10'], ['keeper', '2026-11'], ['keeper', '2026-11'], ['keeper', '2026-12'], ['super', '2026-12']]) await go(t, who, 'POST', '/depreciate', { period }, '/assets/601');
  for (const id of [602, 603, 606, 607, 609]) await view(t, 'keeper', `/assets/${id}`);
  both("update fiscal_periods set status='Closed'; delete from asset_depreciations where period='2026-12'");
  await go(t, 'keeper', 'POST', '/depreciate', { period: '2026-12' });
});
sameRows({
  assets: "select to_jsonb(k)-'created_at'-'updated_at'-'deleted_at'-'assigned_at'-'tenant_id',deleted_at is null,assigned_at::date from assets k", stock: 'select id,quantity,reserved_quantity from inventory_items', moves: "select to_jsonb(m)-'created_at'-'updated_at'-'movement_date' from stock_movements m", materials: 'select id,reserved_qty from client_materials',
  logs: 'select id,asset_id,user_id,performed_by,action,notes from asset_custody_logs', worth: 'select id,asset_id,period,amount,journal_entry_id from asset_depreciations', additions: 'select id,asset_id,added_on,amount,description,user_id from asset_additions',
  accounts: 'select account_code,account_name,account_type,normal_balance,current_balance,tenant_id from chart_of_accounts', entries: "select to_jsonb(k)-'created_at'-'updated_at'-'posted_at'-'approved_at' from journal_entries k", lines: 'select journal_entry_id,account_id,description,debit_amount,credit_amount,line_order,cost_center_id,branch_id from journal_entry_lines',
  audit: "select model_type,model_id,action,user_id from audit_logs where model_type<>'web_request' and action not in ('login','logout')",
});
part('better', async (t) => {
  const page = async (who, path) => (await people[who][1].send('GET', path)).body.props;
  await t.test('a company sees only its own assets', async () => {
    const [own, all] = [await page('other', '/assets?page=1'), await page('super', '/assets?per_page=100')];
    assert.deepEqual([own.assets.data.map(({ id }) => id), own.stats.total_assets, own.users.every(({ id }) => !ours.has(id))], [[608], 1, true]);
    assert.ok(all.assets.data.length > 5 && !all.assets.data.some(({ id }) => id === 608));
    for (const path of ['/assets/601', '/assets/601/edit']) assert.equal((await page('other', path)).type, 'resource_not_found');
    await people.other[1].send('DELETE', '/assets/601', { body: {} });
    assert.equal(sql(NEST_DB, 'select deleted_at is null from assets where id=601'), 't');
  });
  await t.test('a company sees only its own log', async () => {
    const [mine, theirs] = [await page('keeper', '/system-log?per_page=100'), await page('other', '/system-log?per_page=100')];
    assert.ok(!mine.auditLogs.data.some(({ id }) => [602, 604].includes(id)) && !mine.authAuditLogs.data.some(({ id }) => id === 603));
    assert.deepEqual([theirs.activities.total, theirs.auditLogs.data.every(({ user }) => user.id === 10), theirs.securityDashboard.adaptive_high_7d], [0, true, 1]);
  });
  await t.test('who may not see money does not get prices with the list', async () => assert.ok(!('purchase_price' in (await page('astblind', '/assets')).assets.data[0])));
  await t.test('the last unit becomes one asset, not two', async () => {
    await Promise.all(['keeper', 'super'].map((who) => people[who][1].send('POST', '/assets', { body: { ...good, inventory_item_id: 602 } })));
    assert.deepEqual([sql(NEST_DB, 'select quantity from inventory_items where id=602'), sql(NEST_DB, 'select count(*) from assets where inventory_item_id=602 and id>5000')], ['0', '1']);
  });
  await t.test('a month is taken once', async () => {
    await Promise.all(['keeper', 'super'].map((who) => people[who][1].send('POST', '/assets/depreciate', { body: { period: '2026-12' } })));
    assert.equal(sql(NEST_DB, "select max(n) from (select count(*) n from asset_depreciations where period='2026-12' group by asset_id) x"), '1');
  });
});
