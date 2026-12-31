// Bringing deleted records back, with their entries, balances and counters. Needs seed-trash.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { part, sameRows, visits } from './steps.mjs';
import { NEST_DB, sql } from './visitors.mjs';

const { people, enter, view, step } = visits();
test('sign in', async () => { await enter('super', 'admin', 'finboss', 'finbranch', 'hrboss', 'worker', 'binman', 'binblind', 'matother'); });
// Laravel counts deleted employees, items, petty cash and accounts of other companies too, so the other company's list is not compared.
const back = (t, who, type, ...ids) => ids.reduce((done, id) => done.then(() => step(t, who, 'POST', `/system/trash/${type}/${id}/restore`, undefined, { referer: `/system/trash?type=${type}`, look: who === 'matother' ? '/notifications' : `/system/trash?type=${type}` })), Promise.resolve());

part('people', async (t) => {
  for (const who of ['worker', 'binman', 'binblind', 'matother']) for (const [type, id] of [['tasks', 402], ['clients', 807], ['invoices', 306], ['kpis', 901]]) await back(t, who, type, id);
  await back(t, 'super', 'gone', 1); await back(t, 'super', 'assets', 1); await back(t, 'super', 'clients', 9999, 101);
  await back(t, 'super', 'tasks', 201, 403); await back(t, 'super', 'contracts', 201, 402, 901); await back(t, 'super', 'projects', 201); await back(t, 'binman', 'clients', 216); await back(t, 'super', 'projects', 201, 402); await back(t, 'super', 'tasks', 201, 201); await back(t, 'admin', 'contracts', 201);
  await back(t, 'super', 'employee-documents', 101, 102); await back(t, 'super', 'penalties', 1, 2); await back(t, 'super', 'employees', 111, 115, 214); await back(t, 'super', 'employee-documents', 101, 102); await back(t, 'super', 'penalties', 1, 2);
  for (const [type, ...ids] of [['departments', 102], ['designations', 3], ['work-sites', 102, 104], ['training', 901], ['kpis', 901], ['branches', 7], ['items', 201, 702], ['warehouses', 202], ['items', 702]]) await back(t, 'super', type, ...ids);
});
part('money', async (t) => {
  for (const [type, ...ids] of [['supplier-invoices', 201, 301], ['suppliers', 201], ['supplier-invoices', 201, 301], ['progress-claims', 302, 303], ['liabilities', 301, 302, 304], ['projects', 201], ['clients', 216], ['projects', 201], ['progress-claims', 303, 302], ['liabilities', 302], ['petty-cash', 301], ['custodies', 304, 303],
    ['budgets', 301, 305, 308], ['cost-centers', 101, 302], ['cash-transfers', 301, 302, 303], ['cheques', 331, 332], ['accounts', 321, 321], ['bank-instruments', 302, 303, 305]]) await back(t, 'super', type, ...ids);
});
part('papers', async (t) => {
  await back(t, 'finbranch', 'payments', 305); await back(t, 'super', 'payments', 301, 303, 305, 306, 321, 322, 323, 901, 902); await back(t, 'binman', 'invoices', 302, 303, 306, 901); await back(t, 'finboss', 'payments', 301, 303, 902, 301);
  await back(t, 'super', 'expenses', 301, 302, 303, 305, 901, 902); await back(t, 'super', 'projects', 201); await back(t, 'super', 'clients', 216); await back(t, 'super', 'projects', 201); await back(t, 'super', 'expenses', 301);
  await view(t, 'super', '/finance/payments'); await view(t, 'super', '/finance/invoices');
});

if (process.env.ONLY === 'better') part('better', async (t) => {
  await t.test('a paper brought back twice at once is posted once', async () => {
    await Promise.all([1, 2, 3].map(() => people.super[1].send('POST', '/system/trash/expenses/305/restore')));
    assert.equal(sql(NEST_DB, "select count(*) from journal_entries where reference_type='expense' and reference_id=305 and id>7000"), '1');
    assert.equal(sql(NEST_DB, "select count(*) from audit_logs where action='restored' and model_id=305"), '1');
  });
});
else {
  const plain = (table, but = '') => `select to_jsonb(x) - array['updated_at','created_at'${but}] from ${table} x order by id`;
  // Laravel also logs the restored task as changed, in its deletion date.
  sameRows({
    ...Object.fromEntries(['clients', 'projects', 'contracts', 'tasks', 'employee_documents', 'departments', 'designations', 'work_sites', 'penalties', 'warehouses', 'inventory_items', 'supplier_invoices', 'progress_claims', 'liabilities', 'invoices', 'payments', 'expenses', 'petty_cashes', 'custodies', 'budgets', 'cost_centers', 'cash_transfers', 'cheques', 'bank_accounts', 'bank_instruments'].map((name) => [name, plain(name, ",'deleted_at'").replace(' - array', "|| jsonb_build_object('gone', deleted_at is not null) - array")])),
    users: 'select id,status,deleted_at is null from users', entries: plain('journal_entries', ",'posted_at','approved_at'"), lines: plain('journal_entry_lines'), accounts: plain('chart_of_accounts', ",'deleted_at'"),
    counters: "select to_jsonb(x) - array['updated_at','created_at'] from tenant_work_counters x", days: "select to_jsonb(x) - array['id','updated_at','created_at'] from dashboard_daily_metrics x",
    audit: "select model_type,model_id,action,user_id,user_name,old_values,new_values,description from audit_logs where id>7000 and model_type not in ('web_request','App\\Models\\Finance\\JournalEntry','App\\Models\\Finance\\ChartOfAccount') and action not like 'login%'",
    activities: "select client_id,user_id,action,description,old_value,new_value,subject_type,subject_id from client_activities where id>7000 and action<>'task_updated'", tasks_log: 'select task_id,user_id,action,description from task_activities where id>7000 and action<>\'updated\'',
  });
}
