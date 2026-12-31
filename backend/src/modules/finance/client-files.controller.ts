import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { client_files, clients, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { amount, Check, date, every, formBody, nullable, oneOf, plainForm, required, Rule, string, text, validForm } from '../../common/fields';
import { round, sum } from '../../common/numbers';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { all, any } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { asked, askedNumber, contains, day } from '../inventory/lookups';
import { activeOf, ClientFilesService, rateOf } from './client-files.service';
import { daysBetween } from './days';
import { FinanceLists } from './lists';
import { idIn, readForm, upTo } from './paper-form';
import { money, PapersService } from './papers.service';

const { sql } = Prisma;
const [DASHBOARD, VIEW, CREATE, EDIT] = ['finance.dashboard.view', 'finance.client_files.view', 'finance.client_files.create', 'finance.client_files.edit'];
const HOME = '/finance/client-files';
const LEGAL_ENTITIES = { جمعيه: 'جمعية', شركه: 'شركة', فردي: 'فردي' };
const [MOST_NAMES, MOST_OFFERED] = [250, 400];
export const LARGEST_AMOUNT = 9_999_999_999.99;
export const FILE_AMOUNT = amount(0, LARGEST_AMOUNT);

/** Settlement files of the clients: what was spent for them, billed and paid. */
@Controller('finance/client-files')
@Screen('signed-in')
@RequirePermission(DASHBOARD, VIEW)
export class ClientFilesController {
  constructor(private readonly web: WebService, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly files: ClientFilesService, private readonly papers: PapersService) {}
  private get scope() { return this.lists.scope; }
  private find = (id: string) => this.scope.find<client_files>('client_files', id);
  private clientOf = async (id: bigint | null, columns = 'id, name, company, email, phone') => (id === null ? null : (await context().db.$queryRaw<Partial<clients>[]>`select ${Prisma.raw(columns)} from clients where ${await this.lists.clientScope.base()} and clients.id = ${id}`)[0] ?? null);
  private plain = (row: client_files) => ({ ...this.lists.clientScope.plain(row), honorarium_amount: row.honorarium_amount.toFixed(2) });

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const { db } = context();
    const [perPage, search, entity, government] = [perPageOf(req, 15), asked('search'), asked('legal_entity'), asked('government_entity')];
    const own = this.scope.rows('client_files', 't');
    const seen = await this.lists.clientScope.base();
    const client = (words: string, ...columns: string[]) => sql`t.client_id in (select clients.id from clients where ${seen} and ${contains(words, ...columns)})`;
    const { rows, total } = await this.lists.page<client_files>('client_files', all(
      own, asked('client_id') ? sql`t.client_id = ${askedNumber('client_id') ?? 0n}` : sql`true`, search ? any(contains(search, 't.file_number', 't.funder_name', 't.activity'), client(search, 'clients.name', 'clients.company')) : sql`true`,
      entity ? sql`t.legal_entity = ${entity}` : sql`true`, government ? any(client(government, 'clients.company'), contains(government, 't.funder_name')) : sql`true`,
    ), sql`t.created_at desc nulls first, t.id desc`, perPage);
    const ids = [...new Set(rows.flatMap((row) => row.client_id ?? []))];
    const known = new Map((ids.length ? await db.$queryRaw<{ id: bigint }[]>`select clients.id, clients.name, clients.company, clients.email, clients.phone from clients where ${seen} and clients.id in (${Prisma.join(ids)})` : []).map((row) => [row.id, row]));
    const names = async (query: Prisma.Sql) => (await db.$queryRaw<{ name: string }[]>(query)).map((row) => row.name);
    const offered = new Set([
      ...(await names(sql`select distinct clients.company as name from clients where ${seen} and clients.company <> '' and clients.id in (select t.client_id from client_files t where ${own}) order by 1 limit ${MOST_NAMES}`)),
      ...(await names(sql`select distinct t.funder_name as name from client_files t where ${own} and t.funder_name <> '' order by 1 limit ${MOST_NAMES}`)),
    ]);
    return this.web.page('Finance/ClientFiles/Index', {
      clientFiles: paginate(req, rows.map((row) => ({ ...this.plain(row), client: row.client_id === null ? null : known.get(row.client_id) ?? null })), total, perPage), clients: await this.lists.clientRegister(), filters: filtersOf(req, ['client_id', 'search', 'legal_entity', 'government_entity']),
      governmentEntityFilterOptions: [...offered].sort((a, b) => Buffer.compare(Buffer.from(a), Buffer.from(b))).slice(0, MOST_OFFERED), can: this.lists.can('client_files'),
    });
  }

  /** A file is written with its client, on the client's own screen. This one only leads there. */
  @Get('create') @RequirePermission(DASHBOARD, VIEW, CREATE)
  async create(@Res() _res: Response) {
    const user = currentUser();
    const id = askedNumber('client_id');
    const chosen = id ? (await this.clientOf(BigInt(id), 'id'))?.id ?? null : null;
    if (chosen !== null && user.can('clients.edit')) return this.web.redirect(`/leads/${chosen}/edit`, { success: 'أكمل بيانات ملف التسوية من قسم «بيانات ملف التسوية» في صفحة تعديل العميل.' });
    if (user.can('clients.create')) return this.web.redirect('/leads/create', { success: 'أضف العميل وفعّل «إنشاء ملف تسوية مع العميل» في نفس الشاشة عند الحاجة.' });
    return this.web.page('Finance/ClientFiles/Create', { hubOnly: true, clients: await this.lists.clientRegister(), can_clients_create: false, can_clients_edit: user.can('clients.edit'), initialClientId: chosen });
  }

  private async form(row: client_files | null) {
    const sent = text(formBody().client_id);
    const client = /^[1-9]\d{0,17}$/.test(sent) ? BigInt(sent) : row?.client_id ?? null;
    const free: Check = async (value, label) => ((await this.files.isTaken(text(value), client, row?.id ?? null)) ? `قيمة ${label} مستخدمة من قبل.` : null);
    const long = nullable(string());
    const rules: Record<string, Rule> = {
      file_number: (row ? required : nullable)(every(string(64), free)), client_id: idIn(this.scope, 'clients'), legal_entity: nullable(oneOf(...Object.keys(LEGAL_ENTITIES))), ats: upTo(100), period: upTo(64), work_code: upTo(64), qm: upTo(64), activity: upTo(255), client_phone: upTo(64), phone_number: upTo(64),
      funder_name: upTo(255), funder_address: long, mailing_address: long, declaration_signature: upTo(255), card_number: upTo(64), notes: long,
    };
    return readForm<client_files>(await validForm(rules), Object.fromEntries(Object.keys(rules).map((name) => [name, name === 'client_id' ? 'id' : 'text'])));
  }
  @Post() @RequirePermission(DASHBOARD, VIEW, CREATE)
  async store(@Res() _res: Response) {
    await this.scope.mayWrite();
    const { id } = await this.files.create(await this.form(null));
    return this.web.redirect(`${HOME}/${id}`, { success: 'تم إنشاء ملف التسوية بنجاح.' });
  }
  @Get(':id/edit') @RequirePermission(DASHBOARD, VIEW, EDIT)
  async edit(@Res() _res: Response, @Param('id') id: string) {
    return this.web.page('Finance/ClientFiles/Edit', { clientFile: this.plain(await this.find(id)), clients: await this.lists.register('id, name, company, phone, address, email, sort_order'), legalEntityOptions: LEGAL_ENTITIES });
  }
  @Put(':id') @RequirePermission(DASHBOARD, VIEW, EDIT)
  async update(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    await this.files.update(row, await this.form(row));
    return this.web.redirect(`${HOME}/${row.id}`, { success: 'تم تحديث ملف التسوية.' });
  }
  @Patch(':id') @RequirePermission(DASHBOARD, VIEW, EDIT)
  patch(@Res() res: Response, @Param('id') id: string) { return this.update(res, id); }
  @Delete(':id') @RequirePermission(DASHBOARD, VIEW, 'finance.client_files.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    const now = this.records.now();
    await context().db.client_files.update({ where: { id: row.id }, data: { deleted_at: now, updated_at: now } });
    return this.web.redirect(HOME, { success: 'تم حذف ملف التسوية.' });
  }

  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const file = await this.find(id);
    const rows = await this.files.invoices(file.id);
    const invoices = await this.files.shown(rows);
    const employees = await this.files.employees(file.id);
    const { all: costs } = await this.files.costs(file.id);
    const active = activeOf(invoices as never) as unknown as typeof invoices;
    const total = (of: (invoice: (typeof invoices)[number]) => number) => round(sum(active.map(of)));
    const [billed, collected] = [total((one) => one.total_amount), total((one) => one.paid_amount)];
    const left = round(Math.max(0, billed - collected));
    const count = (...states: string[]) => active.filter((one) => states.includes(one.status)).length;
    let balance = 0;
    const entries = (await context().db.settlement_entries.findMany({ where: { client_file_id: file.id }, orderBy: [{ entry_date: 'asc' }, { id: 'asc' }] })).map((row) => {
      const [fees, charges, payment] = [Number(row.fees), Number(row.charges), Number(row.payment)];
      balance += fees + charges - payment;
      return { id: row.id, entry_date: dayText(row.entry_date), description: row.description, fees, charges, payment, net: fees + charges - payment, balance: round(balance) };
    });
    return this.web.page('Finance/ClientFiles/Show', {
      clientFile: { ...this.plain(file), client: await this.clientOf(file.client_id, 'id, name, company, email, phone, address') }, entriesWithBalance: entries, runningBalance: round(balance),
      employeeSummary: employees.map(({ custodies, total_amount: _total, ...row }) => ({ ...row, custodies_count: custodies.length })), custodiesCount: employees.reduce((n, row) => n + row.custodies.length, 0), totalFeesFromCustodies: sum(employees.map((row) => row.total_fees)), totalExpensesFromCustodies: sum(employees.map((row) => row.total_expenses)),
      invoices: invoices.map((invoice) => ({ ...invoice, payments_count: invoice.payments.length })),
      clientStatement: { lines: this.statement(active, new Map(rows.map((row) => [row.id, dayText(row.created_at!)]))), total_billed: billed, total_paid: collected, total_remaining: left, invoices_count: active.length, paid_invoices: count('paid'), partial_invoices: count('partially_paid'), unpaid_invoices: active.length - count('paid', 'partially_paid') },
      profitability: { total_billed: billed, total_collected: collected, total_remaining: left, honorarium: total((one) => one.honorarium_total), total_costs: round(costs), net_profit: round(collected - costs), collection_rate: rateOf(collected, billed) },
      renewal: { date: day(file.renewal_date), title: file.renewal_title, notes: file.renewal_notes, calendar_event_id: file.renewal_calendar_event_id, days_remaining: file.renewal_date && daysBetween(this.lists.today(), dayText(file.renewal_date)) },
    });
  }
  /** Invoices and what was paid for them, by day, with the balance after each. */
  private statement(invoices: Awaited<ReturnType<ClientFilesService['shown']>>, created: Map<bigint, string>) {
    const byDay = <T extends { date: string }>(rows: T[]) => rows.sort((a, b) => (a.date < b.date ? -1 : a.date > b.date ? 1 : 0));
    const lines = byDay(byDay(invoices.map((invoice) => ({ date: invoice.invoice_date ?? '', invoice }))).flatMap(({ invoice }) => [
      { date: invoice.invoice_date ?? created.get(invoice.id)!, type: 'invoice', reference: invoice.invoice_number, description: `فاتورة — رسوم: ${money(invoice.fees_total)} + أتعاب: ${money(invoice.honorarium_total)}`, debit: invoice.total_amount, credit: 0, status: invoice.status, status_label: invoice.status_label, status_color: invoice.status_color, invoice_id: invoice.id },
      ...invoice.payments.map((payment) => ({
        date: payment.payment_date, type: 'payment', reference: payment.payment_number, description: `دفعة — ${payment.method_label}${payment.reference_number ? ` / ${payment.reference_number}` : ''}`, debit: 0, credit: payment.amount, status: 'paid', status_label: 'دفعة', status_color: 'success', invoice_id: invoice.id,
      })),
    ]));
    let balance = 0;
    return lines.map((line) => ({ ...line, balance: round(balance += line.debit - line.credit) }));
  }

  @Post(':id/entries') @RequirePermission(DASHBOARD, EDIT)
  async addEntry(@Res() _res: Response, @Param('id') id: string) {
    const file = await this.find(id);
    await this.scope.mayWrite(file);
    const body = await validForm({ entry_date: required(date), description: required(string(255)), fees: required(FILE_AMOUNT), charges: required(FILE_AMOUNT), payment: required(FILE_AMOUNT), notes: nullable(string()) });
    const data = readForm(body, { entry_date: 'day', description: 'text', fees: 'number', charges: 'number', payment: 'number', notes: 'text' });
    await context().db.settlement_entries.create({ data: this.papers.stamped({ ...data, client_file_id: file.id }) as unknown as Prisma.settlement_entriesUncheckedCreateInput });
    return this.web.back({ success: 'تم إضافة حركة التسوية.' });
  }
  @Post(':id/renewal') @RequirePermission(DASHBOARD, EDIT)
  async renewal(@Res() _res: Response, @Param('id') id: string) {
    const file = await this.find(id);
    await this.scope.mayWrite(file);
    const body = await plainForm({ renewal_date: nullable(date), renewal_title: upTo(255), renewal_notes: upTo(1000) });
    const data = readForm<client_files>({ renewal_date: null, renewal_title: null, renewal_notes: null, ...body }, { renewal_date: 'day', renewal_title: 'text', renewal_notes: 'text' }) as Pick<client_files, 'renewal_date' | 'renewal_title' | 'renewal_notes'>;
    await this.files.renew(file, data);
    return this.web.back({ success: data.renewal_date ? 'تم حفظ موعد التجديد وإضافته للتقويم تلقائياً.' : 'تم إلغاء موعد التجديد وحذف الحدث من التقويم.' });
  }
  @Post(':id/honorarium') @RequirePermission(DASHBOARD)
  async honorarium(@Res() _res: Response, @Param('id') id: string) {
    const file = await this.find(id);
    const user = currentUser();
    if (!user.isAdmin && !user.can('finance.client_files.set_honorarium')) throw new Refused('ليس لديك صلاحية تحديد الأتعاب.');
    await this.scope.mayWrite(file);
    const body = await plainForm({ honorarium_amount: required(FILE_AMOUNT), honorarium_notes: upTo(500) });
    const now = this.records.now();
    const by = (await this.lists.people([user.id]))(user.id);
    await context().db.client_files.update({ where: { id: file.id }, data: { honorarium_amount: round(Number(body.honorarium_amount)), honorarium_notes: text(body.honorarium_notes) || null, honorarium_set_by: by?.name ?? null, honorarium_set_at: now, honorarium_set_by_user_id: user.id, updated_at: now } });
    return this.web.back({ success: 'تم تحديث الأتعاب بنجاح.' });
  }
}
