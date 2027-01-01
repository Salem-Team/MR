import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { bank_accounts, expenses, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { Exports } from '../../common/exports.service';
import { dayIn, keyIn, numberIn, wordsOrNull } from '../../common/imports.service';
import { dayText } from '../../common/dates';
import { Check, date, every, formBody, nullable, oneOf, plainForm, required, say, string, text, validForm } from '../../common/fields';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { PublicFiles } from '../../common/public-files';
import { namedByKind, Upload } from '../../common/uploads';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { all } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { asked, contains, flagged, minutes } from '../inventory/lookups';
import { FinanceSheets } from './finance-sheets.service';
import { LedgerService } from './ledger.service';
import { FinanceLists, Option } from './lists';
import { dayMonthYear, exchangeRate, EXCHANGE_RATE, idIn, METHOD_LABELS, mustBeAllowed, paid, PAY_METHODS, readForm, UNKNOWN, upTo, wholeId } from './paper-form';
import { receipt } from './paper-files';
import { SPENT } from './paper-postings.service';
import { PapersService } from './papers.service';

const { sql } = Prisma;
const DASHBOARD = 'finance.dashboard.view';
const [VIEW, CREATE, EDIT, APPROVE] = ['finance.expenses.view', 'finance.expenses.create', 'finance.expenses.edit', 'finance.expenses.approve'];
const HOME = '/finance/expenses';
export const STATUSES: Record<string, string> = { draft: 'مسودة', pending: 'قيد المراجعة', approved: 'موافق عليه', rejected: 'مرفوض', paid: 'مدفوعة' };
const METHODS = { ...METHOD_LABELS, cash: 'نقد', custody: UNKNOWN };
const SORTS = [
  'id', 'created_at', 'updated_at', 'tenant_id', 'expense_number', 'category', 'description', 'amount', 'currency', 'status', 'expense_date', 'receipt_number', 'receipt_file', 'notes', 'created_by', 'approved_by', 'approved_at', 'rejected_at', 'rejection_reason', 'paid_by', 'paid_at', 'fiscal_period_id',
  'account_id', 'analysis_id', 'bank_account_id', 'payment_method', 'project_id', 'department_id', 'cost_center_id', 'supplier_id', 'exchange_rate',
];
/** Categories taken from a project's bill of quantities start with this. */
const BOQ = 'مقايسة: ';
const NEEDED = {
  category: 'فئة المصروف مطلوبة', payment_method: 'طريقة الدفع مطلوبة عند الصرف', description: 'وصف المصروف مطلوب', amount: 'المبلغ مطلوب', expense_date: 'تاريخ المصروف مطلوب', currency: 'العملة مطلوبة', exchange_rate: EXCHANGE_RATE,
};
type Account = { id: bigint; account_code: string; account_name: string };
const labelOf = (method: string | null) => (method ? (METHODS as Record<string, string>)[method] ?? UNKNOWN : null);

const SHEET = ['التاريخ', 'البيان', 'الفئة', 'المبلغ', 'طريقة الدفع', 'رقم الحساب', 'المشروع', 'مركز التكلفة', 'المورد', 'رقم الإيصال', 'ملاحظات'];
const SHEET_CATEGORIES = { operating: 'مصروفات تشغيلية', administrative: 'مصروفات إدارية', marketing: 'مصروفات تسويقية', maintenance: 'مصروفات صيانة', travel: 'مصروفات سفر', other: 'مصروفات أخرى' };
const SHEET_METHODS = { cash: 'نقدي', bank_transfer: 'تحويل بنكي', instapay: 'إنستاباي', credit_card: 'بطاقة ائتمانية', cheque: 'شيك', online: 'دفع إلكتروني', other: 'أخرى' };

/** What was spent. */
@Controller('finance/expenses')
@Screen('signed-in')
@RequirePermission(VIEW)
export class ExpensesController {
  constructor(private readonly web: WebService, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly papers: PapersService, private readonly ledger: LedgerService, private readonly files: Exports, private readonly sheets: FinanceSheets, private readonly receipts: PublicFiles) {}
  private get scope() { return this.lists.scope; }
  private find = (id: string) => this.scope.find<expenses>('expenses', id);

  /** The names behind the ids of these expenses. */
  private async behind(rows: expenses[]) {
    const [bank, account, project, department, supplier] = [
      await this.lists.named<Pick<bank_accounts, 'id' | 'account_name' | 'bank_name'>>('bank_accounts', 'id, account_name, bank_name', rows.map((row) => row.bank_account_id)), await this.lists.named<Account>('chart_of_accounts', 'id, account_code, account_name', rows.map((row) => row.account_id)),
      await this.lists.named<Option>('projects', 'id, name', rows.map((row) => row.project_id)), await this.lists.named<Option>('departments', 'id, name', rows.map((row) => row.department_id)), await this.lists.named<Option>('suppliers', 'id, name', rows.map((row) => row.supplier_id), true),
    ];
    return (row: expenses) => ({ bank: bank(row.bank_account_id), account: account(row.account_id), project_name: project(row.project_id)?.name ?? null, department_name: department(row.department_id)?.name ?? null, supplier_name: supplier(row.supplier_id)?.name ?? null });
  }
  private shown = (row: expenses) => ({
    id: row.id, expense_number: row.expense_number, category: row.category, description: row.description, amount: Number(row.amount), currency: row.currency, exchange_rate: Number(row.exchange_rate), status: row.status, expense_date: dayText(row.expense_date), receipt_number: row.receipt_number,
  });
  private made = (row: expenses) => ({ status_label: STATUSES[row.status] ?? UNKNOWN, payment_method_label: labelOf(row.payment_method), created_at: row.created_at && dayText(row.created_at), created_at_formatted: dayMonthYear(row.created_at) });

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const [perPage, search, status, category] = [perPageOf(req, 15), asked('search'), asked('status'), asked('category')];
    const { rows, total } = await this.lists.page<expenses>('expenses', all(
      this.scope.rows('expenses', 't'), search ? contains(search, 't.expense_number', 't.description', 't.category') : sql`true`, status ? sql`t.status = ${status}` : sql`true`, category ? sql`t.category = ${category}` : sql`true`,
    ), this.lists.newest(SORTS), perPage);
    const behind = await this.behind(rows);
    const categories = await context().db.$queryRaw<{ category: string }[]>`select distinct t.category from expenses t where ${this.scope.rows('expenses', 't')}`;
    return this.web.page('Finance/Expenses/Index', {
      expenses: paginate(req, rows.map((row) => {
        const { bank, account, ...names } = behind(row);
        return { ...this.shown(row), ...this.made(row), ...names, payment_method: row.payment_method, bank_account_id: row.bank_account_id, bank_account_name: bank?.account_name ?? null, account_id: row.account_id, account_name: account?.account_name ?? null, project_id: row.project_id, department_id: row.department_id };
      }), total, perPage),
      stats: await this.lists.states('expenses', ...Object.keys(STATUSES)), categories: categories.map((row) => row.category).filter((name) => name && name !== '0').sort((a, b) => (a < b ? -1 : a > b ? 1 : 0)), filters: filtersOf(req, ['search', 'status', 'category']), can: this.lists.can('expenses'),
    });
  }

  /** The lines of each project's bill of quantities, as categories: the project's own latest bill, else the client's. */
  private async boq(id: bigint | null = null): Promise<Record<string, string[]>> {
    const rows = await context().db.$queryRaw<{ id: bigint; own: { code?: string | null; description?: string | null }[] | null; clients: { code: string | null; description: string }[] | null }[]>`select t.id,
      (select b.items from project_boqs b where b.project_id = t.id order by b.id desc limit 1) as own,
      (select json_agg(json_build_object('code', i.code, 'description', i.description) order by i.group_no, i.sort, i.id) from client_boqs c join client_boq_items i on i.client_boq_id = c.id where c.client_id = t.client_id) as clients
      from projects t where ${this.scope.rows('projects', 't')} and ${id === null ? sql`true` : sql`t.id = ${id}`}`;
    const named = rows.map((row) => [String(row.id), [...new Set(Object.values(row.own ?? row.clients ?? []).map((item) => [...(BOQ + `${item.code ?? ''} ${item.description ?? ''}`.trim())].slice(0, 255).join('')))]]);
    return Object.fromEntries(named.filter(([, categories]) => categories!.length)) as Record<string, string[]>;
  }
  private async options(center: bigint | null = null) {
    const boq = await this.boq();
    return {
      canApprove: currentUser().can(APPROVE), boqCategories: Object.keys(boq).length ? boq : [], bankAccounts: (await this.lists.banks()).map((bank) => ({ ...bank, balance: bank.balance.toFixed(2) })),
      accounts: (await this.lists.accounts(sql`(t.account_type = 'expenses' or t.category = 'Expense') and ${this.lists.taking}`)).map(({ id, account_code, account_name }) => ({ id, account_code, account_name })),
      projects: await context().db.$queryRaw<object[]>`select t.id, t.name, t.client_id from projects t where ${this.scope.rows('projects', 't')} order by t.name, t.id`, departments: await this.lists.names('departments'), costCenters: await this.lists.costCenters([center]), analyses: await this.lists.analyses(),
      suppliers: await this.lists.names('suppliers'),
    };
  }
  @Get('create') @RequirePermission(VIEW, CREATE)
  async create(@Res() _res: Response) { return this.web.page('Finance/Expenses/Create', await this.options()); }
  @Get(':id/edit') @RequirePermission(VIEW, EDIT)
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    return this.web.page('Finance/Expenses/Edit', {
      expense: {
        ...this.shown(row), receipt_file: row.receipt_file, notes: row.notes, account_id: row.account_id, analysis_id: row.analysis_id, bank_account_id: row.bank_account_id, payment_method: row.payment_method, project_id: row.project_id, department_id: row.department_id, cost_center_id: row.cost_center_id,
        supplier_id: row.supplier_id,
      }, ...(await this.options(row.cost_center_id)),
    });
  }
  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    const { bank, account, project_name, supplier_name } = (await this.behind([row]))(row);
    const center = (await this.lists.named<Option>('cost_centers', 'id, name', [row.cost_center_id]))(row.cost_center_id);
    return this.web.page('Finance/Expenses/Show', { expense: {
      ...this.shown(row), ...this.made(row), receipt_file: row.receipt_file, notes: row.notes, approved_at: minutes(row.approved_at), rejected_at: minutes(row.rejected_at), rejection_reason: row.rejection_reason, paid_at: minutes(row.paid_at),
      account_name: account && `${account.account_code} — ${account.account_name}`, analysis_label: row.analysis_id === null ? null : (await this.lists.analyses()).find((analysis) => analysis.id === row.analysis_id)?.label ?? null, project_name, cost_center_name: center?.name ?? null, supplier_name,
      bank_account_name: bank && `${bank.bank_name} — ${bank.account_name}`,
    } });
  }

  private async form(row: expenses | null, read = plainForm) {
    const { status, supplier_id: supplier, project_id: project, account_id: account, category } = formBody();
    const leaves = status === 'paid' || (status === 'approved' && !supplier);
    const numbered = (value: unknown) => (/^\d{1,18}$/.test(text(value)) ? BigInt(text(value)) : 0n);
    const ofBoq: Check = async (value) => (text(value).startsWith(BOQ) && !(row && category === row.category) && !((await this.boq(numbered(project)))[text(numbered(project).toString())] ?? []).includes(text(value)) ? 'بند المقايسة المختار لا يتبع هذا المشروع.' : null);
    const mayDecide: Check = (value) => (((['approved', 'paid', 'rejected'].includes(text(value)) && value !== row?.status) || SPENT.includes(row?.status ?? '')) && !currentUser().can(APPROVE) ? 'لا تملك صلاحية اعتماد المصروفات أو تعديل مصروف معتمد' : null);
    const takesProject: Check = async (value) => (project && (await context().db.chart_of_accounts.count({ where: { id: numbered(value), deleted_at: null, cost_center_policy: 'not_accepted' } })) ? 'هذا الحساب لا يقبل مراكز التكلفة؛ اختر حساباً آخر أو أزل المشروع' : null);
    const body = await read((sent) => ({
      category: required(every(string(255), ofBoq)), description: required(string(5000)), amount: paid, currency: required(every(string(), oneOf('EGP', 'USD', 'EUR', 'GBP'))), ...exchangeRate(sent), expense_date: required(date), status: required(every(oneOf(...Object.keys(STATUSES)), mayDecide)), receipt_number: upTo(255),
      receipt_file: nullable(receipt(10_240)), notes: upTo(5000), account_id: nullable(every(this.scope.chosen('chart_of_accounts', row ? undefined : this.lists.taking), takesProject)),
      analysis_id: nullable(wholeId(say('التحليل المختار لا يتبع الحساب', this.scope.chosen('account_analyses', sql`t.account_id = ${numbered(account)}`)))), bank_account_id: idIn(this.scope, 'bank_accounts'), payment_method: (leaves ? required : nullable)(oneOf(...PAY_METHODS, 'other')),
      supplier_id: nullable(wholeId(say('المورد المحدد غير موجود', this.scope.chosen('suppliers')))), project_id: idIn(this.scope, 'projects'), cost_center_id: idIn(this.scope, 'cost_centers'), department_id: idIn(this.scope, 'departments'), fiscal_period_id: idIn(this.scope, 'fiscal_periods'),
    }), NEEDED);
    mustBeAllowed(row ? EDIT : CREATE);
    const data = readForm<expenses>(body, {
      category: 'text', description: 'text', amount: 'number', currency: 'text', exchange_rate: 'number', expense_date: 'day', status: 'text', receipt_number: 'text', notes: 'text', account_id: 'id', analysis_id: 'id', bank_account_id: 'id', payment_method: 'text', supplier_id: 'id', project_id: 'id',
      cost_center_id: 'id', department_id: 'id', fiscal_period_id: 'id',
    });
    return { data, receipt: body.receipt_file instanceof Upload ? body.receipt_file : null };
  }
  private async save(row: expenses | null, read = plainForm) {
    const { data, receipt: sent } = await this.form(row, read);
    return this.records.transaction(async (work) => {
      const period = await this.ledger.periodForPosting(work, (data.expense_date ?? row!.expense_date) as Date);
      const path = sent && (await this.receipts.keep(sent, 'expense-receipts', namedByKind(sent)));
      if (path) { (work.undo ??= []).push(() => this.receipts.remove(path)); work.after.push(() => this.receipts.remove(row?.receipt_file)); }
      return this.papers.saveExpense(work, row, { ...data, ...(period && { fiscal_period_id: period.id }), ...(path && { receipt_file: path }) });
    });
  }

  @Get('import/template') @RequirePermission(DASHBOARD, CREATE)
  template(@Res() _res: Response) {
    return this.files.sheets('expenses-template', [{ title: 'المصروفات', columns: SHEET, rows: [[this.lists.today(), 'فاتورة كهرباء', 'مصروفات إدارية', 1500, 'نقدي', '', '', '', '', '', '']] }]);
  }
  /** They wait for approval, so nothing reaches the books yet. */
  @Post('import') @RequirePermission(DASHBOARD, CREATE)
  async import(@Res() _res: Response) {
    await this.scope.mayWrite();
    const { sheets } = this;
    return sheets.file.rows(SHEET.length, async ([date, description, category, amount, method, account, project, center, supplier, receipt, notes]) => sheets.row({
      expense_date: dayIn(date), description: wordsOrNull(description), category: keyIn(SHEET_CATEGORIES, category) ?? 'other', amount: numberIn(amount), payment_method: keyIn(SHEET_METHODS, method), account_id: await sheets.accountOf(account),
      project_id: await sheets.idOf('projects', ['code', 'name'], project, 'المشروع'), cost_center_id: await sheets.centerOf(center), supplier_id: await sheets.idOf('suppliers', ['name'], supplier, 'المورد'), receipt_number: wordsOrNull(receipt), notes: wordsOrNull(notes),
      currency: 'EGP', status: 'pending',
    }, () => this.save(null, validForm)), SHEET);
  }

  @Post()
  async store(@Res() _res: Response) {
    await this.scope.mayWrite();
    const row = await this.save(null);
    const success = 'تم إنشاء المصروف بنجاح';
    // A window inside another page stays where it is.
    return flagged(formBody().stay) ? this.web.back({ success }) : this.web.redirect(`${HOME}/${row.id}`, { success });
  }
  @Put(':id')
  async update(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    await this.save(row);
    return this.web.redirect(`${HOME}/${row.id}`, { success: 'تم تحديث المصروف بنجاح' });
  }
  @Patch(':id')
  patch(@Res() res: Response, @Param('id') id: string) { return this.update(res, id); }

  @Delete(':id') @RequirePermission(VIEW, 'finance.expenses.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    await this.records.transaction((work) => this.papers.removeExpense(work, row));
    return this.web.redirect(HOME, { success: 'تم حذف المصروف وعكس قيده إن وُجد' });
  }
}
