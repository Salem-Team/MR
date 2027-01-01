import { Controller, Delete, Get, HttpStatus, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { price_quotes, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { amount, atLeast, date, eachOf, every, flag, list, matches, maxItems, nullable, oneOf, plainForm, present, required, Rule, sometimes, string, text, validForm } from '../../common/fields';
import { float, round } from '../../common/numbers';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { setting } from '../../common/settings';
import { NotificationsService } from '../../common/notifications.service';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { boqTotals } from '../clients/boq';
import { idOf } from '../clients/checks';
import { all } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { saveSetting, settingsChanged } from '../crm/forms';
import { asked, askedNumber, contains, flagged, minutes } from '../inventory/lookups';
import { Contracts } from '../work/contracts.service';
import { FinanceLists } from './lists';
import { readForm, upTo } from './paper-form';
import { PapersService } from './papers.service';
import { PrintedPapers } from './printed-papers.service';
import { DEFAULT_COLUMNS, QuoteColumn, QuoteLine, quoteTotals } from './quote-totals';

const { sql } = Prisma;
const [VIEW, CREATE, EDIT, DELETE, OFFER_3D] = ['view', 'create', 'edit', 'delete', 'offer3d'].map((name) => `finance.price_quotes.${name}`) as [string, string, string, string, string];
const HOME = '/finance/price-quotes';
const STATUSES: Record<string, string> = { draft: 'مسودة', sent: 'مرسلة', accepted: 'مقبولة', rejected: 'مرفوضة', expired: 'منتهية' };
const SORTS = ['quote_number', 'client_name', 'status', 'quote_date', 'expiry_date'];
const SHORT = ['subtitle', 'city', 'project', 'owner', 'area', 'duration'];
const LONG = ['works_3d', 'works_interior', 'scope', 'payment'];
const isOpen = (quote: price_quotes) => ['draft', 'sent'].includes(quote.status);
const json = (value: unknown) => (value === null || value === undefined ? Prisma.DbNull : (value as Prisma.InputJsonValue));
const written = (value: unknown): boolean => (value !== null && typeof value === 'object' ? Object.values(value).some(written) : Boolean(value) && value !== '0');
const refuse = (field: string, message: string): never => { throw new ValidationError({ [field]: [message] }); };
type Section = { key: string; title: string; default_lines?: string };

/** Price quotes. Whoever may write 3D offers does it inside the document itself. */
@Controller('finance')
@Screen('signed-in')
@RequirePermission(VIEW)
export class PriceQuotesController {
  constructor(private readonly web: WebService, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly papers: PapersService, private readonly prints: PrintedPapers, private readonly contracts: Contracts, private readonly notifications: NotificationsService) {}
  private get scope() { return this.lists.scope; }
  private find = (id: string) => this.scope.find<price_quotes>('price_quotes', id);
  private clients = () => this.lists.payers('id, name, email, phone, address, sort_order');

  /** Where the reader came from is kept in the address of the quote. */
  private from() { const { req } = web(); return text((req.body as Record<string, unknown> | undefined)?.return ?? req.query.return); }
  private to = (id: bigint, flash?: Record<string, string>) => this.web.redirect(`${HOME}/${id}${this.from() && `?${new URLSearchParams({ return: this.from() }).toString()}`}`, flash);
  private toList = (flash: Record<string, string>) => this.web.redirect(this.from() === 'contracts' ? '/work/contracts?kind=3d' : HOME, flash);

  @Get('price-quotes')
  async index(@Res() _res: Response) {
    const { req } = web();
    const [perPage, search, status, client, sort] = [perPageOf(req, 15), asked('search'), asked('status'), askedNumber('client_id'), asked('sort')];
    const own = all(this.scope.rows('price_quotes', 't'), sql`t.offer is null`);
    const column = sort === 'amount' ? 'total' : SORTS.includes(sort) ? sort : 'created_at';
    const { rows, total } = await this.lists.page<price_quotes>('price_quotes', all(
      own, search ? contains(search, 't.quote_number', 't.client_name') : sql`true`, status ? sql`t.status = ${status}` : sql`true`, client ? sql`t.client_id = ${client}` : sql`true`,
    ), sql`t.${Prisma.raw(column)} ${Prisma.raw(asked('direction') === 'asc' ? 'asc nulls first' : 'desc nulls last')}, t.id desc`, perPage);
    const counts = await context().db.$queryRaw<{ status: string; n: bigint }[]>`select t.status, count(*) as n from price_quotes t where ${own} group by t.status`;
    const count = (...states: string[]) => counts.filter((row) => states.includes(row.status)).reduce((sum, row) => sum + Number(row.n), 0);
    return this.web.page('Finance/PriceQuotes/Index', {
      quotes: paginate(req, rows.map((row) => ({ ...row, ...Object.fromEntries((['document_tax_rate', 'subtotal', 'tax_amount', 'total'] as const).map((key) => [key, row[key].toFixed(2)])) })), total, perPage),
      stats: { total: count(...counts.map((row) => row.status)), ...Object.fromEntries(Object.keys(STATUSES).map((state) => [state, count(state)])) },
      clients: await this.lists.payers('id, name, email, sort_order'), filters: filtersOf(req, ['search', 'status', 'client_id', 'sort', 'direction']), can: this.lists.can('price_quotes'),
    });
  }

  /** The lines of the client's bill of quantities, with its fee, discount and tax, so that the quote comes to the same total. */
  private async prefill() {
    const id = askedNumber('client_id');
    // An amount in the address is the agreed price of a 3D offer, not of the works.
    if (!id || asked('amount')) return null;
    const [client] = await context().db.$queryRaw<{ id: bigint }[]>`select t.id from clients t where ${all(this.scope.payers('t'), this.scope.limit('clients', this.scope.viewing(), 't'))} and t.id = ${id}`;
    const boq = client && (await context().db.client_boqs.findFirst({ where: { ...this.papers.own(), client_id: client.id }, include: { client_boq_items: { orderBy: [{ group_no: 'asc' }, { sort: 'asc' }, { id: 'asc' }] } } }));
    if (!boq?.client_boq_items.length) return null;
    const totals = boqTotals(boq, boq.client_boq_items);
    const vat = Number(boq.vat_pct);
    const row = (description: string, unit: string | null, qty: number, price: number) => ({ description, qty, price, unit: unit ?? '' });
    return {
      rows: [
        ...boq.client_boq_items.map((item) => row(item.description ?? '', item.unit, Number(item.qty), Number(item.unit_price))),
        ...(totals.admin > 0 ? [row(`مصاريف إدارية ${Number(boq.admin_pct)}%`, '', 1, totals.admin)] : []),
        // The bill takes its discount after the tax, where a quote taxes every line.
        ...(totals.discount > 0 ? [row('خصم', '', 1, -round(totals.discount / (1 + vat / 100)))] : []),
      ],
      vat,
    };
  }
  @Get('price-quotes/create') @RequirePermission(VIEW, CREATE)
  async create(@Res() _res: Response) {
    return this.web.page('Finance/PriceQuotes/Create', {
      clients: await this.clients(), defaultColumns: DEFAULT_COLUMNS, boqPrefill: await this.prefill(), defaultTaxRate: float(await setting('estimation.default_tax_rate')), defaultTaxMode: text(await setting('estimation.tax_mode')), ...(await this.offer3d()), offerDefaults: currentUser().can(OFFER_3D) ? await this.defaults() : [],
    });
  }
  /** The document that a 3D offer is written in, for who may write one. */
  private async offer3d(number?: string) {
    const user = currentUser();
    const may = user.can(OFFER_3D);
    return {
      canOffer3d: may, offerDocument: may ? await this.prints.blankOffer(number) : null, offerSections: may ? await this.prints.sections() : [],
      sectionPerms: Object.fromEntries(['add', 'edit', 'delete'].map((action) => [action, may && user.can(`${OFFER_3D}.sections.${action}`)])),
    };
  }
  private async defaults() {
    const kept = ['subtitle', 'city', 'project', 'duration', 'works_3d', 'works_interior', 'scope', 'payment', 'notes'];
    return { ...Object.fromEntries(await Promise.all(kept.map(async (key) => [key, text(await setting(`quote3d.default_${key}`))] as const))), closing: await this.prints.closing() };
  }

  private async shown(row: price_quotes) {
    const contract = await context().db.contracts.findFirst({ where: { ...this.papers.own(), price_quote_id: row.id, deleted_at: null }, select: { id: true, contract_number: true, subject: true } });
    const creator = (await this.lists.people([row.created_by]))(row.created_by);
    const { id, quote_number, client_id, client_name, client_email, client_phone, client_address, columns, items, tax_enabled, tax_mode, currency, status, description, notes, offer, import_source, import_legacy_id } = row;
    return {
      id, quote_number, client_id, client_name, client_email, client_phone, client_address, columns, items: items ?? [], tax_enabled, tax_mode, document_tax_rate: Number(row.document_tax_rate), subtotal: Number(row.subtotal), tax_amount: Number(row.tax_amount), total: Number(row.total),
      currency, status, status_label: STATUSES[status] ?? status, quote_date: dayText(row.quote_date), expiry_date: row.expiry_date && dayText(row.expiry_date), description, notes, offer, created_at: minutes(row.created_at), creator: creator && { name: creator.name }, import_source, import_legacy_id, contract,
    };
  }
  /** A 3D offer opens inside the contracts, so its address says so. */
  private asOffer(row: price_quotes, page: string) {
    if (!written(row.offer) || web().req.query.return) return null;
    web().session.reflash();
    return this.web.redirect(`${HOME}/${row.id}${page}?return=contracts`);
  }
  @Get('price-quotes/:id/edit') @RequirePermission(VIEW, EDIT)
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    if (!isOpen(row)) return this.to(row.id, { error: 'لا يمكن تعديل عرض سعر في هذه الحالة.' });
    const inContracts = this.asOffer(row, '/edit');
    if (inContracts !== null) return inContracts;
    return this.web.page('Finance/PriceQuotes/Edit', { quote: await this.shown(row), clients: await this.clients(), defaultColumns: DEFAULT_COLUMNS, ...(await this.offer3d(row.quote_number ?? undefined)) });
  }
  @Get('price-quotes/:id/export')
  async print(@Res() _res: Response, @Param('id') id: string) { return this.prints.quote(await this.find(id)); }
  @Get('price-quotes/:id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    const inContracts = this.asOffer(row, '');
    if (inContracts !== null) return inContracts;
    const user = currentUser();
    return this.web.page('Finance/PriceQuotes/Show', { quote: await this.shown(row), can: { ...this.lists.can('price_quotes'), convert_to_contract: user.hasFullAccess || user.can('work.contracts.create') } });
  }

  private async form() {
    const long = (max: number, ...keys: string[]) => Object.fromEntries(keys.map((key) => [`offer.${key}`, upTo(max)] as [string, Rule]));
    const body = await validForm((sent) => ({
      client_id: required(this.scope.payer), currency: required(string(10)), columns: nullable(list, maxItems(24)),
      ...eachOf(sent, 'columns', {
        key: () => required(every(string(64), matches(/^[a-z][a-z0-9_]*$/))), label: () => required(string(120)), kind: () => required(every(string(), oneOf('text', 'number', 'currency', 'percent'))), role: () => nullable(every(string(), oneOf('none', 'qty', 'unit_price', 'line_total', 'line_tax'))),
      }),
      items: required(list, atLeast(1)), ...eachOf(sent, 'items', { '': () => sometimes(list) }), tax_enabled: sometimes(flag), tax_mode: required(every(string(), oneOf('none', 'document', 'per_line'))), document_tax_rate: nullable(amount(0, 100)), status: nullable(oneOf('draft', 'sent')), quote_date: required(date), expiry_date: nullable(date),
      description: upTo(2000), notes: upTo(2000), offer: nullable(list), ...long(200, ...SHORT), ...long(3000, ...LONG), 'offer.closing': upTo(1000), 'offer.sections': nullable(list), ...eachOf(sent, 'offer.sections', { '': () => upTo(3000) }),
    }));
    const given = Object.values(body.columns ?? {}) as Partial<QuoteColumn>[];
    const kept = given.map((column) => Object.fromEntries((['key', 'label', 'kind', 'role'] as const).filter((key) => column[key] !== undefined).map((key) => [key, column[key]])) as unknown as QuoteColumn);
    const columns = kept.length ? kept : null;
    const taxEnabled = body.tax_enabled === undefined || flagged(body.tax_enabled);
    const taxMode = taxEnabled ? text(body.tax_mode) : 'none';
    if (taxMode === 'per_line' && columns && !columns.some((column) => column.role === 'line_tax')) refuse('tax_mode', 'عند اختيار «ضريبة لكل بند» يجب إضافة عمود ضريبة (%) من زر الأعمدة.');
    const described = (kept.find((column) => column.key === 'description') ?? kept.find((column) => column.kind === 'text'))?.key ?? 'description';
    const lines = Object.values(body.items as object) as QuoteLine[];
    if (lines.some((line) => !text(line[described]).trim() && line[described] !== true)) refuse('items', 'أدخل وصف البند لكل سطر في الجدول.');
    const rate = float(body.document_tax_rate ?? (await setting('estimation.default_tax_rate')));
    const totals = quoteTotals(columns, lines, taxMode, rate, Math.trunc(float(await setting('accounting.decimal_places'))));
    if (totals.total <= 0) refuse('items', 'إجمالي عرض السعر يجب أن يكون أكبر من صفر.');
    const [client] = await context().db.$queryRaw<{ name: string; email: string | null; phone: string | null; address: string | null; tenant_id: bigint | null }[]>`select t.name, t.email, t.phone, t.address, t.tenant_id from clients t where t.id = ${idOf(body.client_id)}`;
    // Only what the form of the offer has is kept of it.
    const sent = (body.offer ?? {}) as Record<string, unknown>;
    const offer = Object.fromEntries([...SHORT, ...LONG, 'closing', 'sections'].filter((key) => sent[key] !== undefined).map((key) => [key, sent[key]]));
    const data = {
      ...readForm<price_quotes>({ expiry_date: null, description: null, notes: null, ...body }, { client_id: 'id', currency: 'text', quote_date: 'day', expiry_date: 'day', description: 'text', notes: 'text' }), status: text(body.status) || 'draft',
      client_name: client!.name, client_email: client!.email, client_phone: client!.phone, client_address: client!.address, columns: json(columns), items: json(totals.items), tax_enabled: taxEnabled, tax_mode: taxMode, document_tax_rate: rate, subtotal: round(totals.subtotal), tax_amount: totals.tax_amount, total: totals.total,
    };
    return { data, tenantId: client!.tenant_id ?? currentUser().tenantId, offer: Object.keys(offer).length ? offer : null };
  }
  @Post('price-quotes') @RequirePermission(VIEW, CREATE)
  async store(@Res() _res: Response) {
    await this.scope.mayWrite();
    const { data, tenantId, offer } = await this.form();
    const row = await this.records.transaction(async (work) => {
      const number = await this.papers.nextNumber(work.tx, 'price_quotes', 'quote_number', text(await setting('estimation.price_quote_prefix')), true);
      const made = await work.tx.price_quotes.create({ data: this.papers.stamped({ ...data, tenant_id: tenantId, offer: json(currentUser().can(OFFER_3D) ? offer : null), quote_number: number }) as unknown as Prisma.price_quotesUncheckedCreateInput });
      await this.records.linkDeal(work, made, 'price_quote_id', 'proposal');
      return made;
    });
    return this.to(row.id, { success: 'تم إنشاء عرض السعر بنجاح' });
  }

  @Put('price-quotes/:id') @RequirePermission(VIEW, EDIT)
  async update(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    if (!isOpen(row)) return this.to(row.id, { error: 'لا يمكن تعديل عرض سعر في هذه الحالة.' });
    const { data, offer } = await this.form();
    // The form sends the fields of an offer empty: a plain quote does not become a 3D one by that.
    const rewritten = currentUser().can(OFFER_3D) && offer && (written(row.offer) || written(offer));
    await context().db.price_quotes.update({ where: { id: row.id }, data: { ...data, ...(rewritten && { offer: json(offer) }), updated_at: this.records.now() } as unknown as Prisma.price_quotesUncheckedUpdateInput });
    return this.to(row.id, { success: 'تم تحديث عرض السعر بنجاح' });
  }
  @Patch('price-quotes/:id') @RequirePermission(VIEW, EDIT)
  patch(@Res() res: Response, @Param('id') id: string) { return this.update(res, id); }

  /** Only while it is still open: another request may have changed it since it was read. */
  private change = async (row: price_quotes, data: Prisma.price_quotesUncheckedUpdateManyInput) =>
    (await context().db.price_quotes.updateMany({ where: { id: row.id, status: { in: ['draft', 'sent'] }, deleted_at: null }, data: { ...data, updated_at: this.records.now() } })).count > 0;

  @Post('price-quotes/:id/accept') @RequirePermission(EDIT)
  async accept(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    return this.to(row.id, (await this.change(row, { status: 'accepted' })) ? { success: 'تم قبول عرض السعر بنجاح' } : { error: 'لا يمكن قبول عرض سعر في هذه الحالة.' });
  }

  /** An accepted quote becomes a draft contract of the same value, once. */
  @Post('price-quotes/:id/convert-to-contract') @RequirePermission('work.contracts.create')
  async convert(@Res() _res: Response, @Param('id') id: string) {
    const quote = await this.find(id);
    await this.scope.mayWrite(quote);
    if (quote.status !== 'accepted') refuse('status', 'يمكن تحويل عرض السعر المقبول فقط إلى عقد.');
    if (!quote.client_id) return refuse('client_id', 'عرض السعر يجب أن يكون مرتبطاً بعميل قبل التحويل إلى عقد.');
    const clientId = quote.client_id;
    const contract = await this.records.transaction(async (work) => {
      const { tx } = work;
      // Two at once: the second waits, then finds the contract of the first.
      await tx.$queryRaw`select id from price_quotes where id = ${quote.id} for update`;
      if (await tx.contracts.count({ where: { price_quote_id: quote.id, deleted_at: null } })) refuse('contract', 'تم تحويل هذا العرض إلى عقد مسبقاً.');
      const client = await tx.clients.findFirst({ where: { id: clientId, deleted_at: null, OR: [this.papers.own(), { tenant_id: null }] } });
      if (!client) return refuse('client_id', 'العميل المرتبط بعرض السعر غير متاح.');
      const made = await this.contracts.save(work, null, {
        tenant_id: client.tenant_id ?? currentUser().tenantId ?? quote.tenant_id, contract_number: this.contracts.newNumber(), subject: `عقد من عرض سعر ${quote.quote_number}`, title: [...(quote.description ?? '')].slice(0, 500).join('') || null,
        // A 3D design is not work to be carried out.
        execution_type: quote.offer ? null : await this.contracts.pricedBy(client), client_id: client.id, price_quote_id: quote.id, party_type: 'client', party_id: client.id, type: 'service', value: quote.total,
        currency: (quote.currency || 'EGP').slice(0, 3).toUpperCase(), status: 'draft', description: quote.description,
      });
      await this.records.log(work, client.id, {
        action: 'contract_created', description: `تم إنشاء عقد من عرض سعر ${quote.quote_number}: ${made.contract_number!}`, old: quote.quote_number, new: made.contract_number!, subject: ['Contract', made.id],
      });
      return made;
    });
    const path = `/work/contracts/${contract.id}`;
    await this.notifications.sendToHolders('work.contracts.view', { type: 'activity', title: 'تم إنشاء عقد من عرض سعر', message: `${contract.subject} - ${contract.contract_number!}`, path, label: 'عرض العقد' });
    return this.web.redirect(path, { success: 'تم تحويل عرض السعر إلى عقد بنجاح' });
  }

  @Delete('price-quotes/:id') @RequirePermission(VIEW, DELETE)
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    return this.toList((await this.change(row, { deleted_at: this.records.now() })) ? { success: 'تم حذف عرض السعر بنجاح' } : { error: 'لا يمكن حذف عرض سعر في هذه الحالة.' });
  }

  /** The company's own sections of a 3D offer. */
  @Put('price-quote-sections')
  async sections(@Res() _res: Response) {
    const user = currentUser();
    if (!user.can(OFFER_3D)) throw new Refused();
    await this.scope.mayWrite();
    const body = await plainForm((sent) => ({
      sections: present(list, maxItems(20)), ...eachOf(sent, 'sections', { key: () => required(matches(/^s_[a-z0-9]{1,30}$/)), title: () => required(string(120)), default_lines: () => upTo(3000) }),
    }));
    const next = [...new Map((Object.values(body.sections as object) as Section[]).reverse().map(({ key, title, default_lines }) => [key, { key, title: title.trim(), default_lines: default_lines ?? '' }])).values()].reverse();
    const saved = await setting('quote3d.custom_sections');
    const old = (Array.isArray(saved) ? (saved as Partial<Section>[]) : []).filter((section): section is Section => section?.key !== undefined && section.title !== undefined);
    const [before, after] = [new Map(old.map((section) => [section.key, section])), new Set(next.map((section) => section.key))];
    const kept = next.filter((section) => before.has(section.key));
    const edited = kept.some((section, i) => section.title !== before.get(section.key)!.title || section.default_lines !== (before.get(section.key)!.default_lines ?? '') || section.key !== old.filter((one) => after.has(one.key))[i]!.key);
    const needed = { add: kept.length < next.length, delete: old.some((section) => !after.has(section.key)), edit: edited };
    for (const [action, isNeeded] of Object.entries(needed)) if (isNeeded && !user.can(`${OFFER_3D}.sections.${action}`)) throw new Refused();
    await saveSetting(context().db, 'quote3d.custom_sections', next, this.records.now());
    await settingsChanged();
    return this.web.json({ sections: next }, HttpStatus.OK);
  }

  // Estimates and proposals became price quotes. Their old addresses lead to them.

  private any = (action: string) => ['price_quotes', 'estimates', 'proposals'].some((name) => currentUser().can(`finance.${name}.${action}`));
  private kind() { return web().req.path.startsWith('/finance/estimates') ? 'estimate' : 'proposal'; }
  private async old(action: string, id: string): Promise<price_quotes | null> {
    const kind = this.kind();
    const where = { ...this.papers.own(), id: BigInt(id), deleted_at: null };
    if (!(kind === 'estimate' ? await context().db.estimates.count({ where }) : await context().db.proposals.count({ where }))) throw new NotFound();
    if (!this.any(action)) throw new Refused();
    return context().db.price_quotes.findFirst({ where: { ...this.papers.own(), import_source: kind, import_legacy_id: BigInt(id), deleted_at: null } });
  }
  private toNew = (quote: price_quotes | null, page = '') => (quote ? this.web.redirect(`${HOME}/${quote.id}${page}`) : this.web.redirect(HOME, { warning: `لم يُعثر على عرض السعر المرتبط بهذا ${this.kind() === 'estimate' ? 'التقدير' : 'المقترح'}.` }));
  @Get(['estimates', 'proposals']) @RequirePermission('finance.dashboard.view')
  oldList(@Res() _res: Response) {
    if (!this.any('view')) throw new Refused();
    return this.web.redirect(HOME + new URL(web().req.originalUrl, 'http://localhost').search);
  }
  @Get(['estimates/create', 'proposals/create']) @RequirePermission('finance.dashboard.view')
  oldCreate(@Res() _res: Response) {
    if (!this.any('create')) throw new Refused();
    return this.web.redirect(`${HOME}/create`);
  }
  @Get(['estimates/:id', 'proposals/:id']) @RequirePermission('finance.dashboard.view')
  async oldShow(@Res() _res: Response, @Param('id') id: string) { return this.toNew(await this.old('view', id)); }
  @Get(['estimates/:id/edit', 'proposals/:id/edit']) @RequirePermission('finance.dashboard.view')
  async oldEdit(@Res() _res: Response, @Param('id') id: string) { return this.toNew(await this.old('edit', id), '/edit'); }
  @Delete(['estimates/:id', 'proposals/:id']) @RequirePermission('finance.dashboard.view')
  async oldDestroy(@Res() _res: Response, @Param('id') id: string) {
    const quote = await this.old('delete', id);
    if (!quote) return this.toNew(null);
    await this.scope.mayWrite(quote);
    if (await this.change(quote, { deleted_at: this.records.now() })) return this.web.redirect(HOME, { success: 'تم حذف عرض السعر بنجاح' });
    return this.web.redirect(HOME, { error: `لا يمكن حذف عرض سعر مقبول أو مرفوض${this.kind() === 'estimate' ? ' أو منتهٍ' : ''}.` });
  }
}
