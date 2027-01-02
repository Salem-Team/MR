import 'reflect-metadata';
import { instalments, splitCost } from '../src/modules/hr/salary-books.service';
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { covers, dayFigures, distance } from '../src/modules/hr/attendance.service';
import { amount, dayBefore, filled, nullable, parseDay, required, string, wrongFields } from '../src/common/fields';
import { float, round, short, truthy } from '../src/common/numbers';
import { isScreen } from '../src/legacy/gateway';
import { keepBlocked } from '../src/modules/hr/employee-form';
import { customPayroll, monthIndex, monthlyDeduction } from '../src/modules/hr/payroll.service';
import { performanceScore } from '../src/modules/hr/performance';
import { salaryTotals, schedule } from '../src/modules/hr/statement.controller';
import { placeOf } from '../src/modules/hr/work-sites.controller';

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

test('saving an employee keeps what was blocked for them', () => {
  assert.deepEqual(keepBlocked(['a', '!b'], ['a']), ['a', '!b']);
  assert.deepEqual(keepBlocked(['a', '!b'], ['a', 'b']), ['a', 'b'], 'picked anew: the block is lifted');
  assert.deepEqual(keepBlocked(['b', '!b'], ['b']), ['b', '!b'], 'shown as given all along: still blocked');
  assert.deepEqual(keepBlocked(null, ['a']), ['a']);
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
  for (const [method, path] of [['GET', '/branches'], ['PATCH', '/hr/departments/5'], ['POST', '/hr/employees/5/terminate'], ['GET', '/hr/employees/5/statement'], ['GET', '/hr/employees/create'], ['GET', '/hr/employees/export'], ['POST', '/hr/employees/import'], ['GET', '/branches/export'], ['POST', '/hr/employees/5/documents']] as const) assert.ok(isScreen(method, path), path);
  for (const [method, path] of [['GET', '/hr/employees/5/terminate'], ['POST', '/hr/employees/export']] as const) assert.ok(!isScreen(method, path), path);
});

const at = (text: string) => new Date(`1970-01-01T${text}Z`);
const shift = (from: string, to: string, minutes: number) => ({ start_time: at(from), end_time: at(to), duration_minutes: minutes });

test('attendance figures', () => {
  const day = shift('08:30:00', '16:30:00', 480);
  const figures = (from: string | null, to: string | null, on: Parameters<typeof dayFigures>[1] = day, grace = 0, worked?: number) => Object.values(dayFigures({ check_in: from ? at(from) : null, check_out: to ? at(to) : null }, on, grace, worked));
  assert.deepEqual(figures('08:30:00', '16:30:00'), [480, 0, false, 0, false, 0]);
  assert.deepEqual(figures('09:00:00', '18:30:59'), [570, 90, true, 30, false, 0]);
  assert.deepEqual(figures('08:40:00', '15:00:00', day, 10), [380, 0, false, 0, true, 90]);
  // Past the allowance the whole delay counts, not only what is over it.
  assert.deepEqual(figures('08:41:00', null, day, 10), [0, 0, true, 11, false, 0]);
  assert.deepEqual(figures('09:00:00', '18:00:00', null), [540, 0, false, 0, false, 0]);
  assert.deepEqual(figures('08:00:00', '17:00:00', day, 0, 500), [500, 20, false, 0, false, 0]);
  // A night shift ends the next day, so 23:30 is early.
  assert.deepEqual(figures('20:00:00', '23:30:00', shift('20:00:00', '04:00:00', 480)), [210, 0, false, 0, true, 270]);
});

test('a place inside a work site', () => {
  const site = { lat: 30.1, lng: 31.3, radius: 150 };
  assert.ok(Math.abs(distance(site, 30.101, 31.3) - 111.19) < 0.1);
  assert.equal(distance(site, 30.1, 31.3), 0);
  assert.ok(covers(site, 30.101, 31.3, 0));
  // 189 m away: a phone's stated accuracy adds 50 m at most.
  assert.ok(!covers(site, 30.1017, 31.3, 30)); assert.ok(covers(site, 30.1017, 31.3, 900)); assert.ok(!covers(site, 30.102, 31.3, 900));
});

test('a salary is shared between projects to the last piastre', () => {
  const worked = [{ day: '2026-12-01', center: 1n, hours: 3 }, { day: '2026-12-01', center: 2n, hours: 6 }, { day: '2026-12-02', center: 1n, hours: 4 }];
  const share = (...args: Parameters<typeof splitCost>) => [...splitCost(...args)];
  assert.deepEqual(share(100, null, [], new Map(), false, 0), [[null, 100]]);
  assert.deepEqual(share(100, 9n, worked, new Map(), false, 0), [[1n, 53.85], [2n, 46.15]]);
  // By days: a day counts once, and days at work outside projects go to the person's own center.
  assert.deepEqual(share(100, 9n, worked, new Map([['2026-12-01', 9], ['2026-12-03', 8]]), true, 0), [[1n, 44.44], [2n, 22.22], [9n, 33.34]]);
  assert.deepEqual(share(2600, 9n, worked, new Map(), false, 26), [[1n, 700], [2n, 600], [9n, 1300]]);
});

test('instalments move a month on when one is postponed', () => {
  const advance = { disbursement_date: new Date('2026-11-05'), repayment_start_date: null as Date | null, remaining_balance: 700 as never, monthly_deduction: 300 as never, repayment_type: 'installments', installment_months: 4, amount: 1000 as never };
  const salaries = [{ year: 2026, month: 11, status: 'paid', breakdown: [{ key: 'deduction_advance', value: 300, type: 'deduction' }] }];
  assert.deepEqual(instalments(advance, [{ year: 2027, month: 1 }], salaries, new Date('2026-12-31')).map((r) => [r.month, r.amount, r.status]), [[11, 300, 'paid'], [12, 300, 'due'], [1, 0, 'postponed'], [2, 300, 'due'], [3, 100, 'due']]);
  // Asked to start in February, whatever month it was paid out in.
  assert.deepEqual(instalments({ ...advance, repayment_start_date: new Date('2027-02-01') }, [], [], new Date('2026-12-31')).map((r) => [r.month, r.amount]), [[2, 300], [3, 300], [4, 100]]);
});

test('a maps link gives the place it points to, and only Google is asked about a short one', async () => {
  const never = (() => { throw new Error('asked'); }) as unknown as typeof fetch;
  const to = (location: string) => (() => Promise.resolve(new Response(null, { status: 302, headers: { location } }))) as unknown as typeof fetch;
  const cairo = { lat: 30.0444, lng: 31.2357 };
  for (const link of ['30.0444, 31.2357', '30.0444، 31.2357', 'https://www.google.com/maps/@30.0444,31.2357,15z', 'https://maps.google.com/?q=30.0444,31.2357', 'https://www.google.com/maps/place/X/@1,2,3z/data=!3d30.0444!4d31.2357', 'https://www.google.com/maps/search/30.0444,+31.2357']) assert.deepEqual(await placeOf(link, never), cairo, link);
  assert.deepEqual(await placeOf('https://maps.app.goo.gl/abc?g_st=1', to('https://www.google.com/maps/search/30.0444,+31.2357')), cairo);
  // Another host, another scheme or a name put before the host is never asked.
  for (const link of ['http://maps.app.goo.gl/abc', 'https://evil.test/maps.app.goo.gl', 'https://maps.app.goo.gl@10.0.0.1/x', 'https://maps.app.goo.gl.evil.test/x', 'https://goo.gl/other']) assert.equal(await placeOf(link, never), null, link);
  assert.equal(await placeOf('https://maps.app.goo.gl/abc', to('http://127.0.0.1/')), null);
});
