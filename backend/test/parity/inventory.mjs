// The stock, the suppliers and their orders: the same requests on Laravel and NestJS, then the rows they wrote, the entries in the ledger among them.
// Same setup as web.mjs, on a database that also has seed-hr.sql, seed-crm.sql and seed-inventory.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { idOf, LARAVEL_DB, NEST_DB, same, signIn, sql } from './visitors.mjs';

const RANDOM = /\.image: "(BASE)?\/storage\/inventory\/\w{40}\.|notifications\.\d+\.time_ago: |^\.body\.props\.notifications\.notifications\.\d+\.id: /;
const allow = (found) => found.filter((line) => !RANDOM.test(line));
const tidy = (body) => { body?.props?.notifications?.notifications.sort((a, b) => (a.title + a.message < b.title + b.message ? -1 : 1));
  // Laravel leaves rows of one name, and the lines of a count, in any order.
  for (const at of ['items', 'inventoryItems.data', 'lines', 'rows.data', 'options.items', 'warehouses.data', 'products', 'categories']) {
    const list = at.split('.').reduce((found, key) => found?.[key], body?.props);
    if (Array.isArray(list)) for (let turn = 0; turn < list.length; turn++) list.forEach((row, n) => { const next = list[n + 1]; if (next && (at === 'lines' ? row.id > next.id : at === 'categories' ? row.count === next.count && row.name > next.name : row.name === next.name && row.id > next.id)) [list[n], list[n + 1]] = [next, row]; });
  }
  for (const item of body?.props?.stockItems ?? []) { item.warehouses.sort((a, b) => a.id - b.id); if (item.warehouses.length > 1) delete item.spec; }
  // Laravel sends every column of an asset and of its user, the address and birthday among them. NestJS sends what the screen shows.
  if (body?.props?.item?.assets) body.props.item.assets = body.props.item.assets.map(({ id, asset_tag, serial_number, status, assigned_user: user }) => ({ id, asset_tag, serial_number, status, assigned_user: user && { id: user.id, name: user.name, email: user.email } }));
};
const both = (text) => { for (const db of [LARAVEL_DB, NEST_DB]) sql(db, text); };
const people = {};
test('sign in', async () => { await Promise.all(['super', 'admin', 'stockboss', 'stockview', 'stockblind', 'stockbranch', 'stockother', 'buyer', 'tech', 'accounts', 'worker'].map(async (who) => { people[who] = await signIn(who); })); });
/** Laravel answers with the query in the order of its names. */
const sorted = (path) => { const [at, query] = path.split('?'); return query ? `${at}?${query.split('&').sort().join('&')}` : path; };
const view = (t, who, given, mode = 'inertia', more = {}, path = sorted(given)) => t.test(`${path} ${mode} as ${who}`, () => same(people[who], 'GET', path, { mode, allow, tidy, ...more }));
const views = async (t, who, paths) => { for (const one of who) for (const path of paths) await view(t, one, path); };
const step = async (t, who, method, path, body, { referer = '/inventory', look, files } = {}) => {
  await t.test(`${method} ${path} ${JSON.stringify(body)?.slice(0, 140) ?? ''}${files ? ` with ${files.image[0]}` : ''} as ${who}`, async () => {
    const answer = await same(people[who], method, path, { body, files, headers: (v) => ({ Referer: `${v.base}${referer}` }), allow });
    // Both sort by the second a row was made, so rows of one second come in any order.
    if (body && answer.status < 400) await new Promise((done) => setTimeout(done, 1000 - (Date.now() % 1000)));
    if (look !== null) { const seen = await same(people[who], 'GET', look ?? referer, { allow, tidy }); if (process.env.SHOW) console.log('SEEN', method, path, answer.status, answer.location, JSON.stringify([seen.body?.props?.errors, seen.body?.props?.flash])); }
  });
};
const only = process.env.ONLY?.split(',');
const part = (name, work) => (!only || only.includes(name)) && test(name, work);
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
part('pictures', async (t) => {
  const items = '/inventory/items';
  const item = { name: 'بصورة', category: 'أدوات', unit: 'قطعة', is_asset: '0', quantity: '4' };
  const big = (bytes) => Buffer.concat([PNG, Buffer.alloc(bytes)]);
  for (const [who, body, name, bytes] of [['stockboss', item, 'a.png', PNG], ['stockboss', { ...item, name: 'x' }, 'a.pdf', '%PDF-1.4'], ['stockboss', { ...item, name: 'x' }, 'a.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'], ['stockboss', { ...item, name: 'x' }, 'big.png', big(10_400_000)], ['stockview', item, 'a.png', PNG], ['stockblind', { ...item, name: 'تاني' }, 'a.png', PNG],
    ['stockboss', { name: 'أسمنت', category: 'مواد بناء', unit: 'شيكارة', quantity: '1', 'stock[0][warehouse_id]': '201', 'stock[0][quantity]': '1' }, 'c.png', PNG], ['stockboss', { name: 'أسمنت', category: 'مواد بناء', unit: 'شيكارة', quantity: '1', 'stock[0][warehouse_id]': '201', 'stock[0][quantity]': '1' }, 'd.png', PNG]]) await step(t, who, 'POST', items, body, { files: { image: [name, bytes] }, referer: `${items}/create`, look: items });
  const put = { name: 'سيراميك', category: 'تشطيبات', quantity: '20', _method: 'put' };
  for (const [who, id, name, bytes] of [['stockboss', 206, 'a.png', PNG], ['stockboss', 206, 'b.png', PNG], ['stockboss', 206, 'big.png', big(2_200_000)], ['stockboss', 206, 'a.txt', 'x'], ['stockview', 206, 'a.png', PNG], ['stockboss', 9999, 'a.png', PNG]]) await step(t, who, 'POST', `${items}/${id}`, put, { files: { image: [name, bytes] }, referer: `${items}/${id}/edit`, look: `${items}/206` });
  await step(t, 'stockboss', 'POST', items, { ...item, name: 'x', image: 'x' }, { referer: `${items}/create` });
});
const last = (table) => idOf(table, `id = (select max(id) from ${table})`);
const STAFF = ['super', 'stockboss', 'stockview', 'stockblind', 'stockbranch', 'worker'];

part('items', async (t) => {
  const items = '/inventory/items';
  await views(t, STAFF, [items, `${items}?search=%D8%A3%D8%B3%D9%85%D9%86%D8%AA`, `${items}?warehouse_id=201&per_page=3&page=2`, `${items}?category=%D8%AD%D8%AF%D9%8A%D8%AF`, `${items}?low_stock=1&status=available&is_asset=1`, `${items}/create`, `${items}/create?warehouse_id=202`, `${items}/201`, `${items}/207`, `${items}/201/edit`]);
  await views(t, ['stockboss'], [`${items}/209`, `${items}/9999`, `${items}/203`, `${items}/204`, `${items}/208`, `${items}/205/edit`, `${items}/207/edit`]);
  await view(t, 'stockboss', items, 'html');
  const item = { name: 'صنف جديد', category: 'أدوات', description: 'وصف', brand: 'ب', model: 'م', purchase_price: '12.50', depreciation_rate: 5, unit: 'قطعة', is_asset: false, quantity: 10, warehouse_id: 201, condition: 'new', status: 'available', notes: 'ن' };
  const at = { referer: `${items}/create` };
  const post = (body, who = 'stockboss') => step(t, who, 'POST', items, body, at);
  for (const body of [{}, { ...item, name: 'x'.repeat(256), category: '', quantity: -1, purchase_price: -1, depreciation_rate: 101, unit: 'x'.repeat(51), is_asset: 'z' }, { ...item, quantity: 1.5, purchase_price: 'x' }, { ...item, is_asset: true }, { ...item, is_asset: true, asset_group: 'x' },
    { ...item, stock: [{ warehouse_id: 201, quantity: 3 }, { warehouse_id: 201, quantity: 2 }] }, { ...item, stock: [{ warehouse_id: 9999, quantity: 3 }, { quantity: 'x' }] }, item, { ...item, name: 'موزع', quantity: 5, stock: [{ warehouse_id: 201, quantity: 3 }, { warehouse_id: 202, quantity: 2 }] }, { ...item, name: 'صفر', quantity: 0, purchase_price: null, warehouse_id: null }]) await post(body);
  await post({ ...item, name: 'بلا سعر', purchase_price: undefined }, 'stockblind'); await post(item, 'stockblind'); await post(item, 'stockview');
  const id = idOf('inventory_items', "name='صنف جديد'"); const zero = idOf('inventory_items', "name='صفر'");
  await view(t, 'stockboss', `${items}/${id}`);
  const put = (key, body, who = 'stockboss') => step(t, who, 'PUT', `${items}/${key}`, body, { referer: `${items}/${key}/edit`, look: `${items}/${key}` });
  for (const body of [{}, { ...item, name: 'معدل' }, { ...item, quantity: 15 }, { ...item, quantity: 4, warehouse_id: 202 }, { ...item, quantity: 4, warehouse_id: 9999 }, { ...item, quantity: 4, warehouse_id: 202, purchase_price: 99 }]) await put(id, body);
  await put(201, { ...item, name: 'أسمنت', quantity: 5 }); await put(id, { ...item, purchase_price: undefined, quantity: 4 }, 'stockblind'); await put(id, item, 'stockview'); await put(9999, item);
  const share = (key, body, who = 'stockboss') => step(t, who, 'POST', `${items}/${key}/distribute`, body, { referer: `${items}/${key}`, look: `${items}/${key}` });
  for (const body of [{}, { rows: [] }, { rows: [{ warehouse_id: 201, quantity: 1 }] }, { rows: [{ warehouse_id: 202, quantity: 0 }, { warehouse_id: 202, quantity: 'x' }] }, { rows: [{ warehouse_id: 202, quantity: 1000 }] }, { rows: [{ warehouse_id: 202, quantity: 4 }, { warehouse_id: 206, quantity: 6 }] }]) await share(201, body);
  await share(201, { rows: [{ warehouse_id: 206, quantity: 1 }] }, 'stockview');
  const adjust = (key, body, who = 'stockboss') => step(t, who, 'POST', `${items}/${key}/adjust-stock`, body, { referer: `${items}/${key}`, look: `${items}/${key}` });
  for (const body of [{}, { mode: 'x', quantity: -1, reason: 'x'.repeat(501) }, { mode: 'add', quantity: 0, reason: 'ص' }, { mode: 'add', quantity: 5, reason: 'زيادة' }, { mode: 'remove', quantity: 5000, reason: 'نقص' }, { mode: 'remove', quantity: 7, reason: 'نقص' }, { mode: 'set', quantity: 3, reason: 'ضبط' }, { mode: 'set', quantity: 30, reason: 'ضبط' }]) await adjust(203, body);
  await adjust(204, { mode: 'add', quantity: 2, reason: 'بلا سعر' }); await adjust(203, { mode: 'add', quantity: 2, reason: 'x' }, 'stockview');
  for (const [key, who] of [[zero, 'stockview'], [zero, 'stockboss'], [201, 'stockboss'], [205, 'stockboss'], [211, 'stockboss'], [9999, 'stockboss']]) await step(t, who, 'DELETE', `${items}/${key}`, undefined, { referer: items });
});

part('warehouses', async (t) => {
  const stores = '/inventory/warehouses';
  await views(t, STAFF, [stores, `${stores}?search=W-2`, `${stores}?type=site&is_active=1`, `${stores}?status=inactive&per_page=2`, `${stores}/create`, `${stores}/create?type=site`, `${stores}/201`, `${stores}/202`, `${stores}/202/edit`]);
  await views(t, ['stockboss'], [`${stores}/203`, `${stores}/204`, `${stores}/205`, `${stores}/206`, `${stores}/9999`, `${stores}/201?page=2&per_page=2`]);
  const store = { name: 'مخزن جديد', type: 'main', code: 'W-9', location: 'هنا', description: 'و', capacity: 100, is_active: true, client_id: null, project_id: null };
  const post = (body, who = 'stockboss') => step(t, who, 'POST', stores, body, { referer: `${stores}/create` });
  for (const body of [{}, { ...store, type: 'x', capacity: 'x', code: 'W-1', client_id: 9999, is_active: 'q' }, { ...store, capacity: -1, name: 'x'.repeat(256) }, { ...store, code: 'W-4' }, { ...store, code: 'W-5' }, store, { ...store, name: 'مشروع', type: 'site', code: 'W-10', client_id: 216, project_id: 201 }, { ...store, code: 'W-11', type: 'site', client_id: 216, project_id: 202 }, { ...store, code: 'W-12', type: 'site', client_id: 218 }, { ...store, code: 'W-13', type: 'site' }, { name: 'بسيط' }]) await post(body);
  await post(store, 'stockview');
  const id = idOf('warehouses', "code='W-9'");
  const put = (key, body, who = 'stockboss') => step(t, who, 'PUT', `${stores}/${key}`, body, { referer: `${stores}/${key}/edit`, look: `${stores}/${key}` });
  for (const body of [{}, { ...store, name: 'معدل' }, { ...store, code: 'W-1' }, { ...store, is_active: false }, { ...store, type: 'site', client_id: 211, project_id: 202 }, { ...store, type: 'main', client_id: 211 }]) await put(id, body);
  await put(201, { ...store, code: 'W-1', capacity: 5 }); await put(204, store); await put(id, store, 'stockview');
  for (const [key, who] of [[id, 'stockview'], [id, 'stockboss'], [201, 'stockboss'], [206, 'stockboss'], [203, 'stockboss'], [9999, 'stockboss']]) await step(t, who, 'DELETE', `${stores}/${key}`, undefined, { referer: stores });
});

part('moves', async (t) => {
  const moves = '/inventory/warehouses/movements';
  await views(t, STAFF, [moves, `${moves}?type=out&warehouse_id=201`, `${moves}?item_id=201&per_page=1&page=2`, `${moves}?search=MV-20`, `${moves}?from_date=2026-01-01&to_date=2030-01-01&client_id=216`, `${moves}?project_id=201`, `${moves}/create`, `${moves}/create?item_id=203&type=out`]);
  const move = { type: 'in', item_id: 201, quantity: 5, warehouse_id: 201, notes: 'م', client_id: null, project_id: null, cost_center: null, cost_center_id: null };
  const at = { referer: `${moves}/create`, look: moves };
  const post = (body, who = 'stockboss', more = at) => step(t, who, 'POST', moves, body, more);
  const form = { referer: `${moves}/create` };
  for (const body of [{}, { ...move, type: 'x', item_id: 9999, quantity: 0, warehouse_id: 9999, cost_center_id: 102 }, { ...move, quantity: 1.5 }, { ...move, type: 'out' }, { ...move, type: 'out', client_id: 216, quantity: 5000 }, { ...move, type: 'out', client_id: 218 }, { ...move, type: 'out', client_id: 216, project_id: 202 }, { ...move, purchase_price: -1 }, { ...move, warehouse_id: 202 }, { ...move, warehouse_id: 206, item_id: 212 }]) await post(body, 'stockboss', form);
  for (const body of [move, { ...move, item_id: 204, purchase_price: 1000 }, { ...move, item_id: 204 }, { ...move, type: 'out', client_id: 216, project_id: 201, quantity: 3 }, { ...move, type: 'out', client_id: 211, quantity: 2, cost_center_id: 101 }, { ...move, type: 'out', client_id: 208, item_id: 212, quantity: 7, cost_center: 'نص' }, { ...move, type: 'adjustment', quantity: 90 }, { ...move, type: 'adjustment', quantity: 95 }, { ...move, item_id: 208, warehouse_id: null }, { ...move, warehouse_id: null, quantity: 1 }]) await post(body);
  await post(move, 'stockblind'); await post(move, 'stockview');
  const ids = sql(LARAVEL_DB, 'select id from stock_movements where id > 1000 order by id').split('\n').map(Number);
  await view(t, 'stockboss', '/inventory/items/201');
  for (const id of [ids[0], ids[0], ids[3], ids[4], ids[6], 201, 203, 205, 206, 207, 208, 211, 9999]) await step(t, 'stockboss', 'POST', `${moves}/${id}/reverse`, {}, { referer: moves });
  await step(t, 'stockview', 'POST', `${moves}/202/reverse`, {}, { referer: moves });
});

part('transfers', async (t) => {
  const moves = '/inventory/warehouses/transfers';
  await views(t, STAFF, [moves, `${moves}?item_id=206&from_warehouse_id=202&per_page=1`, `${moves}/create`, `${moves}/create?item_id=201`]);
  const move = { item_id: 201, from_warehouse_id: 201, to_warehouse_id: 202, quantity: 5, notes: 'ن' };
  for (const body of [{}, { ...move, item_id: 9999, from_warehouse_id: 9999, to_warehouse_id: 9998, quantity: 0 }, { ...move, to_warehouse_id: 201 }, { ...move, from_warehouse_id: 202, to_warehouse_id: 201 }, { ...move, quantity: 95 }, { ...move, to_warehouse_id: 203 }]) await step(t, 'stockboss', 'POST', moves, body, { referer: `${moves}/create` });
  for (const body of [move, { ...move, to_warehouse_id: 206, quantity: 3, notes: null }, { ...move, item_id: 212, quantity: 1000 }]) await step(t, 'stockboss', 'POST', moves, body, { referer: `${moves}/create`, look: moves });
  await step(t, 'stockview', 'POST', moves, move, { referer: moves });

  const lost = '/inventory/warehouses/damage';
  await views(t, STAFF, [lost, `${lost}?pending=1`, `${lost}?item_id=201&reason=damage`, `${lost}?per_page=2&page=2`, `${lost}/create`, `${lost}/create?item_id=203`]);
  const one = { item_id: 201, warehouse_id: 201, quantity: 2, reason: 'damage', notes: 'كسر', requires_approval: false, responsible: 'store' };
  for (const body of [{}, { ...one, item_id: 9999, quantity: 0, reason: 'x', warehouse_id: 9999, requires_approval: 'q', responsible: 'x' }, { ...one, quantity: 5000 }, { ...one, responsible: 'client' }, { ...one, responsible: 'client', project_id: 9999 }]) await step(t, 'stockboss', 'POST', lost, body, { referer: `${lost}/create` });
  for (const body of [one, { ...one, responsible: 'client', project_id: 201, notes: null, reason: 'expired' }, { ...one, item_id: 204, reason: 'lost' }, { ...one, warehouse_id: null, requires_approval: true, project_id: 201 }]) await step(t, 'stockboss', 'POST', lost, body, { referer: `${lost}/create`, look: lost });
  const waiting = last('damage_records');
  for (const id of [waiting, waiting, 201, 202, 203, 9999]) await step(t, 'stockboss', 'POST', `${lost}/${id}/approve`, {}, { referer: lost });
  await step(t, 'stockview', 'POST', `${lost}/203/approve`, {}, { referer: lost });
});

part('counts', async (t) => {
  const counts = '/inventory/counts';
  await views(t, STAFF, [counts, `${counts}/201`, `${counts}/202`]); await views(t, ['stockboss'], [`${counts}/203`, `${counts}/9999`]);
  const count = { warehouse_id: 201, count_date: '2026-12-30', notes: 'جرد' };
  for (const body of [{}, { ...count, warehouse_id: 9999, count_date: 'x', notes: 'x'.repeat(1001) }, { ...count, warehouse_id: 202 }, { ...count, warehouse_id: 206 }]) await step(t, 'stockboss', 'POST', counts, body, { referer: counts });
  await step(t, 'stockboss', 'POST', counts, count, { referer: counts });
  const id = last('stock_counts');
  await view(t, 'stockboss', `${counts}/${id}`);
  const lines = sql(LARAVEL_DB, `select id, system_qty from stock_count_lines where stock_count_id = ${id} order by id`).split('\n').map((row) => row.split('|').map(Number));
  assert.equal(sql(NEST_DB, `select id, system_qty from stock_count_lines where stock_count_id = ${id} order by id`), lines.map((l) => l.join('|')).join('\n'));
  const at = { referer: `${counts}/${id}` };
  const put = (body, who = 'stockboss') => step(t, who, 'PUT', `${counts}/${id}`, body, at);
  await step(t, 'stockboss', 'POST', `${counts}/${id}/approve`, {}, at);
  for (const body of [{}, { lines: [] }, { lines: [{ id: 'x', counted_qty: -1 }, { counted_qty: 1.5 }] }, { lines: [{ id: lines[0][0], counted_qty: 3 }, { id: 201, counted_qty: 9 }] }, { lines: lines.map(([key, quantity], n) => ({ id: key, counted_qty: n % 3 ? quantity + n : Math.max(0, quantity - 4) })) }]) await put(body);
  await put({ lines: [] }, 'stockview');
  await step(t, 'stockview', 'POST', `${counts}/${id}/approve`, {}, at); await step(t, 'stockboss', 'POST', `${counts}/${id}/approve`, {}, at); await step(t, 'stockboss', 'POST', `${counts}/${id}/approve`, {}, at);
  for (const key of [201, 203, 202, 9999]) await step(t, 'stockboss', 'POST', `${counts}/${key}/approve`, {}, { referer: counts });
  await views(t, ['stockboss'], ['/inventory/items/201', '/inventory/items/204']);
});

part('charged', async (t) => {
  const moves = '/inventory/warehouses/movements'; const at = { referer: `${moves}/create`, look: moves };
  const move = { type: 'in', item_id: 201, quantity: 5, warehouse_id: 201, notes: 'م', project_id: 201, client_id: null };
  for (const body of [move, { ...move, client_id: 216 }, { ...move, client_id: 211 }, { ...move, project_id: 9999 }, { ...move, supplier_id: 201, unit_price: 12 }, { ...move, type: 'adjustment', quantity: 300 }, { ...move, type: 'out', client_id: 216, quantity: 4 }, { ...move, type: 'out', client_id: 211, project_id: 202, quantity: 2, cost_center_id: 101 }, { ...move, type: 'out', client_id: 208, project_id: null, quantity: 2, cost_center_id: 101 }]) await step(t, 'stockboss', 'POST', moves, body, at);
  for (const query of ['project_id=201', 'cost_center_id=201', 'cost_center_id=101', 'project_id=202&type=out']) { await view(t, 'stockboss', `${moves}?${query}`); }
  await views(t, STAFF, [moves]);
  const returns = '/inventory/returns'; const back = { client_id: 216, name: 'أسمنت', unit: 'شيكارة', type: 'returned', quantity: 1, warehouse_id: 201, note: 'ن', project_id: null };
  await step(t, 'stockboss', 'POST', returns, back, { referer: returns }); await step(t, 'stockboss', 'POST', returns, { ...back, client_id: 211 }, { referer: returns });
  const id = idOf('client_material_returns', "id > 1000 and client_id = 216"); await step(t, 'stockboss', 'PUT', `${returns}/${id}`, { ...back, project_id: 201 }, { referer: returns });
  const supply = '/inventory/supply'; for (const project_id of [202, null]) await step(t, 'stockboss', 'PUT', `${supply}/orders/204`, { project_id }, { referer: supply });
  both("update stock_movements set reference_type = 'App\\Models\\SupplyOrder', reference_id = 204 where id in (205, 211)"); await views(t, [...STAFF, 'buyer'], [supply]); await step(t, 'stockboss', 'PUT', `${supply}/orders/204`, { project_id: 202 }, { referer: supply });
  // Damage in another warehouse than the item's row falls on the row there.
  const lost = '/inventory/warehouses/damage'; const one = { item_id: 201, warehouse_id: 202, quantity: 2, reason: 'damage', notes: 'كسر', requires_approval: false, responsible: 'store' };
  for (const body of [one, { ...one, warehouse_id: 206 }, { ...one, quantity: 50 }, { ...one, requires_approval: true }]) await step(t, 'stockboss', 'POST', lost, body, { referer: `${lost}/create`, look: lost });
  both("update damage_records set item_id = 201 where approved_at is null and warehouse_id = 202"); await step(t, 'stockboss', 'POST', `${lost}/${last('damage_records')}/approve`, {}, { referer: lost });
  // The same product, however it was typed.
  const items = '/inventory/items'; const made = { name: 'اسمنت', category: 'مواد  بناء', unit: 'شيكارة', quantity: 1, is_asset: false, stock: [{ warehouse_id: 201, quantity: 3 }] };
  for (const more of [{}, { name: 'أُسمنـت ', unit: null }, { unit: 'طن' }, { name: 'إسمنت', stock: [{ warehouse_id: 206, quantity: 4 }] }, { name: 'حديد', category: 'حديد', unit: '', stock: [{ warehouse_id: 206, quantity: 1 }, { warehouse_id: 202, quantity: 2 }] }]) await step(t, 'stockboss', 'POST', items, { ...made, ...more }, { referer: `${items}/create`, look: items });
});

part('returns', async (t) => {
  const returns = '/inventory/returns';
  await views(t, [...STAFF, 'tech', 'buyer'], [returns]);
  const back = { client_id: 216, name: 'أسمنت', unit: 'شيكارة', type: 'returned', quantity: 2, warehouse_id: 201, note: 'ن', project_id: null };
  const post = (body, who = 'stockboss') => step(t, who, 'POST', returns, body, { referer: returns });
  for (const body of [{}, { ...back, client_id: 9999, name: 5, unit: 'x'.repeat(51), type: 'x', quantity: 0, note: 'x'.repeat(1001) }, { ...back, warehouse_id: null }, { ...back, warehouse_id: 203 }, { ...back, project_id: 202 }, { ...back, quantity: 500 }, { ...back, name: 'حديد', unit: 'طن', warehouse_id: 202, quantity: 1 }, { ...back, name: 'مجهول' }, { ...back, client_id: 218 },
    back, { ...back, name: ' اسمنت ', quantity: 1, project_id: 201 }, { ...back, client_id: 208, type: 'external', warehouse_id: null, quantity: 5 }, { ...back, client_id: 208, name: 'حديد', unit: 'طن', type: 'external', quantity: 50 }, { ...back, client_id: 208, name: 'دهان', unit: 'لتر', quantity: 1 }, { ...back, client_id: 216, name: 'رمل', unit: 'م3', type: 'external', quantity: 5, warehouse_id: null }]) await post(body);
  await post(back, 'tech'); await post(back, 'stockview'); await post(back, 'stockbranch');
  const id = idOf('client_material_returns', "id > 1000 and quantity = 2 and type = 'returned' and user_id = 220");
  const put = (key, body, who = 'stockboss') => step(t, who, 'PUT', `${returns}/${key}`, body, { referer: returns });
  for (const body of [{}, { ...back, note: 'ملاحظة فقط' }, { ...back, quantity: 1 }, { ...back, quantity: 900 }, { ...back, quantity: 3, warehouse_id: 202 }, { ...back, quantity: 3, warehouse_id: 202, project_id: 201 }, { ...back, quantity: 3, warehouse_id: 202, project_id: 202 }, { type: 'external', quantity: 2, note: null }, back]) await put(id, body);
  await put(201, { ...back, quantity: 2, warehouse_id: 202 }); await put(203, { ...back, type: 'external', quantity: 1 }); await put(204, { ...back, type: 'external', quantity: 1 }); await put(204, { ...back, type: 'external', quantity: 3, note: 'تمام' }); await put(9999, back); await put(id, back, 'stockview');
});

part('supply', async (t) => {
  const supply = '/inventory/supply';
  await views(t, [...STAFF, 'buyer', 'accounts'], [supply, `${supply}?tab=suppliers`, `${supply}?status=delayed`, `${supply}?status=in_progress&search=SO-20`, `${supply}?status=received`, `${supply}?search=%D8%A3%D8%B3%D9%85%D9%86%D8%AA`, `${supply}?per_page=2&orders_page=2&suppliers_page=2`, `${supply}?tab=suppliers&s_search=%D9%85%D9%88%D8%B1%D8%AF&s_status=active`]);
  const at = { referer: supply };
  const put = (id, body, who = 'stockboss') => step(t, who, 'PUT', `${supply}/orders/${id}`, body, at);
  for (const [id, body] of [[201, {}], [201, { supplier_id: 'x', notes: 5, project_id: 'x' }], [201, { supplier_id: 9999 }], [201, { supplier_id: 205 }], [201, { supplier_id: 202, notes: 'جديدة' }], [201, { supplier_id: null, notes: null }], [204, { supplier_id: 202 }], [204, { supplier_id: 201, notes: 'مستلم', project_id: null }], [204, { project_id: 202 }], [202, { project_id: 202 }], [207, { project_id: 201 }], [206, { notes: 'x' }], [9999, {}]]) await put(id, body);
  await put(201, { notes: 'x' }, 'buyer'); await put(201, { notes: 'x' }, 'stockview');
  for (const [id, who] of [[201, 'stockview'], [201, 'stockboss'], [201, 'stockboss'], [207, 'buyer'], [204, 'stockboss'], [202, 'stockboss'], [9999, 'stockboss']]) await step(t, who, 'POST', `${supply}/orders/${id}/cancel`, {}, at);
  for (const [id, who] of [[201, 'buyer'], [201, 'stockboss'], [204, 'stockboss'], [205, 'stockboss'], [9999, 'stockboss']]) await step(t, who, 'DELETE', `${supply}/orders/${id}`, undefined, at);
  const list = { referer: `${supply}?tab=suppliers` };
  const one = { name: 'مورد تجربة', phone: '010', email: 'a@b.co', contact_person: 'ع', category: 'ف', address: 'ش', notes: 'ن', status: 'active', kind: 'supplier', tax_number: '1', commercial_register: '2' };
  for (const [who, body] of [['stockboss', {}], ['stockboss', { ...one, name: 'x'.repeat(256), phone: 'x'.repeat(51), email: 'bad', status: 'x', kind: 'x' }], ['stockboss', one], ['stockboss', { name: 'بسيط', status: 'inactive', email: '' }], ['stockbranch', one]]) await step(t, who, 'POST', `${supply}/suppliers`, body, list);
  const id = idOf('suppliers', "name='مورد تجربة'");
  for (const [key, who, body] of [[id, 'stockboss', { ...one, name: 'معدل', phone: null }], [id, 'stockboss', {}], [205, 'stockboss', one], [id, 'stockbranch', one]]) await step(t, who, 'PUT', `${supply}/suppliers/${key}`, body, list);
  for (const [key, who] of [[id, 'stockbranch'], [id, 'stockboss'], [201, 'stockboss'], [202, 'stockboss'], [205, 'stockboss']]) await step(t, who, 'DELETE', `${supply}/suppliers/${key}`, undefined, list);
});

part('payments', async (t) => {
  const path = (id) => `/inventory/supply/suppliers/${id}/payments`;
  const at = { referer: '/inventory/supply?tab=suppliers' };
  const pay = { amount: '200.50', payment_date: new Date().toISOString().slice(0, 10), payment_method: 'cash', bank_account_id: 201, notes: 'ن' };
  for (const [id, body] of [[201, {}], [201, { ...pay, amount: 'x', payment_date: 'x', payment_method: 'x', bank_account_id: 9999, notes: 'x'.repeat(1001), is_advance: 'q', project_id: 9999, cost_center_id: 102 }], [201, { ...pay, amount: 0 }], [201, { ...pay, amount: 100000 }], [201, { ...pay, bank_account_id: 203 }], [205, pay], [9999, pay], [201, { ...pay, payment_date: '2026-01-05' }],
    [201, pay], [201, { ...pay, payment_method: 'bank_transfer', bank_account_id: 202, amount: 100, project_id: 201 }], [201, { ...pay, payment_method: 'instapay', bank_account_id: 201, amount: 10 }], [201, { ...pay, payment_method: 'cheque', bank_account_id: null, amount: 10, cost_center_id: 101 }], [207, pay], [207, { ...pay, is_advance: true, amount: 999.99 }], [201, { ...pay, amount: 5000 }]]) await step(t, 'stockboss', 'POST', path(id), body, at);
  await step(t, 'stockview', 'POST', path(201), pay, at);
  const made = idOf('supplier_payments', 'amount = 200.50');
  for (const [id, key, who] of [[202, made, 'stockboss'], [201, made, 'stockview'], [201, made, 'stockboss'], [201, made, 'stockboss'], [201, 201, 'stockboss'], [202, 202, 'stockboss']]) await step(t, who, 'DELETE', `${path(id)}/${key}`, undefined, at);
});

part('year', async (t) => {
  for (const db of [LARAVEL_DB, NEST_DB]) sql(db, 'update journal_entries set fiscal_period_id = null; delete from fiscal_periods');
  const at = { referer: '/inventory/supply?tab=suppliers' };
  const pay = { amount: 5, payment_date: '2020-01-01', payment_method: 'cash', bank_account_id: 201 };
  await step(t, 'stockboss', 'POST', '/inventory/supply/suppliers/201/payments', pay, at); await step(t, 'stockboss', 'POST', '/inventory/supply/suppliers/201/payments', { ...pay, payment_date: new Date().toISOString().slice(0, 10) }, at);
  for (const db of [LARAVEL_DB, NEST_DB]) sql(db, "update fiscal_periods set status = 'Closed'");
  await step(t, 'stockboss', 'DELETE', `/inventory/supply/suppliers/201/payments/${last('supplier_payments')}`, undefined, at);
});

part('reports', async (t) => {
  await views(t, [...STAFF, 'admin'], ['/inventory', '/inventory?warehouse_id=201&client_id=216', '/inventory?from=2026-01-01&to=2027-12-31', '/inventory?from=bad&warehouse_id=x', '/inventory/shortages', '/inventory/shortages?tab=orders']);
  for (const who of ['tech', 'accounts', 'buyer']) await view(t, who, '/inventory/shortages?tab=orders');
  const reports = '/inventory/reports';
  await views(t, [...STAFF, 'admin'], [reports, `${reports}?from=2026-10-01&to=2026-12-31`, ...['balances', 'movement&item_id=201', 'shortage', 'supply', 'consumption', 'assets', 'returns', 'projects', 'review', 'review&by_project=1', 'nothing'].map((name) => `${reports}?report=${name}`)]);
  await views(t, ['stockboss'], [`${reports}?from=x&to=2026-13-01`, ...['balances&warehouse_id=201&search=%D8%B1&low_only=1', 'balances&per_page=3&page=2', 'movement', 'movement&item_id=209', 'movement&item_id=201&from=2026-12-28', 'supply&status=requested&supplier_id=201', 'supply&from=2026-12-15&to=2026-12-31', 'consumption&warehouse_id=201&from=2026-12-01', 'assets&status=assigned&assigned_to=223', 'assets&search=SN', 'returns&status=returned&warehouse_id=202',
    'returns&status=x', 'projects&project_id=201', 'projects&project_id=201&from=2026-12-30&to=2026-12-31', 'review&project_id=201', 'review&search=%D8%B3&from=2026-12-01', 'review&per_page=2&page=2'].map((name) => `${reports}?report=${name}`)]);
});

part('reportfiles', async (t) => {
  // Laravel orders by the name alone, so lines of one name come in any order.
  const lines = (answer) => ({ ...answer, nest: 0, body: typeof answer.body === 'string' ? answer.body.split('\n').sort() : answer.body });
  const file = (who, query) => t.test(`file ${query} as ${who}`, async () => {
    const path = sorted(`/inventory/reports/export?${query}`);
    const [laravel, nest] = await Promise.all(people[who].map((visitor) => visitor.send('GET', path, { mode: 'html' })));
    if (laravel.type?.startsWith('text/csv')) { assert.ok(nest.nest); assert.deepEqual(lines(nest), lines(laravel)); } else await same(people[who], 'GET', path, { mode: 'html' });
  });
  for (const who of [...STAFF, 'admin']) for (const name of ['balances', 'movement&item_id=201', 'shortage', 'supply', 'consumption', 'assets', 'returns', 'projects', 'review', 'review&by_project=1', 'nothing']) await file(who, `report=${name}`);
  for (const query of ['', 'from=x&to=2026-13-01', 'low_only=1&report=balances&search=%D8%B1&warehouse_id=201', 'from=2026-12-28&item_id=201&report=movement', 'report=supply&status=requested&supplier_id=201', 'assigned_to=223&report=assets&status=assigned', 'project_id=201&report=review', 'format=csv&report=balances']) await file('stockboss', query);
});

test('both wrote the same rows', () => {
  const plain = (table, drop = '') => `select to_jsonb(x) - '{created_at,updated_at${drop}}'::text[] from ${table} x`;
  const rows = {
    // Laravel leaves the company of a new item empty.
    items: `${plain('inventory_items', ',deleted_at,tenant_id,image').replace(' from', ", regexp_replace(image, '\\w{40}', 'N') from")}`, gone: 'select id from inventory_items where deleted_at is not null union all select -id from warehouses where deleted_at is not null union all select 100000 + id from suppliers where deleted_at is not null',
    movements: plain('stock_movements', ',movement_date'), warehouses: plain('warehouses', ',deleted_at'), suppliers: plain('suppliers', ',deleted_at'), orders: plain('supply_orders'), materials: plain('client_materials'), returns: plain('client_material_returns'),
    damage: plain('damage_records', ',approved_at'), counts: plain('stock_counts', ',approved_at'), lines: plain('stock_count_lines'), payments: plain('supplier_payments'), vouchers: plain('vouchers', ',id'), cheques: plain('cheques'), assets: plain('assets'),
    periods: plain('fiscal_periods'), entries: plain('journal_entries', ',posted_at,approved_at'), entryLines: plain('journal_entry_lines'), accounts: plain('chart_of_accounts'), balances: plain('account_balances', ',id'), banks: plain('bank_accounts'),
    activities: "select client_id,user_id,action,subject_type,subject_id,description,old_value,new_value,tenant_id,count(*) from client_activities group by 1,2,3,4,5,6,7,8,9",
    notifications: "select notifiable_id,regexp_replace(data::text,'127.0.0.1:[0-9]+','P','g')::jsonb,read_at is null,count(*) from notifications group by 1,2,3",
    audit: "select model_type,model_id,action,user_id,description,old_values::jsonb,new_values::jsonb,count(*) from audit_logs where action not in ('login','logout') and model_type<>'web_request' and description<>'تغيير في المبالغ' group by 1,2,3,4,5,6,7",
  };
  const found = Object.entries(rows).flatMap(([name, text]) => {
    const [laravel, nest] = [LARAVEL_DB, NEST_DB].map((db) => sql(db, text).split('\n').sort());
    return [...nest.filter((r) => !laravel.includes(r)).map((r) => `${name} NestJS: ${r}`), ...laravel.filter((r) => !nest.includes(r)).map((r) => `${name} Laravel: ${r}`)];
  });
  assert.equal(found.length, 0, `\n${found.slice(0, 24).join('\n')}`);
});

// Laravel keeps no company on an item and does not look at it, so these two hold for NestJS only.
part('items', async (t) => {
  const nest = people.stockother[1];
  await t.test('another company in the same database sees and changes nothing', async () => {
    const seen = await nest.send('GET', '/inventory/items'); assert.equal(seen.status, 200); assert.equal(seen.body.props.inventoryItems.total, 0);
    for (const path of ['items/201', 'items/201/edit', 'warehouses/201', 'counts/201']) assert.equal((await nest.send('GET', `/inventory/${path}`)).status, 404, path);
    assert.equal((await nest.send('GET', '/inventory/warehouses/movements')).body.props.movements.total, 0); assert.equal((await nest.send('GET', '/inventory/returns')).body.props.returns.length, 0);
    const before = sql(NEST_DB, 'select count(*), sum(quantity) from inventory_items');
    await nest.send('POST', '/inventory/warehouses/movements', { body: { type: 'in', item_id: 201, quantity: 5, warehouse_id: 201 } });
    assert.ok((await nest.send('GET', '/inventory/warehouses/movements/create')).body.props.errors.item_id);
    assert.equal((await nest.send('POST', '/inventory/items/201/adjust-stock', { body: { mode: 'set', quantity: 1, reason: 'x' } })).status, 404); assert.equal(sql(NEST_DB, 'select count(*), sum(quantity) from inventory_items'), before);
  });
  await t.test('two refusals that are a bare error page in Laravel are said on the form', async () => {
    const [, boss] = people.stockboss;
    for (const [method, path, body, field] of [['PUT', '/inventory/counts/202', { lines: [{ id: 203, counted_qty: 1 }] }, 'count'], ['POST', '/inventory/items/208/distribute', { rows: [{ warehouse_id: 201, quantity: 1 }] }, 'rows']]) {
      assert.equal((await boss.send(method, path, { body })).status, method === 'PUT' ? 303 : 302, path); assert.ok((await boss.send('GET', '/inventory/items')).body.props.errors[field], path);
    }
  });
  await t.test('five people taking the same stock at once never take more than there is', async () => {
    sql(NEST_DB, 'update inventory_items set quantity = 10, reserved_quantity = 0 where id = 206');
    await Promise.all(Array.from({ length: 5 }, () => people.stockboss[1].send('POST', '/inventory/warehouses/movements', { body: { type: 'out', item_id: 206, quantity: 4, warehouse_id: 202, client_id: 216 } })));
    assert.equal(sql(NEST_DB, 'select quantity from inventory_items where id = 206'), '2'); assert.equal(sql(NEST_DB, "select count(*) from stock_movements where item_id = 206 and type = 'out' and quantity = -4"), '2');
  });
});
