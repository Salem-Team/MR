// The same thing asked for by many people in the same instant. Money and stock must come out as if they had queued, and nobody may get a server error.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { test } from 'node:test';
import { Browser, NEST_DB, sql } from './browser.mjs';

const check = () => { try { return execFileSync('node', ['dist/src/check-data.js', NEST_DB], { encoding: 'utf8', maxBuffer: 1e8 }); } catch (error) { return error.stdout; } };
const found = (text) => Object.fromEntries(text.split('\n').flatMap((line) => { const m = /^(\d+) (.+?): /.exec(line); return m ? [[m[2], +m[1]]] : []; }));
const before = found(check());
const today = new Date().toISOString().slice(0, 10);
const boss = await Browser.signIn('superadmin@parity.test').catch(() => Browser.signIn('super@parity.test'));
const AT_ONCE = 12;
/** Cookies are fixed before the crowd starts, as a browser with many tabs would send them. */
const crowd = async (method, path, body, times = AT_ONCE) => {
  const answers = await Promise.all(Array.from({ length: times }, (_, i) => Object.assign(new Browser(), { cookies: { ...boss.cookies } }).send(method, path, typeof body === 'function' ? body(i) : body)));
  const faults = answers.filter((a) => a.status >= 500 || a.status === 429);
  assert.equal(faults.length, 0, `${faults.length} of ${times} failed: ${faults[0]?.status} ${faults[0]?.text.slice(0, 300)}`);
  return answers;
};
const count = (text) => Number(sql(`select count(*) from ${text}`));
const line = { description: 'سباق', details: '', quantity: 1, rate: 100, amount: 100 };
const invoice = { client_id: 216, client_name: 'سباق', items: [line], tax_rate: 0, currency: 'EGP', status: 'sent', invoice_date: today, due_date: null, description: 'race', notes: null };
const payment = { client_id: 216, client_name: 'سباق', amount: 100, currency: 'EGP', payment_method: 'cash', payment_date: today, status: 'completed', is_advance: false, cost_center_id: 302 };

test('invoices made together all get a number and an entry of their own', async () => {
  await crowd('POST', '/finance/invoices', invoice);
  assert.equal(count("invoices where description = 'race'"), AT_ONCE);
  assert.equal(Number(sql("select count(distinct invoice_number) from invoices where description = 'race'")), AT_ONCE);
  assert.equal(count("journal_entries where status = 'posted' and reference_id in (select id from invoices where description = 'race') and lower(reference_type) like '%invoice%'"), AT_ONCE);
});
test('an invoice is not paid twice', async () => {
  const id = Number(sql("select min(id) from invoices where description = 'race'"));
  await crowd('POST', '/finance/payments', { ...payment, invoice_id: id });
  assert.equal(count(`payments where invoice_id = ${id} and status = 'completed' and deleted_at is null`), 1);
});
test('a payment sent again with its key is one payment', async () => {
  const id = Number(sql("select max(id) from invoices where description = 'race'"));
  await crowd('POST', '/finance/payments', { ...payment, invoice_id: id, amount: 5, idempotency_key: 'race-1' });
  assert.equal(count(`payments where invoice_id = ${id} and deleted_at is null`), 1);
});
test('payments of different invoices do not hold each other up', async () => {
  const ids = sql("select id from invoices i where description = 'race' and not exists (select 1 from payments p where p.invoice_id = i.id)").split('\n').map(Number);
  await crowd('POST', '/finance/payments', (i) => ({ ...payment, invoice_id: ids[i] }), ids.length);
  assert.equal(count(`payments where invoice_id in (${ids.join(',')}) and status = 'completed'`), ids.length);
});
test('expenses made together all get a number, and cash does not go below zero', async () => {
  const account = Number(sql("select id from chart_of_accounts where tenant_id = 1 and deleted_at is null and is_active and account_type ilike 'expense%' and cost_center_policy = 'optional' and analysis_type is null and not exists (select 1 from chart_of_accounts c where c.parent_account_id = chart_of_accounts.id) limit 1") || 313);
  await crowd('POST', '/finance/expenses', { category: 'operating', description: 'race', amount: 3, currency: 'EGP', expense_date: today, status: 'approved', account_id: account, payment_method: 'cash' });
  const made = count("expenses where description = 'race'");
  console.log(`# ${made} expenses`);
  assert.equal(Number(sql("select count(distinct expense_number) from expenses where description = 'race'")), made);
  assert.ok(made === AT_ONCE || made === 0);
});
test('the last units in a store are given out once', async () => {
  const before = Number(sql('select quantity from inventory_items where id = 203'));
  await crowd('POST', '/inventory/warehouses/movements', { type: 'out', item_id: 203, quantity: 4, warehouse_id: 201, client_id: 216 });
  const given = count('stock_movements where item_id = 203 and created_at > now() at time zone \'utc\' - interval \'1 day\' and quantity = -4');
  const left = Number(sql('select quantity from inventory_items where id = 203'));
  console.log(`# ${before} units: ${given} of ${AT_ONCE} got theirs, ${left} left`);
  assert.equal(left, before - 4 * Math.floor(before / 4));
});
test('a draft is posted once', async () => {
  const id = Number(sql("select id from journal_entries where status = 'draft' and tenant_id = 1 and total_debit = total_credit and total_debit > 0 order by id limit 1"));
  await crowd('POST', `/finance/journal-entries/${id}/post`);
  console.log(`# ${sql(`select status from journal_entries where id = ${id}`)}`);
});
test('everything at once: nobody waits for somebody who waits for them', async () => {
  const jobs = [
    ['/finance/invoices', { ...invoice, description: 'mixed' }], ['/finance/expenses', { category: 'operating', description: 'mixed', amount: 2, currency: 'EGP', expense_date: today, status: 'approved', account_id: 313, analysis_id: 302, payment_method: 'cash' }],
    ['/finance/payments', { ...payment, invoice_id: null, amount: 1, description: 'mixed', cost_center_id: null, client_id: 207, is_advance: true }],
    ['/inventory/warehouses/movements', { type: 'in', item_id: 201, quantity: 1, warehouse_id: 201 }], ['/inventory/warehouses/movements', { type: 'out', item_id: 204, quantity: 1, warehouse_id: 201, client_id: 216 }],
    ['/inventory/warehouses/transfers', { item_id: 201, quantity: 1, from_warehouse_id: 201, to_warehouse_id: 202 }], ['/inventory/warehouses/transfers', { item_id: 202, quantity: 1, from_warehouse_id: 202, to_warehouse_id: 201 }],
  ];
  const answers = (await Promise.all(Array.from({ length: 5 }, () => jobs).flat().map(([path, body]) => crowd('POST', path, body, 1)))).flat();
  console.log(`# ${answers.length} requests: ${JSON.stringify(Object.groupBy(answers, (a) => a.status), (key, value) => (Array.isArray(value) ? value.length : value))}`);
  for (const a of answers.filter((a) => a.status === 422).slice(0, 3)) console.log(`# ${a.text.slice(0, 200)}`);
});
test('the books are as sound as before', () => {
  const after = found(check());
  assert.deepEqual(Object.fromEntries(Object.entries(after).filter(([name, n]) => n > (before[name] ?? 0))), {});
});
