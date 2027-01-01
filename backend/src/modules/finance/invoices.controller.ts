import { Controller, Delete, Get, HttpCode, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { invoice_attachments, invoices, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { amount, atLeast, date, eachOf, every, flag, list, matches, nullable, oneOf, parseDay, plainForm, required, say, sometimes, string, validForm } from '../../common/fields';
import { NotificationsService } from '../../common/notifications.service';
import { float } from '../../common/numbers';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { setting } from '../../common/settings';
import { PublicFiles } from '../../common/public-files';
import { file, kinds, maxKilobytes, storedAs, Upload } from '../../common/uploads';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { all } from '../clients/client-scope';
import { ClientRecords, Work } from '../clients/records.service';
import { asked, askedNumber, contains, flagged } from '../inventory/lookups';
import { LedgerService } from './ledger.service';
import { sendFile } from './paper-files';
import { PrintedPapers } from './printed-papers.service';
import { FinanceLists } from './lists';
import { CURRENCIES, dayMonthYear, email, exchangeRate, EXCHANGE_RATE, idIn, LARGEST, mustBeAllowed, notBefore, readForm, UNKNOWN, upTo } from './paper-form';
import { InvoiceData, money, PapersService, VAT_NUMBER } from './papers.service';

const { sql } = Prisma;
const [VIEW, EDIT] = ['finance.invoices.view', 'finance.invoices.edit'];
const HOME = '/finance/invoices';
const STATUSES: Record<string, string> = { draft: 'مسودة', sent: 'مرسلة', paid: 'مدفوعة', overdue: 'متأخرة', cancelled: 'ملغاة', partially_paid: 'مدفوعة جزئياً' };
const SORTS = ['id', 'invoice_number', 'client_name', 'status', 'invoice_date', 'due_date', 'total', 'created_at', 'updated_at'];
/** All that an issued tax invoice may still change. */
const STILL_OPEN = ['status', 'due_date', 'description', 'notes', 'exchange_rate'];
const NEEDED = {
  client_name: 'اسم العميل مطلوب', items: 'يجب إضافة عنصر واحد على الأقل', 'items.*.description': 'وصف العنصر مطلوب', 'items.*.quantity': 'الكمية مطلوبة', 'items.*.rate': 'السعر مطلوب', currency: 'العملة مطلوبة', exchange_rate: EXCHANGE_RATE, invoice_date: 'تاريخ الفاتورة مطلوب',
};

/** Invoices for services. */
@Controller('finance/invoices')
@Screen('signed-in')
@RequirePermission(VIEW)
export class InvoicesController {
  constructor(
    private readonly web: WebService, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly papers: PapersService, private readonly prints: PrintedPapers, private readonly files: PublicFiles, private readonly ledger: LedgerService, private readonly notifications: NotificationsService,
  ) {}
  private get scope() { return this.lists.scope; }
  private find = (id: string) => this.scope.find<invoices>('invoices', id);
  private statsChanged() { return web().cache.forget(`invoices_index_stats_${currentUser().id}`); }

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const user = currentUser();
    const [perPage, search, status, client] = [perPageOf(req, 15), asked('search'), asked('status'), user.isPortalClient ? '' : asked('client_id')];
    const mine = all(this.scope.rows('invoices', 't'), user.isPortalClient ? sql`t.client_id = ${user.clientId ?? -1n}` : sql`true`);
    const { rows, total } = await this.lists.page<invoices>('invoices', all(
      mine, search ? contains(search, 't.invoice_number', 't.client_name', 't.client_email') : sql`true`, status ? sql`t.status = ${status}` : sql`true`, client ? sql`t.client_id = ${askedNumber('client_id') ?? 0n}` : sql`true`,
    ), this.lists.newest(SORTS), perPage);
    const stats = await this.lists.statesOf('invoices', mine, ...Object.keys(STATUSES));
    const [late] = await context().db.$queryRaw<{ n: bigint }[]>`select count(*) as n from invoices t where ${mine} and (t.status = 'overdue' or (t.status = 'sent' and t.due_date < ${this.lists.today()}::date))`;
    return this.web.page('Finance/Invoices/Index', {
      invoices: paginate(req, rows.map((row) => ({
        id: row.id, invoice_number: row.invoice_number, is_tax_invoice: row.is_tax_invoice, client_id: row.client_id, client_name: row.client_name, client_email: row.client_email, amount: Number(row.total), currency: row.currency, exchange_rate: Number(row.exchange_rate), status: row.status,
        invoice_date: dayText(row.invoice_date), due_date: row.due_date && dayText(row.due_date), created_at: row.created_at && dayText(row.created_at), created_at_formatted: dayMonthYear(row.created_at),
      })), total, perPage),
      stats: { ...stats, overdue: Number(late!.n) }, clients: user.isPortalClient ? [] : await this.lists.register('id, name, email, company, sort_order'), filters: filtersOf(req, ['search', 'status', 'client_id']), can: { ...this.lists.can('invoices'), export: currentUser().can('finance.invoices.export') },
    });
  }

  private async options() {
    const { db } = context();
    return {
      contracts: await db.$queryRaw<object[]>`select t.id, t.contract_number, t.subject, t.client_id, t.status from contracts t where ${this.scope.rows('contracts', 't')} order by t.contract_number, t.id`,
      projects: await db.$queryRaw<object[]>`select t.id, t.code, t.name, t.client_id, t.status from projects t where ${this.scope.rows('projects', 't')} order by t.code, t.id`,
    };
  }
  @Get('create') @RequirePermission(VIEW, 'finance.invoices.create')
  async create(@Res() _res: Response) {
    return this.web.page('Finance/Invoices/Create', {
      clients: await this.lists.register('id, name, email, phone, address, tax_number, sort_order'), ...(await this.options()), preselected_client_id: askedNumber('client_id'), costCenters: await this.lists.costCenters(),
      tax_invoice: flagged(asked('tax')) ? {
        configured: await this.papers.canIssueTax(), tax_rate: float(await setting('tax_invoice.vat_rate')), retention_percent: float(await setting('tax_invoice.retention_percent')), currency: await setting('tax_invoice.currency'),
      } : null,
    });
  }

  private shown = (row: invoices) => ({
    id: row.id, invoice_number: row.invoice_number, client_id: row.client_id, client_name: row.client_name, client_email: row.client_email, client_phone: row.client_phone, client_address: row.client_address, is_tax_invoice: row.is_tax_invoice, client_tax_number: row.client_tax_number,
    client_commercial_register: row.client_commercial_register, retention_percent: Number(row.retention_percent), contract_id: row.contract_id, project_id: row.project_id, cost_center_id: row.cost_center_id, items: row.items ?? [], tax_rate: Number(row.tax_rate), currency: row.currency,
    exchange_rate: Number(row.exchange_rate), status: row.status, invoice_date: dayText(row.invoice_date), due_date: row.due_date && dayText(row.due_date), description: row.description, notes: row.notes,
  });
  @Get(':id/edit') @RequirePermission(VIEW, EDIT)
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    return this.web.page('Finance/Invoices/Edit', { invoice: this.shown(row), clients: await this.lists.register('id, name, email, company, phone, address, tax_number, sort_order'), ...(await this.options()), costCenters: await this.lists.costCenters([row.cost_center_id]) });
  }

  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    if (currentUser().isPortalClient && (currentUser().clientId === null || row.client_id !== currentUser().clientId)) throw new Refused('Unauthorized: You can only view your own invoices');
    const { db } = context();
    const [user, { origin }, total] = [currentUser(), web(), Number(row.total)];
    const [contract, project, creator] = [
      (await this.lists.named<{ id: bigint; contract_number: string; subject: string }>('contracts', 'id, contract_number, subject', [row.contract_id]))(row.contract_id), (await this.lists.named<{ id: bigint; code: string; name: string }>('projects', 'id, code, name', [row.project_id]))(row.project_id),
      (await this.lists.people([row.created_by]))(row.created_by),
    ];
    const payments = await db.payments.findMany({ where: { invoice_id: row.id, status: 'completed', deleted_at: null }, orderBy: [{ payment_date: 'asc' }, { id: 'asc' }] });
    const { credit_notes: notes, paid, amount_due: due } = await this.prints.settlement(row);
    const today = parseDay(this.lists.today())!;
    const late = row.due_date !== null && due > 0 && row.due_date < today && !['paid', 'cancelled'].includes(row.status);
    const files = `${origin}${HOME}/${row.id}/attachments`;
    return this.web.page('Finance/Invoices/Show', {
      invoice: {
        ...this.shown(row), contract_number: contract?.contract_number ?? null, contract_subject: contract?.subject ?? null, project_code: project?.code ?? null, project_name: project?.name ?? null, subtotal: Number(row.subtotal), tax_amount: Number(row.tax_amount),
        retention_amount: Number(row.retention_amount), total, credit_notes: notes, paid, amount_due: due,
        payments: payments.map((payment) => ({ id: payment.id, number: payment.payment_number, amount: Number(payment.amount), date: dayText(payment.payment_date), payment_method: payment.payment_method })), status_label: STATUSES[row.status] ?? UNKNOWN,
        paid_date: row.paid_date && dayText(row.paid_date), created_at: row.created_at && dayText(row.created_at), created_at_formatted: dayMonthYear(row.created_at), creator_name: creator?.name ?? null, is_overdue: late, overdue_days: late ? Math.round((today.getTime() - row.due_date!.getTime()) / 86_400_000) : 0,
        attachments: (await db.invoice_attachments.findMany({ where: { invoice_id: row.id }, orderBy: { id: 'asc' } })).map((file) => ({ id: file.id, original_filename: file.original_filename, file_size: file.file_size, mime_type: file.mime_type, view_url: `${files}/${file.id}/view`, download_url: `${files}/${file.id}/download` })),
      }, can: { edit: user.can(EDIT), delete: user.can('finance.invoices.delete'), export: user.can(VIEW) },
    });
  }

  @Get(':id/export')
  async print(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    return this.prints.invoice(row, STATUSES[row.status] ?? UNKNOWN);
  }

  // Files kept with it

  @Post(':id/attachments') @RequirePermission(VIEW, EDIT) @HttpCode(302)
  async attach(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    const sent = (await validForm({ file: required(every(file, maxKilobytes(10_240), kinds('pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp'))) })).file as Upload;
    const [filename, now] = [storedAs(sent), this.records.now()];
    const path = `invoice-attachments/${row.id}/${filename}`;
    await this.records.transaction(async (work) => {
      (work.undo ??= []).push(() => this.files.remove(path));
      await this.files.keep(sent, `invoice-attachments/${row.id}`, filename);
      await work.tx.invoice_attachments.create({ data: { invoice_id: row.id, filename, original_filename: sent.name, file_path: path, file_size: sent.size, mime_type: sent.mime, uploaded_by: currentUser().id, created_at: now, updated_at: now } });
    });
    return this.web.back({ success: 'تم رفع صورة الفاتورة بنجاح' });
  }
  private async attached(id: string, file: string): Promise<invoice_attachments> {
    const row = await this.find(id);
    const found = await context().db.invoice_attachments.findFirst({ where: { id: BigInt(file), invoice_id: row.id } });
    if (!found) throw new NotFound();
    return found;
  }
  @Get(':id/attachments/:file/download')
  async download(@Res() _res: Response, @Param('id') id: string, @Param('file') one: string) { return sendFile(this.web, this.files, await this.attached(id, one)); }
  @Get(':id/attachments/:file/view')
  async view(@Res() _res: Response, @Param('id') id: string, @Param('file') one: string) { return sendFile(this.web, this.files, await this.attached(id, one), true); }
  @Delete(':id/attachments/:file') @RequirePermission(VIEW, EDIT)
  async detach(@Res() _res: Response, @Param('id') id: string, @Param('file') one: string) {
    await this.scope.mayWrite(await this.find(id));
    const row = await this.attached(id, one);
    await context().db.invoice_attachments.delete({ where: { id: row.id } });
    await this.files.remove(row.file_path);
    return this.web.back({ success: 'تم حذف المرفق بنجاح' });
  }

  private async form(row: invoices | null): Promise<InvoiceData> {
    const ready = await this.papers.canIssueTax();
    const [positiveNumber, day] = [amount(0, LARGEST), required(date)];
    const body = await plainForm((sent) => ({
      ...(row === null && { is_tax_invoice: sometimes(every(flag, (value) => (flagged(value) && !ready ? 'أكمل اسم المنشأة ورقمها الضريبي في إعدادات الفاتورة الضريبية أولاً' : null))) }), cost_center_id: idIn(this.scope, 'cost_centers'), client_id: idIn(this.scope, 'clients'), client_name: required(string(255)),
      client_email: nullable(every(email, string(255))), client_phone: upTo(20), client_address: upTo(1000),
      client_tax_number: nullable(every(string(50), ...((row ? row.is_tax_invoice : flagged(sent.is_tax_invoice)) ? [say('الرقم الضريبي للعميل 15 رقماً يبدأ بـ 3 وينتهي بـ 3', matches(VAT_NUMBER))] : []))), client_commercial_register: upTo(50), retention_percent: nullable(amount(0, 100)),
      contract_id: idIn(this.scope, 'contracts'), project_id: idIn(this.scope, 'projects'), items: required(list, say(NEEDED.items, atLeast(1))),
      ...eachOf(sent, 'items', { description: () => required(string(500)), details: () => upTo(1000), quantity: () => required(positiveNumber), rate: () => required(positiveNumber), amount: () => required(positiveNumber) }), subtotal: nullable(positiveNumber), tax_rate: nullable(amount(0, 100)),
      tax_amount: nullable(positiveNumber), total: nullable(positiveNumber), currency: required(every(string(), oneOf(...CURRENCIES))), ...exchangeRate(sent), status: required(oneOf(...Object.keys(STATUSES))), invoice_date: day,
      due_date: nullable(every(date, notBefore(sent.invoice_date, 'تاريخ الاستحقاق يجب أن يكون بعد أو يساوي تاريخ الفاتورة'))), description: upTo(5000), notes: upTo(5000), fiscal_period_id: idIn(this.scope, 'fiscal_periods'),
    }), NEEDED);
    const data = readForm<invoices>(body, {
      ...(row === null && { is_tax_invoice: 'flag' }), cost_center_id: 'id', client_id: 'id', client_name: 'text', client_email: 'text', client_phone: 'text', client_address: 'text', client_tax_number: 'text', client_commercial_register: 'text', retention_percent: 'number', contract_id: 'id', project_id: 'id',
      tax_rate: 'number', currency: 'text', exchange_rate: 'number', status: 'text', invoice_date: 'day', due_date: 'day', description: 'text', notes: 'text', fiscal_period_id: 'id',
    });
    data.items = Object.values(body.items as object).map((item: Record<string, unknown>) => Object.fromEntries(['description', 'details', 'quantity', 'rate', 'amount'].filter((key) => item[key] !== undefined).map((key) => [key, item[key]])));
    return data;
  }
  /** The client's own file wins, except on a tax invoice, where the official name and address stay as typed. */
  private async ofClient({ tx }: Work, data: InvoiceData, isTax: boolean): Promise<InvoiceData> {
    const client = data.client_id && !isTax ? await tx.clients.findUnique({ where: { id: data.client_id as bigint } }) : null;
    return client ? { ...data, client_name: client.name, client_email: client.email ?? data.client_email ?? null, client_phone: client.phone ?? data.client_phone ?? null, client_address: client.address ?? data.client_address ?? null } : data;
  }
  private async save(work: Work, row: invoices | null, given: InvoiceData): Promise<invoices> {
    const isTax = row ? row.is_tax_invoice : given.is_tax_invoice === true;
    const open = row?.is_tax_invoice && row.status !== 'draft' ? Object.fromEntries(Object.entries(given).filter(([key]) => STILL_OPEN.includes(key))) as InvoiceData : given;
    const data = await this.ofClient(work, open, isTax);
    const period = await this.ledger.periodForPosting(work, (data.invoice_date ?? row!.invoice_date) as Date);
    return this.papers.saveInvoice(work, row, this.papers.withTotals(row, { ...data, ...(period && { fiscal_period_id: period.id }) }));
  }
  private async log(work: Work, { client_id: client, id, invoice_number: number }: invoices, action: string, description: string, gone = false) {
    if (client) await this.records.log(work, client, { action, description: `${description}: ${number}`, ...(gone ? { old: number } : { new: number }), subject: ['Invoice', id] });
  }

  @Post()
  async store(@Res() _res: Response) {
    await this.scope.mayWrite();
    const data = await this.form(null);
    mustBeAllowed('finance.invoices.create');
    const row = await this.records.transaction(async (work) => {
      const saved = await this.save(work, null, data);
      await this.log(work, saved, 'invoice_created', 'تم إنشاء فاتورة');
      return saved;
    });
    await this.statsChanged();
    await this.notifications.sendToHolders(VIEW, { type: 'activity', title: 'تم إنشاء فاتورة جديدة', message: `فاتورة رقم ${row.invoice_number} – المبلغ: ${money(Number(row.total))}`, path: `${HOME}/${row.id}`, label: 'عرض الفاتورة' }, null);
    return this.web.redirect(`${HOME}/${row.id}`, { success: 'تم إنشاء الفاتورة بنجاح' });
  }

  @Put(':id')
  async update(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    const data = await this.form(row);
    mustBeAllowed(EDIT);
    const saved = await this.records.transaction(async (work) => {
      const next = await this.save(work, row, data);
      await this.log(work, next, 'invoice_updated', 'تم تحديث فاتورة');
      return next;
    });
    if (saved.status !== row.status) await this.notifications.important('تغيير حالة فاتورة', `فاتورة ${saved.invoice_number} — الحالة الجديدة: ${saved.status}`, `${HOME}/${row.id}`, 'عرض الفاتورة');
    return this.web.redirect(`${HOME}/${row.id}`, { success: 'تم تحديث الفاتورة بنجاح' });
  }
  @Patch(':id')
  patch(@Res() res: Response, @Param('id') id: string) { return this.update(res, id); }

  @Delete(':id') @RequirePermission(VIEW, 'finance.invoices.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    const { db } = context();
    const paid = row.status === 'paid' || (await db.payments.count({ where: { invoice_id: row.id, deleted_at: null } }));
    const reason = paid ? 'لا يمكن حذف فاتورة عليها تحصيل.' : (await db.credit_notes.count({ where: { invoice_id: row.id, deleted_at: null, status: { not: 'rejected' } } })) ? 'لا يمكن حذف فاتورة عليها إشعار ائتمان.' : null;
    if (reason) {
      web().session.flashErrors({ error: [reason] });
      return this.web.back();
    }
    await this.records.transaction(async (work) => {
      await this.papers.removeInvoice(work, row);
      await this.log(work, row, 'invoice_deleted', 'تم حذف فاتورة', true);
    });
    await this.notifications.important('حذف فاتورة', `تم حذف الفاتورة رقم ${row.invoice_number}`, HOME, 'قائمة الفواتير');
    await this.statsChanged();
    return this.web.redirect(HOME, { success: 'تم حذف الفاتورة بنجاح' });
  }
}
