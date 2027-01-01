import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { credit_notes, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { amount, date, every, nullable, oneOf, positive, required, string, text, validForm } from '../../common/fields';
import { NotificationsService } from '../../common/notifications.service';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { all } from '../clients/client-scope';
import { ClientRecords, filled } from '../clients/records.service';
import { asked, askedNumber, contains, minutes } from '../inventory/lookups';
import { FinanceLists } from './lists';
import { CREDIT_NOTE } from './paper-postings.service';
import { exchangeRate, idIn, readForm, UNKNOWN, upTo } from './paper-form';
import { PapersService } from './papers.service';
import { PrintedPapers } from './printed-papers.service';

const { sql } = Prisma;
const [DASHBOARD, VIEW, CREATE, EDIT] = ['finance.dashboard.view', 'finance.credit_notes.view', 'finance.credit_notes.create', 'finance.credit_notes.edit'];
const HOME = '/finance/credit-notes';
const STATUSES: Record<string, string> = { draft: 'مسودة', pending: 'قيد المراجعة', approved: 'موافق عليه', rejected: 'مرفوض', applied: 'مطبق' };
const SORTS = ['id', 'credit_note_number', 'client_name', 'invoice_number', 'amount', 'status', 'issue_date', 'created_at', 'updated_at'];
const isOpen = (note: credit_notes) => ['draft', 'pending'].includes(note.status);

/** Credit notes. */
@Controller('finance/credit-notes')
@Screen('signed-in')
@RequirePermission(DASHBOARD, VIEW)
export class CreditNotesController {
  constructor(private readonly web: WebService, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly papers: PapersService, private readonly prints: PrintedPapers, private readonly notifications: NotificationsService) {}
  private get scope() { return this.lists.scope; }
  private find = (id: string) => this.scope.find<credit_notes>('credit_notes', id);

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const [perPage, search, status] = [perPageOf(req, 15), asked('search'), asked('status')];
    const { rows, total } = await this.lists.page<credit_notes>('credit_notes', all(
      this.scope.rows('credit_notes', 't'), search ? contains(search, 't.credit_note_number', 't.client_name', 't.invoice_number') : sql`true`, status ? sql`t.status = ${status}` : sql`true`, asked('client_id') ? sql`t.client_id = ${askedNumber('client_id') ?? 0n}` : sql`true`,
    ), this.lists.newest(SORTS), perPage);
    const client = await this.lists.named('clients', 'id, name, email', rows.map((row) => row.client_id));
    const invoice = await this.lists.named<{ id: bigint; invoice_number: string; total: Prisma.Decimal }>('invoices', 'id, invoice_number, total', rows.map((row) => row.invoice_id));
    const billed = (id: bigint | null) => { const found = invoice(id); return found && { ...found, total: found.total.toFixed(2) }; };
    const { total: count, draft, pending, approved, applied, rejected } = await this.lists.states('credit_notes', ...Object.keys(STATUSES)) as Record<string, number>;
    return this.web.page('Finance/CreditNotes/Index', {
      creditNotes: paginate(req, rows.map((row) => ({ ...row, amount: row.amount.toFixed(2), exchange_rate: row.exchange_rate.toFixed(6), client: client(row.client_id), invoice: billed(row.invoice_id) })), total, perPage),
      stats: { total: count, draft, issued: pending! + approved!, applied, cancelled: rejected }, clients: await this.lists.register('id, name, email, sort_order'), filters: filtersOf(req, ['search', 'status', 'client_id', 'sort', 'direction']), can: this.lists.can('credit_notes'),
    });
  }

  private options = async () => ({
    clients: await this.lists.register('id, name, email, sort_order'),
    invoices: (await context().db.$queryRaw<{ total: Prisma.Decimal; exchange_rate: Prisma.Decimal }[]>`select t.id, t.invoice_number, t.client_id, t.total, t.currency, t.exchange_rate from invoices t where ${this.scope.rows('invoices', 't')} order by t.invoice_number, t.id`)
      .map((row) => ({ ...row, total: row.total.toFixed(2), exchange_rate: row.exchange_rate.toFixed(6) })),
  });
  @Get('create') @RequirePermission(DASHBOARD, VIEW, CREATE)
  async create(@Res() _res: Response) { return this.web.page('Finance/CreditNotes/Create', await this.options()); }

  private shown = (row: credit_notes) => ({
    id: row.id, credit_note_number: row.credit_note_number, invoice_id: row.invoice_id, client_id: row.client_id, client_name: row.client_name, invoice_number: row.invoice_number, amount: Number(row.amount), currency: row.currency, exchange_rate: Number(row.exchange_rate),
    status: row.status, issue_date: dayText(row.issue_date), reason: row.reason, description: row.description,
  });
  @Get(':id/edit') @RequirePermission(DASHBOARD, VIEW, EDIT)
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    if (!isOpen(row)) {
      web().session.flashErrors({ edit: ['لا يمكن تعديل إشعار ائتمان معتمد أو مطبق أو مرفوض'] });
      return this.web.redirect(`${HOME}/${row.id}`);
    }
    return this.web.page('Finance/CreditNotes/Edit', { creditNote: { ...this.shown(row), status: row.status === 'pending' ? 'issued' : row.status }, ...(await this.options()) });
  }
  @Get(':id/export') @RequirePermission(DASHBOARD, VIEW)
  async print(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    const invoice = (await this.lists.named<{ id: bigint; total: Prisma.Decimal; currency: string }>('invoices', 'id, total, currency', [row.invoice_id]))(row.invoice_id);
    const client = (await this.lists.named<{ id: bigint; email: string | null }>('clients', 'id, email', [row.client_id]))(row.client_id);
    return this.prints.creditNote(row, STATUSES[row.status] ?? UNKNOWN, client?.email, invoice);
  }
  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    const invoice = (await this.lists.named<{ id: bigint; invoice_number: string; total: Prisma.Decimal; currency: string }>('invoices', 'id, invoice_number, total, currency', [row.invoice_id]))(row.invoice_id);
    const creator = (await this.lists.people([row.created_by]))(row.created_by);
    return this.web.page('Finance/CreditNotes/Show', { creditNote: {
      ...this.shown(row), status_label: STATUSES[row.status] ?? UNKNOWN, created_at: minutes(row.created_at), approved_at: minutes(row.approved_at), rejection_reason: row.rejection_reason, creator: creator && { name: creator.name }, invoice: invoice && { ...invoice, total: Number(invoice.total) },
    } });
  }

  private async form() {
    const body = await validForm((sent) => ({
      client_id: required(this.scope.chosen('clients')), invoice_id: idIn(this.scope, 'invoices'), amount: required(every(amount(-Infinity, Infinity), positive)), currency: required(string(3)), ...(filled(sent.invoice_id) ? {} : exchangeRate(sent)),
      status: nullable(oneOf('draft', 'issued', 'pending')), issue_date: required(date), reason: upTo(1000), description: upTo(2000),
    }));
    const data = readForm<credit_notes>({ invoice_id: null, reason: null, description: null, ...body }, {
      client_id: 'id', invoice_id: 'id', amount: 'number', currency: 'text', ...(filled(body.invoice_id) ? {} : { exchange_rate: 'number' as const }), issue_date: 'day', reason: 'text', description: 'text',
    });
    const status = text(body.status) || 'draft';
    const [client] = await context().db.$queryRaw<{ name: string }[]>`select t.name from clients t where t.id = ${data.client_id as bigint}`;
    return { ...data, exchange_rate: data.exchange_rate ?? new Prisma.Decimal(1), client_name: client!.name, status: status === 'issued' ? 'pending' : status };
  }
  @Post() @RequirePermission(DASHBOARD, VIEW, CREATE)
  async store(@Res() _res: Response) {
    await this.scope.mayWrite();
    const data = await this.form();
    const row = await this.records.transaction((work) => this.papers.saveNote(work, null, data));
    await this.tellClient(row, 'تم إصدار إشعار ائتمان جديد', `إشعار ائتمان رقم ${row.credit_note_number} بقيمة ${row.amount.toFixed(2)} ${row.currency}`, 'عرض الإشعار');
    return this.web.redirect(`${HOME}/${row.id}`, { success: 'تم إنشاء إشعار الائتمان بنجاح' });
  }
  @Put(':id') @RequirePermission(DASHBOARD, VIEW, EDIT)
  async update(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    if (!isOpen(row)) return this.web.backWithErrors({ update: ['لا يمكن تعديل إشعار ائتمان معتمد أو مطبق أو مرفوض'] });
    const data = await this.form();
    const saved = await this.records.transaction((work) => this.papers.saveNote(work, row, data));
    await this.tellClient(saved, 'تم تحديث إشعار الائتمان', `تم تحديث إشعار الائتمان ${saved.credit_note_number}، الحالة الحالية: ${STATUSES[saved.status] ?? UNKNOWN}`, 'عرض الإشعار');
    return this.web.redirect(`${HOME}/${row.id}`, { success: 'تم تحديث إشعار الائتمان بنجاح' });
  }
  @Patch(':id') @RequirePermission(DASHBOARD, VIEW, EDIT)
  patch(@Res() res: Response, @Param('id') id: string) { return this.update(res, id); }

  @Delete(':id') @RequirePermission(DASHBOARD, VIEW, 'finance.credit_notes.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    if (!isOpen(row)) return this.web.back({ error: 'لا يمكن حذف إشعار ائتمان معتمد أو مطبق أو مرفوض' });
    if (await context().db.journal_entries.count({ where: { ...this.papers.own(), reference_type: CREDIT_NOTE, reference_id: row.id, status: 'posted' } })) return this.web.back({ error: 'لا يمكن حذف إشعار الائتمان لأنه مرتبط بقيد يومية مرحّل. حفاظاً على سلامة الدفاتر يرجى عدم الحذف.' });
    await this.records.transaction((work) => this.papers.removeNote(work, row));
    return this.web.redirect(HOME, { success: 'تم حذف إشعار الائتمان بنجاح' });
  }

  @Post(':id/apply') @RequirePermission(DASHBOARD, EDIT)
  async apply(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    const note = await this.records.transaction((work) => this.papers.applyNote(work, row.id));
    await this.tellClient(note, 'تم تطبيق إشعار الائتمان', `تم تطبيق إشعار الائتمان ${note.credit_note_number} على حسابك.`, 'عرض التفاصيل');
    return this.web.back({ success: 'تم تطبيق إشعار الائتمان. تم إنشاء القيد المحاسبي.' });
  }
  @Post(':id/notify-client') @RequirePermission(DASHBOARD, EDIT)
  async notify(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    const sent = await this.tellClient(row, 'إشعار ائتمان جاهز للمراجعة', `يمكنك الآن مراجعة إشعار الائتمان ${row.credit_note_number} وتحميل نسخة PDF.`, 'فتح الإشعار');
    return this.web.back(sent ? { success: `تم إرسال الإشعار إلى ${sent} مستخدم/مستخدمين.` } : { warning: 'لا يوجد مستخدم عميل مرتبط ببريد هذا العميل لإرسال الإشعار.' });
  }

  /** The client's own sign-in, else a client or partner with the client's email. Returns how many were told. */
  private async tellClient(row: credit_notes, title: string, message: string, label: string): Promise<number> {
    const { db } = context();
    const client = row.client_id === null ? null : await db.clients.findFirst({ where: { ...this.papers.own(), id: row.client_id, deleted_at: null }, select: { id: true, email: true } });
    if (!client) return 0;
    const own = await this.records.portalUser(client);
    const users = own ? [own] : client.email ? await db.users.findMany({ where: { ...this.papers.own(), deleted_at: null, role: { in: ['client', 'partner'] }, email: { equals: client.email, mode: 'insensitive' } }, select: { id: true } }) : [];
    const path = `${HOME}/${row.id}`;
    await this.notifications.send(users.map((user) => user.id), { type: 'activity', title, message, path, label, meta: { credit_note_id: Number(row.id), pdf_url: `${web().origin}${path}/export` } });
    return users.length;
  }
}
