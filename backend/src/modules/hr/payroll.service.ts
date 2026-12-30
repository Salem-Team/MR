import { Inject, Injectable } from '@nestjs/common';
import type { payroll_schema as Schema, salary_advance_requests as Advance, users as Employee } from '@prisma/client';
import { UsersService } from '../../auth/users.service';
import { context } from '../../common/context';
import { dayText, wallClockNow } from '../../common/dates';
import { float, round, short, sum, truthy } from '../../common/numbers';
import { ENV, Env } from '../../config/env';
import { TenantPrisma } from '../../prisma/databases';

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
const ADVANCE_KEYS = ['deduction_advance', 'خصم سلف'];

export interface Item { key?: string; label?: string; value?: unknown; type?: string }
type Config = Record<(typeof KEYS)[number], unknown> & { incentive_items: { label?: unknown; amount?: unknown }[] };

export const items = (breakdown: unknown): Item[] => (breakdown !== null && typeof breakdown === 'object' ? (Object.values(breakdown) as Item[]) : []);
export const advanceIn = (breakdown: unknown) => sum(items(breakdown).filter((i) => ADVANCE_KEYS.includes(i.key ?? '')).map((i) => i.value));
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
@Injectable()
export class PayrollService {
  constructor(private readonly prisma: TenantPrisma, private readonly users: UsersService, @Inject(ENV) private readonly env: Env) {}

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

  async preview(employee: Employee, year: number, month: number) {
    const { db } = this.prisma;
    const first = new Date(Date.UTC(year, month - 1, 1));
    const next = new Date(Date.UTC(year, month, 1));
    const mine = { user_id: employee.id };
    const inMonth = { ...mine, date: { gte: first, lt: next } };
    const [config, existing, overtime, lateRows, adjustments, insurance] = await Promise.all([
      this.configFor(employee),
      db.salaries.findFirst({ where: { ...mine, year, month } }),
      db.overtime_requests.findMany({ where: { ...mine, year, month }, select: { status: true, amount: true } }),
      db.attendances.findMany({ where: { ...inMonth, is_late: true }, select: { late_minutes: true } }),
      db.salary_adjustment_requests.findMany({ where: { ...mine, year, month, status: 'approved' }, select: { type: true, amount: true } }),
      this.insuranceShares(employee, new Date(next.getTime() - 1)),
    ]);
    const wage = ['daily', 'hourly'].includes(employee.pay_type) ? await this.attendanceWage(employee, first, next) : null;
    const base = wage ? wage.amount : float(existing ? existing.base_salary : employee.salary);
    const bonuses = float(existing ? existing.bonuses : config.bonus_default);
    // Once overtime is requested for a month, only what was approved counts.
    const extra = overtime.length ? round(sum(overtime.filter((r) => r.status === 'approved').map((r) => r.amount))) : float(existing?.overtime);
    const ratio = float(config.leave_deduction_daily_ratio);
    const of = (type: string) => round(sum(adjustments.filter((a) => a.type === type).map((a) => a.amount)));

    const late = lateRows.map((row) => this.late(config, row.late_minutes)).filter((row) => row.effective > 0);
    const deductions = {
      deduction_late: round((config.late_deduction_type === 'per_minute' ? sum(late.map((row) => row.effective)) : late.length) * Math.max(0, float(config.late_deduction_value))),
      deduction_advance: await this.advances(employee.id, year, month),
      // Whoever is paid by attendance earns nothing for a missed day, so nothing is deducted for it.
      deduction_leave: wage ? 0 : await this.unpaidLeave(employee.id, first, next, base * ratio),
      deduction_misconduct: float(config.misconduct_deduction_default),
      deduction_absence: wage ? 0 : round((await this.absentDays(employee, first, next)) * base * ratio),
      deduction_other: existing ? this.manualDeductions(existing) : 0,
      deduction_adjustment: of('deduction'),
    };
    const transport = float(config.transport_allowance_default);
    const addition = of('addition');
    const income = base + bonuses + transport + extra + round(sum(config.incentive_items.map((i) => i.amount))) + addition;
    const before = sum(Object.values(deductions));
    // The employee's insurance share never exceeds what is left, or the salary entry would not balance.
    const share = round(Math.min(insurance.employee, Math.max(0, income - before)));
    return {
      base_salary: base, pay_basis: wage?.label ?? null, bonuses, transport_allowance: transport, overtime: extra, ...deductions, deduction_insurance: share, adjustment_addition: addition,
      total_income: income, total_deductions: before + share, net_salary: Math.max(0, income - before - share),
    };
  }

  /** Days or hours worked times the rate. HR's half day counts as half. */
  private async attendanceWage(employee: Employee, first: Date, next: Date) {
    const rows = await this.prisma.db.attendances.findMany({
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
    const rows = items(salary.breakdown).filter((i) => i.type === 'deduction');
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
  private async advances(userId: bigint, year: number, month: number) {
    const rows = await context().db.salary_advance_requests.findMany({
      where: { user_id: userId, deleted_at: null, status: 'disbursed', remaining_balance: { gt: 0 }, salary_advance_postponements: { none: { year, month } } },
    });
    return round(sum(rows.map((row) => Math.min(monthlyDeduction(row), float(row.remaining_balance)))));
  }

  private async unpaidLeave(userId: bigint, first: Date, next: Date, dailyRate: number) {
    const rows = await this.prisma.db.leaves.findMany({ where: { user_id: userId, status: 'approved', is_paid: false, start_date: { lt: next }, end_date: { gte: first } }, select: { start_date: true, end_date: true } });
    // Laravel counts a leave that runs past the month up to its last moment, one day too many. Salaries are still made there, so the preview must show the same amount.
    const end = next.getTime() - 0.001;
    return round(sum(rows.map((row) => (Math.min(row.end_date.getTime(), end) - Math.max(row.start_date.getTime(), first.getTime())) / day + 1)) * dailyRate);
  }

  /** Past working days with neither attendance nor an approved leave. Off unless the HR settings turn it on. */
  private async absentDays(employee: Employee, first: Date, next: Date) {
    const setting = await this.settings();
    if (!truthy(setting('hr.deduct_absence')) || !(await this.users.find(employee.id))?.user.can('hr.attendance.checkin')) return 0;
    const from = employee.joining_date && employee.joining_date > first ? employee.joining_date : first;
    const today = new Date(dayText(this.now()));
    const until = next < today ? next : today; // not counted itself
    const { db } = this.prisma;
    const [attended, leaves, assigned] = await Promise.all([
      db.attendances.findMany({ where: { user_id: employee.id, date: { gte: first, lt: next }, OR: [{ check_in: { not: null } }, { status: { in: ['present', 'late', 'half_day', 'on_leave', 'sick_leave', 'casual_leave'] } }] }, select: { date: true } }),
      db.leaves.findMany({ where: { user_id: employee.id, status: 'approved', start_date: { lt: until }, end_date: { gte: from } }, select: { start_date: true, end_date: true } }),
      context().db.employee_shifts.findMany({ where: { user_id: employee.id, is_active: true }, orderBy: [{ effective_from: 'desc' }, { id: 'desc' }] }),
    ]);
    const shifts = new Map((await db.shifts.findMany({ where: { id: { in: assigned.map((a) => a.shift_id) } } })).map((s) => [s.id, s]));
    const present = new Set(attended.map((row) => dayText(row.date)));
    const holidays = String(setting('hr.official_holidays') as string | null ?? '').split(/\s+/);
    const weekend = [setting('hr.weekend_days')].flat() as string[];
    const name = (date: Date, weekday: 'long' | 'short') => date.toLocaleDateString('en-US', { weekday, timeZone: 'UTC' }).toLowerCase();

    let absent = 0;
    for (let date = from; date < until; date = new Date(date.getTime() + day)) {
      const assignment = assigned.find((a) => a.effective_from <= date && (!a.effective_to || a.effective_to >= date) && shifts.has(a.shift_id));
      const shift = assignment && shifts.get(assignment.shift_id);
      const days = shift?.is_active ? (shift.working_days as string[] | null) : null;
      const working = days?.length ? days.includes(name(date, 'long')) : !weekend.includes(name(date, 'short'));
      if (working && !holidays.includes(dayText(date)) && !present.has(dayText(date)) && !leaves.some((l) => l.start_date <= date && l.end_date >= date)) absent++;
    }
    return absent;
  }
}
