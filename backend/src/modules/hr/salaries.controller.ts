import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { Prisma, salaries as Salary, users as Employee } from '@prisma/client';
import type { Request, Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { UsersService } from '../../auth/users.service';
import { ActivityService } from '../../common/activity.service';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { amount, between, date, every, exists, integer, list, nullable, oneOf, required, Rule, string, text, parseDay, validForm, eachOf } from '../../common/fields';
import { Message, NotificationsService } from '../../common/notifications.service';
import { float, round, sum } from '../../common/numbers';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { ClientRecords, Work } from '../clients/records.service';
import { LedgerService } from '../finance/ledger.service';
import { asked, askedId } from '../inventory/lookups';
import { askedForm, HrService, PENDING, refusalIn, refuse, Tx, upToToday } from './hr.service';
import { employerShare, Item, LINE_KEYS, linesOf, netOf, PayrollService, Typed } from './payroll.service';
import { LOCKED, SalaryBooksService } from './salary-books.service';
import { bankRule, method } from './salary-money';

const HOME = '/hr/salaries';
const VIEW = 'hr.salaries.view';
const [CREATE, EDIT, DELETE, APPROVE] = ['hr.salaries.create', 'hr.salaries.edit', 'hr.salaries.delete', 'hr.salaries.approve'];
const LABELS: Record<string, string> = { pending: 'قيد الانتظار', approved: 'معتمدة', paid: 'مدفوعة', cancelled: 'ملغية' };
const labelOf = (status: string) => LABELS[status] ?? 'غير محدد';
const WORKING = { in: ['active', 'on_leave'] };
/** Working out a whole company takes a while. */
const LONG = 120_000;
const MONEY = ['base_salary', 'bonuses', 'overtime', 'deductions', 'net_salary'] as const;
const period = { year: required(every(integer, between(2020, 2030))), month: required(every(integer, between(1, 12))) };
/** A list in the address: user_ids[]=1&user_ids[]=2, or user_ids[0]=1 after Laravel has rewritten it. */
const askedList = (req: Request, name: string) => Object.entries(req.query).filter(([key]) => key.startsWith(`${name}[`)).flatMap(([, value]) => value as string | string[]);
const minutes = (time: Date | null) => time && time.toISOString().slice(0, 16).replace('T', ' ');
const seconds = (time: Date | null) => time && time.toISOString().slice(0, 19).replace('T', ' ');
const slashed = (day: Date | null) => day && `${day.getUTCFullYear()}/${day.getUTCMonth() + 1}/${day.getUTCDate()}`;
const money = (value: number) => value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/** Every part of a salary by name, with the totals. What the lines do not explain of the deductions is shown as "others". */
export function partsOf(salary: Pick<Salary, 'base_salary' | 'bonuses' | 'overtime' | 'deductions' | 'breakdown'>) {
  const parts: Record<string, { label?: string; value: number; type: string }> = { base_salary: { label: 'الراتب الأساسي', value: float(salary.base_salary), type: 'income' } };
  if (float(salary.bonuses) > 0) parts.bonuses = { label: 'المكافآت', value: float(salary.bonuses), type: 'income' };
  if (float(salary.overtime) > 0) parts.overtime = { label: 'ساعات إضافية', value: float(salary.overtime), type: 'income' };
  for (const { key = '', value, type = 'income', label = key } of linesOf(salary.breakdown)) if (key && float(value) !== 0) parts[`item_${key}`] = { label, value: float(value), type };
  const total = (kind: string) => sum(Object.values(parts).filter((part) => part.type === kind).map((part) => part.value));
  const rest = float(salary.deductions) - total('deduction');
  if (rest > 0.01) parts.deductions_other = { label: 'خصومات أخرى', value: round(rest), type: 'deduction' };
  const [income, deductions] = [total('income'), total('deduction')];
  return { ...parts, _totals: { total_income: income, total_deductions: deductions, net_salary: income - deductions } } as typeof parts & { _totals: Record<'total_income' | 'total_deductions' | 'net_salary', number> };
}

@Controller('hr/salaries')
@Screen('signed-in')
@RequirePermission(VIEW)
export class SalariesController {
  constructor(
    private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService, private readonly payroll: PayrollService, private readonly books: SalaryBooksService, private readonly records: ClientRecords,
    private readonly ledger: LedgerService, private readonly notifications: NotificationsService, private readonly users: UsersService, private readonly activity: ActivityService,
  ) {}

  // Who may see what

  private inBranch = (): Prisma.usersWhereInput => { const { branchScope: branch } = currentUser(); return branch === null ? {} : { branch_id: branch }; };
  private mustSeeAll() { if (!currentUser().seesAllSalaries) throw new Refused(); }
  /** A branch manager stays with the people of the branch. */
  private async mustBeInBranch(message: string, ...ids: bigint[]) {
    const { branchScope: branch } = currentUser();
    if (branch !== null && (await context().db.users.count({ where: { id: { in: ids }, branch_id: branch, deleted_at: null } })) < new Set(ids).size) throw new Refused(message);
  }
  private async find(id: string, tx: Tx = context().db): Promise<Salary> {
    const row = await this.prisma.within(tx).salaries.findFirst({ where: { id: BigInt(id) } });
    if (!row) throw new NotFound();
    await this.mustBeInBranch('لا يمكنك الوصول إلى راتب خارج فرعك.', row.user_id);
    return row;
  }
  /** The salary as it is now, kept from others until the transaction ends. */
  private async held(tx: Tx, id: bigint) { await this.hr.hold(tx, 'salaries', id); return this.find(String(id), tx); }

  // Screens

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const user = currentUser();
    const all = user.seesAllSalaries;
    const { salaries } = this.prisma.db;
    const mine: Prisma.salariesWhereInput = { ...(all ? {} : { user_id: user.id }), ...(user.branchScope === null ? {} : { users_salaries_user_idTousers: { ...this.inBranch(), deleted_at: null } }) };
    const where: Prisma.salariesWhereInput = { AND: [mine, this.asked(req, all)] };
    const perPage = perPageOf(req, 50);
    const [total, rows, stats, branches, employees, departments] = await Promise.all([
      salaries.count({ where }), salaries.findMany({ where, orderBy: [{ year: 'desc' }, { month: 'desc' }, { user_id: 'asc' }], skip: (pageOf(req) - 1) * perPage, take: perPage }), salaries.groupBy({ by: ['status'], where: mine, _count: true, _sum: { net_salary: true } }),
      this.prisma.db.branches.findMany({ where: { is_active: true, ...(user.branchScope === null ? {} : { id: user.branchScope }) }, orderBy: [{ name: 'asc' }, { id: 'asc' }], select: { id: true, name: true } }),
      all ? this.prisma.db.users.findMany({ where: { status: WORKING, ...this.inBranch() }, orderBy: { id: 'asc' } }) : [], this.departments(),
    ]);
    const owners = await this.prisma.db.users.findMany({ where: { id: { in: rows.map((row) => row.user_id) } } });
    const placed = await this.placed([...owners, ...employees]);
    const count = (status: string) => stats.find((s) => s.status === status)?._count ?? 0;
    return this.web.page('HR/Salaries/Index', {
      salaries: paginate(req, rows.map((row) => {
        const owner = owners.find((person) => person.id === row.user_id);
        return {
          id: row.id, user: owner ? placed(owner) : null, year: row.year, month: row.month, base_salary: Number(row.base_salary), net_salary: Number(row.net_salary), status: row.status, status_label: labelOf(row.status),
          payment_method: row.payment_method, payment_date: row.payment_date && dayText(row.payment_date), created_at: row.created_at && dayText(row.created_at),
        };
      }), total, perPage),
      stats: { total: sum(stats.map((s) => s._count)), pending: count(PENDING), paid: count('paid'), cancelled: count('cancelled'), total_amount: float(stats.find((s) => s.status === 'paid')?._sum.net_salary) },
      branches, employees: employees.map((one) => { const { email: _email, phone: _phone, ...person } = placed(one); return person; }), departments, can_view_all: all, can_create: user.can(CREATE),
      filters: { ...filtersOf(req, ['branch_id', 'user_id', 'department_id', 'status', 'year', 'month']), ...(askedList(req, 'user_ids').length ? { user_ids: askedList(req, 'user_ids') } : {}) },
    });
  }
  private asked(req: Request, all: boolean): Prisma.salariesWhereInput {
    const number = (name: string) => { const id = askedId(name); return id === null ? null : Number(id); };
    const [branch, department, one, year, month] = [askedId('branch_id'), askedId('department_id'), askedId('user_id'), number('year'), number('month')];
    const several = askedList(req, 'user_ids').filter((id) => /^[1-9]\d{0,17}$/.test(id)).map(BigInt);
    const owner = { ...(branch === null ? {} : { branch_id: branch }), ...(department === null ? {} : { department_id: department }) };
    return {
      ...(asked('status') ? { status: asked('status') } : {}), ...(year === null ? {} : { year }), ...(month === null ? {} : { month }),
      ...(all && Object.keys(owner).length ? { users_salaries_user_idTousers: { ...owner, deleted_at: null } } : {}), ...(!all ? {} : several.length ? { user_id: { in: several } } : one === null ? {} : { user_id: one }),
    };
  }
  private departments = () => this.prisma.db.departments.findMany({ where: { is_active: true }, orderBy: { id: 'asc' }, select: { id: true, name: true } });
  private async placed(people: Employee[]) {
    const branches = new Map((await this.prisma.db.branches.findMany({ where: { id: { in: people.flatMap((p) => p.branch_id ?? []) } }, select: { id: true, name: true } })).map((branch) => [branch.id, branch]));
    return (p: Employee) => ({ id: p.id, name: p.name, employee_code: p.employee_code, email: p.email, phone: p.phone, branch_id: p.branch_id, branch: (p.branch_id && branches.get(p.branch_id)) || null });
  }

  @Get('create') @RequirePermission(VIEW, CREATE)
  async create(@Res() _res: Response) {
    const now = this.hr.now();
    const employees = await this.prisma.db.users.findMany({ where: { status: WORKING, ...this.inBranch() }, orderBy: { id: 'asc' } });
    return this.web.page('HR/Salaries/Create', {
      employees: employees.map(({ id, name, employee_code: code, salary, pay_type: pay }) => ({ id, name, employee_code: code, ...(currentUser().seesSalaryOf(id) ? { salary: salary && salary.toFixed(2) } : {}), pay_type: pay })), currentYear: now.getUTCFullYear(), currentMonth: now.getUTCMonth() + 1,
    });
  }

  @Get('inventory')
  async inventory(@Res() _res: Response) {
    const now = this.hr.now();
    const all = currentUser().seesAllSalaries;
    const { year: askedYear, month: askedMonth } = web().req.query;
    const [year, month] = [Number(askedYear ?? now.getUTCFullYear()) || 0, Number(askedMonth ?? now.getUTCMonth() + 1) || 0];
    const department = askedId('department_id');
    const { db } = this.prisma;
    const rows = await db.salaries.findMany({ where: { year, month, ...(all ? {} : { user_id: currentUser().id }) }, orderBy: { user_id: 'asc' } });
    const [people, processors, departments, missing] = await Promise.all([
      db.users.findMany({ where: { id: { in: rows.map((row) => row.user_id) } }, select: { id: true, name: true, email: true, phone: true, employee_code: true, profile_picture: true, branch_id: true, department_id: true } }), this.hr.people(rows.map((row) => row.processed_by)), this.departments(), all ? this.missing(year, month) : [],
    ]);
    const names = new Map((await db.departments.findMany({ where: { id: { in: people.flatMap((p) => p.department_id ?? []) } }, select: { id: true, name: true } })).map((row) => [row.id, row]));
    const { branchScope: branch } = currentUser();
    const salaries = rows.flatMap((row) => {
      const owner = people.find((p) => p.id === row.user_id);
      if ((branch !== null && owner?.branch_id !== branch) || (department !== null && all && owner?.department_id !== department)) return [];
      const details = partsOf(row);
      const [base, net] = [float(row.base_salary), float(row.net_salary)];
      const gross = details._totals.total_income > 0.0001 ? details._totals.total_income : base + float(row.bonuses) + float(row.overtime);
      const processor = processors(row.processed_by);
      return [{
        id: row.id, user: owner ? { id: owner.id, name: owner.name, employee_code: owner.employee_code, email: owner.email, phone: owner.phone, avatar_url: owner.profile_picture, department: (owner.department_id && names.get(owner.department_id)) || null } : null,
        base_salary: base, bonuses: float(row.bonuses), deductions: float(row.deductions), overtime: float(row.overtime), additions_total: Math.max(0, round(gross - base)), gross_income: round(gross), net_delta_vs_base: round(net - base), net_salary: net,
        breakdown: row.breakdown ?? [], breakdown_details: details, status: row.status, status_label: labelOf(row.status), payment_date: slashed(row.payment_date), notes: row.notes, processor: processor && { id: processor.id, name: processor.name },
      }];
    });
    const due = salaries.filter((row) => row.status !== 'cancelled');
    type Row = (typeof salaries)[number];
    const total = (key: keyof Row, from = due) => round(sum(from.map((row) => row[key])));
    const [paid, waiting] = [due.filter((row) => row.status === 'paid'), due.filter((row) => [PENDING, 'approved'].includes(row.status))];
    return this.web.page('HR/Salaries/Inventory', {
      salaries,
      totals: {
        total_employees: salaries.length, total_base_salary: total('base_salary'), total_bonuses: total('bonuses'), total_overtime: total('overtime'), total_additions: total('additions_total'), total_gross_income: total('gross_income'), total_deductions: total('deductions'),
        total_net_salary: total('net_salary'), total_net_paid: total('net_salary', paid), total_net_pending: total('net_salary', waiting), paid_count: paid.length, pending_count: waiting.length, cancelled_count: salaries.length - due.length,
      },
      by_department: [...Map.groupBy(due, (row) => row.user?.department?.name ?? 'غير محدد')].map(([name, group]) => ({ department: name, count: group.length, total_net: total('net_salary', group) })),
      departments, can_view_all: all, payroll_gap: { missing_records: missing.length }, filters: { year: askedYear ?? year, month: askedMonth ?? month, department_id: web().req.query.department_id || null },
    });
  }
  /** Working people with pay to work out and no salary for the month yet. */
  private missing = (year: number, month: number, tx: Tx = context().db) => this.prisma.within(tx).users.findMany({
    where: { status: WORKING, ...this.inBranch(), OR: [{ salary: { gt: 0 } }, { payroll_schema_id: { not: null } }, { payroll_mode: 'custom' }], salaries_salaries_user_idTousers: { none: { year, month } } }, orderBy: { id: 'asc' },
  });

  // Answers without a screen

  @Get('user/:id/history')
  async history(@Res() _res: Response, @Param('id') id: string) {
    const person = (await this.hr.people([BigInt(id)]))(BigInt(id));
    if (!person) throw new NotFound();
    await this.mustBeInBranch('لا يمكنك الوصول إلى موظف خارج فرعك.', person.id);
    if (!currentUser().seesSalaryOf(person.id)) throw new Refused();
    const now = this.hr.now();
    const first = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth() - (/^\d{1,4}$/.test(asked('months')) ? Number(asked('months')) : 12), now.getUTCDate()));
    const [year, month] = [first.getUTCFullYear(), first.getUTCMonth() + 1];
    const rows = await this.prisma.db.salaries.findMany({ where: { user_id: person.id, OR: [{ year: { gt: year } }, { year, month: { gte: month } }] }, orderBy: [{ year: 'desc' }, { month: 'desc' }] });
    return this.web.json({ success: true, data: { user: person, history: rows.map((row) => ({
      id: row.id, year: row.year, month: row.month, base_salary: float(row.base_salary), net_salary: float(row.net_salary), status: row.status, status_label: labelOf(row.status), payment_date: row.payment_date && dayText(row.payment_date),
    })) } });
  }

  @Get('department/:id/summary') @RequirePermission(VIEW, 'hr.salaries.view_all')
  async summary(@Res() _res: Response, @Param('id') id: string) {
    const unit = await this.prisma.db.departments.findFirst({ where: { id: BigInt(id) } });
    if (!unit) throw new NotFound();
    const asks = await askedForm(period);
    const rows = await this.prisma.db.salaries.findMany({ where: { year: Number(text(asks.year)), month: Number(text(asks.month)), users_salaries_user_idTousers: { department_id: unit.id, deleted_at: null, ...this.inBranch() } } });
    const paid = rows.filter((row) => row.status === 'paid');
    const total = round(sum(paid.map((row) => row.net_salary)));
    return this.web.json({ success: true, data: { department_name: unit.name, total_employees: rows.length, total_amount: total, pending_count: rows.filter((row) => row.status === PENDING).length, paid_count: paid.length, average_salary: paid.length ? total / paid.length : 0 } });
  }

  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    if (!currentUser().seesSalaryOf(row.user_id)) throw new Refused();
    const [owner, processors, changes] = await Promise.all([
      this.prisma.db.users.findFirst({ where: { id: row.user_id } }), this.hr.people([row.processed_by]), context().db.audit_logs.findMany({ where: { model_type: 'App\\Models\\Salary', model_id: row.id, action: 'updated' }, orderBy: { id: 'desc' } }),
    ]);
    const processor = processors(row.processed_by);
    const wage = owner && (await this.payroll.wageOf(owner, row.year, row.month));
    const net = (values: unknown) => (values as { net_salary?: unknown } | null)?.net_salary ?? null;
    return this.web.page('HR/Salaries/Show', {
      salary: {
        ...this.form(row, owner), total: 0, status_label: labelOf(row.status), payment_date: row.payment_date && dayText(row.payment_date), processor: processor && { id: processor.id, name: processor.name }, created_at: seconds(row.created_at), updated_at: seconds(row.updated_at),
      },
      breakdown_details: partsOf(row),
      // Said only while it still explains the salary: not after the attendance, the rate or the amount changed.
      pay_basis: wage && Math.abs(wage.amount - float(row.base_salary)) < 0.01 ? wage.label : null,
      cost_split: await this.books.costSplit(row, owner),
      changes: changes.map((log) => ({ id: log.id, by: log.user_name, at: minutes(log.created_at), reason: log.description, from: net(log.old_values), to: net(log.new_values) })),
    });
  }
  private form = (row: Salary, owner: Employee | null) => ({
    id: row.id, user: owner && { id: owner.id, name: owner.name, employee_code: owner.employee_code }, year: row.year, month: row.month, base_salary: float(row.base_salary), bonuses: float(row.bonuses), deductions: float(row.deductions), overtime: float(row.overtime), net_salary: float(row.net_salary),
    status: row.status, notes: row.notes, payment_method: row.payment_method, bank_account_id: row.bank_account_id, breakdown: row.breakdown ?? [],
  });

  @Get(':id/edit') @RequirePermission(VIEW, EDIT)
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    this.mustSeeAll();
    if (row.status !== PENDING) throw new Refused();
    return this.web.page('HR/Salaries/Edit', { salary: { ...this.form(row, await this.prisma.db.users.findFirst({ where: { id: row.user_id } })), user_id: row.user_id } });
  }

  // Writing a salary

  private employee = () => exists('users', { ...this.hr.company(), deleted_at: null });
  private async read(extra: Record<string, Rule>) {
    const up = amount(0, 999_999.99);
    return validForm(async (sent) => ({
      ...extra, base_salary: required(up), bonuses: nullable(up), deductions: nullable(up), overtime: nullable(up), notes: nullable(string(1000)), payment_method: method, bank_account_id: await bankRule(this.ledger, text(sent.payment_method)), breakdown: nullable(list),
      ...eachOf(sent, 'breakdown', { key: () => required(string(255)), value: () => required(amount(-Infinity, Infinity)), type: () => nullable(oneOf('income', 'deduction')) }),
    }), undefined, (message) => message.replace(/^(breakdown\.\d+\.\w+) مطلوب\.$/, '$1 مطلوب عند تعبئة breakdown.'));
  }
  /** The amounts as sent, or as worked out from the attendance, leaves and advances with what was typed on top. */
  private async figures(tx: Tx, body: Record<string, unknown>, at: Pick<Salary, 'user_id' | 'year' | 'month'>, current?: Salary) {
    const given = (key: string) => (body[key] === undefined || body[key] === null ? null : float(body[key]));
    if ([true, 1, '1', 'true', 'on', 'yes'].includes(body.use_calculation_from_schema as never)) {
      const employee = await this.prisma.within(tx).users.findFirst({ where: { id: at.user_id } });
      if (!employee) throw new NotFound();
      const typed: Typed = { base: given('base_salary') || null, bonuses: given('bonuses'), overtime: given('overtime'), misconduct: given('deduction_misconduct') };
      return this.payroll.columns(await this.payroll.calculate(employee, at.year, at.month, typed, tx));
    }
    const approved = await this.payroll.requestedOvertime(tx, at.user_id, at.year, at.month);
    const sent = (key: 'base_salary' | 'bonuses' | 'deductions' | 'overtime') => (body[key] === undefined ? float(current?.[key]) : given(key) ?? 0);
    const breakdown = body.breakdown === undefined ? current?.breakdown ?? null : body.breakdown === null ? null : this.keyed(body.breakdown, current);
    const columns = { base_salary: sent('base_salary'), bonuses: sent('bonuses'), deductions: sent('deductions'), overtime: approved ?? sent('overtime'), breakdown: (breakdown ?? Prisma.DbNull) as Prisma.InputJsonValue };
    return { ...columns, employer_insurance: (body.breakdown === undefined ? undefined : employerShare(breakdown)) ?? float(current?.employer_insurance), net_salary: netOf({ ...columns, breakdown }) };
  }
  /** The form sends a line's name as its key. The real one is put back, because repaying advances goes by it. */
  private keyed(breakdown: unknown, current?: Salary): Item[] {
    const lines = linesOf(breakdown);
    if (!current) return lines;
    const keys = new Map([...LINE_KEYS, ...linesOf(current.breakdown).flatMap(({ key, label }) => (label && key !== undefined ? [[label, key] as const] : []))]);
    return lines.map((line) => (keys.has(line.key!) ? { ...line, key: keys.get(line.key!), label: line.key } : line));
  }

  @Post() @RequirePermission(VIEW, CREATE)
  async store(@Res() _res: Response) {
    this.mustSeeAll();
    const body = await this.read({ user_id: required(every(integer, this.employee())), ...period });
    const at = { user_id: BigInt(text(body.user_id)), year: Number(text(body.year)), month: Number(text(body.month)) };
    await this.mustBeInBranch('لا يمكنك الوصول إلى موظف خارج فرعك.', at.user_id);
    const now = this.hr.now();
    const salary = await this.hr.transaction(async (tx) => {
      await this.oneAtATime(tx, at.year, at.month);
      if (await this.payroll.locked(tx, at.user_id, at.year, at.month)) refuse('الراتب موجود بالفعل لهذه الفترة');
      return this.prisma.within(tx).salaries.create({ data: {
        ...at, ...(await this.figures(tx, body, at)), notes: text(body.notes) || null, payment_method: text(body.payment_method) || null, bank_account_id: idOf(body.bank_account_id), status: PENDING, processed_by: currentUser().id, created_at: now, updated_at: now,
      } });
    });
    return this.web.redirect(`${HOME}/${salary.id}`, { success: 'تم إنشاء الراتب بنجاح' });
  }
  /** Two people making the same month's salaries would otherwise collide on its one row for each person. */
  private oneAtATime = (tx: Tx, year: number, month: number) => tx.$queryRaw`select pg_advisory_xact_lock(hashtext(${`salaries:${currentUser().tenantId ?? 0}:${year}-${month}`}))::text`;

  @Put(':id') @RequirePermission(VIEW, EDIT)
  async update(@Res() _res: Response, @Param('id') id: string) {
    this.mustSeeAll();
    const NOT_OPEN = 'لا يمكن تعديل الرواتب المدفوعة';
    if ((await this.find(id)).status !== PENDING) refuse(NOT_OPEN);
    const body = await this.read({ change_reason: nullable(string(500)) });
    const values = (row: Salary) => Object.fromEntries(MONEY.map((key) => [key, float(row[key])]));
    await this.records.transaction(async ({ tx, after }) => {
      const row = await this.held(tx, BigInt(id));
      if (row.status !== PENDING) refuse(NOT_OPEN);
      const worked = body.use_calculation_from_schema;
      const kept = (key: 'notes' | 'payment_method') => (body[key] === undefined || (worked && body[key] === null) ? row[key] : text(body[key]) || null);
      const saved = await tx.salaries.update({ where: { id: row.id }, data: {
        ...(await this.figures(tx, body, row, row)), notes: kept('notes'), payment_method: kept('payment_method'), bank_account_id: body.bank_account_id === undefined && !worked ? row.bank_account_id : idOf(body.bank_account_id), processed_by: currentUser().id, updated_at: this.hr.now(),
      } });
      if (MONEY.some((key) => float(row[key]) !== float(saved[key]))) after.push(() => this.activity.audit({ type: 'App\\Models\\Salary', id: row.id, action: 'updated', before: values(row), after: values(saved), description: text(body.change_reason) || null }));
    });
    return this.web.redirect(`${HOME}/${id}`, { success: 'تم تحديث الراتب بنجاح' });
  }
  @Patch(':id') @RequirePermission(VIEW, EDIT) patch(@Res() res: Response, @Param('id') id: string) { return this.update(res, id); }

  @Delete(':id') @RequirePermission(VIEW, DELETE)
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    await this.find(id);
    try {
      await this.hr.transaction(async (tx) => {
        const row = await this.held(tx, BigInt(id));
        if (![PENDING, 'cancelled'].includes(row.status)) refuse('لا يمكن حذف الرواتب المدفوعة');
        if (await this.books.isPosted(row.id)) refuse('لا يمكن حذف الراتب لأنه مرتبط بقيد يومية مرحّل. حفاظاً على سلامة الدفاتر يرجى عدم الحذف.');
        await tx.salaries.delete({ where: { id: row.id } });
      });
    } catch (error) {
      const refusal = refusalIn(error);
      if (refusal === null) throw error;
      return this.web.back({ error: refusal });
    }
    return this.web.redirect(HOME, { success: 'تم حذف الراتب بنجاح' });
  }

  // Working salaries out

  /** Shows what a month would come to. Nothing is saved. */
  @Post('calculate-preview') @RequirePermission(CREATE)
  async preview(@Res() _res: Response) {
    const body = await validForm({ user_id: required(every(integer, this.employee())), ...period });
    const id = BigInt(text(body.user_id));
    await this.mustBeInBranch('لا يمكنك الوصول إلى موظف خارج فرعك.', id);
    if (!currentUser().seesSalaryOf(id)) throw new Refused();
    const result = await this.payroll.calculate((await this.prisma.db.users.findFirst({ where: { id } }))!, Number(text(body.year)), Number(text(body.month)));
    const { net_salary, base_salary, pay_basis, bonuses, overtime, total_deductions } = result.figures;
    return this.web.json({ message: 'تم الحساب بنجاح', breakdown_details: this.payroll.details(result), breakdown: result.breakdown, net_salary, base_salary, pay_basis, bonuses, overtime, total_deductions });
  }

  /** Works out one person's month and keeps it. */
  @Post('calculate') @RequirePermission(CREATE)
  async calculate(@Res() _res: Response) {
    this.mustSeeAll();
    const body = await validForm({ user_id: required(every(integer, this.employee())), ...period });
    const at = { user_id: BigInt(text(body.user_id)), year: Number(text(body.year)), month: Number(text(body.month)) };
    await this.mustBeInBranch('لا يمكنك الوصول إلى موظف خارج فرعك.', at.user_id);
    const [salary, isNew] = await this.hr.transaction(async (tx) => {
      await this.oneAtATime(tx, at.year, at.month);
      const row = await this.payroll.locked(tx, at.user_id, at.year, at.month);
      if (row && LOCKED.includes(row.status)) refuse('لا يمكن إعادة حساب راتب معتمد أو مصروف');
      const employee = (await this.prisma.within(tx).users.findFirst({ where: { id: at.user_id } }))!;
      const data = { ...this.payroll.columns(await this.payroll.calculate(employee, at.year, at.month, {}, tx)), updated_at: this.hr.now() };
      return [row ? await tx.salaries.update({ where: { id: row.id }, data }) : await this.prisma.within(tx).salaries.create({ data: { ...data, ...at, status: PENDING, processed_by: currentUser().id, created_at: data.updated_at } }), !row] as const;
    });
    await this.tellReady(at.year, at.month, Number(isNew));
    const person = await this.hr.people([salary.user_id, salary.processed_by]);
    const { tenant_id: _, ...row } = salary;
    const fixed = Object.fromEntries([...MONEY, 'employer_insurance' as const].map((key) => [key, salary[key].toFixed(2)]));
    return this.web.json({ message: 'تم حساب الراتب بنجاح', salary: { ...row, ...fixed, user: person(salary.user_id), processor: person(salary.processed_by) }, breakdown: partsOf(salary) });
  }

  @Post('bulk-calculate') @RequirePermission(CREATE)
  async calculateMany(@Res() _res: Response) {
    this.mustSeeAll();
    const body = await validForm((sent) => ({ ...period, user_ids: nullable(list), ...eachOf(sent, 'user_ids', { '': () => required(every(integer, this.employee())) }), department_id: nullable(every(integer, exists('departments', { ...this.hr.company(), deleted_at: null }))) }));
    const [year, month, department] = [Number(text(body.year)), Number(text(body.month)), idOf(body.department_id)];
    const chosen = linesOf(body.user_ids).map((id) => BigInt(id as string));
    await this.mustBeInBranch('لا يمكنك الوصول إلى موظف خارج فرعك.', ...chosen);
    const done = { calculated: 0, created: 0, skipped: 0 };
    await this.hr.transaction(async (tx) => {
      await this.oneAtATime(tx, year, month);
      const people = await this.prisma.within(tx).users.findMany({ where: chosen.length ? { id: { in: chosen } } : { status: WORKING, ...this.inBranch(), ...(department === null ? {} : { department_id: department }) }, orderBy: { id: 'asc' } });
      for (const employee of people) {
        const row = await this.payroll.locked(tx, employee.id, year, month);
        if (row && LOCKED.includes(row.status)) { done.skipped++; continue; }
        const data = { ...this.payroll.columns(await this.payroll.calculate(employee, year, month, {}, tx)), processed_by: currentUser().id, updated_at: this.hr.now() };
        if (row) await tx.salaries.update({ where: { id: row.id }, data });
        else { await this.prisma.within(tx).salaries.create({ data: { ...data, user_id: employee.id, year, month, status: PENDING, created_at: data.updated_at } }); done.created++; }
        done.calculated++;
      }
    }, LONG);
    await this.tellReady(year, month, done.created);
    return this.web.redirect(`${HOME}?year=${year}&month=${month}`, { success: `تم حساب ${done.calculated} راتب بنجاح${done.skipped ? ` (تم تخطي ${done.skipped} راتب موجود مسبقاً)` : ''}` });
  }

  @Post('generate') @RequirePermission(CREATE)
  async generate(@Res() _res: Response) {
    const now = this.hr.now();
    const body = await validForm({ year: nullable(every(integer, between(2020, 2030))), month: nullable(every(integer, between(1, 12))) });
    const [year, month] = [Number(text(body.year)) || now.getUTCFullYear(), Number(text(body.month)) || now.getUTCMonth() + 1];
    const people = await this.hr.transaction(async (tx) => {
      await this.oneAtATime(tx, year, month);
      const missing = await this.missing(year, month, tx);
      for (const employee of missing) {
        await tx.salaries.create({ data: {
          ...this.payroll.columns(await this.payroll.calculate(employee, year, month, {}, tx)), tenant_id: employee.tenant_id, user_id: employee.id, year, month, status: PENDING, notes: 'إنشاء يدوي من لوحة التحكم', processed_by: currentUser().id, created_at: now, updated_at: now,
        } });
      }
      return missing;
    }, LONG);
    await this.tellReady(year, month, people.length);
    return this.web.redirect(`${HOME}/inventory?year=${year}&month=${month}`, { success: `تم إنشاء ${people.length} سجل راتب بنجاح.` });
  }

  /** Whoever approves salaries hears of new ones. Working old ones out again says nothing. */
  private async tellReady(year: number, month: number, count: number) {
    if (count) await this.notifications.sendToHolders(APPROVE, { type: 'activity', title: 'رواتب جاهزة للصرف', message: `تم حساب ${count} راتب لشهر ${month}/${year} وهي بانتظار الاعتماد والصرف`, path: `${HOME}?status=pending&year=${year}&month=${month}`, label: 'فتح الرواتب', meta: { year, month } });
  }

  // Approving and paying

  /** Moves a salary on. A second press finds it moved already. */
  private async move(id: string, from: (status: string) => string | null, change: (row: Salary, work: Work) => Promise<Prisma.salariesUncheckedUpdateInput> | Prisma.salariesUncheckedUpdateInput, then?: (row: Salary, work: Work) => Promise<void>): Promise<Salary> {
    return this.records.transaction(async (work) => {
      const row = await this.held(work.tx, BigInt(id));
      const refusal = from(row.status);
      if (refusal !== null) refuse(refusal);
      const saved = await work.tx.salaries.update({ where: { id: row.id }, data: { ...(await change(row, work)), processed_by: currentUser().id, updated_at: this.hr.now() } });
      await then?.(saved, work);
      return saved;
    });
  }

  @Post(':id/approve') @RequirePermission(APPROVE)
  async approve(@Res() _res: Response, @Param('id') id: string) {
    await this.tellApproved([await this.move(id, (status) => (status === PENDING ? null : 'يمكن الموافقة على الرواتب قيد الانتظار فقط'), () => ({ status: 'approved' }))]);
    return this.web.redirect(`${HOME}/${id}`, { success: 'تم الموافقة على الراتب بنجاح' });
  }

  /** Those who pay salaries see the total. Accountants who may not open salaries hear of it without amounts. */
  private async tellApproved(rows: Salary[]) {
    const [first] = rows;
    if (!first) return;
    const months = [...new Set(rows.map((row) => `${row.month}/${row.year}`))];
    const one = months.length === 1;
    const base = { type: 'activity', meta: { status: 'approved', ...(one && { year: first.year, month: first.month }) }, path: `${HOME}?status=approved${one ? `&year=${first.year}&month=${first.month}` : ''}`, label: 'فتح الرواتب' } satisfies Partial<Message>;
    const words = `تم اعتماد ${rows.length} راتب لشهر ${months.join('، ')}`;
    const [payers, spenders, accountants] = await Promise.all([
      this.notifications.holders(APPROVE, null), this.notifications.holders('finance.expenses.approve', null),
      this.prisma.db.users.findMany({ where: { status: 'active', OR: [{ role: 'accountant' }, { user_role_user_role_user_idTousers: { some: { roles: { slug: 'accountant', deleted_at: null } } } }] }, select: { id: true } }),
    ]);
    const others = (ids: bigint[]) => [...new Set(ids)].filter((id) => id !== currentUser().id);
    await this.notifications.send(others(payers.filter((id) => spenders.includes(id))), { ...base, title: 'رواتب معتمدة بانتظار الصرف', message: `${words} بإجمالي ${money(sum(rows.map((row) => row.net_salary)))}` });
    for (const id of others([...accountants.map((row) => row.id), ...spenders]).filter((person) => !payers.includes(person))) {
      const opens = (await this.users.find(id))?.user.can('hr.salaries.view_all');
      await this.notifications.send([id], { ...base, title: 'رواتب معتمدة للإجراء المالي', message: words, ...(opens ? {} : { path: null, label: null }) });
    }
  }

  @Post(':id/mark-as-paid') @RequirePermission(APPROVE)
  async pay(@Res() _res: Response, @Param('id') id: string) {
    await this.find(id);
    const today = this.hr.today();
    const body = await validForm({ payment_date: nullable(every(date, upToToday(today))), payment_method: method, bank_account_id: await bankRule(this.ledger) });
    const [day, bank] = [parseDay(body.payment_date) ?? today, idOf(body.bank_account_id)];
    const salary = await this.move(id, (status) => (status === 'approved' ? null : 'لا يمكن صرف الراتب قبل اعتماده'), async (row, { tx }) => {
      const paying = text(body.payment_method) || row.payment_method;
      if (!paying) throw new ValidationError({ payment_method: ['طريقة الدفع مطلوبة عند صرف الراتب'] });
      return { status: 'paid', payment_date: day, payment_method: paying, fiscal_period_id: (await this.ledger.periodOf(tx, day))?.id ?? null, ...(bank === null ? {} : { bank_account_id: bank }) };
    }, (row, work) => this.books.paid(work, row));
    return this.web.redirect(`${HOME}/${id}`, { success: `تم تحديث حالة الراتب بنجاح${await this.openHoursNote([salary])}` });
  }
  /** Project hours nobody approved are left out of what the salary costs each project. */
  private hasOpenHours = async ({ user_id: userId, year, month }: Salary) => (await context().db.timesheets.count({ where: {
    user_id: userId, deleted_at: null, status: { notIn: ['approved', 'rejected'] }, project_id: { not: null }, hours: { gt: 0 }, date: { gte: new Date(Date.UTC(year, month - 1, 1)), lt: new Date(Date.UTC(year, month, 1)) },
  } })) > 0;

  private async openHoursNote(rows: Salary[]) {
    let count = 0;
    for (const row of rows) if (await this.hasOpenHours(row)) count++;
    return count ? ` — تنبيه: ${count} موظف لديه ساعات مشاريع غير معتمدة في شهر الراتب، فلن تدخل في توزيع تكلفته على المشاريع` : '';
  }

  // Several at once: those that are not at this step yet, or already past it, are left as they are

  private chosen = (sent: Record<string, unknown>) => ({ salary_ids: required(list), ...eachOf(sent, 'salary_ids', { '': () => required(exists('salaries', this.hr.company())) }) });
  private async heldMany(tx: Tx, body: Record<string, unknown>, status: string) {
    const ids = Object.values(body.salary_ids as object).map((id) => BigInt(text(id)));
    await tx.$queryRaw`select id from salaries where id in (${Prisma.join(ids)}) order by id for update`;
    return this.prisma.within(tx).salaries.findMany({ where: { id: { in: ids }, status, ...(currentUser().branchScope === null ? {} : { users_salaries_user_idTousers: { ...this.inBranch(), deleted_at: null } }) }, orderBy: { id: 'asc' } });
  }

  @Post('bulk-approve') @RequirePermission(APPROVE)
  async approveMany(@Res() _res: Response) {
    const body = await validForm(this.chosen);
    const rows = await this.hr.transaction(async (tx) => {
      const found = await this.heldMany(tx, body, PENDING);
      await tx.salaries.updateMany({ where: { id: { in: found.map((row) => row.id) } }, data: { status: 'approved', processed_by: currentUser().id, updated_at: this.hr.now() } });
      return found;
    });
    await this.tellApproved(rows);
    const message = `تم الموافقة على ${rows.length} راتب بنجاح`;
    return web().inertia || !web().wantsJson ? this.web.redirect(HOME, { success: message }) : this.web.json({ success: true, message, approved_count: rows.length, salary_ids: rows.map((row) => row.id) });
  }

  /** All of them or none: one entry that cannot be written leaves every salary unpaid. */
  @Post('bulk-mark-as-paid') @RequirePermission(APPROVE)
  async payMany(@Res() _res: Response) {
    const today = this.hr.today();
    const bank = await bankRule(this.ledger);
    const body = await validForm((sent) => ({ ...this.chosen(sent), payment_date: nullable(every(date, upToToday(today))), payment_method: method, bank_account_id: bank }));
    const [day, account, paying] = [parseDay(body.payment_date) ?? today, idOf(body.bank_account_id), text(body.payment_method) || null];
    const rows = await this.records.transaction(async (work) => {
      const found = await this.heldMany(work.tx, body, 'approved');
      if (!paying && found.some((row) => !row.payment_method)) throw new ValidationError({ payment_method: ['بعض الرواتب بلا طريقة دفع؛ حدد طريقة الدفع للصرف'] });
      const period = (await this.ledger.periodOf(work.tx, day))?.id ?? null;
      for (const row of found) {
        await this.books.paid(work, await work.tx.salaries.update({ where: { id: row.id }, data: {
          status: 'paid', payment_date: day, payment_method: row.payment_method || paying, fiscal_period_id: period, bank_account_id: row.bank_account_id ?? account, processed_by: currentUser().id, updated_at: this.hr.now(),
        } }));
      }
      return found;
    }, LONG);
    return this.web.redirect(HOME, { success: `تم تحديث حالة ${rows.length} راتب بنجاح${await this.openHoursNote(rows)}` });
  }

  @Post(':id/cancel') @RequirePermission(DELETE)
  async cancel(@Res() _res: Response, @Param('id') id: string) {
    await this.find(id);
    const { reason } = await validForm({ reason: required(string(500)) });
    await this.move(id, (status) => (status === 'paid' ? 'لا يمكن إلغاء الراتب المدفوع' : null), (row) => ({ status: 'cancelled', notes: `${row.notes ? `${row.notes}\n` : ''}سبب الإلغاء: ${text(reason)}` }));
    return this.web.redirect(`${HOME}/${id}`, { success: 'تم إلغاء الراتب بنجاح' });
  }
}
