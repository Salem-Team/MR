import 'reflect-metadata';
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { amount, dayBefore, filled, nullable, parseDay, required, string, wrongFields } from '../src/common/fields';
import { float, round, short, truthy } from '../src/common/numbers';
import { isScreen } from '../src/legacy/gateway';
import { customPayroll, monthIndex, monthlyDeduction } from '../src/modules/hr/payroll.service';
import { performanceScore } from '../src/modules/hr/performance';
import { salaryTotals, schedule } from '../src/modules/hr/statement.controller';

const now = new Date('2026-12-31T10:00:00Z');
const day = (text: string) => new Date(`${text}T00:00:00Z`);
type Advance = Parameters<typeof schedule>[0];
const advance = (values: object) => ({ status: 'disbursed', disbursement_date: day('2026-10-05'), remaining_balance: 700, monthly_deduction: null, repayment_type: 'installments', installment_months: 3, amount: 1000, ...values }) as unknown as Advance;
const short_ = (rows: ReturnType<typeof schedule>) => rows.map((r) => `${r.month}/${r.year} ${r.status} ${r.amount}`);

test('money rounds as in PHP', () => {
  assert.deepEqual([1.005, 2.675, -1.005, 1.255, 0, 1e-9].map((n) => round(n)), [1.01, 2.68, -1.01, 1.26, 0, 0]);
  assert.equal(round(1 / 30, 4), 0.0333); assert.equal(round(71.5, 0), 72);
  assert.deepEqual(['12.5x', null, true, 'x', '0.00'].map(float), [12.5, 0, 1, 0, 0]);
  assert.deepEqual(['0', '0.00', '', [], 'false'].map(truthy), [false, true, false, false, true]);
  assert.deepEqual([1234.5, 10, 0.25, 100].map(short), ['1,234.5', '10', '0.25', '100']);
});

test('advance instalments', () => {
  assert.equal(monthlyDeduction(advance({})), 333.33);
  // Paid out in October: that month was deducted, November had no salary, so the rest starts now and crosses the year.
  const salaries = [{ year: 2026, month: 10, status: 'paid', breakdown: [{ key: 'deduction_advance', value: 300 }] }];
  assert.deepEqual(short_(schedule(advance({}), [], salaries, now)), ['10/2026 paid 300', '12/2026 due 333.33', '1/2027 due 333.33', '2/2027 due 33.34']);
  assert.deepEqual(short_(schedule(advance({ remaining_balance: 300 }), [monthIndex(2026, 12)], [], now)), ['12/2026 postponed 0', '1/2027 due 300']);
  assert.deepEqual(schedule(advance({ status: 'rejected' }), [], [], now), []);
  assert.deepEqual(schedule(advance({ monthly_deduction: '0.001', remaining_balance: 5 }), [], [], now), [], 'less than a piastre a month must end');
});

test('salary totals count a repeated line once', () => {
  const breakdown = [{ key: 'x', value: 50, type: 'deduction' }, { key: 'x', value: 70, type: 'deduction' }, { key: 'b', value: 30, type: 'income' }];
  assert.deepEqual(salaryTotals({ base_salary: '1000.00', bonuses: 10, overtime: 0, deductions: '100.00', breakdown }), { income: 1040, deductions: 100 });
});

test('payroll changes keep only what was filled in', () => {
  assert.equal(customPayroll({ bonus_default: '', incentive_items: [{ label: '', amount: 5 }] }), null);
  assert.deepEqual(customPayroll({ bonus_default: '0', x: 1, incentive_items: [{ label: ' a ', amount: '5' }] }), { bonus_default: '0', incentive_items: [{ label: 'a', amount: 5 }] });
  assert.equal(performanceScore(100, 0, 9, 0), 100); assert.equal(performanceScore(50, 20, 1, 20), 20);
});

test('form fields', async () => {
  const rules = { name: required(string(3)), salary: nullable(amount(0, 10)), pay_type: filled(string()) };
  assert.deepEqual(await wrongFields({ name: 'abc', salary: null }, rules), {});
  assert.deepEqual(Object.keys(await wrongFields({ salary: '1e3', pay_type: null }, rules)), ['name', 'salary', 'pay_type']);
  for (const text of ['2026-02-30', '30/1/2026', 'tomorrow', 5, null]) assert.equal(parseDay(text), null);
  for (const text of ['2026-1-5', '2026/01/05', '2026-01-05T22:00:00.000Z']) assert.equal(parseDay(text)?.toISOString().slice(0, 10), '2026-01-05');
  assert.equal(await dayBefore(now)('2026-12-30', 'x'), null); assert.ok(await dayBefore(now)('2026-12-31', 'x'));
});

test('which HR addresses are answered here', () => {
  for (const [method, path] of [['GET', '/branches'], ['PATCH', '/hr/departments/5'], ['POST', '/hr/employees/5/terminate'], ['GET', '/hr/employees/5/statement'], ['GET', '/hr/employees/create']] as const) assert.ok(isScreen(method, path), path);
  for (const [method, path] of [['GET', '/hr/employees/export'], ['POST', '/hr/employees/import'], ['GET', '/branches/export'], ['POST', '/hr/employees/5/documents'], ['GET', '/hr/employees/5/terminate']] as const) assert.ok(!isScreen(method, path), path);
});
