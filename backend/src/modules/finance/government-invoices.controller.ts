import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { government_invoices, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { amount, atLeast, date, eachOf, list, nullable, oneOf, required, string, text, validForm } from '../../common/fields';
import { float, round, sum } from '../../common/numbers';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { all } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { asked, askedNumber, contains, minutes } from '../inventory/lookups';
import { FinanceLists, Option } from './lists';
import { readForm, upTo } from './paper-form';
import { PapersService } from './papers.service';

const { sql, raw } = Prisma;
const [DASHBOARD, VIEW, CREATE, EDIT] = ['finance.dashboard.view', 'finance.government_invoices.view', 'finance.government_invoices.create', 'finance.government_invoices.edit'];
const HOME = '/finance/government-invoices';
const STATUSES: Record<string, string> = { draft: 'مسودة', submitted: 'مقدمة', approved: 'موافق عليها', rejected: 'مرفوضة', paid: 'مدفوعة' };
const SORTS = ['invoice_number', 'government_entity', 'status', 'invoice_date'];
const OPEN = ['draft', 'submitted'];
const ANY = Infinity;

/** Fees and taxes the government asks for. They have no entry of their own: what pays them does. */
@Controller('finance/government-invoices')
@Screen('signed-in')
@RequirePermission(DASHBOARD, VIEW)
export class GovernmentInvoicesController {
  constructor(private readonly web: WebService, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly papers: PapersService) {}
  private get scope() { return this.lists.scope; }
  private find = (id: string) => this.scope.find<government_invoices>('government_invoices', id);

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const { db } = context();
    const [perPage, search, status, source, sort] = [perPageOf(req, 15), asked('search'), asked('status'), asked('source'), asked('sort')];
    const own = this.scope.rows('government_invoices', 't');
    const column = sort === 'amount' ? 'total' : SORTS.includes(sort) ? sort : 'created_at';
    const { rows, total } = await this.lists.page<government_invoices>('government_invoices', all(
      own, search ? contains(search, 't.invoice_number', 't.government_entity') : sql`true`, status ? sql`t.status = ${status}` : sql`true`, source ? sql`t.source = ${source}` : sql`true`, asked('employee_id') ? sql`t.employee_id = ${askedNumber('employee_id') ?? 0n}` : sql`true`,
    ), sql`t.${raw(column)} ${raw(asked('direction') === 'asc' ? 'asc nulls first' : 'desc nulls last')}, t.id desc`, perPage);
    const person = await this.lists.named<Option & { email: string }>('users', 'id, name, email', rows.flatMap((row) => [row.employee_id, row.created_by]));
    const custody = await this.lists.named<{ id: bigint; code: string }>('custodies', 'id, code', rows.map((row) => row.custody_id));
    const [fromCustody] = await db.$queryRaw<{ n: bigint }[]>`select count(*) as n from government_invoices t where ${own} and t.source = 'custody'`;
    return this.web.page('Finance/GovernmentInvoices/Index', {
      governmentInvoices: paginate(req, rows.map((row) => ({
        id: row.id, invoice_number: row.invoice_number, government_entity: row.government_entity, subtotal: Number(row.subtotal), tax_amount: Number(row.tax_amount), total: Number(row.total), amount: Number(row.total), currency: row.currency, status: row.status, invoice_date: dayText(row.invoice_date),
        due_date: row.due_date && dayText(row.due_date), source: row.source ?? 'manual', source_label: row.source === 'custody' ? 'من عهدة' : 'يدوي', employee_name: person(row.employee_id)?.name ?? null, employee_email: person(row.employee_id)?.email ?? null, custody_code: custody(row.custody_id)?.code ?? null,
        custody_id: row.custody_id, creator_name: person(row.created_by)?.name ?? null, created_at: row.created_at && dayText(row.created_at),
      })), total, perPage),
      stats: { ...(await this.lists.states('government_invoices', ...Object.keys(STATUSES))), from_custody: Number(fromCustody!.n) }, filters: filtersOf(req, ['search', 'status', 'sort', 'direction', 'source', 'employee_id']), can: this.lists.can('government_invoices'),
      employeeFilter: await db.$queryRaw<Option[]>`select u.id, u.name from users u where ${this.scope.rows('users', 'u')} and u.id in (select t.employee_id from government_invoices t where ${own} and t.source = 'custody') order by u.name, u.id`,
    });
  }

  @Get('create') @RequirePermission(DASHBOARD, VIEW, CREATE)
  create(@Res() _res: Response) { return this.web.page('Finance/GovernmentInvoices/Create', {}); }

  private shown = (row: government_invoices) => ({
    id: row.id, invoice_number: row.invoice_number, government_entity: row.government_entity, items: row.items ?? [], tax_rate: Number(row.tax_rate), currency: row.currency, status: row.status, invoice_date: dayText(row.invoice_date), due_date: row.due_date && dayText(row.due_date), description: row.description, notes: row.notes,
  });
  @Get(':id/edit') @RequirePermission(DASHBOARD, VIEW, EDIT)
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    return OPEN.includes(row.status) ? this.web.page('Finance/GovernmentInvoices/Edit', { governmentInvoice: this.shown(row) }) : this.closed(row);
  }
  private closed(row: government_invoices) { return this.web.redirect(`${HOME}/${row.id}`, { error: 'لا يمكن تعديل فاتورة موافق عليها أو مرفوضة أو مدفوعة.' }); }
  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    const person = await this.lists.named<Option & { email: string }>('users', 'id, name, email', [row.employee_id, row.created_by]);
    const creator = person(row.created_by);
    return this.web.page('Finance/GovernmentInvoices/Show', { governmentInvoice: {
      ...this.shown(row), subtotal: Number(row.subtotal), tax_amount: Number(row.tax_amount), total: Number(row.total), status_label: STATUSES[row.status] ?? row.status, created_at: minutes(row.created_at), creator: creator && { name: creator.name }, source: row.source ?? 'manual',
      source_label: row.source === 'custody' ? 'من عهدة موظف' : 'إنشاء يدوي', employee: person(row.employee_id), custody: (await this.lists.named('custodies', 'id, code, purpose', [row.custody_id]))(row.custody_id),
    } });
  }

  private async form() {
    const body = await validForm((sent) => ({
      government_entity: required(string(255)), invoice_number: upTo(100), currency: required(string(10)), items: required(list, atLeast(1)),
      ...eachOf(sent, 'items', { description: () => upTo(500), quantity: () => required(amount(0, ANY)), rate: () => required(amount(0, ANY)), amount: () => nullable(amount(0, ANY)) }),
      tax_rate: nullable(amount(0, 100)), status: nullable(oneOf(...Object.keys(STATUSES))), invoice_date: required(date), due_date: nullable(date), description: upTo(2000), notes: upTo(2000),
    }));
    // Only these are kept of a line.
    const items = (Object.values(body.items as object) as Record<string, unknown>[]).map((line) => ({ ...Object.fromEntries(['description', 'quantity', 'rate'].filter((key) => line[key] !== undefined).map((key) => [key, line[key]])), amount: float(line.quantity) * float(line.rate) }));
    const [subtotal, rate] = [sum(items.map((line) => line.amount)), float(body.tax_rate)];
    const tax = round(subtotal * (rate / 100));
    const data = readForm<government_invoices>({ due_date: null, description: null, notes: null, ...body }, { government_entity: 'text', currency: 'text', invoice_date: 'day', due_date: 'day', description: 'text', notes: 'text' });
    return { ...data, items: items as Prisma.InputJsonValue, subtotal: round(subtotal), tax_rate: rate, tax_amount: tax, total: round(subtotal + tax), status: text(body.status) || 'draft', ...(text(body.invoice_number) && text(body.invoice_number) !== '0' && { invoice_number: text(body.invoice_number) }) };
  }
  @Post() @RequirePermission(DASHBOARD, VIEW, CREATE)
  async store(@Res() _res: Response) {
    await this.scope.mayWrite();
    const data = await this.form();
    const row = await this.records.transaction(async ({ tx }) => tx.government_invoices.create({
      data: this.papers.stamped({ invoice_number: data.invoice_number ?? (await this.papers.nextNumber(tx, 'government_invoices', 'invoice_number', 'GOV-')), ...data }) as unknown as Prisma.government_invoicesUncheckedCreateInput,
    }));
    return this.web.redirect(`${HOME}/${row.id}`, { success: 'تم إنشاء الفاتورة الحكومية بنجاح' });
  }
  /** Only while it is still open: another request may have closed it since it was read. */
  private change = async ({ id }: government_invoices, data: object) => (await context().db.government_invoices.updateMany({ where: { id, status: { in: OPEN }, deleted_at: null }, data: { ...data, updated_at: this.records.now() } })).count > 0;
  @Put(':id') @RequirePermission(DASHBOARD, VIEW, EDIT)
  async update(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    if (!OPEN.includes(row.status) || !(await this.change(row, await this.form()))) return this.closed(row);
    return this.web.redirect(`${HOME}/${row.id}`, { success: 'تم تحديث الفاتورة الحكومية بنجاح' });
  }
  @Patch(':id') @RequirePermission(DASHBOARD, VIEW, EDIT)
  patch(@Res() res: Response, @Param('id') id: string) { return this.update(res, id); }

  @Delete(':id') @RequirePermission(DASHBOARD, VIEW, 'finance.government_invoices.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    return this.web.redirect(HOME, (await this.change(row, { deleted_at: this.records.now() })) ? { success: 'تم حذف الفاتورة الحكومية بنجاح' } : { error: 'لا يمكن حذف فاتورة موافق عليها أو مرفوضة أو مدفوعة.' });
  }
}
