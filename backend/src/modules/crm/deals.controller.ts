import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { NOT_FOUND_MESSAGE, ValidationError } from '../../common/errors';
import { amount, date, exists, integer, nullable, oneOf, parseDay, required, say, string, text, validForm } from '../../common/fields';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { setting } from '../../common/settings';
import { rowId } from '../../common/validation';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { all, ClientScope } from '../clients/client-scope';

const { sql } = Prisma;
export const DEAL_STAGES: Record<string, string> = { qualification: 'تأهيل', proposal: 'عرض', negotiation: 'تفاوض', won: 'فوز', lost: 'خسارة' };
const SORTS = ['created_at', 'title', 'value', 'stage', 'expected_close_date'];
type Deal = Prisma.dealsGetPayload<object>;
const minutes = (value: Date | null) => value && value.toISOString().slice(0, 16).replace('T', ' ');
/** (int) of an address value: 0 and anything else that is no id filter nothing. */
const idOf = (value: unknown) => { const id = typeof value === 'string' ? /^\d{1,18}/.exec(value)?.[0] : null; return id && BigInt(id) > 0n ? BigInt(id) : null; };

@Controller('crm/deals')
@Screen('signed-in')
@RequirePermission('crm.deals.view')
export class DealsController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly scope: ClientScope) {}

  private can = () => { const user = currentUser(); return { create: user.can('crm.deals.create'), edit: user.can('crm.deals.edit'), delete: user.can('crm.deals.delete') }; };

  @Get()
  index(@Res() _res: Response) {
    const { req } = web();
    return this.web.page('Crm/Deals/Index', { ...this.options(), deals: () => this.list(), filters: filtersOf(req, ['search', 'stage', 'owner_id', 'client_id', 'sort', 'direction']), can: this.can() });
  }

  private async list() {
    const { req } = web();
    const { query } = req;
    const text = (name: string) => { const value = query[name]; return typeof value === 'string' ? value.trim() : ''; };
    const parts = [sql`deals.deleted_at is null`, this.scope.own('deals')];
    if (text('search')) {
      const like = `%${text('search')}%`;
      parts.push(sql`deals.title ilike ${like} or exists (select 1 from clients where clients.id = deals.client_id and clients.name ilike ${like} and ${await this.scope.base()})`);
    }
    if (text('stage')) parts.push(sql`deals.stage = ${text('stage')}`);
    const [owner, client] = [idOf(query.owner_id), idOf(query.client_id)];
    if (owner) parts.push(sql`deals.owner_id = ${owner}`);
    if (client) parts.push(sql`deals.client_id = ${client}`);
    const sort = SORTS.includes(text('sort')) ? text('sort') : 'created_at';
    const perPage = perPageOf(req);
    const { db } = context();
    const where = all(...parts);
    const [[total], ids] = await Promise.all([
      db.$queryRaw<{ n: bigint }[]>`select count(*) n from deals where ${where}`,
      db.$queryRaw<{ id: bigint }[]>`select id from deals where ${where} order by ${Prisma.raw(`deals.${sort}`)} desc limit ${perPage} offset ${(pageOf(req) - 1) * perPage}`,
    ]);
    const rows = await db.deals.findMany({ where: { id: { in: ids.map((row) => row.id) } } });
    return paginate(req, await Promise.all(ids.map(({ id }) => this.shown(rows.find((row) => row.id === id)!))), Number(total!.n), perPage);
  }

  @Get('create') @RequirePermission('crm.deals.create')
  create(@Res() _res: Response) {
    return this.web.page('Crm/Deals/Create', { ...this.options(), client_id: idOf(web().req.query.client_id) });
  }

  @Post() @RequirePermission('crm.deals.create')
  async store(@Res() _res: Response) {
    const data = await this.form();
    const now = this.scope.now();
    const { id } = await context().db.deals.create({ data: { ...data, tenant_id: currentUser().tenantId, created_by: currentUser().id, created_at: now, updated_at: now }, select: { id: true } });
    return this.web.redirect(`/crm/deals/${id}`, { success: 'تم إنشاء الصفقة بنجاح' });
  }

  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    return this.web.page('Crm/Deals/Show', { deal: await this.shown(await this.find(id), true), can: this.can() });
  }

  @Get(':id/edit') @RequirePermission('crm.deals.edit')
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const deal = await this.shown(await this.find(id), true);
    return this.web.page('Crm/Deals/Edit', { ...this.options(), deal });
  }

  @Put(':id') @RequirePermission('crm.deals.edit')
  async update(@Res() _res: Response, @Param('id') id: string) {
    const deal = await this.find(id);
    await context().db.deals.update({ where: { id: deal.id }, data: { ...(await this.form()), updated_at: this.scope.now() } });
    return this.web.redirect(`/crm/deals/${id}`, { success: 'تم تحديث الصفقة بنجاح' });
  }

  @Delete(':id') @RequirePermission('crm.deals.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const deal = await this.find(id);
    const now = this.scope.now();
    await context().db.deals.update({ where: { id: deal.id }, data: { deleted_at: now, updated_at: now } });
    return this.web.redirect('/crm/deals', { success: 'تم حذف الصفقة بنجاح' });
  }

  private async find(id: string) {
    const deal = await this.prisma.db.deals.findFirst({ where: { id: BigInt(id) } });
    if (!deal) throw new NotFound();
    return deal;
  }

  /** What the deal form chooses from. */
  private options() {
    const { db } = this.prisma;
    const { tenantId } = currentUser();
    return {
      clients: async () => context().db.$queryRaw`select id, name, company, sort_order from clients where ${await this.scope.base()} order by sort_order, id limit 500`,
      owners: () => db.users.findMany({ where: { status: 'active', ...(tenantId === null ? {} : { tenant_id: tenantId }) }, orderBy: { name: 'asc' }, select: { id: true, name: true, email: true } }),
      stages: DEAL_STAGES,
      quotes: () => db.price_quotes.findMany({ orderBy: { id: 'desc' }, take: 300, select: { id: true, quote_number: true, client_id: true, total: true, currency: true } }).then((rows) => rows.map((row) => ({ ...row, total: row.total.toFixed(2) }))),
      contracts: () => db.contracts.findMany({ orderBy: { id: 'desc' }, take: 300, select: { id: true, contract_number: true, subject: true, client_id: true, value: true, currency: true } }).then((rows) => rows.map((row) => ({ ...row, value: row.value && row.value.toFixed(2) }))),
      defaultCurrency: async () => text((await setting('crm.default_currency')) ?? 'EGP'),
    };
  }

  private async shown(deal: Deal, detailed = false) {
    const { db } = this.prisma;
    const NAME = { id: true, name: true } as const;
    const person = (id: bigint | null) => (id === null ? null : db.users.findFirst({ where: { id }, select: NAME }));
    const [[client], owner] = await Promise.all([context().db.$queryRaw<object[]>`select id, name, company from clients where ${all(sql`clients.id = ${deal.client_id}`, await this.scope.base())}`, person(deal.owner_id)]);
    const row = {
      id: deal.id, title: deal.title, value: deal.value && Number(deal.value), currency: deal.currency, stage: deal.stage, stage_label: DEAL_STAGES[deal.stage] ?? deal.stage,
      expected_close_date: deal.expected_close_date && dayText(deal.expected_close_date), client_id: deal.client_id, owner_id: deal.owner_id, price_quote_id: deal.price_quote_id, contract_id: deal.contract_id,
      client: client ?? null, owner, created_at: minutes(deal.created_at),
    };
    if (!detailed) return row;
    const [creator, quote, contract] = await Promise.all([
      person(deal.created_by), deal.price_quote_id && db.price_quotes.findFirst({ where: { id: deal.price_quote_id }, select: { id: true, quote_number: true } }),
      deal.contract_id && db.contracts.findFirst({ where: { id: deal.contract_id }, select: { id: true, contract_number: true, subject: true } }),
    ]);
    return { ...row, notes: deal.notes, creator: creator && { name: creator.name }, price_quote: quote || null, contract: contract || null };
  }

  private async form() {
    const { tenantId } = currentUser();
    const body = await validForm({
      client_id: required(integer, exists('clients', {})), title: required(string(255)), value: nullable(amount(0, 9_999_999_999_999.99)), currency: required(string(10)),
      stage: required(string(), say('مرحلة الصفقة غير صالحة.', oneOf(...Object.keys(DEAL_STAGES)))), owner_id: nullable(integer, exists('users', tenantId === null ? {} : { tenant_id: tenantId })),
      expected_close_date: nullable(date), price_quote_id: nullable(integer, exists('price_quotes', {})), contract_id: nullable(integer, exists('contracts', {})), notes: nullable(string(5000)),
    }, { client_id: 'العميل مطلوب.', title: 'عنوان الصفقة مطلوب.' });
    const client = await this.scope.find(BigInt(body.client_id as string)).catch((error: unknown) => {
      // The screen exists, only the chosen client does not: the full error page.
      throw error instanceof NotFound ? new NotFound(NOT_FOUND_MESSAGE) : error;
    });
    return {
      client_id: client.id, title: body.title as string, value: (body.value ?? null) as string | number | null, currency: body.currency as string, stage: body.stage as string, owner_id: rowId(body.owner_id),
      expected_close_date: parseDay(body.expected_close_date), price_quote_id: await this.linked('price_quotes', 'price_quote_id', body, client.id), contract_id: await this.linked('contracts', 'contract_id', body, client.id), notes: (body.notes ?? null) as string | null,
    };
  }

  /** The quote or contract of the same client. One that was deleted is left out rather than refused. */
  private async linked(table: 'price_quotes' | 'contracts', field: string, body: Record<string, unknown>, clientId: bigint) {
    const id = rowId(body[field]);
    if (!id) return null;
    const [name, theirs] = table === 'contracts' ? ['العقد', 'العقد يجب أن يخص نفس العميل.'] : ['عرض السعر', 'عرض السعر يجب أن يخص نفس العميل.'];
    const args = { where: { id }, select: { client_id: true, deleted_at: true, tenant_id: true } };
    const row = table === 'contracts' ? await context().db.contracts.findUnique(args) : await context().db.price_quotes.findUnique(args);
    const { tenantId } = currentUser();
    const foreign = !row || (tenantId !== null && row.tenant_id !== tenantId);
    if (!foreign && row.deleted_at) return null;
    if (foreign) throw new ValidationError({ [field]: [`${name} غير متاح لهذا المستأجر.`] });
    if (row.client_id !== clientId) throw new ValidationError({ [field]: [theirs] });
    return id;
  }
}
