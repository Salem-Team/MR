import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { petty_cashes, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { amount, Check, date, every, flag, formBody, nullable, oneOf, required, string, text, validForm } from '../../common/fields';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { Upload } from '../../common/uploads';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { all, any } from '../clients/client-scope';
import { fileUrl } from '../clients/documents';
import { ClientRecords } from '../clients/records.service';
import { asked, contains, flagged, minutes } from '../inventory/lookups';
import { StockService } from '../inventory/stock.service';
import { NON_CASH, LedgerService } from './ledger.service';
import { askedDay, FinanceLists } from './lists';
import { dayMonthYear, exchangeRate, idIn, PAY_METHODS, readForm, UNKNOWN, upTo, wholeId } from './paper-form';
import { receipt } from './paper-files';
import { PettyCashService } from './petty-cash.service';

const { sql, raw } = Prisma;
const [DASHBOARD, VIEW, CREATE, EDIT, APPROVE] = ['finance.dashboard.view', 'finance.petty_cash.view', 'finance.petty_cash.create', 'finance.petty_cash.edit', 'finance.petty_cash.approve'];
const HOME = '/finance/petty-cash';
const STATUSES: Record<string, [label: string, color: string]> = {
  pending: ['قيد المراجعة', 'bg-yellow-100 text-yellow-800'], approved: ['موافق عليه', 'bg-green-100 text-green-800'], rejected: ['مرفوض', 'bg-red-100 text-red-800'], reimbursed: ['تم السداد', 'bg-blue-100 text-blue-800'],
};
const OTHER: [string, string] = [UNKNOWN, 'bg-gray-100 text-gray-800'];
const CATEGORIES: Record<string, string> = { food: 'طعام ومشروبات', supplies: 'مستلزمات مكتبية', transportation: 'مواصلات', communication: 'اتصالات', maintenance: 'صيانة', utilities: 'خدمات', other: 'أخرى' };
const SORTS = [
  'payment_method', 'bank_account_id', 'project_id', 'cost_center_id', 'expense_number', 'expense_date', 'description', 'amount', 'currency', 'employee_name', 'category', 'receipt_notes', 'receipt_file', 'status', 'created_by', 'approved_by', 'approved_at', 'reimbursed_by', 'reimbursed_at',
  'rejection_reason', 'exchange_rate', 'id', 'created_at', 'updated_at',
];
const CLOSED = 'لا يمكن تعديل المصروفات المعتمدة أو المرفوضة';
const byBytes = (a: string, b: string) => Buffer.compare(Buffer.from(a), Buffer.from(b));

/** Small expenses that employees paid and are given back. */
@Controller('finance/petty-cash')
@Screen('signed-in')
@RequirePermission(DASHBOARD, VIEW)
export class PettyCashController {
  constructor(private readonly web: WebService, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly petty: PettyCashService, private readonly ledger: LedgerService, private readonly stock: StockService) {}
  private get scope() { return this.lists.scope; }
  private find = (id: string) => this.scope.find<petty_cashes>('petty_cashes', id);
  private refused(field: string, message: string, id?: bigint) { web().session.flashErrors({ [field]: [message] }); return id === undefined ? this.web.back() : this.web.redirect(`${HOME}/${id}`); }

  private async shown(rows: petty_cashes[]) {
    const person = await this.lists.people(rows.flatMap((row) => [row.created_by, row.approved_by, row.reimbursed_by]));
    return rows.map((row) => {
      const [label, color] = STATUSES[row.status] ?? OTHER;
      return {
        id: row.id, expense_number: row.expense_number, expense_date: dayText(row.expense_date), description: row.description, amount: Number(row.amount), currency: row.currency, exchange_rate: Number(row.exchange_rate), employee_name: row.employee_name, category: row.category,
        category_label: CATEGORIES[row.category ?? ''] ?? row.category ?? UNKNOWN, payment_method: row.payment_method, status: row.status, status_label: label, status_color: color, creator: person(row.created_by)?.name ?? null, approver: person(row.approved_by)?.name ?? null, reimbursed_by: person(row.reimbursed_by)?.name ?? null,
      };
    });
  }
  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const { db } = context();
    const [perPage, search, status, category, employee, from, to] = [perPageOf(req, 15), asked('search'), asked('status'), asked('category'), asked('employee'), askedDay('date_from'), askedDay('date_to')];
    const own = this.scope.rows('petty_cashes', 't');
    const column = SORTS.includes(asked('sort')) ? asked('sort') : 'expense_date';
    const { rows, total } = await this.lists.page<petty_cashes>('petty_cashes', all(
      own, search ? contains(search, 't.expense_number', 't.description', 't.employee_name', 't.category') : sql`true`, status ? sql`t.status = ${status}` : sql`true`, category ? sql`t.category = ${category}` : sql`true`, employee ? contains(employee, 't.employee_name') : sql`true`,
      from ? sql`t.expense_date >= ${from}::date` : sql`true`, to ? sql`t.expense_date <= ${to}::date` : sql`true`,
    ), sql`t.${raw(column)} ${raw(asked('direction') === 'asc' ? 'asc nulls first' : 'desc nulls last')}, t.id desc`, perPage);
    const sums = await db.$queryRaw<{ status: string; n: bigint; total: Prisma.Decimal }[]>`select t.status, count(*) as n, sum(t.amount * t.exchange_rate) as total from petty_cashes t where ${own} group by t.status`;
    const of = (state: string) => sums.find((row) => row.status === state);
    const spent = (row: { total: Prisma.Decimal } | undefined) => (row ? row.total.toFixed(8) : 0);
    const everything = sums.length ? { total: sums.reduce((sum, row) => sum.plus(row.total), new Prisma.Decimal(0)) } : undefined;
    const values = async (name: 'category' | 'employee_name') => (await db.$queryRaw<{ value: string | null }[]>`select distinct t.${raw(name)} as value from petty_cashes t where ${own}`).map((row) => row.value).filter((value): value is string => Boolean(value) && value !== '0').sort(byBytes);
    const shown = await this.shown(rows);
    return this.web.page('Finance/PettyCash/Index', {
      expenses: paginate(req, rows.map((row, i) => ({ ...shown[i], approved_at: row.approved_at && dayText(row.approved_at), reimbursed_at: row.reimbursed_at && dayText(row.reimbursed_at), created_at: row.created_at && dayText(row.created_at), created_at_formatted: dayMonthYear(row.created_at) })), total, perPage),
      stats: {
        total: sums.reduce((sum, row) => sum + Number(row.n), 0), ...Object.fromEntries(Object.keys(STATUSES).map((state) => [state, Number(of(state)?.n ?? 0)])),
        total_amount: spent(everything), pending_amount: spent(of('pending')), approved_amount: spent(of('approved')), reimbursed_amount: spent(of('reimbursed')),
      },
      categories: await values('category'), employees: await values('employee_name'), filters: filtersOf(req, ['search', 'status', 'category', 'employee', 'date_from', 'date_to']), can: this.lists.can('petty_cash'),
    });
  }

  /** Projects the user works on, in the user's own branch, and the one already chosen. */
  private pickable = (keep: bigint | null) => any(all(this.stock.accessibleProjects(), this.scope.limit('projects', this.scope.locked())), keep === null ? sql`false` : sql`projects.id = ${keep}`);
  private async options(keep: petty_cashes | null) {
    const { db } = context();
    const people = await db.$queryRaw<{ name: string }[]>`select distinct t.name from users t where ${this.scope.rows('users', 't')} and t.role <> 'client'`;
    return {
      employees: people.map((row) => row.name).sort(byBytes), costCenters: await this.lists.costCenters([keep?.cost_center_id ?? null]),
      projects: await db.$queryRaw<object[]>`select projects.id, projects.name from projects where projects.deleted_at is null and ${this.lists.clientScope.own('projects')} and (${this.pickable(keep?.project_id ?? null)}) order by projects.name, projects.id`,
    };
  }
  @Get('create') @RequirePermission(DASHBOARD, VIEW, CREATE)
  async create(@Res() _res: Response) { return this.web.page('Finance/PettyCash/Create', await this.options(null)); }

  @Get(':id/edit') @RequirePermission(DASHBOARD, VIEW, EDIT)
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    if (row.status !== 'pending') return this.refused('edit', CLOSED, row.id);
    const { expense_number, description, currency, employee_name, category, receipt_notes, payment_method, bank_account_id, project_id, cost_center_id, receipt_file } = row;
    return this.web.page('Finance/PettyCash/Edit', {
      expense: {
        id: row.id, expense_number, expense_date: dayText(row.expense_date), description, amount: Number(row.amount), currency, exchange_rate: Number(row.exchange_rate), employee_name, category, receipt_notes, payment_method, bank_account_id, project_id, cost_center_id, receipt_file, receipt_file_url: receipt_file && fileUrl(receipt_file),
      }, ...(await this.options(row)),
    });
  }
  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    const user = currentUser();
    return this.web.page('Finance/PettyCash/Show', {
      can: { approve: user.can(APPROVE), reimburse: user.can(EDIT) },
      expense: {
        ...(await this.shown([row]))[0], receipt_notes: row.receipt_notes, bank_account_id: row.bank_account_id, receipt_file: row.receipt_file, receipt_file_url: row.receipt_file && fileUrl(row.receipt_file), rejection_reason: row.rejection_reason,
        approved_at: minutes(row.approved_at), reimbursed_at: minutes(row.reimbursed_at), created_at: minutes(row.created_at), updated_at: minutes(row.updated_at),
      },
    });
  }

  private banks = async () => (await this.ledger.linked(context().db, currentUser().tenantId, 'bank')).map((bank) => String(bank.id));
  private among = (banks: string[]) => every(wholeId(() => null), (value, label) => (banks.includes(text(value)) ? null : `قيمة ${label} غير مدعومة.`));
  private async form(row: petty_cashes | null = null) {
    const banks = await this.banks();
    const project: Check = async (value) => ((await context().db.$queryRaw<unknown[]>`select 1 from projects where projects.id = ${BigInt(text(value))} and projects.deleted_at is null and ${this.lists.clientScope.own('projects')} and (${this.pickable(row?.project_id ?? null)})`).length ? null : 'المشروع المختار غير متاح.');
    const body = await validForm((sent) => ({
      expense_date: required(date), description: required(string(255)), amount: required(amount(0.01, 99_999_999.99)), currency: required(string(3)), ...exchangeRate(sent), employee_name: required(string(255)), category: upTo(100), project_id: nullable(wholeId(project)), cost_center_id: idIn(this.scope, 'cost_centers'),
      payment_method: nullable(oneOf(...PAY_METHODS, 'other')), bank_account_id: (NON_CASH.includes(text(sent.payment_method)) && banks.length > 1 ? required : nullable)(this.among(banks)), receipt_notes: nullable(string()), remove_receipt: nullable(flag), receipt_file: nullable(receipt(2048)),
    }));
    const data = readForm<petty_cashes>(body, {
      expense_date: 'day', description: 'text', amount: 'number', currency: 'text', exchange_rate: 'number', employee_name: 'text', category: 'text', project_id: 'id', cost_center_id: 'id', payment_method: 'text', bank_account_id: 'id', receipt_notes: 'text',
    });
    return { data, sent: body.receipt_file instanceof Upload ? body.receipt_file : null, drop: flagged(formBody().remove_receipt) };
  }
  @Post() @RequirePermission(DASHBOARD, VIEW, CREATE)
  async store(@Res() _res: Response) {
    await this.scope.mayWrite();
    const { data, sent } = await this.form();
    const row = await this.petty.save(null, data, sent);
    return this.web.redirect(`${HOME}/${row.id}`, { success: 'تم إنشاء مصروف النثريات بنجاح' });
  }
  @Put(':id') @RequirePermission(DASHBOARD, VIEW, EDIT)
  async update(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    if (row.status !== 'pending') return this.refused('update', CLOSED, row.id);
    const { data, sent, drop } = await this.form(row);
    await this.petty.save(row, data, sent, drop);
    return this.web.redirect(`${HOME}/${row.id}`, { success: 'تم تحديث مصروف النثريات بنجاح' });
  }
  @Patch(':id') @RequirePermission(DASHBOARD, VIEW, EDIT)
  patch(@Res() res: Response, @Param('id') id: string) { return this.update(res, id); }
  @Delete(':id') @RequirePermission(DASHBOARD, VIEW, 'finance.petty_cash.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    if (row.status !== 'pending') return this.web.redirect(HOME, { error: 'لا يمكن حذف المصروفات المعتمدة أو المرفوضة' });
    if (await this.petty.isPosted(row)) return this.web.redirect(HOME, { error: 'لا يمكن حذف مصروف النثريات لأنه مرتبط بقيد يومية مرحّل. حفاظاً على سلامة الدفاتر يرجى عدم الحذف.' });
    await this.petty.move(row, 'pending', { deleted_at: this.records.now() });
    return this.web.redirect(HOME, { success: 'تم حذف مصروف النثريات بنجاح' });
  }

  @Post(':id/approve') @RequirePermission(DASHBOARD, APPROVE)
  async approve(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    if (!(await this.petty.move(row, 'pending', { status: 'approved', approved_by: currentUser().id, approved_at: this.records.now() }))) return this.refused('approve', 'لا يمكن اعتماد هذا المصروف');
    return this.web.back({ success: 'تم اعتماد المصروف بنجاح' });
  }
  @Post(':id/reject') @RequirePermission(DASHBOARD, APPROVE)
  async reject(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    const refused = () => this.refused('reject', 'لا يمكن رفض هذا المصروف');
    if (row.status !== 'pending') return refused();
    const { rejection_reason: reason } = await validForm({ rejection_reason: required(string(500)) });
    if (!(await this.petty.move(row, 'pending', { status: 'rejected', approved_by: currentUser().id, approved_at: this.records.now(), rejection_reason: text(reason) }))) return refused();
    return this.web.back({ success: 'تم رفض المصروف' });
  }
  @Post(':id/reimburse') @RequirePermission(DASHBOARD, EDIT)
  async reimburse(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    const refused = () => this.refused('reimburse', 'لا يمكن سداد هذا المصروف');
    if (row.status !== 'approved') return refused();
    const { bank_account_id: bank } = await validForm({ bank_account_id: nullable(this.among(await this.banks())) });
    return (await this.petty.reimburse(row, bank ? BigInt(text(bank)) : row.bank_account_id)) ? this.web.back({ success: 'تم سداد المصروف بنجاح' }) : refused();
  }
}
