import { Injectable } from '@nestjs/common';
import type { Prisma, salaries as Salary, salary_advance_requests as Advance, users as Employee } from '@prisma/client';
import { context, currentUser } from '../../common/context';
import { dayText } from '../../common/dates';
import { float, round, sum } from '../../common/numbers';
import { TenantPrisma } from '../../prisma/databases';
import type { Work } from '../clients/records.service';
import { LedgerService, Line, Rejected } from '../finance/ledger.service';
import { VoucherService } from '../finance/voucher.service';
import { AttendanceService } from './attendance.service';
import type { Tx } from './hr.service';
import { ADVANCE_KEYS, advanceIn, dueIn, linesOf, monthIndex, monthlyDeduction, PAID_BY_ATTENDANCE, PayrollService } from './payroll.service';

const SALARY = 'salary';
const ADVANCE = 'salary_advance_request';
/** Spare time below this is rounding, not work. */
const TRIFLE = 0.05;
export const LOCKED = ['approved', 'paid'];
type Center = bigint | null;
export interface Hours { day: string; center: Center; hours: number }

/** What the project costs of whoever is paid are counted by. Those paid by the day or the hour follow their pay. */
export const costBasis = ({ pay_type: pay, project_cost_basis: basis }: Pick<Employee, 'pay_type' | 'project_cost_basis'>) => (pay === 'daily' ? 'days' : pay === 'hourly' ? 'hours' : basis ?? 'hours');

/**
 * Shares an amount between cost centers by the approved hours of the month, or by its days.
 * `attended`: hours at work by day. What is outside projects, up to `standard` for a monthly salary, goes to the person's own center. The last center takes what rounding leaves.
 */
export function splitCost(net: number, own: Center, worked: Hours[], attended: Map<string, number>, byDay: boolean, standard: number): Map<Center, number> {
  const days = Map.groupBy(worked, (row) => row.day);
  if (!days.size) return new Map([[own, net]]);
  const units = new Map<Center, number>();
  const add = (center: Center, value: number) => units.set(center, (units.get(center) ?? 0) + value);
  for (const rows of days.values()) {
    const whole = sum(rows.map((row) => row.hours));
    // A day counts once however long it was, shared between its projects by their hours.
    for (const { center, hours } of rows) add(center, byDay ? hours / whole : hours);
  }
  let total = sum([...units.values()]);
  const outside = byDay ? [...attended.keys()].filter((day) => !days.has(day)).length : sum([...attended.values()]) - total;
  if (outside > TRIFLE) { add(own, outside); total += outside; }
  const rest = standard - total;
  if (rest > TRIFLE) { add(own, rest); total += rest; }
  let left = net;
  const last = [...units.keys()].at(-1);
  return new Map([...units].map(([center, value]) => {
    const part = round(center === last ? left : (net * value) / total);
    left -= part;
    return [center, part];
  }));
}

/** The entries of salaries and advances, and which projects a salary is charged to. */
@Injectable()
export class SalaryBooksService {
  constructor(private readonly prisma: TenantPrisma, private readonly ledger: LedgerService, private readonly payroll: PayrollService, private readonly attendance: AttendanceService, private readonly vouchers: VoucherService) {}

  private async split(tx: Tx, salary: Salary, net: number): Promise<Map<Center, number>> {
    const employee = await tx.users.findUnique({ where: { id: salary.user_id } });
    const own = employee?.default_cost_center_id ?? null;
    const [first, next] = [new Date(Date.UTC(salary.year, salary.month - 1, 1)), new Date(Date.UTC(salary.year, salary.month, 1))];
    const inMonth = { user_id: salary.user_id, date: { gte: first, lt: next } };
    const [sheets, present] = await Promise.all([
      tx.timesheets.findMany({ where: { ...inMonth, deleted_at: null, status: 'approved', hours: { gt: 0 } }, orderBy: { id: 'asc' }, select: { project_id: true, date: true, hours: true } }),
      tx.attendances.findMany({ where: { ...inMonth, OR: [{ check_in: { not: null } }, { status: { in: ['present', 'late', 'half_day'] } }] }, orderBy: { id: 'asc' }, select: { date: true, total_hours: true } }),
    ]);
    const centers = new Map<bigint | null, Center>();
    for (const { project_id: id } of sheets) if (!centers.has(id)) centers.set(id, (await this.ledger.centerOfProject(tx, id)) ?? own);
    const byDay = employee !== null && costBasis(employee) === 'days';
    return splitCost(
      net, own, sheets.map((row) => ({ day: dayText(row.date), center: centers.get(row.project_id)!, hours: float(row.hours) })),
      // The column holds minutes.
      new Map(present.map((row) => [dayText(row.date), float(row.total_hours) / 60])), byDay, sheets.length && employee && !PAID_BY_ATTENDANCE.includes(employee.pay_type) ? await this.standard(tx, employee, first, next, byDay) : 0,
    );
  }

  /** The month's working days, or their hours, from the day the person joined. */
  private async standard(tx: Tx, employee: Employee, first: Date, next: Date, byDay: boolean) {
    const shift = await this.attendance.shiftOn(tx, employee.id, new Date(next.getTime() - 86_400_000));
    const works = await this.payroll.workingDays();
    let days = 0;
    for (let day = employee.joining_date && employee.joining_date > first ? employee.joining_date : first; day < next; day = new Date(day.getTime() + 86_400_000)) if (works(day, shift)) days++;
    const hours = shift ? round((shift.duration_minutes - shift.break_duration_minutes) / 60) : 0;
    return byDay ? days : days * (hours > 0 ? hours : 8);
  }

  /** Which centers carry a salary: from its entry once paid, until then as the approved hours say so far. */
  async centersOf(salary: Salary): Promise<{ posted: boolean; split: Map<Center, number> }> {
    const { db } = context();
    const entry = await db.journal_entries.findFirst({ where: { reference_type: SALARY, reference_id: salary.id }, orderBy: { id: 'asc' }, include: { journal_entry_lines: { orderBy: [{ line_order: 'asc' }, { id: 'asc' }] } } });
    let split: Map<Center, number>;
    if (entry) {
      split = new Map();
      for (const line of entry.journal_entry_lines.filter((l) => float(l.debit_amount) > 0)) split.set(line.cost_center_id, (split.get(line.cost_center_id) ?? 0) + float(line.debit_amount));
    } else split = await this.split(db, salary, float(salary.net_salary) + advanceIn(salary.breakdown) + insuranceIn(salary) + float(salary.employer_insurance));
    return { posted: entry !== null, split };
  }
  async costSplit(salary: Salary, employee: Employee | null) {
    const { posted, split } = await this.centersOf(salary);
    const names = new Map((await this.prisma.db.cost_centers.findMany({ where: { id: { in: [...split.keys()].filter((id) => id !== null) } }, select: { id: true, name: true } })).map((row) => [row.id, row.name]));
    return { posted, basis: employee && costBasis(employee), rows: [...split].map(([id, amount]) => ({ name: id === null ? null : names.get(id) ?? null, amount: round(amount) })) };
  }

  private has = async (tx: Tx, type: string, id: bigint) => (await tx.journal_entries.count({ where: { reference_type: type, reference_id: id } })) > 0;
  isPosted = async (id: bigint) => (await context().db.journal_entries.count({ where: { reference_type: SALARY, reference_id: id, status: 'posted' } })) > 0;

  /** A salary just marked as paid: what it deducted for advances repays them, then its entry. If the entry fails, nothing is paid. */
  async paid(work: Work, salary: Salary) {
    if (await this.has(work.tx, SALARY, salary.id)) return;
    await this.ledger.assertOpen(work, salary.payment_date!, 'payment_date');
    const repaid = await this.repay(work, salary);
    await this.ledger.guarded(work, salary.tenant_id, () => this.enter(work, salary, repaid));
    await this.vouchers.issue(work, SALARY, salary.id);
  }

  private today = () => new Date(`${dayText(this.payroll.now())}T00:00:00Z`);
  /** Each advance gets its own instalment first, then what is left goes to the oldest. */
  private async repay(work: Work, salary: Salary): Promise<number> {
    const { tx } = work;
    const { year, month, user_id: userId } = salary;
    const income = float(salary.base_salary) + float(salary.bonuses) + float(salary.overtime) + sum(linesOf(salary.breakdown).filter((i) => i.type === 'income').map((i) => i.value));
    // No more is repaid than was really taken: a salary never goes below zero.
    const left = round(Math.min(advanceIn(salary.breakdown), Math.max(0, income - float(salary.net_salary))));
    if (left <= 0) return 0;
    await tx.$queryRaw`select id from salary_advance_requests where user_id = ${userId} and status = 'disbursed' order by id for update`;
    const advances = await tx.salary_advance_requests.findMany({ where: { user_id: userId, deleted_at: null, status: 'disbursed', remaining_balance: { gt: 0 }, ...dueIn(year, month) }, orderBy: { id: 'asc' } });
    const balances = new Map(advances.map((advance) => [advance.id, float(advance.remaining_balance)]));
    let repaid = 0;
    for (const instalment of [true, false]) {
      for (const advance of advances) {
        const balance = balances.get(advance.id)!;
        const part = round(Math.min(instalment ? monthlyDeduction(advance) : left, left - repaid, balance));
        if (part <= 0) continue;
        balances.set(advance.id, round(balance - part));
        repaid = round(repaid + part);
      }
    }
    for (const { id, remaining_balance: before } of advances) {
      const balance = balances.get(id)!;
      if (balance === float(before)) continue;
      await this.ledger.assertOpen(work, this.today(), 'error');
      await tx.salary_advance_requests.update({ where: { id }, data: { remaining_balance: balance, status: balance <= 0 ? 'repaid' : 'disbursed', updated_at: this.payroll.now() } });
      // One handed over before vouchers existed gets its own now.
      await this.vouchers.issue(work, ADVANCE, id);
    }
    return repaid;
  }

  private async enter(work: Work, salary: Salary, advance: number) {
    const { tx } = work;
    const { tenant_id: tenantId, year, month } = salary;
    const cost = await this.ledger.account(tx, tenantId, 'expenses', '5100');
    if (!cost) throw new Rejected('يجب إعداد حساب مصروف الرواتب في دليل الحسابات');
    const [net, insurance, employer] = [float(salary.net_salary), round(insuranceIn(salary)), float(salary.employer_insurance)];
    const gross = round(net + advance + insurance);
    if (gross <= 0 && employer <= 0) return;
    const name = (await tx.users.findFirst({ where: { id: salary.user_id, deleted_at: null }, select: { name: true } }))?.name ?? 'موظف';
    const period = `${year}-${month}`;
    const shares = async (account: bigint, description: string, amount: number): Promise<Line[]> => (amount > 0 ? [...(await this.split(tx, salary, amount))].map(([center, debit]) => ({ account, description, debit, credit: 0, center })) : []);
    const lines = await shares(cost.id, `راتب ${name} - ${period}`, gross);
    if (net > 0) lines.push({ account: await this.ledger.payFrom(tx, tenantId, salary.payment_method, salary.bank_account_id, { user_id: salary.user_id }), description: `دفع راتب ${name}`, debit: 0, credit: net });
    if (advance > 0) lines.push({ account: (await this.ledger.needAccount(tx, tenantId, 'assets', '1300', 'عهدة موظفين')).id, description: `خصم سلفة من راتب ${name}`, debit: 0, credit: advance });
    if (insurance + employer > 0) {
      const payable = await this.exact(tx, tenantId, { account_type: 'liabilities', account_code: '2400' });
      if (!payable) throw new Rejected('يجب إعداد حساب التأمينات المستحقة (2400) في دليل الحسابات');
      if (employer > 0) {
        // 5800 may be the bank charges account that the system opened before it knew insurance.
        const share = (await this.exact(tx, tenantId, { account_type: 'expenses', account_code: '5800', system_key: null })) ?? (await this.ledger.systemAccount(work, 'employer_insurance'));
        lines.push(...(await shares(share.id, `حصة صاحب العمل في تأمينات ${name} - ${period}`, employer)));
      }
      lines.push({ account: payable.id, description: `تأمينات مستحقة عن ${name} - ${period}`, debit: 0, credit: round(insurance + employer) });
    }
    await this.ledger.book(work, { tenantId, date: salary.payment_date!, description: `راتب - ${period}`, narration: 'قيد تلقائي من الراتب', reference: [SALARY, salary.id], type: 'AutoPayroll', source: { user_id: salary.user_id } }, lines);
  }

  /** The company's own account with this very code, else one shared by all. */
  private exact = async (tx: Tx, tenantId: bigint | null, where: Prisma.chart_of_accountsWhereInput) =>
    (await tx.chart_of_accounts.findFirst({ where: { ...where, deleted_at: null, ...(tenantId === null ? {} : { tenant_id: tenantId }) } })) ?? (tenantId === null ? null : tx.chart_of_accounts.findFirst({ where: { ...where, deleted_at: null, tenant_id: null } }));

  /** An advance just handed over: the employee owes it from now on. */
  async disbursed(work: Work, advance: Advance, name: string) {
    const { tx } = work;
    if (await this.has(tx, ADVANCE, advance.id)) return;
    const tenantId = advance.tenant_id ?? currentUser().tenantId;
    const amount = float(advance.amount);
    await this.ledger.assertOpen(work, this.today(), 'error');
    await this.ledger.guarded(work, tenantId, async () => this.ledger.book(work, { tenantId, date: advance.disbursement_date!, description: `سلفة راتب - ${name}`, narration: 'قيد تلقائي من صرف السلفة', reference: [ADVANCE, advance.id], source: { user_id: advance.user_id } }, [
      { account: (await this.ledger.needAccount(tx, tenantId, 'assets', '1300', 'عهدة موظفين')).id, description: `سلفة راتب - ${name} (طلب #${advance.id})`, debit: amount, credit: 0 },
      { account: await this.ledger.payFrom(tx, tenantId, advance.payment_method, advance.bank_account_id, { user_id: advance.user_id }), description: `صرف سلفة راتب - ${name}`, debit: 0, credit: amount },
    ]));
    await this.vouchers.issue(work, ADVANCE, advance.id);
  }

  /** Money an employee gives back by hand, outside the salary. */
  async returned(work: Work, advance: Advance, amount: number, name: string) {
    const { tx } = work;
    const tenantId = advance.tenant_id ?? currentUser().tenantId;
    await this.ledger.assertOpen(work, this.today(), 'error');
    await this.vouchers.issue(work, ADVANCE, advance.id);
    await this.ledger.guarded(work, tenantId, async () => {
      const custody = await this.ledger.needAccount(tx, tenantId, 'assets', '1300', 'عهدة موظفين');
      await this.ledger.book(work, { tenantId, date: this.today(), description: `استرداد سلفة راتب - ${name} (مبلغ ${amount})`, narration: 'قيد تلقائي من استرداد السلفة', reference: ['salary_advance_repayment', advance.id], type: 'Adjustment', source: { user_id: advance.user_id } }, [
        { account: await this.ledger.payFrom(tx, tenantId, advance.payment_method, advance.bank_account_id, { user_id: advance.user_id }), description: `استرداد سلفة راتب - ${name} (طلب #${advance.id})`, debit: amount, credit: 0 },
        { account: custody.id, description: `استرداد سلفة - ${name}`, debit: 0, credit: amount },
      ]);
    });
  }

  /** The instalments expected from the month of paying out, or the later one they were asked to start in. None is stored: paid ones come from the salaries, the rest from what is still owed. */
  async schedule(tx: Tx, advance: Advance) {
    if (!['approved', 'disbursed', 'repaid'].includes(advance.status)) return [];
    const [postponements, salaries] = await Promise.all([tx.salary_advance_postponements.findMany({ where: { salary_advance_request_id: advance.id, status: 'approved' } }), this.prisma.within(tx).salaries.findMany({ where: { user_id: advance.user_id } })]);
    return instalments(advance, postponements, salaries, this.payroll.now());
  }
}

const insuranceIn = (salary: Pick<Salary, 'breakdown'>) => sum(linesOf(salary.breakdown).filter((i) => i.key === 'deduction_insurance').map((i) => i.value));

type Month = Pick<Salary, 'year' | 'month' | 'status' | 'breakdown'>;
export function instalments(advance: Pick<Advance, 'disbursement_date' | 'repayment_start_date' | 'remaining_balance' | 'monthly_deduction' | 'repayment_type' | 'installment_months' | 'amount'>, postponements: { year: number; month: number }[], salaries: Month[], now: Date) {
  const of = (date: Date) => monthIndex(date.getUTCFullYear(), date.getUTCMonth() + 1);
  const postponed = new Set(postponements.map((p) => monthIndex(p.year, p.month)));
  const paidIn = new Map(salaries.map((s) => [monthIndex(s.year, s.month), s]));
  const monthly = monthlyDeduction(advance);
  let left = monthly > 0 ? float(advance.remaining_balance) : 0;
  const last = Math.max(0, ...postponed, ...[...paidIn].filter(([, s]) => s.status === 'paid').map(([index]) => index));
  const rows = [];
  for (let index = Math.max(of(advance.disbursement_date ?? now), advance.repayment_start_date ? of(advance.repayment_start_date) : 0); index <= last || left > 0; index++) {
    const salary = paidIn.get(index);
    const locked = LOCKED.includes(salary?.status ?? '');
    const deducted = locked ? sum(linesOf(salary!.breakdown).filter((i) => ADVANCE_KEYS.includes(i.key ?? '')).map((i) => i.value)) : 0;
    let [status, amount] = ['postponed', 0];
    if (!postponed.has(index)) {
      if (salary?.status === 'paid') {
        if (deducted <= 0) continue;
        [status, amount] = ['paid', Math.min(monthly, deducted)];
      } else {
        // A past month without a salary, or one approved without the instalment, owes nothing.
        if (left <= 0 || (locked && deducted <= 0) || (!salary && index < of(now))) continue;
        [status, amount] = ['due', round(Math.min(monthly, left))];
        left = round(left - amount);
      }
    }
    rows.push({ month: ((index - 1) % 12) + 1, year: Math.floor((index - 1) / 12), amount, status, locked });
  }
  return rows;
}
