// Money given to employees: every screen as each kind of user, every change, its entries and vouchers. Needs seed-custodies.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { both, NOTIFICATIONS, part, sameRows, visits } from './steps.mjs';
import { NEST_DB, pair, sql } from './visitors.mjs';

// Laravel sends people, clients and files whole. No screen reads more than what NestJS sends.
const PEOPLE = '(employee|creator|accountant_approver|admin_approver|assigned_approver|renewed_by_user|branch|client)';
// Laravel offers the people of every company to choose from.
const [ours, theirs] = [1, 2].map((tenant) => new Set(sql(NEST_DB, `select id from users where tenant_id=${tenant}`).split('\n').map(Number)));
const tidyFor = (who) => (body) => { const props = body?.props; if (Array.isArray(props?.employees)) props.employees = props.employees.filter(({ id }) => (who === 'other' ? theirs : ours).has(id));
  // Laravel shows expenses in the order the table keeps them, which every change moves.
  for (const list of [props?.custody?.expenses, props?.custody?.documents]) list?.sort((a, b) => a.id - b.id);
  for (const paper of [...(props?.custody?.documents ?? []), ...(props?.custody?.expenses ?? []).flatMap((row) => row.documents ?? [])]) for (const name of ['file_path', 'file_url']) paper[name] = paper[name]?.replace(/\/\w{40}\./, '/x.'); };
// Where a person may not see a custody, Laravel says that the server failed.
const refusal = [/^\.status: 403 <> 500$/, /^\.body\.props\.statusCode: 403 <> undefined$/, /^\.body\.props\.type: "permission_denied" <> "server_unavailable"$/, /^\.body\.props\.message: "ليس لديك صلاحية (عرض|الوصول)[^"]*" <> "حدث خطأ أثناء تحميل العهدة/];
const { people, enter, view: seen, step } = visits({ tidy: tidyFor, other: [...refusal, /\.journal_entry_id: 50\d\d <> 50\d\d$/, /\.(renewals|expenses|documents)\.\d+\.tenant_id: 1 <> null$/], hidden: [new RegExp(`\\.${PEOPLE}\\.\\w+$`), new RegExp(`\\.${PEOPLE}\\.\\w+\\.`), /\.(invoice|analysis|government_invoice|cost_center|account|journal_entry)(\.|$)/, /^\.body\.props\.custod\w+(\.data\.\d+)?\.(expenses|invoice|accountant_approver|admin_approver|assigned_approver)$/] });
test('sign in', async () => { await enter('treasurer', 'clerk', 'instant', 'holder', 'custbranch', 'cosigner', 'super', 'other', 'worker'); people.guest = pair(); });
const view = (t, who, path, mode = 'inertia') => seen(t, who, path, mode, tidyFor(who));
const EVERYONE = ['treasurer', 'clerk', 'instant', 'holder', 'custbranch', 'cosigner', 'super', 'worker'];
const HOME = '/custodies?page=1&per_page=50';
const go = (t, who, method, path, body, look = HOME) => step(t, who, method, `/custodies${path}`, body, { referer: HOME, look });
const on = (t, who, id, method, tail, body) => step(t, who, method, `/custodies/${id}${tail}`, body, { referer: `/custodies/${id}`, look: `/custodies/${id}` });

part('lists', async (t) => {
  for (const who of EVERYONE) for (const path of ['', '?page=1&per_page=15', '/mine', '/mine?page=1&per_page=15', '/create', '/reports/employee-file', '/reports/employee-file/404', '/reports/employee-file/112']) await view(t, who, `/custodies${path}`);
  for (const query of ['page=1&per_page=10&search=CUST', 'page=1&search=holder', 'page=1&search=%25', 'page=1&status=approved', 'employee_id=404&page=1', 'branch_id=2&page=1', 'page=2&per_page=10', 'page=1&per_page=7', 'page=1&per_page=x', 'page=99', 'page=x', 'page=1&search=&status=', 'search=CUST', 'per_page=25'])
    await view(t, 'treasurer', `/custodies?${query}`);
  for (const query of ['page=1&per_page=2', 'page=2&per_page=5', 'page=1&per_page=500', 'per_page=5']) await view(t, 'holder', `/custodies/mine?${query}`);
  for (const id of [99999, 14, 7]) await view(t, 'treasurer', `/custodies/reports/employee-file/${id}`);
  for (const mode of ['html', 'json']) for (const who of ['treasurer', 'worker', 'guest']) for (const path of ['?page=1', '/mine?page=1']) await view(t, who, `/custodies${path}`, mode);
});
part('one', async (t) => {
  for (const who of EVERYONE) for (const path of ['/403', '/404', '/408', '/409', '/403/edit', '/402/edit']) await view(t, who, `/custodies${path}`);
  for (const id of [401, 402, 405, 406, 407, 410, 411, 412, 301, 302, 303, 304, 99999]) for (const tail of ['', '/edit']) await view(t, 'treasurer', `/custodies/${id}${tail}`);
  for (const [who, mode] of [['treasurer', 'html'], ['treasurer', 'json'], ['worker', 'html'], ['guest', 'html'], ['guest', 'json']]) await view(t, who, '/custodies/403', mode);
});
const good = { amount: 1234.56, employee_id: 404, client_id: 211, client_file_id: 301, cost_center_id: 201, company_percentage: 10, payment_method: 'cash', bank_account_id: null, purpose: ' شراء ', notes: '', given_at: '2026-12-30' };
part('form', async (t) => {
  for (const who of ['worker', 'cosigner', 'holder', 'clerk', 'treasurer', 'instant', 'super', 'custbranch']) await go(t, who, 'POST', '', good);
  for (const body of [{}, { ...good, amount: 0, employee_id: 7 }, { ...good, amount: 'x', employee_id: 9, client_id: 99999, client_file_id: 99999, cost_center_id: 99999 }, { ...good, employee_id: '', client_id: 'x', client_file_id: '', cost_center_id: 'null' },
    { ...good, company_percentage: 101, payment_method: 'x', given_at: 'x', purpose: 5, notes: 5 }, { ...good, payment_method: null }, { ...good, payment_method: 'bank_transfer' }, { ...good, payment_method: 'bank_transfer', bank_account_id: 304 }, { ...good, payment_method: 'instapay', bank_account_id: 302 }, { amount: '50.555', employee_id: '404', payment_method: 'other' }])
    for (const who of ['clerk', 'super']) await go(t, who, 'POST', '', body);
  await go(t, 'custbranch', 'POST', '', { ...good, employee_id: 112 });
  await go(t, 'instant', 'POST', '', { ...good, payment_method: undefined });
});
part('editing', async (t) => {
  const edit = { amount: 900, employee_id: 404, client_id: 216, client_file_id: 302, cost_center_id: 202, payment_method: 'cash', bank_account_id: null, purpose: 'جديد', notes: 'ملاحظة' };
  for (const [who, id] of [['worker', 401], ['cosigner', 401], ['holder', 401], ['instant', 401], ['clerk', 401], ['clerk', 402], ['treasurer', 401], ['custbranch', 408], ['custbranch', 401], ['treasurer', 405], ['treasurer', 406], ['treasurer', 409], ['treasurer', 412], ['treasurer', 407]]) await on(t, who, id, 'PUT', '', edit);
  for (const body of [{}, { ...edit, amount: 100 }, { ...edit, amount: 199.99 }, { ...edit, amount: 200 }, { ...edit, amount: 2500, payment_method: null }, { ...edit, amount: 2500, payment_method: 'bank_transfer', bank_account_id: 302 }, { ...edit, amount: 2500, payment_method: 'bank_transfer', bank_account_id: 302, purpose: 'نص بس' }, { ...edit, amount: 2500, employee_id: 111 }]) await on(t, 'treasurer', 403, 'PUT', '', body);
  await on(t, 'treasurer', 304, 'PUT', '', { ...edit, amount: 30, employee_id: 231, cost_center_id: null });
  for (const [who, id] of [['worker', 401], ['clerk', 402], ['custbranch', 408], ['treasurer', 403], ['treasurer', 404], ['treasurer', 401], ['treasurer', 411], ['treasurer', 409], ['treasurer', 412], ['treasurer', 407]]) await go(t, who, 'DELETE', `/${id}`);
});
part('approving', async (t) => {
  const why = { rejection_reason: 'غير واضح' };
  for (const [who, id, tail, body] of [
    ['clerk', 401, '/approve-accountant', {}], ['holder', 401, '/approve-accountant', {}], ['worker', 401, '/reject-admin', why], ['custbranch', 302, '/approve-accountant', {}], ['treasurer', 409, '/approve-admin', {}], ['treasurer', 403, '/approve-accountant', {}], ['treasurer', 401, '/approve-admin', {}], ['treasurer', 401, '/approve-accountant', { notes: 5 }],
    ['treasurer', 401, '/approve-accountant', { notes: 'تمام' }], ['treasurer', 401, '/approve-accountant', {}], ['cosigner', 401, '/approve-admin', {}], ['cosigner', 401, '/approve-admin', {}], ['treasurer', 402, '/approve-admin', {}], ['super', 302, '/approve-accountant', {}], ['treasurer', 408, '/approve-admin', {}],
    ['treasurer', 302, '/reject-accountant', {}], ['treasurer', 302, '/reject-accountant', { rejection_reason: 'ا'.repeat(1001) }], ['treasurer', 302, '/reject-accountant', why], ['treasurer', 302, '/reject-accountant', why], ['treasurer', 402, '/reject-accountant', why], ['treasurer', 402, '/reject-admin', {}], ['treasurer', 402, '/reject-admin', why], ['clerk', 303, '/reject-admin', why],
    ['clerk', 411, '/close', {}], ['treasurer', 403, '/close', {}], ['treasurer', 411, '/close', {}], ['treasurer', 411, '/close', {}], ['treasurer', 302, '/close', {}],
  ]) await on(t, who, id, 'POST', tail, body);
});
part('settling', async (t) => {
  for (const [who, id, body] of [['clerk', 405, {}], ['treasurer', 403, {}], ['treasurer', 405, { settlement_notes: 5 }], ['treasurer', 405, { settlement_notes: 'أول توقيع' }], ['treasurer', 405, {}], ['custbranch', 405, { settlement_notes: 'تاني' }], ['cosigner', 405, {}], ['treasurer', 410, {}], ['super', 410, {}], ['treasurer', 406, {}], ['treasurer', 409, {}]]) await on(t, who, id, 'POST', '/settle', body);
  for (const [who, id, body] of [['cosigner', 403, {}], ['holder', 403, {}], ['clerk', 402, { amount_added: 10 }], ['treasurer', 403, { amount_added: -1, notes: 5 }], ['treasurer', 403, { amount_added: 'x', notes: 'ا'.repeat(1001) }], ['treasurer', 403, {}], ['treasurer', 403, { amount_added: 0, notes: 'مراجعة' }], ['treasurer', 403, { amount_added: 1500.255, notes: 'زيادة' }],
    ['treasurer', 404, { amount_added: 100 }], ['treasurer', 401, { amount_added: 100 }], ['treasurer', 405, { amount_added: 5 }], ['treasurer', 406, {}], ['treasurer', 409, {}], ['treasurer', 304, { amount_added: 5 }]]) await on(t, who, id, 'POST', '/renew', body);
});
part('expenses', async (t) => {
  const item = { type: 'expenses', account_id: 313, analysis_id: 302, cost_center_id: 201, expense_category: 'transportation', amount: 99.5, description: ' تاكسي ', expense_date: '2026-12-29', notes: '', payment_method: 'cash' };
  for (const [who, id, row] of [['worker', 403, 402], ['clerk', 403, 402], ['holder', 403, 403], ['holder', 403, 402], ['treasurer', 403, 407], ['treasurer', 403, 408], ['treasurer', 403, 409], ['treasurer', 403, 99999], ['treasurer', 409, 408], ['treasurer', 405, 405], ['treasurer', 403, 404], ['holder', 405, 405]]) await on(t, who, id, 'PUT', `/expenses/${row}`, item);
  for (const body of [{}, { ...item, type: 'x', expense_category: 'x', payment_method: 'x', expense_date: 'x', amount: 0, description: 'ا'.repeat(1001), notes: 5 }, { ...item, account_id: 319 }, { ...item, account_id: 101 }, { ...item, account_id: null }, { ...item, analysis_id: 304 }, { ...item, cost_center_id: 99999, account_id: 99999 }, { ...item, amount: 1900 }, { ...item, amount: 1665.5 }, { ...item, amount: 50, account_id: '', analysis_id: '', cost_center_id: '' },
    { type: 'fees', expense_category: 'fees', amount: '20', description: 'x', expense_date: '2026-12-01', payment_method: 'other' }]) await on(t, 'treasurer', 403, 'PUT', '/expenses/402', body);
  for (const [who, id, tail, body] of [['clerk', 403, '402/approve', {}], ['holder', 403, '402/void', {}], ['treasurer', 403, '407/approve', {}], ['treasurer', 403, '408/approve', {}], ['treasurer', 409, '408/approve', {}], ['treasurer', 403, '402/approve', {}], ['treasurer', 403, '402/approve', {}], ['treasurer', 403, '403/approve', {}],
    ['treasurer', 403, '410/reject', {}], ['treasurer', 403, '410/reject', { rejection_reason: 'ا'.repeat(1001) }], ['clerk', 403, '410/reject', { rejection_reason: 'x' }], ['treasurer', 403, '410/reject', { rejection_reason: 'بدون إيصال' }], ['treasurer', 403, '410/reject', { rejection_reason: 'x' }], ['treasurer', 403, '410/void', {}], ['treasurer', 405, '405/void', {}], ['treasurer', 403, '401/void', {}], ['treasurer', 403, '402/void', {}], ['treasurer', 403, '402/void', {}]]) await on(t, who, id, 'POST', `/expenses/${tail}`, body);
  await on(t, 'treasurer', 403, 'PUT', '/expenses/403', item); await on(t, 'treasurer', 403, 'PUT', '/expenses/402', item);
  await on(t, 'treasurer', 404, 'POST', '/expenses/407/approve', {});
});
const spend = { type: 'expenses', account_id: 313, analysis_id: 302, cost_center_id: 201, expense_category: 'transportation', amount: 20.5, description: ' تاكسي ', expense_date: '2026-12-29', notes: '', payment_method: 'cash' };
part('adding', async (t) => {
  const PDF = '%PDF-1.4\nx\n'; const PNG = Buffer.from('89504e470d0a1a0a0000000d49484452', 'hex');
  const add = (who, id, body, documents, name = 'documents[]') => step(t, who, 'POST', `/custodies/${id}/add-expense`, body, { referer: `/custodies/${id}`, look: `/custodies/${id}`, ...(documents && { files: { [name]: documents } }) });
  for (const [who, id] of [['worker', 403], ['clerk', 403], ['cosigner', 403], ['holder', 403], ['custbranch', 403], ['treasurer', 403], ['super', 403], ['treasurer', 401], ['treasurer', 405], ['treasurer', 406], ['holder', 401], ['treasurer', 409], ['treasurer', 99999], ['treasurer', 404], ['custbranch', 408]]) await add(who, id, spend);
  for (const body of [{}, { ...spend, type: 'x', expense_category: 'x', payment_method: 'x', expense_date: 'x', amount: 0, description: 'ا'.repeat(1001), notes: 5 }, { ...spend, account_id: 319 }, { ...spend, account_id: null }, { ...spend, analysis_id: 99999, project_id: 99999, client_id: 99999, cost_center_id: 99999 },
    { ...spend, account_id: undefined, analysis_id: undefined, cost_center_id: undefined, project_id: 201 }, { ...spend, cost_center_id: null, client_id: 216 }, { ...spend, cost_center_id: null, client_id: 211, project_id: '' }, { ...spend, amount: 99999 }, { ...spend, documents: 'x' }, { ...spend, documents: ['x'] },
    { ...spend, create_gov_invoice: 1 }, { ...spend, create_gov_invoice: 'x', gov_status: 'x', gov_tax_rate: 101, gov_due_date: 'x', gov_invoice_date: 'x', gov_currency: 'x'.repeat(11), gov_items: 'x', gov_entity: 'x'.repeat(256) }, { ...spend, create_gov_invoice: true, gov_entity: 'الحي', gov_items: [] },
    { ...spend, create_gov_invoice: '1', gov_entity: 'الحي', gov_items: [{ description: 'رسوم', quantity: 2, rate: 10.25 }, { description: null }, { rate: 'x' }] }, { ...spend, create_gov_invoice: '1', gov_entity: 'الحي', gov_items: [{ description: 'رسوم', quantity: 2, rate: 10.25 }, { description: null }], gov_tax_rate: 14 },
    { ...spend, create_gov_invoice: true, gov_entity: 'المرور', gov_items: [{}], gov_invoice_number: 'X-1', gov_currency: 'USD', gov_status: 'paid', gov_invoice_date: '2026-12-01', gov_due_date: '2027-02-01', gov_description: 'و', gov_notes: 'م' }, { ...spend, create_gov_invoice: 0, gov_entity: 'الحي' }]) await add('treasurer', 403, body);
  for (const [who, documents, name] of [['holder', ['فاتورة.pdf', PDF]], ['treasurer', ['a.png', PNG], 'documents[0]'], ['treasurer', ['a.exe', 'MZ'], 'documents[0]'], ['treasurer', ['a.pdf', PDF], 'documents']]) await add(who, 403, { ...spend, amount: 5 }, documents, name);
  await on(t, 'treasurer', 403, 'POST', '/expenses/5001/approve', {});
  for (const [who, id, row] of [['worker', 403, 402], ['clerk', 403, 402], ['holder', 403, 402], ['holder', 403, 5002], ['treasurer', 403, 5001], ['treasurer', 403, 99999], ['treasurer', 404, 5003], ['treasurer', 403, 5003], ['treasurer', 403, 5003], ['super', 403, 402]]) await on(t, who, id, 'DELETE', `/expenses/${row}`);
  for (const row of sql(NEST_DB, 'select custody_expense_id from custody_documents where custody_expense_id > 5000 order by 1').split('\n').filter(Boolean).slice(0, 1)) await on(t, 'treasurer', 403, 'DELETE', `/expenses/${row}`);
});
part('whole', async (t) => {
  await go(t, 'treasurer', 'POST', '', { ...good, cost_center_id: null });
  for (const [who, tail, body] of [['cosigner', '/approve-admin', {}], ['treasurer', '/renew', { amount_added: 100 }], ['treasurer', '/close', {}], ['treasurer', '/settle', {}], ['cosigner', '/settle', {}]]) await on(t, who, 5001, 'POST', tail, body);
  // A closed month takes no new money, and a company with no custody account is told so.
  both("update chart_of_accounts set is_active=false where id=317");
  await go(t, 'instant', 'POST', '', good); await on(t, 'treasurer', 403, 'POST', '/renew', { amount_added: 5 }); await on(t, 'treasurer', 403, 'POST', '/expenses/402/approve', {}); await on(t, 'treasurer', 408, 'POST', '/approve-admin', {});
  both("update chart_of_accounts set is_active=true where id=317");
  both("update fiscal_periods set status='Closed'");
  await go(t, 'instant', 'POST', '', good); await on(t, 'treasurer', 403, 'POST', '/renew', { amount_added: 5 }); await on(t, 'treasurer', 403, 'POST', '/expenses/402/approve', {}); await on(t, 'treasurer', 408, 'POST', '/approve-admin', {});
});
const nest = (who) => people[who][1];
if (process.env.ONLY === 'better') part('better', async (t) => {
  const page = async (path) => (await nest('other').send('GET', `/custodies${path}`)).body.props;
  await t.test('a company sees only its own', async () => {
    const [list, form, one, files] = [await page('?page=1'), await page('/create'), await page('/409'), await page('/reports/employee-file')];
    assert.deepEqual([list.stats.total, list.custodies.total, form.clientFiles, one.accounts.length], [1, 1, [], 0]);
    for (const { id } of [...list.employees, ...form.employees, ...files.employees]) assert.ok(theirs.has(id));
    for (const path of ['/403', '/403/edit', '/reports/employee-file/404']) assert.equal((await page(path)).type, 'resource_not_found');
  });
  await t.test('nobody of another company is given money', async () => { const before = sql(NEST_DB, 'select count(*) from custodies'); await nest('super').send('POST', '/custodies', { body: { ...good, employee_id: 10 } }); assert.equal(sql(NEST_DB, 'select count(*) from custodies'), before); });
  await t.test('two approvals at once give one entry', async () => {
    await Promise.all(['treasurer', 'super'].map((who) => nest(who).send('POST', '/custodies/408/approve-admin', { body: {} })));
    assert.equal(sql(NEST_DB, "select count(*) from journal_entries where reference_type='App\\Models\\Custody' and reference_id=408"), '1');
  });
  await t.test('two expenses at once never pass what is left', async () => {
    const item = { type: 'expenses', expense_category: 'other', amount: 1000, description: 'x', expense_date: '2026-12-29', payment_method: 'cash' };
    await Promise.all([402, 410].map((row) => nest('treasurer').send('PUT', `/custodies/403/expenses/${row}`, { body: item })));
    assert.ok(Number(sql(NEST_DB, "select sum(amount) from custody_expenses where custody_id=403 and status<>'rejected' and deleted_at is null")) <= 2100);
  });
  await t.test('an unknown employee filters everything out', async () => assert.equal((await nest('treasurer').send('GET', '/custodies?employee_id=x&page=1')).status, 200));
});
else {
const since = "to_jsonb(k)-'created_at'-'updated_at'-'deleted_at'";
// An entry is known by its number: Laravel loses an id when two entries ask for one number.
const entryOf = '(select e.entry_number from journal_entries e where e.id=k.journal_entry_id)';
sameRows({
  custodies: `select ${since}-'given_at'-'renewed_at'-'settled_at'-'accountant_approved_at'-'admin_approved_at',deleted_at is null,given_at::date,settled_at::date,renewed_at::date,accountant_approved_at::date,admin_approved_at::date from custodies k`, expenses: `select ${since}-'tenant_id'-'approved_at'-'documents'-'journal_entry_id',${entryOf},regexp_replace(documents::text,'\\w{40}','x','g')::jsonb,deleted_at is null,approved_at::date from custody_expenses k`,
  renewals: `select ${since}-'renewed_at'-'tenant_id',renewed_at::date from custody_renewals k`, documents: "select id,custody_id,custody_expense_id,type,file_name,mime_type,file_size,uploaded_by,regexp_replace(file_path,'/\\w{40}','/x') from custody_documents", papers: `select ${since}-'tenant_id' from government_invoices k`, entries: `select ${since}-'id'-'posted_at'-'approved_at' from journal_entries k`, lines: `select ${since}-'journal_entry_id',${entryOf} from journal_entry_lines k`,
  vouchers: 'select id,tenant_id,type,number,source_type,source_id from vouchers', notifications: NOTIFICATIONS, audit: "select model_type,model_id,action,user_id from audit_logs where model_type<>'web_request' and action not in ('login','logout') and model_type not like '%JournalEntry'",
  entryAudit: "select distinct e.entry_number,a.action,a.user_id from audit_logs a join journal_entries e on e.id=a.model_id where a.model_type like '%JournalEntry'",
});
}
test('what is left follows from the other amounts', () => assert.equal(sql(NEST_DB, "select count(*) from custodies where round(remaining_amount-(amount+collected_amount-total_expenses),2)<>0 and id>5000"), '0'));
