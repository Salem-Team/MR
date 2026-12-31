import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import { client_file_invoice_payments, client_file_invoices, client_files, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { amount, date, every, formBody, nullable, oneOf, plainForm, required, text } from '../../common/fields';
import { round, sum } from '../../common/numbers';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { FILE_AMOUNT } from './client-files.controller';
import { activeOf, ClientFilesService, rateOf } from './client-files.service';
import { LedgerService, NON_CASH } from './ledger.service';
import { FinanceLists } from './lists';
import { fromOn, idIn, readForm, upTo, wholeId } from './paper-form';
import { money } from './papers.service';

const [DASHBOARD, VIEW, EDIT, DELETE] = ['finance.dashboard.view', 'finance.client_files.view', 'finance.client_files.edit', 'finance.client_files.delete'];

/** What a client is billed for a settlement file, and what was paid of it. */
@Controller('finance/client-files/:file/invoices')
@Screen('signed-in')
@RequirePermission(DASHBOARD, VIEW)
export class ClientFileInvoicesController {
  constructor(private readonly web: WebService, private readonly lists: FinanceLists, private readonly files: ClientFilesService, private readonly ledger: LedgerService) {}
  private get scope() { return this.lists.scope; }
  private find = (id: string) => this.scope.find<client_files>('client_files', id);
  /** An invoice of this file, and of no other. */
  private async invoiceOf(fileId: string, id: string) {
    const [file, invoice] = [await this.find(fileId), await this.scope.find<client_file_invoices>('client_file_invoices', id)];
    if (invoice.client_file_id !== file.id) throw new NotFound(NOT_FOUND_MESSAGE);
    return { file, invoice };
  }

  private async page(file: client_files) {
    const client = file.client_id === null ? [] : await context().db.$queryRaw<object[]>`select clients.id, clients.name, clients.company, clients.email, clients.phone from clients where ${await this.lists.clientScope.base()} and clients.id = ${file.client_id}`;
    const invoices = await this.files.invoices(file.id);
    const costs = await this.files.costs(file.id);
    const active = activeOf(invoices);
    const [fees, own, honorarium] = [sum(active.map((one) => one.fees_total)), sum(active.map((one) => one.honorarium_total)), Number(file.honorarium_amount)];
    return {
      invoices, active, costs, fees, own, clientFile: { ...this.lists.clientScope.plain(file), honorarium_amount: file.honorarium_amount.toFixed(2), client: client[0] ?? null }, employeeSummary: await this.files.employees(file.id),
      totals: {
        total_fees: costs.fees, total_expenses: costs.expenses, total_custody_amount: costs.fees + costs.expenses, honorarium_amount: honorarium, billed_fees: fees, billed_honorarium: own, unbilled_fees: Math.max(0, costs.fees - fees), unbilled_honorarium: Math.max(0, honorarium - own), grand_total: costs.fees + costs.expenses + honorarium,
      },
    };
  }
  @Get()
  async index(@Res() _res: Response, @Param('file') id: string) {
    const { invoices, active, costs, fees, own, ...page } = await this.page(await this.find(id));
    const [billed, collected] = [sum(active.map((one) => one.total_amount)), sum(active.map((one) => one.paid_amount))];
    return this.web.page('Finance/ClientFiles/Invoices/Index', {
      ...page, invoices: await this.files.shown(invoices), collectableCustodies: await this.lists.collectableCustodies(), costCenters: await this.lists.costCenters(),
      profitability: {
        total_billed: round(billed), total_fees_billed: round(fees), total_hon_billed: round(own), total_collected: round(collected), total_remaining: round(sum(active.map((one) => Math.max(0, Number(one.total_amount) - Number(one.paid_amount))))), total_costs: round(costs.all),
        gross_profit: round(own), net_profit: round(collected - costs.all), margin_percent: rateOf(own, billed), collection_rate: rateOf(collected, billed),
      },
    });
  }
  @Get('create') @RequirePermission(DASHBOARD, EDIT)
  async create(@Res() _res: Response, @Param('file') id: string) {
    const { clientFile, totals, employeeSummary } = await this.page(await this.find(id));
    return this.web.page('Finance/ClientFiles/Invoices/Create', { clientFile, totals, employeeSummary, suggestedFeesTotal: totals.unbilled_fees, suggestedHonorariumTotal: totals.honorarium_amount });
  }

  private async form(isNew: boolean) {
    const states = ['draft', 'sent', 'paid', ...(isNew ? ['partially_paid'] : []), 'cancelled'];
    const body = await plainForm((sent) => ({ fees_total: required(FILE_AMOUNT), honorarium_total: required(FILE_AMOUNT), invoice_date: required(date), due_date: nullable(date, fromOn(sent, 'due_date', 'invoice_date')), notes: upTo(1000), status: (isNew ? nullable : required)(oneOf(...states)) }));
    const data = readForm<client_file_invoices>(body, { fees_total: 'number', honorarium_total: 'number', invoice_date: 'day', due_date: 'day', notes: 'text', status: 'text' });
    return { ...data, status: data.status ?? 'draft' };
  }
  @Post() @RequirePermission(DASHBOARD, EDIT)
  async store(@Res() _res: Response, @Param('file') id: string) {
    const file = await this.find(id);
    await this.scope.mayWrite(file);
    const { invoice_number: number } = await this.files.createInvoice(file, await this.form(true));
    return this.web.redirect(`/finance/client-files/${file.id}/invoices`, { success: `تم إنشاء الفاتورة رقم ${number} بنجاح.` });
  }
  @Put(':invoice') @RequirePermission(DASHBOARD, EDIT)
  async update(@Res() _res: Response, @Param('file') fileId: string, @Param('invoice') id: string) {
    const { invoice } = await this.invoiceOf(fileId, id);
    await this.scope.mayWrite(invoice);
    await this.files.updateInvoice(invoice, await this.form(false));
    return this.web.back({ success: 'تم تحديث الفاتورة بنجاح.' });
  }
  @Delete(':invoice') @RequirePermission(DASHBOARD, DELETE)
  async destroy(@Res() _res: Response, @Param('file') fileId: string, @Param('invoice') id: string) {
    const { invoice } = await this.invoiceOf(fileId, id);
    await this.scope.mayWrite(invoice);
    await this.files.removeInvoice(invoice);
    return this.web.back({ success: 'تم حذف الفاتورة.' });
  }

  private refused(message: string) { web().session.flashErrors({ error: [message] }); return this.web.back(); }
  @Post(':invoice/payments') @RequirePermission(DASHBOARD, EDIT)
  async pay(@Res() _res: Response, @Param('file') fileId: string, @Param('invoice') id: string) {
    const { file, invoice } = await this.invoiceOf(fileId, id);
    await this.scope.mayWrite(invoice);
    if (invoice.status === 'cancelled') return this.refused('لا يمكن تسجيل دفعة على فاتورة ملغاة.');
    const method = text(formBody().payment_method);
    const banks = (await this.ledger.linked(context().db, currentUser().tenantId, 'bank')).map((bank) => String(bank.id));
    const manyProjects = file.client_id !== null && (await this.lists.hasManyProjects(file.client_id));
    const body = await plainForm({
      amount: required(amount(0.01, round(Number(invoice.total_amount) - Number(invoice.paid_amount)))), payment_date: required(date), payment_method: required(oneOf('cash', 'bank_transfer', 'instapay', 'cheque', 'online', 'custody', 'other')),
      bank_account_id: (NON_CASH.includes(method) && banks.length > 1 ? required : nullable)(every(wholeId(() => null), (value, label) => (banks.includes(text(value)) ? null : `قيمة ${label} غير مدعومة.`))),
      custody_id: (method === 'custody' ? required : nullable)(wholeId(this.scope.chosen('custodies', this.lists.openCustodies()))), reference_number: upTo(100), notes: upTo(500), cost_center_id: manyProjects ? required(this.scope.chosen('cost_centers')) : idIn(this.scope, 'cost_centers'),
    }, { cost_center_id: 'للعميل أكثر من مشروع؛ اختر المشروع (مركز التكلفة).', custody_id: 'custody id مطلوب في هذه الحالة.' });
    const data = readForm<client_file_invoice_payments>(body, { amount: 'number', payment_date: 'day', payment_method: 'text', bank_account_id: 'id', custody_id: 'id', reference_number: 'text', notes: 'text', cost_center_id: 'id' });
    const paid = await this.files.pay(file, invoice.id, { ...data, ...(method !== 'custody' && { custody_id: null }) });
    return paid ? this.web.back({ success: `تم تسجيل دفعة بمبلغ ${money(Number(paid.amount))} ج.م بنجاح.` }) : this.refused('تغيّرت الفاتورة أثناء التسجيل. حدّث الصفحة وأعد المحاولة.');
  }
  @Delete(':invoice/payments/:payment') @RequirePermission(DASHBOARD, DELETE)
  async removePayment(@Res() _res: Response, @Param('file') fileId: string, @Param('invoice') id: string, @Param('payment') paymentId: string) {
    const { invoice } = await this.invoiceOf(fileId, id);
    const payment = await this.scope.find<client_file_invoice_payments>('client_file_invoice_payments', paymentId);
    if (payment.client_file_invoice_id !== invoice.id) throw new NotFound(NOT_FOUND_MESSAGE);
    await this.scope.mayWrite(payment);
    const custody = (await this.lists.named<{ id: bigint; status: string } & Prisma.JsonObject>('custodies', 'id, status', [payment.custody_id]))(payment.custody_id);
    if (custody?.status === 'settled') return this.refused('لا يمكن حذف تحصيل على عهدة مسواة.');
    await this.files.removePayment(invoice.id, payment);
    return this.web.back({ success: 'تم حذف الدفعة.' });
  }
}
