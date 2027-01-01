import { Controller, Get, Param, Res } from '@nestjs/common';
import type { salaries as Salary, salary_advance_requests as Advance } from '@prisma/client';
import type { Response } from 'express';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { float, round, sum } from '../../common/numbers';
import { filtersOf } from '../../common/paginate';
import { labelOf } from '../../common/validation';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { Denied } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { EmployeesService } from './employees.service';
import { advanceIn, linesOf, monthIndex, monthlyDeduction, PayrollService } from './payroll.service';

const STATUS: Record<string, string> = { pending: 'قيد الانتظار', approved: 'معتمدة', paid: 'مدفوعة', cancelled: 'ملغية' };
type PaidMonth = Pick<Salary, 'year' | 'month' | 'status' | 'breakdown'>;
export interface Instalment { month: number; year: number; amount: number; status: 'postponed' | 'paid' | 'due'; locked: boolean }

/** The instalments of an advance from the month it was paid out, or the later one it was asked to start in. None are stored: past ones come from the salaries, the rest from the balance. */
export function schedule(advance: Pick<Advance, 'status' | 'disbursement_date' | 'repayment_start_date' | 'remaining_balance' | 'monthly_deduction' | 'repayment_type' | 'installment_months' | 'amount'>, postponed: number[], salaries: PaidMonth[], now: Date): Instalment[] {
  if (!['approved', 'disbursed', 'repaid'].includes(advance.status)) return [];
  const byMonth = new Map(salaries.map((s) => [monthIndex(s.year, s.month), s]));
  const current = monthIndex(now.getUTCFullYear(), now.getUTCMonth() + 1);
  const of = (date: Date) => monthIndex(date.getUTCFullYear(), date.getUTCMonth() + 1);
  const start = Math.max(of(advance.disbursement_date ?? now), advance.repayment_start_date ? of(advance.repayment_start_date) : 0);
  const monthly = monthlyDeduction(advance);
  let left = monthly > 0 ? float(advance.remaining_balance) : 0;
  const last = Math.max(0, ...postponed, ...salaries.filter((s) => s.status === 'paid').map((s) => monthIndex(s.year, s.month)));
  const rows: Instalment[] = [];
  for (let i = start; i <= last || left > 0; i++) {
    const salary = byMonth.get(i);
    const locked = ['approved', 'paid'].includes(salary?.status ?? '');
    const deducted = locked ? advanceIn(salary!.breakdown) : 0;
    const add = (status: Instalment['status'], amount: number) => rows.push({ month: ((i - 1) % 12) + 1, year: Math.floor((i - 1) / 12), amount, status, locked });
    if (postponed.includes(i)) add('postponed', 0);
    else if (salary?.status === 'paid') {
      if (deducted > 0) add('paid', Math.min(monthly, deducted));
    } else if (left > 0 && !(locked && deducted <= 0) && (salary || i >= current)) {
      // A past month without a salary, or one approved without the instalment, was never due.
      const amount = round(Math.min(monthly, left));
      if (amount <= 0) break; // less than a piastre a month would never end
      add('due', amount);
      left = round(left - amount);
    }
  }
  return rows;
}

/** Totals as on the salary screen: a repeated line key counts once, and what the lines do not explain is "other". */
export function salaryTotals(salary: { base_salary: unknown; bonuses: unknown; overtime: unknown; deductions: unknown; breakdown: unknown }) {
  const lines = new Map<string, { value: number; type: string }>();
  for (const { key, value, type } of linesOf(salary.breakdown)) if (key && float(value) !== 0) lines.set(key, { value: float(value), type: type ?? 'income' });
  const of = (type: string) => sum([...lines.values()].filter((line) => line.type === type).map((line) => line.value));
  const [listed, saved] = [of('deduction'), float(salary.deductions)];
  return { income: float(salary.base_salary) + Math.max(0, float(salary.bonuses)) + Math.max(0, float(salary.overtime)) + of('income'), deductions: saved - listed > 0.01 ? listed + round(saved - listed) : listed };
}

/** The employee's account with the company. Whoever may see the salary may open it, so the employee may too. */
@Controller('hr/employees')
@Screen('signed-in')
@RequirePermission(OWN_RULE)
export class StatementController {
  constructor(private readonly web: WebService, private readonly employees: EmployeesService, private readonly payroll: PayrollService, private readonly prisma: TenantPrisma) {}

  @Get(':id/statement')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const viewer = currentUser();
    if (!viewer.seesSalaryOf(BigInt(id))) throw new Denied();
    const employee = await this.employees.find(id);
    if (viewer.id !== employee.id && viewer.branchScope !== null && viewer.branchScope !== employee.branch_id) throw new Denied();

    const { from = null, to = null } = filtersOf(web().req, ['from', 'to']);
    const wrong = Object.entries({ from, to }).filter(([, value]) => value !== null && !/^\d{4}-(0[1-9]|1[0-2])$/.test(value));
    if (wrong.length) throw new ValidationError(Object.fromEntries(wrong.map(([name]) => [name, [`صيغة ${labelOf(name)} غير صحيحة.`]])));
    const index = (month: string | null, open: number) => (month ? monthIndex(Number(month.slice(0, 4)), Number(month.slice(5))) : open);
    const [first, last] = [index(from, 0), index(to, Infinity)];
    const inRange = (row: { year: number; month: number }) => monthIndex(row.year, row.month) >= first && monthIndex(row.year, row.month) <= last;

    const mine = { user_id: employee.id };
    const [salaries, adjustments, requests] = await Promise.all([
      this.prisma.db.salaries.findMany({ where: mine, orderBy: [{ year: 'desc' }, { month: 'desc' }] }),
      this.prisma.db.salary_adjustment_requests.findMany({ where: mine, orderBy: [{ year: 'desc' }, { month: 'desc' }, { id: 'desc' }] }),
      // Laravel leaves the company column of advances empty, so the employee is the only filter.
      context().db.salary_advance_requests.findMany({ where: { ...mine, deleted_at: null }, orderBy: { id: 'desc' }, include: { salary_advance_postponements: { where: { status: 'approved' } } } }),
    ]);
    const paid = new Map(salaries.filter((s) => s.status === 'paid').map((s) => [monthIndex(s.year, s.month), s]));
    const now = this.payroll.now();

    const isGiven = (status: string) => ['disbursed', 'repaid'].includes(status);
    // The whole balance until today, whatever months are shown.
    const given = requests.filter((a) => isGiven(a.status));
    const taken = round(sum(given.map((a) => a.amount)));
    const outstanding = round(sum(given.map((a) => a.remaining_balance)));
    const advances = requests.map((a) => {
      const date = a.disbursement_date ?? a.created_at ?? now;
      return {
        id: a.id, date: dayText(date), amount: float(a.amount), status: a.status, reason: a.reason,
        repaid: isGiven(a.status) ? round(float(a.amount) - float(a.remaining_balance)) : 0, remaining: isGiven(a.status) ? float(a.remaining_balance) : 0,
        schedule: schedule(a, a.salary_advance_postponements.map((p) => monthIndex(p.year, p.month)), salaries, now), year: date.getUTCFullYear(), month: date.getUTCMonth() + 1,
      };
    }).filter((a) => inRange(a) || a.schedule.some(inRange));
    const changes = adjustments.filter(inRange).map((r) => ({
      id: r.id, type: r.type, amount: float(r.amount), month: r.month, year: r.year, reason: r.reason, status: r.status, installment: r.group_id !== null,
      original: r.original_month ? `${r.original_month}/${r.original_year}` : null,
      applied: r.status === 'approved' && linesOf(paid.get(monthIndex(r.year, r.month))?.breakdown).some((i) => i.key === (r.type === 'addition' ? 'adjustment_addition' : 'deduction_adjustment')),
    }));
    const rows = salaries.filter(inRange).map((s) => ({
      id: s.id, month: s.month, year: s.year, ...salaryTotals(s), advance: advanceIn(s.breakdown), net: float(s.net_salary),
      status: s.status, status_label: STATUS[s.status] ?? 'غير محدد', payment_date: s.payment_date && dayText(s.payment_date),
    }));
    const approved = (type: string) => changes.filter((c) => c.status === 'approved' && c.type === type);
    const total = (list: { amount: number }[]) => round(sum(list.map((c) => c.amount)));
    return this.web.page('HR/Employees/Statement', {
      employee: { id: employee.id, name: employee.name, employee_code: employee.employee_code }, filters: { from, to }, advances, adjustments: changes, salaries: rows,
      totals: {
        advances_taken: taken, advances_repaid: round(taken - outstanding), advances_outstanding: outstanding,
        additions: total(approved('addition')), deductions: total(approved('deduction')), deductions_applied: total(approved('deduction').filter((c) => c.applied)),
        net_paid: round(sum(rows.filter((s) => s.status === 'paid').map((s) => s.net))),
      },
    });
  }
}
