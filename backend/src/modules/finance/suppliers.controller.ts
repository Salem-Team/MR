import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import { Prisma, supplier_invoices, supplier_payments, suppliers } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { amount, Check, date, every, formBody, nullable, oneOf, parseDay, positive, required, say, string, text, validForm } from '../../common/fields';
import { round, sum } from '../../common/numbers';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { Exports } from '../../common/exports.service';
import { all } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { asked, askedNumber, onField } from '../inventory/lookups';
import { supplierForm } from '../inventory/supplier-form';
import { everything } from './claims.service';
import { FinanceLists, Option } from './lists';
import { askedFilters, fromOn, idIn, LARGEST, notBefore, readForm, upTo } from './paper-form';
import { SUPPLIER_METHODS, SupplierPapers } from './supplier-papers.service';

const { sql } = Prisma;
const KINDS: Record<string, string> = { supplier: 'مورد', subcontractor: 'مقاول باطن' };
const INVOICES = 'finance.supplier_invoices';
const PAYMENTS = 'finance.supplier_payments';

/** Suppliers and subcontractors with what they are owed, their invoices and what they were paid. */
@Controller('finance')
@Screen('signed-in')
export class SuppliersController {
  constructor(private readonly web: WebService, private readonly exports: Exports, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly papers: SupplierPapers) {}
  private get scope() { return this.lists.scope; }
  private reports = async () => this.lists.money(await this.lists.books(null));
  private asked = () => { const id = askedNumber('supplier_id'); return id && Number(id); };

  private async balances() {
    await askedFilters({ kind: nullable(oneOf(...Object.keys(KINDS))) });
    const { db } = context();
    const reports = await this.reports();
    const today = this.lists.today();
    const lines = Map.groupBy(await reports.payableLines(everything(today)), (line) => line.supplier_id);
    const late = Map.groupBy((await reports.payable(today)).invoices.filter((row) => row.days_past_due > 0), (row) => row.supplier_id);
    const held = new Map((await db.$queryRaw<{ id: bigint; held: Prisma.Decimal }[]>`select t.supplier_id as id, sum(t.retention_amount - t.retention_released) as held from progress_claims t where ${this.scope.rows('progress_claims', 't')} and t.direction = 'subcontractor' and t.status = 'approved' group by t.supplier_id`).map((row) => [row.id, Number(row.held)]));
    const rows = await db.$queryRaw<suppliers[]>`select t.* from suppliers t where ${this.scope.rows('suppliers', 't')} and ${asked('kind') ? sql`t.kind = ${asked('kind')}` : sql`true`} order by t.name, t.id`;
    return rows.map((row) => {
      const own = lines.get(row.id) ?? [];
      const [billed, paid] = [round(sum(own.map((line) => line.credit_amount))), round(sum(own.map((line) => line.debit_amount)))];
      return { id: row.id, name: row.name, phone: row.phone, kind: row.kind, kind_label: KINDS[row.kind] ?? row.kind, billed, paid, balance: round(billed - paid), overdue: round(sum((late.get(row.id) ?? []).map((one) => one.remaining))), retention: round(held.get(row.id) ?? 0) };
    });
  }
  @Get('suppliers') @RequirePermission('finance.suppliers.view')
  async index(@Res() _res: Response) { return this.web.page('Finance/Suppliers/Index', { rows: await this.balances(), kinds: KINDS, filters: filtersOf(web().req, ['kind']) }); }

  @Get('suppliers/export') @RequirePermission('finance.suppliers.view')
  async export(@Res() _res: Response) {
    return this.exports.table('أرصدة الموردين والمقاولين', 'supplier_balances', ['الاسم', 'النوع', 'إجمالي المستحقات', 'المسدد', 'الرصيد', 'المتأخر عن موعده', 'محتجز ضمان أعمال'],
      (await this.balances()).map((row) => [row.name, row.kind_label, row.billed, row.paid, row.balance, row.overdue, row.retention]));
  }
  @Get('suppliers/:id/export') @RequirePermission('finance.suppliers.view')
  async exportStatement(@Res() _res: Response, @Param('id') id: string) {
    const supplier = await this.scope.find<suppliers>('suppliers', id); const { from, to, opening, rows, debit, credit, closing } = await this.statement(supplier.id);
    return this.exports.table(`كشف حساب ${supplier.name}`, `supplier_statement_${supplier.id}`, ['التاريخ', 'رقم القيد', 'البيان', 'مدين', 'دائن', 'الرصيد'],
      [['', '', 'رصيد أول المدة', '', '', opening], ...rows.map((row) => [row.date, row.entry_number, row.description, row.debit, row.credit, row.balance]), ['', '', 'الإجمالي', debit, credit, closing]], { من: from, إلى: to });
  }

  @Post('suppliers') @RequirePermission('finance.suppliers.create')
  async store(@Res() _res: Response) {
    await this.scope.mayWrite();
    const now = this.records.now();
    await context().db.suppliers.create({ data: { tenant_id: currentUser().tenantId, ...(await supplierForm()), created_at: now, updated_at: now } as Prisma.suppliersUncheckedCreateInput });
    return this.web.back({ success: 'تمت الإضافة بنجاح' });
  }
  private async changing<T extends object>(table: string, id: string): Promise<T> {
    const row = await this.scope.find<T>(table, id);
    await this.scope.mayWrite(row);
    return row;
  }
  @Put('suppliers/:id') @RequirePermission('finance.suppliers.edit')
  async update(@Res() _res: Response, @Param('id') id: string) {
    const { id: key } = await this.changing<suppliers>('suppliers', id);
    await context().db.suppliers.update({ where: { id: key }, data: { ...(await supplierForm()), updated_at: this.records.now() } });
    return this.web.back({ success: 'تم تحديث المورد بنجاح' });
  }

  @Get('suppliers/:id') @RequirePermission('finance.suppliers.view')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.scope.find<suppliers>('suppliers', id);
    const today = this.lists.today();
    const { invoices } = await (await this.reports()).payable(everything(today));
    return this.web.page('Finance/Suppliers/Show', {
      supplier: { id: row.id, name: row.name, phone: row.phone, email: row.email, address: row.address, tax_number: row.tax_number, commercial_register: row.commercial_register, kind: row.kind, notes: row.notes, status: row.status, kind_label: KINDS[row.kind] ?? '' }, kinds: KINDS, statement: await this.statement(row.id),
      open: invoices.filter((one) => one.supplier_id === row.id).map((one) => ({ label: one.invoice_number, date: one.invoice_date, due_date: one.due_date, total: one.total, remaining: one.remaining, late: one.due_date < today })),
    });
  }
  /** What is owed to the supplier, line by line. */
  private async statement(supplier: bigint) {
    await askedFilters({ from: nullable(date), to: nullable(every(date, notBefore(asked('from'), 'تاريخ النهاية قبل تاريخ البداية'))) });
    const today = this.lists.today();
    const [start, end] = [parseDay(asked('from')), parseDay(asked('to'))];
    const [from, to] = [start ? dayText(start) : `${today.slice(0, 4)}-01-01`, end ? dayText(end) : today];
    let [balance, opening] = [0, 0];
    const rows = [];
    for (const line of (await (await this.reports()).payableLines(to)).filter((one) => one.supplier_id === supplier)) {
      const [debit, credit, day] = [Number(line.debit_amount), Number(line.credit_amount), dayText(line.entry_date)];
      balance = round(balance + credit - debit);
      if (day < from) opening = balance;
      else rows.push({ date: day, entry_id: line.journal_entry_id, entry_number: line.entry_number, description: line.description, debit, credit, balance });
    }
    return { from, to, opening, rows, closing: balance, debit: round(sum(rows.map((row) => row.debit))), credit: round(sum(rows.map((row) => row.credit))) };
  }

  // Their invoices

  private costs = sql`${this.lists.taking} and t.account_type in ('expenses', 'assets')`;
  @Get('supplier-invoices') @RequirePermission('finance.suppliers.view')
  async invoices(@Res() _res: Response) {
    const { db } = context();
    const { req } = web();
    const [supplierId, perPage] = [askedNumber('supplier_id'), perPageOf(req)];
    const { rows, total } = await this.lists.page<supplier_invoices>('supplier_invoices', all(this.scope.rows('supplier_invoices', 't'), supplierId ? sql`t.supplier_id = ${supplierId}` : sql`true`), sql`t.invoice_date desc, t.id desc`, perPage);
    const [supplier, project, account, order] = [
      await this.lists.named<Option>('suppliers', 'id, name', rows.map((row) => row.supplier_id), true), await this.lists.named<Option>('projects', 'id, name', rows.map((row) => row.project_id), true),
      await this.lists.named<{ id: bigint }>('chart_of_accounts', 'id, account_code, account_name', rows.map((row) => row.account_id)), await this.lists.named<{ id: bigint }>('supply_orders', 'id, number', rows.map((row) => row.supply_order_id)),
    ];
    return this.web.page('Finance/Suppliers/Invoices', {
      invoices: paginate(req, rows.map((row) => ({
        ...row, invoice_date: dayText(row.invoice_date), due_date: dayText(row.due_date), subtotal: Number(row.subtotal), tax_amount: Number(row.tax_amount), supplier: supplier(row.supplier_id), project: project(row.project_id), account: account(row.account_id), supply_order: order(row.supply_order_id),
      })), total, perPage), filters: { supplier_id: this.asked() }, suppliers: await this.lists.names('suppliers'), projects: await this.lists.projectNames(), costCenters: await this.lists.costCenters(), accounts: await this.lists.accountNames(this.costs),
      // Only what was received: it is on the supplier's account already, and the invoice adds its tax, its difference and when it is due.
      orders: await db.$queryRaw<object[]>`select t.id, t.number, t.supplier_id, exists (select 1 from supplier_invoices i where i.supply_order_id = t.id and ${this.scope.rows('supplier_invoices', 'i')}) as billed from supply_orders t where ${this.scope.rows('supply_orders', 't')} and t.supplier_id is not null and t.status = 'received' order by t.id desc`,
    });
  }
  private async invoiceForm(row: supplier_invoices | null) {
    const sent = formBody();
    const supplier = /^\d{1,18}$/.test(text(sent.supplier_id)) ? BigInt(text(sent.supplier_id)) : 0n;
    const free = (where: (value: unknown) => Prisma.supplier_invoicesWhereInput, message: string): Check => async (value) => ((await context().db.supplier_invoices.count({ where: { ...where(value), deleted_at: null, id: { not: row?.id ?? 0n } } })) ? message : null);
    const numbered = (value: unknown) => (/^\d{1,18}$/.test(text(value)) ? BigInt(text(value)) : 0n);
    const body = await validForm({
      supplier_id: required(this.scope.among('suppliers')), invoice_number: required(every(string(100), free((value) => ({ supplier_id: supplier, invoice_number: text(value) }), 'هذه الفاتورة مسجلة من قبل لنفس المورد'))), invoice_date: required(date), due_date: required(every(date, fromOn(sent, 'due_date', 'invoice_date'))),
      supply_order_id: nullable(every(say('أمر التوريد لا يخص هذا المورد', this.scope.chosen('supply_orders', sql`t.supplier_id = ${supplier}`)), free((value) => ({ supply_order_id: numbered(value) }), 'أمر التوريد له فاتورة مسجلة'))), project_id: nullable(this.scope.among('projects')), account_id: required(this.scope.among('chart_of_accounts', this.costs)),
      cost_center_id: idIn(this.scope, 'cost_centers'), subtotal: required(every(amount(-Infinity, LARGEST), positive)), tax_amount: nullable(amount(0, LARGEST)), notes: upTo(1000),
    });
    const data = readForm<supplier_invoices>(body, { supplier_id: 'id', invoice_number: 'text', invoice_date: 'day', due_date: 'day', supply_order_id: 'id', project_id: 'id', account_id: 'id', cost_center_id: 'id', subtotal: 'number', tax_amount: 'number', notes: 'text' });
    return data;
  }
  @Post('supplier-invoices') @RequirePermission(`${INVOICES}.create`)
  async storeInvoice(@Res() _res: Response) {
    await this.scope.mayWrite();
    const data = await this.invoiceForm(null);
    await onField('error', () => this.records.transaction((work) => this.papers.saveInvoice(work, null, data)));
    return this.web.back({ success: 'تم تسجيل فاتورة المورد' });
  }
  @Put('supplier-invoices/:id') @RequirePermission(`${INVOICES}.create`)
  async updateInvoice(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.changing<supplier_invoices>('supplier_invoices', id);
    const data = await this.invoiceForm(row);
    await onField('error', () => this.records.transaction((work) => this.papers.saveInvoice(work, row, data)));
    return this.web.back({ success: 'تم تحديث فاتورة المورد' });
  }
  @Delete('supplier-invoices/:id') @RequirePermission(`${INVOICES}.delete`)
  async destroyInvoice(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.changing<supplier_invoices>('supplier_invoices', id);
    await onField('error', () => this.records.transaction((work) => this.papers.removeInvoice(work, row)));
    return this.web.back({ success: 'تم حذف الفاتورة وعكس قيدها' });
  }

  // What they were paid

  @Get('supplier-payments') @RequirePermission(`${PAYMENTS}.view`)
  async payments(@Res() _res: Response) {
    const supplierId = askedNumber('supplier_id');
    const { rows, total } = await this.lists.page<supplier_payments>('supplier_payments', all(this.scope.rows('supplier_payments', 't'), supplierId ? sql`t.supplier_id = ${supplierId}` : sql`true`), sql`t.payment_date desc, t.id desc`, 15);
    const [supplier, bank, project, center] = [
      await this.lists.named<Option>('suppliers', 'id, name', rows.map((row) => row.supplier_id), true), await this.lists.named<{ id: bigint }>('bank_accounts', 'id, account_name', rows.map((row) => row.bank_account_id)), await this.lists.named<Option>('projects', 'id, name', rows.map((row) => row.project_id)),
      await this.lists.named<{ id: bigint }>('cost_centers', 'id, code, name', rows.map((row) => row.cost_center_id)),
    ];
    const user = currentUser();
    return this.web.page('Finance/SupplierPayments/Index', {
      payments: paginate(web().req, rows.map((row) => ({ ...row, amount: row.amount.toFixed(2), payment_date: dayText(row.payment_date), supplier: supplier(row.supplier_id), bank_account: bank(row.bank_account_id), project: project(row.project_id), cost_center: center(row.cost_center_id) })), total, 15),
      suppliers: await this.lists.names('suppliers'), filters: { supplier_id: this.asked() }, can: { create: user.can(`${PAYMENTS}.create`), delete: user.can(`${PAYMENTS}.delete`) },
    });
  }
  @Get('supplier-payments/create') @RequirePermission(`${PAYMENTS}.create`)
  async createPayment(@Res() _res: Response) {
    const { db } = context();
    return this.web.page('Finance/SupplierPayments/Create', {
      suppliers: await this.lists.names('suppliers'), methods: SUPPLIER_METHODS, supplierId: this.asked(), projects: await this.lists.projectNames(),
      bankAccounts: await db.$queryRaw<object[]>`select t.id, t.account_name, t.bank_name, t.kind from bank_accounts t where ${this.scope.rows('bank_accounts', 't')} and t.status = 'active' order by t.account_name, t.id`,
      costCenters: await db.$queryRaw<object[]>`select t.id, t.code, t.name, t.project_id from cost_centers t where ${this.scope.rows('cost_centers', 't')} and t.is_active order by t.code, t.id`,
    });
  }
  @Post('supplier-payments/:id') @RequirePermission(`${PAYMENTS}.create`)
  async pay(@Res() _res: Response, @Param('id') id: string) {
    await this.papers.pay(await this.changing<suppliers>('suppliers', id));
    return this.web.redirect('/finance/supplier-payments', { success: 'تم تسجيل دفعة المورد' });
  }
  @Delete('supplier-payments/:id/:payment') @RequirePermission(`${PAYMENTS}.delete`)
  async unpay(@Res() _res: Response, @Param('id') id: string, @Param('payment') paymentId: string) {
    const supplier = await this.scope.find<suppliers>('suppliers', id);
    const payment = await this.changing<supplier_payments>('supplier_payments', paymentId);
    if (payment.supplier_id !== supplier.id) throw new NotFound(NOT_FOUND_MESSAGE);
    await this.papers.unpay(payment);
    return this.web.back({ success: 'تم حذف الدفعة وعكس قيدها' });
  }
}
