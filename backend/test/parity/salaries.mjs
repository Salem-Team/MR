// Salaries, adjustments and advances: the same work on Laravel and NestJS, then the rows and the entries they wrote. Needs seed-hr-pay.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { both, NOTIFICATIONS, part, sameRows, visits } from './steps.mjs';
import { FILES, idOf, NEST_DB, signIn, sql } from './visitors.mjs';

const { people, enter, view, step } = visits({
  hidden: [/^\.body\.props\.requests?\.(data\.\d+\.)?(user|hr_reviewer|admin_reviewer)\.\w+(\.\w+)*$/, /^\.body\.props\.requests?\.(data\.\d+\.)?(deleted_at|tenant_id|approvals)$/],
  // The address keeps its lists as sent, and rows of the log are numbered as each system writes them.
  other: [/(attachment|certificate)(_url|_path)?: "(.*\/)[A-Za-z0-9]{40}(\.\w+)" <> "\3[A-Za-z0-9]{40}\4"$/, /^\.body\.url: .*user_ids/, /^\.body\.props\.salaries\.\S*url: .*user_ids/, /^\.body\.props\.changes\.\d+\.id: /],
});
both("update users set status='inactive' where name='other'");
test('sign in', () => enter('chief', 'lead', 'mona', 'watcher', 'payer', 'branchboss', 'worker', 'super'));

const S = '/hr/salaries'; const A = '/hr/salary-adjustments'; const V = '/hr/salary-advance-requests';
const salaries = ['', '?per_page=-1', '?page=2&per_page=5', '?status=approved', '?month=11&year=2026', '?branch_id=1&status=pending', '?branch_id=2', '?department_id=101', '?user_id=123', '?user_ids[]=123&user_ids[]=124', '?month=&year=', '/create', ...['', '?month=11&year=2026', '?department_id=101&month=10&year=2026', '?month=1&year=2025', '?department_id=99999'].map((q) => `/inventory${q}`),
  ...[1, 2, 3, 4, 5, 7, 201, 202, 203, 204, 205, 206, 207].map((id) => `/${id}`), '/5/edit', '/3/edit', '/2/edit', '/207/edit'].map((q) => S + q);
const requests = [...['', '?page=2'].map((q) => A + q), ...['', '?status=pending_hr_review', '?user_id=123', '?amount_from=100&amount_to=650.5', '?search=205', '?search=mona', '?page=2&per_page=5', '/create', ...[101, 102, 103, 104, 105, 106, 107, 201, 202, 203, 204, 205, 207, 208, 210].map((id) => `/${id}`)].map((q) => V + q)];
for (const [name, paths, missing] of [['pscreens', salaries, `${S}/99999`], ['rscreens', requests, `${V}/99999`]]) part(name, async (t) => {
  for (const who of Object.keys(people)) for (const path of paths) await view(t, who, path);
  await view(t, 'chief', missing); if (name === 'pscreens') await view(t, 'chief', `${missing}/edit`);
  for (const path of paths.slice(0, 1)) for (const mode of ['html', 'json']) { await view(t, 'chief', path, mode); await view(t, 'worker', path, mode); }
});

const list = { referer: S };
part('writing', async (t) => {
  const make = { user_id: 123, year: 2026, month: 9, base_salary: 6000, bonuses: 100, deductions: 40, overtime: 25.5, notes: 'ملاحظة', payment_method: 'cash', breakdown: [{ key: 'خصم سلفة', value: 40, type: 'deduction' }, { key: 'bonus x', value: 10, type: 'income' }] };
  for (const [who, body] of [
    ['mona', make], ['payer', make], ['chief', {}], ['chief', { user_id: 99999, year: 2019, month: 13, base_salary: -1, bonuses: 'x', deductions: 1000000, overtime: -5, notes: 'n'.repeat(1001), payment_method: 'x', bank_account_id: 203, breakdown: [{ value: 'x', type: 'y' }, 'z'] }], ['chief', { ...make, breakdown: 'x' }], ['chief', make], ['chief', make],
    ['chief', { ...make, month: 8, payment_method: 'bank_transfer' }], ['chief', { ...make, month: 8, payment_method: 'bank_transfer', bank_account_id: 202, breakdown: null, deductions: 0 }], ['chief', { ...make, month: '2026-07', allowances: 55, overtime_amount: 12, bonus: 5, bonuses: undefined, overtime: undefined }], ['chief', { ...make, month: 10, net_salary: 1 }],
    ['chief', { ...make, user_id: 111, month: 12, use_calculation_from_schema: true, base_salary: 0, bonuses: null, overtime: null }], ['chief', { ...make, user_id: 112, month: 12, use_calculation_from_schema: '1', deduction_misconduct: 15 }], ['chief', { ...make, user_id: 113, month: 12, use_calculation_from_schema: 'on', base_salary: 777 }], ['chief', { ...make, user_id: 111, month: 9, deductions: 9999 }], ['chief', { ...make, user_id: 114, month: 12 }],
    ['branchboss', { ...make, user_id: 112, month: 7 }], ['branchboss', { ...make, user_id: 113, month: 7 }], ['chief', { user_id: 127, year: 2026, month: 12, base_salary: 300, breakdown: [{ key: 'deduction_insurance', value: 30, type: 'deduction', employer: 60 }] }],
  ]) await step(t, who, 'POST', S, body, { referer: `${S}/create`, look: `${S}?per_page=-1` });
  const change = (who, id, body, look = `${S}/${id}`) => step(t, who, 'PUT', `${S}/${id}`, body, { referer: `${S}/${id}/edit`, look });
  const edit = { base_salary: 6100, bonuses: 100, deductions: 40, overtime: 0, breakdown: [{ key: 'خصم سوء سلوك', value: 40, type: 'deduction' }] };
  for (const [who, id, body] of [
    ['mona', 5, edit], ['payer', 5, edit], ['chief', 5, {}], ['chief', 5, { ...edit, change_reason: 'r'.repeat(501), base_salary: 'x' }], ['chief', 5, { ...edit, change_reason: 'زيادة' }], ['chief', 5, edit], ['chief', 5, { base_salary: 6100 }], ['chief', 5, { base_salary: 6100, bonuses: 0, notes: 'جديدة', payment_method: 'cheque', bank_account_id: 202 }], ['chief', 5, { base_salary: 6100, use_calculation_from_schema: true, change_reason: 'حساب' }],
    ['chief', 5, { base_salary: 0, use_calculation_from_schema: true, notes: null, payment_method: null }], ['chief', 3, { base_salary: 8100, breakdown: [{ key: 'deduction_late', value: 33, type: 'deduction' }, { key: 'تأخير', value: 5 }] }], ['chief', 3, { base_salary: 8100, breakdown: [] }], ['chief', 207, { base_salary: 9000, breakdown: [{ key: 'بدل انتقال', value: 130, type: 'income' }] }], ['chief', 2, edit], ['chief', 1, {}], ['chief', 204, edit], ['chief', 99999, edit], ['branchboss', 201, edit], ['branchboss', 6, { base_salary: 5000.55 }],
  ]) await change(who, id, body);
  for (const [who, id] of [['payer', 6], ['chief', 1], ['chief', 2], ['chief', 204], ['chief', 8], ['branchboss', 201], ['chief', 99999]]) await step(t, who, 'DELETE', `${S}/${id}`, undefined, list);
});
part('working', async (t) => {
  for (const [who, body] of [['chief', {}], ['chief', { user_id: 99999, year: 2031, month: 0 }], ...[111, 112, 113, 114, 115, 121, 122, 123, 124, 126, 127, 128, 3].flatMap((id) => [11, 12].map((month) => ['chief', { user_id: id, year: 2026, month }])), ['chief', { user_id: 123, year: 2027, month: 1 }], ['payer', { user_id: 123, year: 2026, month: 12 }], ['branchboss', { user_id: 112, year: 2026, month: 12 }], ['branchboss', { user_id: 123, year: 2026, month: 12 }]]) await step(t, who, 'POST', `${S}/calculate-preview`, body, { ...list, mode: 'json', look: `${S}/create` });
  for (const [who, body] of [['mona', { year: 2026, month: 12 }], ['chief', {}], ['chief', { year: 2026, month: 13, user_ids: [99999, 123], department_id: 99999 }], ['chief', { year: 2026, month: 11, user_ids: [123, 121, 122] }], ['branchboss', { year: 2026, month: 12, user_ids: [113, 114] }], ['chief', { year: 2026, month: 12, department_id: 101 }], ['chief', { year: 2026, month: 12 }], ['chief', { year: 2026, month: 9, user_ids: [] }]]) await step(t, who, 'POST', `${S}/bulk-calculate`, body, { ...list, look: `${S}/inventory?month=12&year=2026` });
  for (const [who, body] of [['mona', {}], ['branchboss', { year: 2026, month: 10 }], ['chief', { year: 2026, month: 10 }], ['chief', { year: 2027, month: 1 }], ['chief', {}]]) await step(t, who, 'POST', `${S}/generate`, body, { ...list, look: `${S}/inventory?month=10&year=2026` });
});
part('paying', async (t) => {
  const act = (who, id, what, body = {}) => step(t, who, 'POST', `${S}/${id}/${what}`, body, { referer: `${S}/${id}`, look: `${S}/${id}` });
  for (const [who, id, what, body] of [
    ['mona', 5, 'approve'], ['chief', 5, 'mark-as-paid', { payment_method: 'cash' }], ['chief', 5, 'approve'], ['chief', 5, 'approve'], ['payer', 6, 'approve'], ['branchboss', 201, 'approve'], ['branchboss', 3, 'approve'], ['chief', 204, 'approve'], ['chief', 99999, 'approve'], ['chief', 207, 'approve'],
    ['chief', 203, 'mark-as-paid', {}], ['chief', 203, 'mark-as-paid', { payment_date: '2027-01-02', payment_method: 'x', bank_account_id: 203 }], ['chief', 203, 'mark-as-paid', { payment_date: 'x', bank_account_id: 'x' }], ['chief', 203, 'mark-as-paid', { payment_method: 'bank_transfer', bank_account_id: 202, payment_date: '2026-12-10' }], ['chief', 203, 'mark-as-paid', { payment_method: 'cash' }],
    ['payer', 201, 'mark-as-paid', { payment_method: 'bank_transfer' }], ['chief', 202, 'mark-as-paid', {}], ['chief', 7, 'mark-as-paid', { payment_method: 'instapay' }], ['chief', 7, 'mark-as-paid', { payment_method: 'cash', payment_date: '2026-09-15' }], ['chief', 7, 'mark-as-paid', { payment_method: 'cash' }], ['chief', 2, 'mark-as-paid', { payment_method: 'cheque', bank_account_id: 204 }], ['chief', 205, 'mark-as-paid', {}], ['chief', 5, 'mark-as-paid', { payment_method: 'other' }],
    ['chief', 207, 'cancel', {}], ['chief', 207, 'cancel', { reason: 'r'.repeat(501) }], ['chief', 207, 'cancel', { reason: 'غلط' }], ['chief', 207, 'cancel', { reason: 'تاني' }], ['chief', 202, 'cancel', { reason: 'x' }], ['payer', 6, 'cancel', { reason: 'x' }], ['branchboss', 8, 'cancel', { reason: 'ألغي' }], ['chief', 203, 'approve'],
  ]) await act(who, id, what, body);
  await step(t, 'chief', 'DELETE', `${S}/202`, undefined, list); await step(t, 'chief', 'DELETE', `${S}/207`, undefined, list);
  for (const id of [201, 207, 208, 209, 101]) await view(t, 'chief', `${V}/${id}`);
});
part('adjusting', async (t) => {
  const page = { referer: A }; const ask = { user_id: 123, type: 'deduction', amount: 100, month: 11, year: 2027, reason: 'سبب' };
  for (const [who, body] of [
    ['worker', ask], ['chief', {}], ['chief', { user_id: 'x', type: 'x', amount: 'x', month: 13, year: 2019, reason: 'r'.repeat(1001), months: 25 }], ['chief', { ...ask, amount: 0, months: 0 }], ['chief', { ...ask, amount: 10000000, month: 'x' }], ['chief', { ...ask, amount: 0.02, months: 3 }], ['chief', { ...ask, months: 3 }], ['chief', { ...ask, type: 'addition', months: 3, user_id: 121 }], ['chief', { ...ask, user_id: 99999 }],
    ['mona', { ...ask, amount: '12.345' }], ['mona', { ...ask, user_id: 124 }], ['lead', { ...ask, months: 2, amount: 55.55 }], ['lead', { ...ask, user_id: 122 }], ['lead', { ...ask, user_id: 121 }], ['watcher', { ...ask, user_id: 124, type: 'addition' }],
  ]) await step(t, who, 'POST', A, body, page);
  const act = (who, id, what, body) => step(t, who, 'POST', `${A}/${id}/${what}`, body, page);
  for (const [who, id, what, body] of [
    ['mona', 201, 'manager-approve'], ['chief', 201, 'approve'], ['chief', 201, 'reject', { rejection_reason: 'x' }], ['chief', 201, 'reject', {}], ['lead', 201, 'manager-approve'], ['lead', 201, 'manager-approve'], ['chief', 201, 'approve'], ['chief', 201, 'approve'], ['chief', 206, 'approve'], ['chief', 206, 'reject', { rejection_reason: 'x' }], ['chief', 205, 'approve'], ['chief', 205, 'reject', { rejection_reason: 'سبب' }], ['chief', 202, 'approve'], ['chief', 203, 'postpone'], ['chief', 203, 'postpone'], ['chief', 202, 'postpone'],
    ['chief', 207, 'postpone'], ['chief', 209, 'postpone'], ['chief', 204, 'postpone'], ['chief', 211, 'postpone'], ['chief', 201, 'postpone'], ['lead', 210, 'manager-reject', {}], ['lead', 210, 'manager-reject', { rejection_reason: 'لا' }], ['lead', 212, 'manager-reject', { rejection_reason: 'لا' }], ['lead', 213, 'manager-reject', { rejection_reason: 'لا' }], ['chief', 204, 'reject', { rejection_reason: 'r'.repeat(501) }], ['mona', 204, 'approve'], ['chief', 99999, 'approve'], ['super', 206, 'approve'],
  ]) await act(who, id, what, body);
  for (const [who, body] of [['chief', {}], ['lead', { ids: [208, 206] }], ['chief', { ids: [204, 208, 206, 201, 99999] }]]) await step(t, who, 'POST', `${A}/bulk-approve`, body, page);
});
part('advancing', async (t) => {
  const act = (who, method, id, what, body = {}) => step(t, who, method, `${V}/${id}/${what}`, body, { referer: `${V}/${id}`, look: `${V}/${id}` });
  for (const [who, id, what, body] of [
    ['mona', 201, 'approve-hr'], ['chief', 201, 'approve-admin'], ['chief', 201, 'approve-hr', { notes: 'n'.repeat(1001) }], ['chief', 201, 'approve-hr', { notes: 'تمام' }], ['chief', 201, 'approve-hr'], ['chief', 201, 'approve-admin', { admin_notes: 'موافق' }], ['chief', 201, 'approve-admin'], ['chief', 203, 'approve-hr'], ['chief', 203, 'reject-hr', { rejection_reason: 'x', hr_notes: 'y' }], ['chief', 202, 'reject-hr'], ['chief', 202, 'reject-admin', { rejection_reason: 'r'.repeat(1001) }], ['chief', 202, 'reject-admin', { rejection_reason: 'لا', admin_notes: 'ملاحظة' }], ['chief', 202, 'reject-admin'],
    ['watcher', 204, 'disburse'], ['chief', 204, 'disburse', { bank_account_id: 203 }], ['chief', 204, 'disburse'], ['chief', 204, 'disburse'], ['chief', 205, 'disburse'], ['chief', 205, 'disburse', { bank_account_id: 204 }], ['chief', 107, 'disburse'], ['chief', 206, 'disburse'], ['chief', 210, 'approve-hr'], ['chief', 99999, 'disburse'],
  ]) await act(who, 'POST', id, what, body);
  for (const [who, method, id, body] of [
    ['mona', 'POST', 207, { month: 12, year: 2026 }], ['chief', 'POST', 207, {}], ['chief', 'POST', 207, { month: 13, year: 'x' }], ['chief', 'POST', 207, { month: 12, year: 2026 }], ['chief', 'POST', 207, { month: 12, year: 2026 }], ['chief', 'POST', 207, { month: 11, year: 2026 }], ['chief', 'POST', 207, { month: 1, year: 2027 }], ['chief', 'POST', 207, { month: 1, year: 2030 }], ['chief', 'DELETE', 207, { month: 2, year: 2027 }], ['chief', 'DELETE', 207, { month: 2, year: 2027 }], ['chief', 'DELETE', 207, { month: 12, year: 2026 }],
    ['chief', 'POST', 206, { month: 1, year: 2027 }], ['chief', 'POST', 201, { month: 12, year: 2026 }], ['chief', 'DELETE', 106, { month: 12, year: 2026 }], ['chief', 'POST', 106, { month: 12, year: 2026 }],
  ]) await act(who, method, id, 'postpone', body);
  for (const [who, body] of [['chief', {}], ['mona', { ids: [206] }], ['chief', { ids: [206, 203, 104, 204, 99999] }], ['chief', { ids: [206, 104] }]]) await step(t, who, 'POST', `${V}/bulk-approve`, body, { referer: V });
});

part('putoff', async (t) => {
  const act = (who, id, what, body) => step(t, who, 'POST', `${V}/${id}/${what}`, body, { referer: `${V}/${id}`, look: `${V}/${id}` });
  const last = (advance, month) => idOf('salary_advance_postponements', `salary_advance_request_id=${advance} and month=${month}`);
  for (const [who, id, body] of [
    ['watcher', 207, { month: 1, year: 2027 }], ['chief', 207, { month: 1, year: 2027 }], ['mona', 207, {}], ['mona', 207, { month: 13, year: 2019, reason: 'r'.repeat(501) }], ['mona', 207, { month: 1, year: 2030 }], ['mona', 201, { month: 1, year: 2027 }],
    ['mona', 207, { month: 1, year: 2027, reason: 'ظروف' }], ['mona', 207, { month: 1, year: 2027 }], ['mona', 207, { month: 2, year: 2027 }], ['mona', 99999, { month: 2, year: 2027 }],
  ]) await act(who, id, 'postpone-request', body);
  const [one, two] = [last(207, 1), last(207, 2)];
  for (const [who, id, what, body] of [
    ['mona', 207, `${one}/approve`], ['chief', 208, `${one}/approve`], ['chief', 207, '99999/approve'], ['chief', 207, `${two}/reject`, { rejection_reason: 'r'.repeat(501) }], ['chief', 207, `${two}/reject`, { rejection_reason: 'محتاجين السداد' }], ['chief', 207, `${two}/reject`, {}],
    ['chief', 207, `${one}/approve`], ['chief', 207, `${one}/approve`], ['chief', 207, `${one}/reject`],
  ]) await act(who, id, `postponements/${what}`, body);
  await act('mona', 207, 'postpone-request', { month: 2, year: 2027, reason: 'تاني' }); await act('chief', 207, `postponements/${two}/reject`, {});
  await act('chief', 207, 'postpone', { month: 2, year: 2027 }); await step(t, 'chief', 'DELETE', `${V}/207/postpone`, { month: 1, year: 2027 }, { referer: `${V}/207` });
  // Nobody answers their own, and repaying may start later than it is paid out.
  both("update salary_advance_requests set user_id = 121 where id = 209; insert into salary_advance_postponements (salary_advance_request_id,month,year,status) values (209,1,2027,'pending')"); await act('chief', 209, `postponements/${last(209, 1)}/approve`); await act('chief', 203, 'reject-hr', { rejection_reason: 'x' });
  for (const [who, body] of [['chief', {}], ['mona', { ids: [206] }], ['chief', { ids: [206, 202, 203, 204, 99999], rejection_reason: 'لا ميزانية' }], ['chief', { ids: [201] }]]) await step(t, who, 'POST', `${V}/bulk-reject`, body, { referer: V });
  const ask = { amount: 900, reason: 'ظرف', payment_method: 'cash', repayment_type: 'installments', installment_months: 3 };
  for (const more of [{ repayment_start: '2026-11' }, { repayment_start: 'x' }, { repayment_start: '2030-01' }, { repayment_start: '2027-03' }, { repayment_type: 'single', expected_repayment_date: '2027-05-01', repayment_start: '2027-03' }]) await step(t, 'mona', 'POST', V, { ...ask, ...more }, { referer: `${V}/create`, look: V });
  both("update salary_advance_requests set status='disbursed', remaining_balance=900, monthly_deduction=300, disbursement_date='2027-01-01' where repayment_start_date is not null");
  const later = idOf('salary_advance_requests', 'repayment_start_date is not null'); for (const who of ['mona', 'chief']) await view(t, who, `${V}/${later}`);
  for (const month of [1, 2, 3, 4]) await step(t, 'chief', 'POST', `${S}/calculate-preview`, { user_id: 123, year: 2027, month }, { referer: `${S}/create`, mode: 'json', look: S });
});
part('refusing', async (t) => {
  for (const [who, body] of [['chief', {}], ['lead', { ids: [208, 206] }], ['lead', { ids: [201, 210, 208], rejection_reason: 'لا' }], ['chief', { ids: [204, 208, 206, 201, 99999], rejection_reason: 'لا' }], ['mona', { ids: [204], rejection_reason: 'لا' }]]) await step(t, who, 'POST', `${A}/bulk-reject`, body, { referer: A });
});

part('asking', async (t) => {
  const pdf = ['a b.pdf', FILES.pdf, 'application/pdf']; const ask = { amount: 1000, reason: 'ظرف', payment_method: 'cash', repayment_type: 'installments', installment_months: 3 };
  const send = (who, path, body, file, look = V) => step(t, who, 'POST', path, body, { referer: `${V}/create`, look, files: { attachment: file } });
  for (const file of [['x.pdf', FILES.text, 'application/pdf'], ['big.png', Buffer.concat([FILES.png, Buffer.alloc(3_000_000)]), 'image/png'], pdf]) await send('mona', V, ask, file);
  for (const body of [{}, { ...ask, installment_months: null }, { ...ask, installment_months: 13, amount: 50001 }, { ...ask, repayment_type: 'single' }, { ...ask, repayment_type: 'single', expected_repayment_date: '2027-01-01' }, { ...ask, repayment_type: 'single', installment_months: 4, expected_repayment_date: '2027-03-01' },
    { ...ask, repayment_type: 'x', payment_method: 'x', bank_account_id: 'x', amount: 'x' }, { ...ask, payment_method: 'bank_transfer' }, { ...ask, payment_method: 'instapay', bank_account_id: 201 }]) await step(t, 'mona', 'POST', V, body, { referer: `${V}/create`, look: V });
  await step(t, 'worker', 'POST', V, ask, { referer: V });
  const id = idOf('salary_advance_requests', 'id = (select max(id) from salary_advance_requests)'); const at = `${V}/${id}`; const look = { referer: at, look: at };
  for (const who of ['mona', 'chief', 'watcher']) await view(t, who, `${at}/edit`);
  await send('mona', at, { ...ask, _method: 'PUT' }, ['صورة.png', FILES.png, 'image/png'], at); await send('chief', at, { ...ask, _method: 'PUT' }, pdf, at);
  for (const body of [{}, { ...ask, amount: 700, installment_months: 6 }, { amount: 55.5, reason: 'x', repayment_type: 'single', expected_repayment_date: '2027-05-01' }, { amount: 55.5, reason: 'x', repayment_type: 'single', expected_repayment_date: '2027-05-01', payment_method: null }]) await step(t, 'mona', 'PUT', at, body, look);
  await step(t, 'mona', 'PATCH', at, ask, look);
  for (const row of [101, 201, 203, 205, 99999]) { await view(t, 'mona', `${V}/${row}/edit`); await step(t, 'mona', 'PUT', `${V}/${row}`, ask, { referer: V }); await step(t, 'mona', 'DELETE', `${V}/${row}`, undefined, { referer: V }); }
  await step(t, 'chief', 'DELETE', at, undefined, { referer: V });
  both(`with e as (insert into journal_entries (entry_number,entry_date,description,status,total_debit,total_credit,reference_type,reference_id,created_by,tenant_id,created_at,updated_at) select 'JE-T','2027-01-01','x','posted',1,1,'salary_advance_request',${id},121,1,now(),now() returning id) insert into journal_entry_lines (journal_entry_id,account_id,debit_amount,credit_amount,line_order,created_at,updated_at) select e.id,a.id,x.d,x.c,x.n,now(),now() from e, (select min(id) id from chart_of_accounts where tenant_id = 1) a, (values (1,0,1),(0,1,2)) x(d,c,n)`);
  await step(t, 'mona', 'DELETE', at, undefined, { referer: V }); both("delete from journal_entries where entry_number='JE-T'"); await step(t, 'mona', 'DELETE', at, undefined, { referer: V });
});

sameRows({
  salaries: 'select user_id,year,month,base_salary,bonuses,deductions,overtime,net_salary,status,payment_method,payment_date,bank_account_id,fiscal_period_id,notes,breakdown::jsonb,employer_insurance,processed_by,tenant_id from salaries order by 1,2,3',
  adjustments: "select id,user_id,type,amount,month,year,reason,status,group_id is null,original_month,original_year,created_by,approved_by,approved_at is null,rejection_reason,manager_approved_by,manager_approved_at is null,tenant_id from salary_adjustment_requests order by id",
  advances: `select id,user_id,amount,status,monthly_deduction,disbursement_date,remaining_balance,payment_method,bank_account_id,hr_reviewed_by,hr_reviewed_at is null,hr_notes,admin_reviewed_by,admin_reviewed_at is null,admin_notes,rejection_reason,reason,repayment_type,installment_months,expected_repayment_date,repayment_start_date,regexp_replace(attachment,'[A-Za-z0-9]{40}','R'),deleted_at is null from salary_advance_requests order by id`,
  postponements: 'select salary_advance_request_id,month,year,created_by,status,reason,rejection_reason,decided_by,decided_at is null from salary_advance_postponements order by 1,3,2', answers: 'select approvable_type,approvable_id,approval_level,action,approved_by,notes,rejection_reason from request_approvals order by 2,3',
  entries: "select e.entry_number,e.entry_date,e.description,e.narration,e.status,e.total_debit,e.total_credit,e.created_by,e.posted_by,e.reference_type,e.reference_id,e.entry_type,e.fiscal_period_id,e.branch_id,e.tenant_id,l.line_order,(select account_code from chart_of_accounts a where a.id=l.account_id),l.description,l.debit_amount,l.credit_amount,l.cost_center_id from journal_entries e join journal_entry_lines l on l.journal_entry_id=e.id order by e.id,l.line_order,l.id",
  accounts: 'select account_code,account_name,account_type,system_key,tenant_id,current_balance from chart_of_accounts order by 1', banks: 'select id,balance from bank_accounts order by id', vouchers: 'select type,number,source_type,source_id,tenant_id from vouchers order by 1,2',
  audit: "select model_type,model_id,action,user_id,description,old_values::jsonb,new_values::jsonb,count(*) from audit_logs where action not in ('login','logout') and model_type<>'web_request' and description is distinct from 'تغيير في المبالغ' group by 1,2,3,4,5,6,7", notifications: NOTIFICATIONS,
});

part('better', async (t) => {
  const [, chief] = people.chief ?? []; const [, monitor] = people.super ?? [];
  await t.test('another company sees and changes none of it', async () => {
    both("update users set role='admin', status='active' where name='other'");
    const [, other] = await signIn('other');
    const send = async (method, path, body, status = 404) => { const answer = await other.send(method, path, { body }); assert.equal(answer.status, status, `${method} ${path} ${JSON.stringify(answer.body)?.slice(0, 200)}`); return answer; };
    for (const path of [`${S}/5`, `${S}/5/edit`, `${V}/201`]) await send('GET', path);
    for (const [method, path] of [['PUT', `${S}/5`], ['DELETE', `${S}/5`], ...[`${S}/5/approve`, `${S}/202/mark-as-paid`, `${S}/5/cancel`, `${A}/204/approve`, `${A}/204/reject`, `${A}/201/manager-approve`, `${A}/207/postpone`, `${V}/201/approve-hr`, `${V}/202/reject-admin`, `${V}/204/disburse`, `${V}/207/postpone`].map((path) => ['POST', path])]) await send(method, path, { reason: 'x', month: 1, year: 2027 });
    const props = async (path) => (await send('GET', path, undefined, 200)).body.props;
    assert.equal((await props(S)).stats.total, 0); assert.equal((await props(`${S}/inventory?month=12&year=2026`)).totals.total_employees, 0); assert.equal((await props(A)).requests.total, 0); assert.equal((await props(V)).stats.total.count, 0);
    const wrong = await other.send('POST', `${S}/calculate-preview`, { mode: 'json', body: { user_id: 123, year: 2026, month: 12 } }); assert.deepEqual(Object.keys(wrong.body.errors), ['user_id']);
  });
  await t.test('Laravel answers 500 for these; an emptied amount counts as nothing', async () => {
    const send = async (method, path, body, status) => assert.equal((await chief.send(method, path, { mode: 'json', body })).status, status, path);
    await send('POST', `${S}/calculate-preview`, { user_id: 'x', year: 2026, month: 12 }, 422); await send('GET', `${S}?month=x`, undefined, 200); await send('PUT', `${S}/5`, { base_salary: 6000, bonuses: null }, 302);
    await send('POST', `${S}/generate`, { year: 2019, month: 0 }, 422);
    // Laravel answers this one too, but as a failure of the calculation.
    await people.branchboss[1].send('POST', `${S}/bulk-calculate`, { body: { year: 2026, month: 8, user_ids: [112] } }); assert.equal(sql(NEST_DB, 'select count(*) from salaries where user_id=112 and month=8'), '0');
    assert.equal(sql(NEST_DB, 'select bonuses, net_salary from salaries where id=5'), '0.00|5960.00');
  });
  await t.test('paying, handing over and generating twice at once happen once', async () => {
    const send = (...path) => Promise.all([chief, monitor, chief, monitor].map((who) => who.send('POST', path[0], { mode: 'json', body: path[1] })));
    await send(`${S}/202/mark-as-paid`, { payment_method: 'cash' }); await send(`${V}/204/disburse`, {}); await send(`${S}/generate`, { year: 2027, month: 3 });
    assert.equal(sql(NEST_DB, "select (select count(*) from journal_entries where reference_type='salary' and reference_id=202),(select count(*) from journal_entries where reference_type='salary_advance_request' and reference_id=204),(select remaining_balance from salary_advance_requests where id=207),(select max(n) from (select count(*) n from salaries where year=2027 and month=3 group by user_id) x)"), '1|1|700.00|1');
  });
  await t.test('nothing is paid when its entry cannot be written', async () => {
    both("update chart_of_accounts set is_active=false, account_code='9100' where account_code='5100'");
    await chief.send('POST', `${S}/203/mark-as-paid`, { body: { payment_method: 'cash' } });
    assert.equal(sql(NEST_DB, "select status from salaries where id=203"), 'approved');
  });
});
