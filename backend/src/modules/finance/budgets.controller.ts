import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { budgets, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { NOT_FOUND_MESSAGE, ValidationError } from '../../common/errors';
import { Exports } from '../../common/exports.service';
import { keyIn, numberIn, wordsOrNull } from '../../common/imports.service';
import { amount, between, Check, every, formBody, integer, nullable, oneOf, plainForm, required, string, text } from '../../common/fields';
import { round } from '../../common/numbers';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { all, any, Sql } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { asked } from '../inventory/lookups';
import type { Account } from './books';
import { FinanceSheets } from './finance-sheets.service';
import { FinanceLists } from './lists';
import type { MoneyReports } from './money-reports';
import { BUDGET_TYPES } from './overview';

const { sql } = Prisma;
const [DASHBOARD, VIEW] = ['finance.dashboard.view', 'finance.budgets.view'];
const STATUSES: Record<string, string> = { draft: 'مسودة', approved: 'معتمدة' };
/** The page of the paper behind a line, and who may open it. */
const PAGES: Record<string, [permission: string, path: string]> = {
  expense: ['finance.expenses.view', '/finance/expenses/'], expense_payment: ['finance.expenses.view', '/finance/expenses/'], invoice: ['finance.invoices.view', '/finance/invoices/'], payment: ['finance.payments.view', '/finance/payments/'],
  salary: ['hr.salaries.view', '/hr/salaries/'], petty_cash: ['finance.petty_cash.view', '/finance/petty-cash/'], 'App\\Models\\Custody': ['finance.custodies.view', '/custodies/'],
};
/** Laravel's `between`, which has words of its own. */
const span = (min: number, max: number): Check => (value, label) => (/^\d+$/.test(text(value)) && !between(min, max)(value, label) ? null : `يجب أن تكون قيمة ${label} بين ${min} و ${max}.`);
interface Named { project: { name: string; budget: Prisma.JsonValue } | null; account: Pick<Account, 'account_code' | 'account_name'> | null }

const SHEET = ['النوع', 'السنة', 'الربع', 'المشروع', 'رقم الحساب', 'المبلغ', 'سبب الانحراف'];

/** Budgets against what was really spent. */
@Controller('finance/budgets')
@Screen('signed-in')
@RequirePermission(DASHBOARD, VIEW)
export class BudgetsController {
  constructor(private readonly web: WebService, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly exports: Exports, private readonly sheets: FinanceSheets) {}
  private get scope() { return this.lists.scope; }

  /** A project's budget is of its project's branch. One without a branch is not shown to a user kept to one. */
  private ofBranch(branch: bigint | null): Sql {
    if (branch === null) return sql`true`;
    const project = (where: Sql) => sql`exists (select 1 from projects p where p.id = t.project_id and ${this.scope.rows('projects', 'p', true)} and ${where})`;
    return this.scope.locked() === null ? any(project(sql`p.branch_id = ${branch}`), sql`t.project_id is null`, project(sql`p.branch_id is null`)) : project(sql`p.branch_id = ${branch}`);
  }
  private open() { if (currentUser().isMoneyBlind) throw new Refused(); }
  private async find(id: string): Promise<budgets> {
    const row = await this.scope.find<budgets>('budgets', id);
    const locked = this.scope.locked();
    if (locked !== null && !(await context().db.$queryRaw<unknown[]>`select 1 from budgets t where t.id = ${row.id} and ${this.ofBranch(locked)}`).length) throw new NotFound(NOT_FOUND_MESSAGE);
    return row;
  }

  private async named(plan: budgets): Promise<Named> {
    const { db } = context();
    const [[project], [account]] = [
      plan.project_id === null ? [] : await db.$queryRaw<NonNullable<Named['project']>[]>`select p.name, p.budget from projects p where p.id = ${plan.project_id} and ${this.scope.rows('projects', 'p', true)}`,
      plan.account_id === null ? [] : await db.$queryRaw<NonNullable<Named['account']>[]>`select a.account_code, a.account_name from chart_of_accounts a where a.id = ${plan.account_id} and ${this.scope.rows('chart_of_accounts', 'a')}`,
    ];
    return { project: project ?? null, account: account ?? null };
  }
  private async row(plan: budgets, money: MoneyReports, branch: bigint | null) {
    const [{ project, account }, actual, planned] = [await this.named(plan), await money.budgetActual(plan, branch), Number(plan.amount)];
    const variance = round(actual - planned);
    const total = (project?.budget as { total?: unknown } | null)?.total;
    return {
      id: plan.id, type: plan.type, type_label: BUDGET_TYPES[plan.type], quarter: plan.quarter, target: [project?.name, account && `${account.account_code} - ${account.account_name}`].filter(Boolean).join(' — '), status: plan.status,
      status_label: STATUSES[plan.status] ?? plan.status, amount: planned, actual, variance, percent: planned > 0 ? round((variance / planned) * 100, 1) : null,
      // Selling more than planned is good; spending more is not.
      adverse: plan.type === 'sales' ? variance < 0 : variance > 0, project_budget: total === undefined || total === null ? null : Number(total), variance_reason: plan.variance_reason,
    };
  }

  /** What the address asks for, and the budgets it finds. */
  private async found() {
    this.open();
    const branch = await this.scope.current();
    const [year, period, type] = [asked('year'), asked('period'), asked('type')];
    const filters: { year: number; period?: string | null; type?: string | null } = { ...('period' in web().req.query && { period: ['yearly', '1', '2', '3', '4'].includes(period) ? period : null }), ...('type' in web().req.query && { type: type in BUDGET_TYPES ? type : null }), year: /^2(0\d\d|100)$/.test(year) ? Number(year) : Number(this.lists.today().slice(0, 4)) };
    const plans = await context().db.$queryRaw<budgets[]>`select t.* from budgets t where ${all(
      this.scope.rows('budgets', 't'), this.ofBranch(branch), sql`t.year = ${filters.year}`, filters.type ? sql`t.type = ${type}` : sql`true`, !filters.period ? sql`true` : period === 'yearly' ? sql`t.quarter is null` : sql`t.quarter = ${Number(period)}`,
    )} order by t.type, t.quarter nulls last, t.id`;
    const money = this.lists.money(await this.lists.books(branch));
    const rows = [];
    for (const plan of plans) rows.push(await this.row(plan, money, branch));
    return { rows, filters };
  }
  @Get()
  async index(@Res() _res: Response) {
    return this.web.page('Finance/Budgets/Index', { ...(await this.found()), types: BUDGET_TYPES, can: { ...this.lists.can('budgets'), approve: currentUser().can('finance.budgets.approve') } });
  }

  @Get('export')
  async export(@Res() _res: Response) {
    await this.exports.format();
    const { rows, filters: { year } } = await this.found();
    return this.exports.table('الموازنات', `budgets_${year}`, ['النوع', 'البند', 'الفترة', 'الحالة', 'الموازنة', 'الفعلي', 'الانحراف', 'النسبة %', 'سبب الانحراف'], rows.map((row) => [
      row.type_label, row.target, row.quarter ? `الربع ${row.quarter}` : 'سنوية', row.status_label, row.amount, row.actual, row.variance, row.percent, row.variance_reason,
    ]), { السنة: year }, { heading: `الموازنة مقابل الفعلي ${year}` });
  }

  @Get('create') @RequirePermission(DASHBOARD, VIEW, 'finance.budgets.create')
  create(@Res() _res: Response) { return this.screen(null); }
  @Get(':id/edit') @RequirePermission(DASHBOARD, VIEW, 'finance.budgets.edit')
  async edit(@Res() _res: Response, @Param('id') id: string) { return this.screen(await this.find(id)); }

  private async screen(plan: budgets | null) {
    this.open();
    return this.web.page('Finance/Budgets/Form', {
      budget: plan && { id: plan.id, type: plan.type, year: plan.year, quarter: plan.quarter, project_id: plan.project_id, account_id: plan.account_id, amount: Number(plan.amount), variance_reason: plan.variance_reason }, types: BUDGET_TYPES,
      projects: await context().db.$queryRaw<object[]>`select t.id, t.name, t.code, t.budget from projects t where ${this.scope.rows('projects', 't')} order by t.name, t.id`,
      accounts: (await this.lists.accounts(sql`t.account_type = 'expenses'`)).map(({ id, account_code, account_name }) => ({ id, account_code, account_name })),
    });
  }

  /** The lines that make up what was spent. */
  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    this.open();
    const plan = await this.find(id);
    const [branch, user] = [await this.scope.current(), currentUser()];
    const money = this.lists.money(await this.lists.books(branch));
    const lines = await context().db.$queryRaw<{ entry_id: bigint; entry_number: string; entry_date: Date; account_code: string; account_name: string; about: string; net: Prisma.Decimal; type: string | null; paper: bigint | null }[]>`
      select e.id as entry_id, e.entry_number, e.entry_date, a.account_code, a.account_name, coalesce(l.description, e.description) as about, l.debit_amount - l.credit_amount as net, coalesce(o.reference_type, e.reference_type) as type, coalesce(o.reference_id, e.reference_id) as paper
      ${await money.budgetLines(plan, branch)} order by e.entry_date, l.id`;
    return this.web.page('Finance/Budgets/Show', {
      budget: { ...(await this.row(plan, money, branch)), year: plan.year, approver_name: (await this.lists.people([plan.approved_by]))(plan.approved_by)?.name ?? null, approved_at: plan.approved_at && dayText(plan.approved_at) },
      lines: lines.map((line) => {
        const [permission, path] = PAGES[line.type ?? ''] ?? [];
        return {
          entry_id: line.entry_id, entry_number: line.entry_number, date: dayText(line.entry_date), description: line.about, account: `${line.account_code} - ${line.account_name}`, amount: round(plan.type === 'sales' ? -Number(line.net) : Number(line.net)),
          entry_url: user.can('finance.journal_entries.view') ? `/finance/journal-entries/${line.entry_id}` : null, source_url: permission && line.paper && user.can(permission) ? `${path}${line.paper}` : null,
        };
      }),
    });
  }

  @Post() @RequirePermission(DASHBOARD, VIEW, 'finance.budgets.create')
  async store(@Res() _res: Response) {
    await this.scope.mayWrite();
    const { year } = await this.add();
    return this.web.redirect(`/finance/budgets?year=${year}`, { success: 'تم إنشاء الموازنة بنجاح' });
  }
  private async add() {
    const data = await this.form(null);
    const now = this.records.now();
    return context().db.budgets.create({ data: { ...data, tenant_id: currentUser().tenantId, status: 'draft', created_at: now, updated_at: now } });
  }

  @Get('import/template') @RequirePermission(DASHBOARD, 'finance.budgets.create')
  template(@Res() _res: Response) {
    return this.exports.sheets('budgets-template', [{ title: 'الموازنات', columns: SHEET, rows: [[BUDGET_TYPES.salaries, Number(this.lists.today().slice(0, 4)), '', '', '', 100000, '']] }]);
  }
  /** Drafts that wait for approval, as those entered by hand. */
  @Post('import') @RequirePermission(DASHBOARD, 'finance.budgets.create')
  async import(@Res() _res: Response) {
    this.open();
    await this.scope.mayWrite();
    const { sheets } = this;
    return sheets.file.rows(SHEET.length, async ([type, year, quarter, project, account, sum, reason]) => sheets.row({
      type: keyIn(BUDGET_TYPES, type), year, quarter, project_id: await sheets.idOf('projects', ['code', 'name'], project, 'المشروع'),
      // A budget may be on a general account: what was spent is added up from those under it.
      account_id: await sheets.idOf('chart_of_accounts', ['account_code'], account, 'حساب المصروف', sql`t.account_type = 'expenses'`), amount: numberIn(sum), variance_reason: wordsOrNull(reason),
    }, () => this.add()), SHEET);
  }

  @Put(':id') @RequirePermission(DASHBOARD, VIEW, 'finance.budgets.edit')
  async update(@Res() _res: Response, @Param('id') id: string) {
    const plan = await this.find(id);
    await this.scope.mayWrite(plan);
    const data = await this.form(plan);
    // Another amount or another meaning is no longer what was approved.
    const changed = Number(plan.amount) !== Number(data.amount) || (['type', 'year', 'quarter', 'project_id', 'account_id'] as const).some((key) => plan[key] !== data[key]);
    await context().db.budgets.update({ where: { id: plan.id }, data: { ...data, ...(changed && plan.status === 'approved' && { status: 'draft', approved_by: null, approved_at: null }), updated_at: this.records.now() } });
    return this.web.redirect(`/finance/budgets?year=${data.year}`, { success: 'تم تحديث الموازنة بنجاح' });
  }
  @Patch(':id') @RequirePermission(DASHBOARD, VIEW, 'finance.budgets.edit')
  patch(@Res() res: Response, @Param('id') id: string) { return this.update(res, id); }

  @Post(':id/approve') @RequirePermission(DASHBOARD, 'finance.budgets.approve')
  async approve(@Res() _res: Response, @Param('id') id: string) {
    this.open();
    const plan = await this.find(id);
    await this.scope.mayWrite(plan);
    const now = this.records.now();
    await context().db.budgets.update({ where: { id: plan.id }, data: { status: 'approved', approved_by: currentUser().id, approved_at: now, updated_at: now } });
    return this.web.back({ success: 'تم اعتماد الموازنة' });
  }

  @Delete(':id') @RequirePermission(DASHBOARD, VIEW, 'finance.budgets.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    this.open();
    const plan = await this.find(id);
    await this.scope.mayWrite(plan);
    const now = this.records.now();
    await context().db.budgets.update({ where: { id: plan.id }, data: { deleted_at: now, updated_at: now } });
    return this.web.back({ success: 'تم حذف الموازنة بنجاح' });
  }

  private async form(plan: budgets | null) {
    this.open();
    const type = text(formBody().type);
    const { among } = this.scope;
    const body = await plainForm({
      type: required(oneOf(...Object.keys(BUDGET_TYPES))), year: required(every(integer, span(2000, 2100))), quarter: nullable(every(integer, span(1, 4))), project_id: (type === 'project' ? required : nullable)(among('projects')),
      account_id: (type === 'expense' ? required : nullable)(among('chart_of_accounts', sql`t.account_type = 'expenses'`)), amount: required(amount(0, 9_999_999_999_999)), variance_reason: nullable(string(2000)),
    }, { project_id: 'اختر المشروع', account_id: 'اختر بند المصروف', amount: 'مبلغ الموازنة مطلوب' });
    // What does not belong to the type is emptied, so that it never narrows what was spent.
    const data = {
      type, year: Number(body.year), quarter: body.quarter ? Number(body.quarter) : null, project_id: ['stores', 'training'].includes(type) ? null : idOf(body.project_id), account_id: ['project', 'expense'].includes(type) ? idOf(body.account_id) : null,
    };
    const { tenantId } = currentUser();
    if (await context().db.budgets.count({ where: { ...data, deleted_at: null, ...(tenantId === null ? {} : { tenant_id: tenantId }), ...(plan && { id: { not: plan.id } }) } })) throw new ValidationError({ amount: ['توجد موازنة لنفس البند والفترة'] });
    return { ...data, amount: new Prisma.Decimal(text(body.amount)), ...('variance_reason' in body && { variance_reason: body.variance_reason === null ? null : text(body.variance_reason) }) };
  }
}
