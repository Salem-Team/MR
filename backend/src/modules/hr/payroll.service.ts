import { Inject, Injectable } from '@nestjs/common';
import type { payroll_schema as Schema, Prisma, salaries as Salary, salary_advance_requests as Advance, shifts as Shift, users as Employee } from '@prisma/client';
import { UsersService } from '../../auth/users.service';
import { context } from '../../common/context';
import { dayText, wallClockNow } from '../../common/dates';
import { text } from '../../common/fields';
import { float, round, short, sum, truthy } from '../../common/numbers';
import { ENV, Env } from '../../config/env';
import { ActivityService } from '../../common/activity.service';
import { TenantPrisma } from '../../prisma/databases';
import type { Tx } from './hr.service';

const day = 86_400_000;
const KEYS = ['late_deduction_type', 'late_deduction_value', 'late_grace_minutes', 'late_strict_mode', 'transport_allowance_default', 'misconduct_deduction_default', 'leave_deduction_daily_ratio', 'bonus_default'] as const;
/** From config/module_settings.php. */
const DEFAULTS: Record<string, unknown> = {
  'hr.salary_day_divisor': 30, 'hr.deduct_absence': false, 'hr.official_holidays': '', 'hr.weekend_days': ['fri', 'sat'],
  'hr.insurance_min_wage': 3200, 'hr.insurance_max_wage': 19300, 'hr.insurance_employee_rate': 11, 'hr.insurance_employer_rate': 18.75,
};
/** Worked out again from their source each time. Salaries edited before the form was fixed hold the label in place of the key. */
const COMPUTED = [
  'deduction_late', 'خصم تأخير', 'deduction_advance', 'خصم سلف', 'deduction_leave', 'خصم إجازة', 'deduction_misconduct', 'خصم سوء سلوك',
  'deduction_absence', 'خصم غياب', 'deduction_insurance', 'التأمينات (حصة الموظف)', 'deduction_adjustment', 'خصومات معتمدة',
];
export const PAID_BY_ATTENDANCE = ['daily', 'hourly'];
export const ADVANCE_KEYS = ['deduction_advance', 'خصم سلف'];

export interface Item { key?: string; label?: string; value?: unknown; type?: string; employer?: number }
/** What a salary keeps as separate lines, in the order Laravel writes them. `quiet` lines are left out when they are zero. */
const LINES = [
  ['transport_allowance', 'بدل نقل', 'income'], ['deduction_late', 'خصم تأخير', 'deduction'], ['deduction_advance', 'خصم سلف', 'deduction'], ['deduction_leave', 'خصم إجازة', 'deduction'], ['deduction_misconduct', 'خصم سوء سلوك', 'deduction'],
  ['deduction_absence', 'خصم غياب', 'deduction', 'quiet'], ['deduction_other', 'خصومات أخرى', 'deduction', 'quiet'], ['deduction_insurance', 'التأمينات (حصة الموظف)', 'deduction', 'quiet'],
  ['adjustment_addition', 'إضافات معتمدة', 'income', 'quiet'], ['deduction_adjustment', 'خصومات معتمدة', 'deduction', 'quiet'],
] as const;
/** The names of a salary's parts, for people to read. */
const LABELS = { base_salary: 'الراتب الأساسي', bonuses: 'المكافآت', overtime: 'ساعات إضافية' };
/** The salary form sends a line's name in place of its key. */
export const LINE_KEYS = new Map<string, string>([...Object.entries(LABELS).map(([key, label]) => [label, key] as const), ...LINES.map(([key, label]) => [label, key] as const)]);
/** Amounts typed on the salary form, which win over the saved and worked out ones. */
export interface Typed { base?: number | null; bonuses?: number | null; overtime?: number | null; misconduct?: number | null }
type Config = Record<(typeof KEYS)[number], unknown> & { incentive_items: { label?: unknown; amount?: unknown }[] };

export const linesOf = (breakdown: unknown): Item[] => (breakdown !== null && typeof breakdown === 'object' ? (Object.values(breakdown) as Item[]) : []);
/** `deductions` is the total of them all, lines included, so the two are never added up. */
export function netOf(salary: { base_salary: unknown; bonuses: unknown; overtime: unknown; deductions: unknown; breakdown: unknown }): number {
  const total = (income: boolean) => sum(linesOf(salary.breakdown).filter((i) => ((i.type ?? 'income') === 'income') === income).map((i) => i.value));
  return Math.max(0, round(float(salary.base_salary) + float(salary.bonuses) + float(salary.overtime) + total(true) - Math.max(float(salary.deductions), total(false))));
}
/** The employer's insurance share comes with the insurance line. A line typed by hand has none and changes nothing; without the line there is no share. */
export function employerShare(breakdown: unknown): number | undefined {
  const line = linesOf(breakdown).find((i) => i.key === 'deduction_insurance');
  return line ? (line.employer === undefined || line.employer === null ? undefined : float(line.employer)) : 0;
}
export const advanceIn = (breakdown: unknown) => sum(linesOf(breakdown).filter((i) => ADVANCE_KEYS.includes(i.key ?? '')).map((i) => i.value));
/** Months as one number, so that they can be compared and counted. */
export const monthIndex = (year: number, month: number) => year * 12 + month;

export function monthlyDeduction(advance: Pick<Advance, 'monthly_deduction' | 'repayment_type' | 'installment_months' | 'amount'>): number {
  if (advance.monthly_deduction !== null) return float(advance.monthly_deduction);
  const months = advance.installment_months ?? 0;
  return advance.repayment_type === 'installments' && months > 0 ? round(float(advance.amount) / months) : float(advance.amount);
}

/** The employee's own changes to the payroll template, without the empty ones. null when nothing is left. */
export function customPayroll(value: unknown): Partial<Config> | null {
  if (value === null || typeof value !== 'object') return null;
  const given = value as Record<string, unknown>;
  const kept: Record<string, unknown> = Object.fromEntries(KEYS.filter((key) => given[key] !== undefined && given[key] !== null && given[key] !== '').map((key) => [key, given[key]]));
  const incentives = (Array.isArray(given.incentive_items) ? given.incentive_items : [])
    .filter((row): row is Record<string, unknown> => row !== null && typeof row === 'object')
    .map((row) => ({ label: typeof row.label === 'string' || typeof row.label === 'number' ? String(row.label).trim() : '', amount: float(row.amount) }))
    .filter((row) => row.label !== '' && row.amount !== 0);
  if (incentives.length) kept.incentive_items = incentives;
  return Object.keys(kept).length ? (kept) : null;
}

const graceOf = (config: Config) => (truthy(config.late_strict_mode) ? 0 : Math.max(0, Math.trunc(float(config.late_grace_minutes))));

/** The month's pay worked out as PayrollCalculationService does, for reading only. */
/** The advances with an instalment in this month: it is not put off, and repaying was not asked to start later than both it and the month of paying out. */
export const dueIn = (year: number, month: number): Prisma.salary_advance_requestsWhereInput => {
  const end = new Date(Date.UTC(year, month, 0));
  return {
    OR: [{ repayment_start_date: null }, { repayment_start_date: { lte: end }, OR: [{ disbursement_date: null }, { disbursement_date: { lte: end } }] }],
    salary_advance_postponements: { none: { year, month, status: 'approved' } },
  };
};

@Injectable()
export class PayrollService {
  constructor(private readonly prisma: TenantPrisma, private readonly users: UsersService, private readonly activity: ActivityService, @Inject(ENV) private readonly env: Env) {}

  now = () => wallClockNow(this.env.timezone);

  /** Read from the table each time: these change what people are paid. */
  async settings() {
    const rows = await context().db.module_settings.findMany({ where: { key: { in: Object.keys(DEFAULTS) } }, select: { key: true, value: true } });
    const saved = new Map<string, unknown>(rows.map((r) => [r.key, r.value]));
    return (key: string) => (saved.has(key) ? saved.get(key) : DEFAULTS[key]);
  }

  async configFor(employee: Employee): Promise<Config> {
    const setting = await this.settings();
    const defaults: Config = {
      late_deduction_type: 'per_occurrence', late_deduction_value: 0, late_grace_minutes: 0, late_strict_mode: false, transport_allowance_default: 0, misconduct_deduction_default: 0,
      leave_deduction_daily_ratio: round(1 / Math.max(1, Math.trunc(float(setting('hr.salary_day_divisor')))), 4), bonus_default: 0, incentive_items: [],
    };
    const { payroll_schema: schemas } = this.prisma.db;
    const picked = employee.payroll_mode !== 'custom' && employee.payroll_schema_id ? await schemas.findFirst({ where: { id: employee.payroll_schema_id } }) : null;
    const schema: Schema | null = picked ?? (await schemas.findFirst({ where: { is_default: true }, orderBy: { id: 'asc' } })) ?? (await schemas.findFirst({ orderBy: { id: 'asc' } }));
    const custom = customPayroll(employee.payroll_custom_json) ?? {};
    const config: Config = {
      ...defaults, ...(schema ? Object.fromEntries(KEYS.map((key) => [key, schema[key]])) : {}), ...custom,
      incentive_items: [...(Array.isArray(schema?.incentive_items) ? (schema.incentive_items as Config['incentive_items']) : []), ...(custom.incentive_items ?? [])],
    };
    // By the hour, late minutes are unpaid already and must not be deducted again.
    return employee.pay_type === 'hourly' ? { ...config, late_deduction_value: 0 } : config;
  }

  /** The late deduction for one day, and the minutes it counts after the allowance. */
  late(config: Config, minutes: number) {
    const late = Math.max(0, minutes);
    const effective = Math.max(0, late - graceOf(config));
    const value = float(config.late_deduction_value);
    return { late, effective, amount: effective <= 0 ? 0 : round(config.late_deduction_type === 'per_minute' ? effective * value : value) };
  }

  lateRules = (config: Config) => ({
    strict_mode: truthy(config.late_strict_mode), grace_minutes: graceOf(config), late_deduction_type: String((config.late_deduction_type as string | null) ?? 'per_occurrence'), late_deduction_value: float(config.late_deduction_value),
  });

  /** `tx`: the transaction whose changes must already count. */
  async calculate(employee: Employee, year: number, month: number, typed: Typed = {}, tx: Tx = context().db) {
    const db = this.prisma.within(tx);
    const first = new Date(Date.UTC(year, month - 1, 1));
    const next = new Date(Date.UTC(year, month, 1));
    const mine = { user_id: employee.id };
    const inMonth = { ...mine, date: { gte: first, lt: next } };
    const [config, existing, requested, lateRows, adjustments, insurance] = await Promise.all([
      this.configFor(employee),
      db.salaries.findFirst({ where: { ...mine, year, month } }),
      this.requestedOvertime(tx, employee.id, year, month),
      db.attendances.findMany({ where: { ...inMonth, is_late: true }, select: { late_minutes: true } }),
      db.salary_adjustment_requests.findMany({ where: { ...mine, year, month, status: 'approved' }, select: { type: true, amount: true } }),
      this.insuranceShares(employee, new Date(next.getTime() - 1)),
    ]);
    const wage = PAID_BY_ATTENDANCE.includes(employee.pay_type) ? await this.attendanceWage(db, employee, first, next) : null;
    const base = typed.base ?? (wage ? wage.amount : float(existing ? existing.base_salary : employee.salary));
    // On a new salary, nothing typed means the template's own bonus.
    const bonuses = existing ? typed.bonuses ?? float(existing.bonuses) : typed.bonuses || float(config.bonus_default);
    // Once overtime is requested for a month, only what was approved counts.
    const extra = requested ?? typed.overtime ?? float(existing?.overtime);
    const ratio = float(config.leave_deduction_daily_ratio);
    const of = (type: string) => round(sum(adjustments.filter((a) => a.type === type).map((a) => a.amount)));

    const late = lateRows.map((row) => this.late(config, row.late_minutes)).filter((row) => row.effective > 0);
    const deductions = {
      deduction_late: round((config.late_deduction_type === 'per_minute' ? sum(late.map((row) => row.effective)) : late.length) * Math.max(0, float(config.late_deduction_value))),
      deduction_advance: await this.advances(tx, employee.id, year, month),
      // Whoever is paid by attendance earns nothing for a missed day, so nothing is deducted for it.
      deduction_leave: wage ? 0 : await this.unpaidLeave(db, employee.id, first, next, base * ratio),
      deduction_misconduct: typed.misconduct ?? float(config.misconduct_deduction_default),
      deduction_absence: wage ? 0 : round((await this.absentDays(db, employee, first, next)) * base * ratio),
      deduction_other: existing ? this.manualDeductions(existing) : 0,
      deduction_adjustment: of('deduction'),
    };
    const transport = float(config.transport_allowance_default);
    const addition = of('addition');
    const income = base + bonuses + transport + extra + round(sum(config.incentive_items.map((i) => i.amount))) + addition;
    const before = sum(Object.values(deductions));
    // The employee's insurance share never exceeds what is left, or the salary entry would not balance.
    const share = round(Math.min(insurance.employee, Math.max(0, income - before)));
    const figures = {
      base_salary: base, pay_basis: wage?.label ?? null, bonuses, transport_allowance: transport, overtime: extra, ...deductions, deduction_insurance: share, adjustment_addition: addition,
      total_income: income, total_deductions: before + share, net_salary: Math.max(0, income - before - share),
    };
    const breakdown: Item[] = LINES.filter(([key, , , quiet]) => !quiet || figures[key] !== 0 || (key === 'deduction_insurance' && insurance.employer > 0))
      .map(([key, label, type]) => ({ key, label, value: figures[key], type, ...(key === 'deduction_insurance' ? { employer: insurance.employer } : {}) }));
    const incentives = config.incentive_items.map((i) => ({ key: 'incentive_custom', label: text(i.label).trim(), value: float(i.amount), type: 'income' })).filter((i) => i.label !== '' && i.value !== 0);
    return { figures, breakdown: [...breakdown, ...incentives] as Item[] };
  }

  /** The same figures by name with their totals, as the salary form shows them. Laravel leaves the incentives out of this list. */
  details({ figures }: Pick<Awaited<ReturnType<PayrollService['calculate']>>, 'figures'>) {
    const [transport, ...others] = LINES;
    const parts = [['base_salary', LABELS.base_salary, 'income'], ['bonuses', LABELS.bonuses, 'income'], transport, ['overtime', LABELS.overtime, 'income'], ...others] as const;
    const shown = parts.filter(([key, , , quiet]) => !quiet || figures[key] !== 0);
    const total = (kind: string) => sum(shown.filter(([, , type]) => type === kind).map(([key]) => figures[key]));
    return { ...Object.fromEntries(shown.map(([key, label, type]) => [key, { label, value: figures[key], type }])), _totals: { total_income: total('income'), total_deductions: total('deduction'), net_salary: figures.net_salary } };
  }

  /** The month's approved overtime, or null when none was requested. */
  async requestedOvertime(tx: Tx, userId: bigint, year: number, month: number) {
    const rows = await this.prisma.within(tx).overtime_requests.findMany({ where: { user_id: userId, year, month }, select: { status: true, amount: true } });
    return rows.length ? round(sum(rows.filter((r) => r.status === 'approved').map((r) => r.amount))) : null;
  }
  /** What the days worked come to, for whoever is paid by them. */
  wageOf = (employee: Employee, year: number, month: number) => (PAID_BY_ATTENDANCE.includes(employee.pay_type) ? this.attendanceWage(this.prisma.within(context().db), employee, new Date(Date.UTC(year, month - 1, 1)), new Date(Date.UTC(year, month, 1))) : Promise.resolve(null));

  preview = async (employee: Employee, year: number, month: number) => (await this.calculate(employee, year, month)).figures;

  /** The columns of a salary that hold what was worked out. */
  columns({ figures, breakdown }: Awaited<ReturnType<PayrollService['calculate']>>) {
    const columns = { base_salary: figures.base_salary, bonuses: figures.bonuses, overtime: figures.overtime, deductions: figures.total_deductions, breakdown: breakdown as unknown as Prisma.InputJsonArray };
    return { ...columns, employer_insurance: employerShare(breakdown) ?? 0, net_salary: netOf(columns) };
  }

  /** The month's salary, held until the transaction ends. */
  async locked(tx: Tx, userId: bigint, year: number, month: number): Promise<Salary | null> {
    await tx.$queryRaw`select id from salaries where user_id = ${userId} and year = ${year} and month = ${month} for update`;
    return this.prisma.within(tx).salaries.findFirst({ where: { user_id: userId, year, month } });
  }

  /** Works a waiting salary out again after something it counts has changed. Approved and paid ones stay as they are. */
  async refresh(tx: Tx, salary: Salary | null, reason: string | null = null) {
    if (salary?.status !== 'pending') return;
    const employee = await this.prisma.within(tx).users.findFirst({ where: { id: salary.user_id } });
    if (!employee) return;
    // The saved misconduct deduction may have been typed by hand, so the template's does not replace it.
    const misconduct = linesOf(salary.breakdown).find((i) => i.key === 'deduction_misconduct')?.value;
    const saved = await tx.salaries.update({ where: { id: salary.id }, data: { ...this.columns(await this.calculate(employee, salary.year, salary.month, { misconduct: misconduct === undefined || misconduct === null ? null : float(misconduct) }, tx)), updated_at: this.now() } });
    if (reason !== null) await this.activity.audit({ type: 'App\\Models\\Salary', id: salary.id, action: 'updated', before: { net_salary: float(salary.net_salary) }, after: { net_salary: float(saved.net_salary) }, description: reason });
  }

  /** Days or hours worked times the rate. HR's half day counts as half. */
  private async attendanceWage(db: Tx, employee: Employee, first: Date, next: Date) {
    const rows = await db.attendances.findMany({
      where: { user_id: employee.id, date: { gte: first, lt: next }, OR: [{ check_in: { not: null } }, { status: { in: ['present', 'late', 'half_day'] } }] }, select: { date: true, status: true, check_out: true, total_hours: true },
    });
    const rate = float(employee.salary);
    if (employee.pay_type === 'daily') {
      const days = sum(rows.map((row) => (row.status === 'half_day' ? 0.5 : 1)));
      return { amount: round(days * rate), label: `${short(days)} يوم × ${short(rate)} ج.م` };
    }
    const hours = sum(rows.map((row) => row.total_hours)) / 60; // the column holds minutes
    const today = dayText(this.now());
    const open = rows.filter((row) => !row.check_out && dayText(row.date) < today).length;
    return { amount: round(hours * rate), label: `${short(hours)} ساعة × ${short(rate)} ج.م${open ? ` (لم يُحسب ${open} يوم بلا انصراف)` : ''}` };
  }

  /** What HR typed by hand on a saved salary. */
  private manualDeductions(salary: { breakdown: unknown; deductions: unknown }) {
    const rows = linesOf(salary.breakdown).filter((i) => i.type === 'deduction');
    return round(Math.max(0, float(salary.deductions) - sum(rows.map((i) => i.value))) + sum(rows.filter((i) => !COMPUTED.includes(i.key ?? '')).map((i) => i.value)));
  }

  async insuranceShares(employee: Employee, monthEnd: Date) {
    const started = (from: Date | null) => !from || from <= monthEnd;
    const shares = { social_employee: 0, social_employer: 0, medical_employee: 0, medical_employer: 0 };
    if (employee.social_insured && started(employee.social_insurance_start_date)) {
      const setting = await this.settings();
      const wage = float(employee.social_insurable_wage);
      shares.social_employee = round((wage * float(setting('hr.insurance_employee_rate'))) / 100);
      shares.social_employer = round((wage * float(setting('hr.insurance_employer_rate'))) / 100);
    }
    const plan = employee.medical_insured && employee.medical_plan_id && started(employee.medical_insurance_start_date) ? await this.prisma.db.medical_insurance_plans.findFirst({ where: { id: employee.medical_plan_id } }) : null;
    if (plan) {
      shares.medical_employee = round(float(plan.employee_share));
      shares.medical_employer = round(Math.max(0, float(plan.monthly_cost) - float(plan.employee_share)));
    }
    return { ...shares, employee: round(shares.social_employee + shares.medical_employee), employer: round(shares.social_employer + shares.medical_employer) };
  }

  /** Paid-out advances whose instalment was not postponed this month. Laravel leaves their company column empty, so the employee is the only filter. */
  private async advances(tx: Tx, userId: bigint, year: number, month: number) {
    const rows = await tx.salary_advance_requests.findMany({
      where: { user_id: userId, deleted_at: null, status: 'disbursed', remaining_balance: { gt: 0 }, ...dueIn(year, month) },
    });
    return round(sum(rows.map((row) => Math.min(monthlyDeduction(row), float(row.remaining_balance)))));
  }

  private async unpaidLeave(db: Tx, userId: bigint, first: Date, next: Date, dailyRate: number) {
    const rows = await db.leaves.findMany({ where: { user_id: userId, status: 'approved', is_paid: false, start_date: { lt: next }, end_date: { gte: first } }, select: { start_date: true, end_date: true } });
    // Laravel counts a leave that runs past the month up to its last moment, one day too many. Salaries are still made there, so the preview must show the same amount.
    const end = next.getTime() - 0.001;
    return round(sum(rows.map((row) => (Math.min(row.end_date.getTime(), end) - Math.max(row.start_date.getTime(), first.getTime())) / day + 1)) * dailyRate);
  }

  /** Whether a day is one of work: by the shift's own days, else by the weekend of the settings. Never an official holiday. */
  async workingDays() {
    const setting = await this.settings();
    const holidays = String(setting('hr.official_holidays') as string | null ?? '').split(/\s+/);
    const weekend = [setting('hr.weekend_days')].flat() as string[];
    const name = (date: Date, weekday: 'long' | 'short') => date.toLocaleDateString('en-US', { weekday, timeZone: 'UTC' }).toLowerCase();
    return (date: Date, shift?: Pick<Shift, 'is_active' | 'working_days'> | null) => {
      const days = shift?.is_active ? (shift.working_days as string[] | null) : null;
      return (days?.length ? days.includes(name(date, 'long')) : !weekend.includes(name(date, 'short'))) && !holidays.includes(dayText(date));
    };
  }

  /** Past working days with neither attendance nor an approved leave. Off unless the HR settings turn it on. */
  private async absentDays(db: Tx, employee: Employee, first: Date, next: Date) {
    const setting = await this.settings();
    if (!truthy(setting('hr.deduct_absence')) || !(await this.users.find(employee.id))?.user.can('hr.attendance.checkin')) return 0;
    const from = employee.joining_date && employee.joining_date > first ? employee.joining_date : first;
    const today = new Date(dayText(this.now()));
    const until = next < today ? next : today; // not counted itself
    const [attended, leaves, assigned] = await Promise.all([
      db.attendances.findMany({ where: { user_id: employee.id, date: { gte: first, lt: next }, OR: [{ check_in: { not: null } }, { status: { in: ['present', 'late', 'half_day', 'on_leave', 'sick_leave', 'casual_leave'] } }] }, select: { date: true } }),
      db.leaves.findMany({ where: { user_id: employee.id, status: 'approved', start_date: { lt: until }, end_date: { gte: from } }, select: { start_date: true, end_date: true } }),
      context().db.employee_shifts.findMany({ where: { user_id: employee.id, is_active: true }, orderBy: [{ effective_from: 'desc' }, { id: 'desc' }] }),
    ]);
    const shifts = new Map((await db.shifts.findMany({ where: { id: { in: assigned.map((a) => a.shift_id) } } })).map((s) => [s.id, s]));
    const present = new Set(attended.map((row) => dayText(row.date)));
    const works = await this.workingDays();

    let absent = 0;
    for (let date = from; date < until; date = new Date(date.getTime() + day)) {
      const assignment = assigned.find((a) => a.effective_from <= date && (!a.effective_to || a.effective_to >= date) && shifts.has(a.shift_id));
      const shift = assignment && shifts.get(assignment.shift_id);
      if (works(date, shift) && !present.has(dayText(date)) && !leaves.some((l) => l.start_date <= date && l.end_date >= date)) absent++;
    }
    return absent;
  }
}
