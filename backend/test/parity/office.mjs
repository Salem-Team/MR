// The technical office: studies, what is missing, and supply orders from asking to receiving. Needs seed-office.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { both, NOTIFICATIONS, part, sameRows, visits } from './steps.mjs';
import { NEST_DB, pair, sql } from './visitors.mjs';

const byId = (rows) => Array.isArray(rows) && rows.sort((a, b) => b.id - a.id);
/** Laravel leaves rows of one second, and the warehouses of a product, in any order. */
const tidy = (body) => {
  const props = body?.props ?? {};
  for (const item of props.stockItems ?? []) { item.warehouses.sort((a, b) => a.id - b.id); if (item.warehouses.length > 1) delete item.spec; }
  if (body?.component === 'TechnicalOffice/Index') for (const key of ['requests', 'eligible', 'approved']) byId(props[key]);
  props.topMissing?.sort((a, b) => b.clients - a.clients || (a.name + a.unit < b.name + b.unit ? -1 : 1));
  for (const order of props.orders ?? []) order.materials?.sort((a, b) => a.id - b.id);
};
const { people, enter, view: seen, step } = visits({ tidy: () => tidy, other: [/errors\.unit(\.0)?: .* 30 حرفاً\." <> .* 50 حرفاً/] });
const STAFF = ['surveyor', 'matview', 'matafter', 'mathead', 'mathelp', 'tech', 'super', 'admin', 'worker'];
test('sign in', async () => { await enter(...STAFF, 'matother', 'buyer2'); people.guest = pair(); });
const view = (t, who, path, mode = 'inertia') => seen(t, who, path, mode, tidy);
const HOME = '/technical-office';
const go = (t, who, method, path, body, look = `${HOME}/701`) => step(t, who, method, HOME + path, body, { referer: look, look });

part('screens', async (t) => {
  for (const who of [...STAFF, 'guest']) for (const path of [HOME, `${HOME}/overview`, `${HOME}/shortages`]) await view(t, who, path);
  for (const who of STAFF) for (const id of [701, 703]) await view(t, who, `${HOME}/${id}`);
  for (const who of ['surveyor', 'mathead', 'mathelp', 'super']) for (const id of [702, 704, 705, 706, 707, 208, 9999]) await view(t, who, `${HOME}/${id}`);
  for (const who of ['surveyor', 'matafter', 'super']) for (const q of ['%D8%B1%D8%AE%D8%A7%D9%85', '%D9%85%D8%B9%D8%AA%D9%85%D8%AF', '0100701', '%27%25']) await view(t, who, `${HOME}?q=${q}`);
  await view(t, 'super', `${HOME}/shortages?tab=orders`); await view(t, 'super', '/inventory/shortages'); await view(t, 'guest', `${HOME}/701`);
  for (const mode of ['html', 'json']) for (const path of [HOME, `${HOME}/701`]) await view(t, 'surveyor', path, mode);
});
const row = { name: 'جبس', spec: 'أبيض', quantity: 10, unit: 'م2', note: 'ملاحظة' };
const BAD = [{}, { name: 'x'.repeat(256), spec: 'x'.repeat(256), quantity: 0, unit: 'x'.repeat(51), note: 'x'.repeat(1001), warehouse_id: 'x' }, { ...row, quantity: 'x' }, { ...row, quantity: -1 }, { ...row, warehouse_id: 203 }, { ...row, warehouse_id: 205 }, { ...row, warehouse_id: 9999 }];
part('materials', async (t) => {
  for (const who of ['worker', 'matview', 'matafter', 'mathead', 'mathelp', 'guest']) await go(t, who, 'POST', '/701/materials', row);
  for (const body of [...BAD, row, { ...row, warehouse_id: 202, quantity: 40 }, { ...row, name: '  JIBS ', quantity: 1.5 }, { ...row, name: 'بلاط', quantity: '3.25' }, { ...row, name: 'خشب زان', unit: 'متر', quantity: 9.5 }, { ...row, quantity: 1000 }]) await go(t, 'surveyor', 'POST', '/701/materials', body);
  for (const body of [{ ...row, quantity: 1 }, { ...row, quantity: 2.5, name: 'رخام' }]) await go(t, 'matafter', 'POST', '/703/materials', body, `${HOME}/703`);
  await go(t, 'surveyor', 'POST', '/703/materials', row, HOME); await go(t, 'super', 'POST', '/9999/materials', row, HOME); await go(t, 'super', 'POST', '/706/materials', row, HOME);
});
part('changing', async (t) => {
  for (const [who, client, id, body] of [['matview', 701, 701, row], ['surveyor', 701, 701, {}], ['surveyor', 701, 701, { ...row, quantity: 30 }], ['surveyor', 701, 701, { ...row, quantity: 90, warehouse_id: 201 }], ['surveyor', 701, 701, { ...row, quantity: 5, warehouse_id: 202 }],
    ['surveyor', 701, 702, { ...row, name: 'رخام', quantity: 15 }], ['surveyor', 701, 702, { ...row, name: 'جبس', quantity: 3 }], ['surveyor', 701, 704, { name: 'سلك', quantity: 6, unit: 'متر' }], ['surveyor', 701, 705, row], ['surveyor', 701, 9999, row], ['mathelp', 705, 707, { ...row, name: 'رخام', quantity: 9 }],
    ['matafter', 703, 705, { ...row, name: 'باب', unit: 'قطعة', quantity: 6 }], ['surveyor', 703, 705, row], ['tech', 705, 707, { ...row, warehouse_id: null }]]) await go(t, who, 'PATCH', `/${client}/materials/${id}`, body, `${HOME}/${client}`);
});
part('adding', async (t) => {
  const shortage = { client_id: 701, name: 'أسمنت', quantity: 200, unit: 'شيكارة' };
  for (const [who, body] of [['worker', shortage], ['matview', shortage], ['matafter', shortage], ['surveyor', {}], ['surveyor', { client_id: 'x' }], ['surveyor', { client_id: 9999 }], ['surveyor', { client_id: 701 }], ['surveyor', shortage], ['surveyor', { ...shortage, quantity: 5 }], ['surveyor', { client_id: 701, name: 'جبس', unit: 'م2', quantity: 60 }],
    ['surveyor', { client_id: 701, name: 'رخام', unit: 'م2', quantity: 60 }], ['surveyor', { client_id: 701, name: 'بلاط', unit: 'م2', quantity: 0 }], ['matafter', { ...shortage, client_id: 703 }], ['super', { ...shortage, client_id: 706 }]]) await go(t, who, 'POST', '/shortages', body, `${HOME}/shortages`);
  for (const [who, body] of [['worker', {}], ['surveyor', {}], ['surveyor', { ...row, client_id: 701 }], ['surveyor', { ...row, client_id: 707 }], ['surveyor', { client_id: 702 }], ['surveyor', { ...row, client_id: 702 }], ['surveyor', { ...row, client_id: 702 }], ['super', { ...row, client_id: 707, quantity: 45 }]]) await go(t, who, 'POST', '', body, HOME);
});
part('ordering', async (t) => {
  const order = (who, client, body) => go(t, who, 'POST', `/${client}/supply-order`, body, `${HOME}/${client}`);
  for (const [who, client, body] of [['matview', 701, {}], ['worker', 701, {}], ['surveyor', 701, {}], ['surveyor', 701, { materials: [] }], ['surveyor', 701, { materials: ['x'] }], ['surveyor', 701, { materials: 'x' }], ['surveyor', 701, { materials: [703, 702] }], ['surveyor', 701, { materials: [703] }], ['surveyor', 701, { materials: [703] }], ['surveyor', 703, {}], ['matafter', 703, {}], ['surveyor', 702, {}], ['super', 208, {}]]) await order(who, client, body);
  await view(t, 'super', `${HOME}/shortages`);
  const edit = (who, id, body) => go(t, who, 'PUT', `/supply-orders/${id}`, body, `${HOME}/shortages`);
  const lines = (...pairs) => ({ materials: pairs.map(([id, ordered_qty]) => ({ id, ordered_qty })) });
  for (const [who, id, body] of [['worker', 701, lines([702, 5])], ['mathelp', 701, lines([702, 5])], ['surveyor', 701, {}], ['surveyor', 701, { materials: [{}], notes: 'x'.repeat(1001) }], ['surveyor', 701, lines([702, 0], [702, 'x'])], ['surveyor', 701, lines([702, 1.5])], ['surveyor', 701, lines([9999, 1])], ['surveyor', 701, lines([708, 1])],
    ['surveyor', 701, { ...lines([702, 14]), notes: 'ملاحظة' }], ['surveyor', 701, lines([702, 14], [704, 8])], ['surveyor', 701, lines([704, 8])], ['surveyor', 702, lines([705, 4])], ['surveyor', 702, lines([709, 4])], ['matafter', 702, lines([705, 3])], ['super', 703, lines([706, 3])], ['super', 9999, lines([706, 3])]]) await edit(who, id, body);
});
part('receiving', async (t) => {
  const move = (who, id, body) => go(t, who, 'PATCH', `/supply-orders/${id}`, body, `${HOME}/shortages`);
  for (const [who, id, body] of [['worker', 701, { status: 'received' }], ['mathelp', 701, { status: 'received' }], ['surveyor', 701, {}], ['surveyor', 701, { status: 'ordered' }], ['surveyor', 701, { status: 'received' }], ['surveyor', 701, { status: 'received', supplier_id: 9999 }], ['surveyor', 701, { status: 'received', supplier_id: 'x', unit_costs: 'x' }],
    ['surveyor', 701, { status: 'received', supplier_id: 201 }], ['surveyor', 701, { status: 'received', supplier_id: 201, unit_costs: { 702: 0 } }], ['surveyor', 701, { status: 'received', supplier_id: 201, unit_costs: { 702: 'x' } }], ['surveyor', 701, { status: 'received', supplier_id: 201, unit_costs: { 702: 33.33 } }], ['surveyor', 701, { status: 'received' }], ['surveyor', 701, { status: 'cancelled' }],
    ['surveyor', 705, { status: 'cancelled' }], ['surveyor', 705, { status: 'cancelled' }], ['surveyor', 703, { status: 'received' }], ['matafter', 703, { status: 'received', unit_costs: { 706: 500 } }], ['matafter', 702, { status: 'cancelled' }], ['mathelp', 704, { status: 'cancelled' }], ['super', 203, { status: 'received', supplier_id: 202, unit_costs: { 204: '1000' } }], ['super', 9999, { status: 'received' }]]) await move(who, id, body);
  await step(t, 'surveyor', 'PATCH', '/finance/supply-orders/704/receive', {}, { referer: `${HOME}/shortages`, look: HOME }); await step(t, 'super', 'PATCH', '/finance/supply-orders/702/receive', {}, { referer: `${HOME}/shortages`, look: `${HOME}/shortages` });
  await step(t, 'super', 'PATCH', '/finance/supply-orders/704/receive', { unit_costs: { 707: 20.5 } }, { referer: `${HOME}/shortages`, look: `${HOME}/shortages` });
  await step(t, 'super', 'PATCH', '/finance/supply-orders/202/receive', {}, { referer: `${HOME}/shortages`, look: `${HOME}/shortages` });
});
const nest = (who) => people[who][1];
if (process.env.ONLY === 'better') part('better', async (t) => {
  await t.test('a company sees and changes only its own', async () => {
    const { props } = (await nest('matother').send('GET', HOME)).body;
    assert.deepEqual(props.requests.map(({ id }) => id), [706]);
    const missing = (await nest('matother').send('GET', `${HOME}/shortages`)).body.props; assert.equal(missing.shortages.length, 0); assert.ok(missing.orders.every(({ client_id: id }) => id === 218));
    for (const [method, path] of [['GET', '/701'], ['POST', '/701/materials'], ['POST', '/701/supply-order'], ['PATCH', '/supply-orders/701'], ['PUT', '/supply-orders/701'], ['PATCH', '/701/materials/701']]) assert.equal((await nest('matother').send(method, HOME + path, { body: method === 'GET' ? undefined : row })).status, 404, path);
  });
  await t.test('an order received twice at once enters the stock once', async () => {
    const body = { status: 'received', supplier_id: 201, unit_costs: { 702: 10 } };
    await Promise.all(['surveyor', 'super'].map((who) => nest(who).send('PATCH', `${HOME}/supply-orders/701`, { body })));
    assert.equal(sql(NEST_DB, "select count(*), sum(quantity) from stock_movements where reference_id=701 and reference_type like '%SupplyOrder'"), '1|12');
    assert.equal(sql(NEST_DB, "select count(*) from journal_entries where reference_id=701 and reference_type like '%SupplyOrder'"), '1');
  });
  await t.test('orders asked for at once take different numbers', async () => {
    both("update client_materials set supply_order_id=null where client_id in (208,703)");
    await Promise.all([[701, 'surveyor', { materials: [703] }], [703, 'matafter', {}], [208, 'super', { materials: [204] }]].map(([id, who, body]) => nest(who).send('POST', `${HOME}/${id}/supply-order`, { body })));
    assert.equal(sql(NEST_DB, 'select count(*), count(distinct number) from supply_orders where id>5000'), '3|3');
  });
});
if (process.env.ONLY !== 'better') sameRows({
  materials: 'select id,tenant_id,client_id,name,spec,quantity,unit,availability,available_qty,reserved_qty,delivered_qty,ordered_qty,supply_order_id,warehouse_id,note from client_materials order by id',
  orders: 'select id,tenant_id,client_id,number,status,requested_by,supplier_id,notes,project_id,received_at is not null from supply_orders order by id',
  // Laravel leaves the company of an item empty.
  items: 'select id,warehouse_id,name,unit,quantity,reserved_quantity,purchase_price,category from inventory_items order by id',
  movements: 'select id,tenant_id,number,warehouse_id,item_id,type,quantity,previous_quantity,new_quantity,reference_type,reference_id,user_id,notes,project_id from stock_movements order by id',
  entries: "select id,tenant_id,entry_number,entry_date,description,narration,status,total_debit,total_credit,created_by,reference_type,reference_id,entry_type,branch_id from journal_entries order by id",
  lines: 'select journal_entry_id,account_id,description,debit_amount,credit_amount,line_order,cost_center_id,supplier_id from journal_entry_lines order by journal_entry_id,line_order',
  activities: 'select client_id,user_id,action,description,old_value,new_value from client_activities order by id',
  notifications: NOTIFICATIONS,
});
