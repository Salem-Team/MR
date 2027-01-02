import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import { Prisma, warehouses } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, web } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { Check, flag, integer, nullable, oneOf, required, Rule, say, sometimes, string, text, validForm } from '../../common/fields';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { all, any } from '../clients/client-scope';
import { asked, contains, flagged, Lookups, WAREHOUSE_TYPES } from './lookups';
import { StockService } from './stock.service';
import { only, StockSheets, YES_NO } from './stock-sheets.service';

const { sql, join } = Prisma;
const MAIN = 'warehouses.main.view';
const SHEET = { code: 'الكود', name: 'اسم المخزن', type: 'النوع', location: 'الموقع', capacity: 'السعة', client: 'العميل', description: 'الوصف', is_active: 'نشط' };

@Controller('inventory/warehouses')
@Screen('signed-in')
@RequirePermission(MAIN)
export class WarehousesController {
  constructor(private readonly web: WebService, private readonly stock: StockService, private readonly lookups: Lookups, private readonly sheets: StockSheets) {}

  @Get()
  index(@Res() _res: Response) {
    return this.web.page('Warehouses/Index', { warehouses: () => this.list(), types: WAREHOUSE_TYPES, stats: () => this.stats(), filters: filtersOf(web().req, ['search', 'active', 'type']) });
  }

  private live = () => all(sql`warehouses.deleted_at is null`, this.lookups.own('warehouses'));
  private async list() {
    const { req } = web();
    const where = [this.live()];
    if (asked('search')) where.push(any(contains(asked('search'), 'name', 'code', 'location'),
      sql`exists (select 1 from projects p where p.id = warehouses.project_id and p.deleted_at is null and ${this.lookups.own('p')} and ${contains(asked('search'), 'p.name', 'p.code')})`));
    if (Object.hasOwn(WAREHOUSE_TYPES, asked('type'))) where.push(sql`type = ${asked('type')}`);
    if (['0', '1'].includes(asked('active'))) where.push(sql`is_active = ${asked('active') === '1'}`);
    const perPage = perPageOf(req);
    const { rows, total } = await this.lookups.page<warehouses>('warehouses', all(...where), sql`name, id`, perPage);
    const held = rows.length ? await context().db.$queryRaw<{ id: bigint; items: bigint; units: bigint }[]>`select warehouse_id as id, count(*) as items, sum(quantity) as units from inventory_items where deleted_at is null and warehouse_id in (${join(rows.map((row) => row.id))}) group by 1` : [];
    const [client, project] = await Promise.all([this.lookups.named('clients', rows.map((row) => row.client_id)), this.lookups.named('projects', rows.map((row) => row.project_id))]);
    return paginate(req, rows.map(({ project_id, client_id, ...row }) => {
      const own = held.find(({ id }) => id === row.id);
      return {
        id: row.id, name: row.name, code: row.code, location: row.location, type: row.type, type_label: WAREHOUSE_TYPES[row.type] ?? row.type, capacity: row.capacity, client: client(client_id), project: project(project_id), description: row.description,
        is_active: row.is_active, inventory_items_count: Number(own?.items ?? 0), total_balance: Number(own?.units ?? 0), created_at: row.created_at,
      };
    }), total, perPage);
  }
  private async stats() {
    const [row] = await context().db.$queryRaw<Record<string, bigint>[]>`select count(*) as total, count(*) filter (where type = 'main') as main, count(*) filter (where type = 'site') as site, count(*) filter (where not is_active) as inactive from warehouses where ${this.live()}`;
    return row;
  }

  @Get('create') @RequirePermission(MAIN, 'warehouses.main.create')
  create(@Res() _res: Response) {
    return this.web.page('Warehouses/Create', { types: WAREHOUSE_TYPES, clients: () => this.lookups.list('clients'), projects: () => this.stock.projects() });
  }

  @Post() @RequirePermission(MAIN, 'warehouses.main.create')
  async store(@Res() _res: Response) {
    await this.add();
    return this.web.redirect('/inventory/warehouses', { success: 'تم إنشاء المخزن بنجاح' });
  }

  private async add() {
    const now = this.lookups.now();
    await context().db.warehouses.create({ data: { ...(await this.form()), tenant_id: this.lookups.tenant(), created_at: now, updated_at: now } as Prisma.warehousesUncheckedCreateInput });
  }

  @Get('export')
  async export(@Res() _res: Response) {
    const rows = await context().db.warehouses.findMany({ where: { ...this.stock.own(), deleted_at: null }, orderBy: [{ name: 'asc' }, { id: 'asc' }] });
    const client = await this.lookups.named('clients', rows.map((row) => row.client_id));
    return this.sheets.export('warehouses', 'المخازن', Object.values(SHEET), rows.map((row) => [row.code, row.name, WAREHOUSE_TYPES[row.type] ?? row.type, row.location, row.capacity, client(row.client_id)?.name, row.description, YES_NO[Number(row.is_active)]]));
  }
  @Get('template') @RequirePermission(MAIN, 'warehouses.main.create')
  template(@Res() _res: Response) { return this.sheets.export('warehouses-template', 'المخازن', Object.values(SHEET), [['WH-01', 'المخزن الرئيسي', 'رئيسي', '', '', '', '', 'نعم']]); }
  @Post('import') @RequirePermission(MAIN, 'warehouses.main.create')
  import(@Res() _res: Response) {
    return this.sheets.import(SHEET, async ({ client, ...given }) => {
      const data: Record<string, string> = this.sheets.keys(given, { type: WAREHOUSE_TYPES, is_active: YES_NO });
      if (client !== undefined) data.client_id = String(await this.sheets.client(client));
      const { db } = context();
      const named = (where: Prisma.warehousesWhereInput) => db.warehouses.findMany({ where: { ...this.stock.own(), deleted_at: null, ...where }, orderBy: { id: 'asc' } });
      let matches = data.code === undefined ? [] : await named({ code: data.code });
      if (!matches.length && data.name !== undefined) matches = await named({ name: data.name });
      const row = this.sheets.unique(matches, 'أكثر من مخزن بنفس الاسم، حدد الكود');
      if (!row) return this.sheets.asForm(data, () => this.add());
      this.sheets.mayEdit('warehouses.main.edit');
      return db.warehouses.update({ where: { id: row.id }, data: { ...(await this.sheets.asForm(data, () => this.form(row, true))), updated_at: this.lookups.now() } });
    });
  }

  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    const { db } = context();
    const where = { warehouse_id: row.id, deleted_at: null };
    const [project, count, items] = await Promise.all([
      this.lookups.named('projects', [row.project_id]), db.inventory_items.count({ where }), db.inventory_items.findMany({ where, orderBy: [{ name: 'asc' }, { id: 'asc' }], take: 50, select: { id: true, name: true, category: true, quantity: true } }),
    ]);
    return this.web.page('Warehouses/Show', { warehouse: { ...(await this.shown(row)), project: project(row.project_id), inventory_items_count: count, inventory_items: items } });
  }

  @Get(':id/edit') @RequirePermission(MAIN, 'warehouses.main.edit')
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    return this.web.page('Warehouses/Edit', {
      warehouse: { ...(await this.shown(row)), project_id: row.project_id }, types: WAREHOUSE_TYPES, clients: () => this.lookups.list('clients'),
      projects: async () => {
        const open = await this.stock.projects();
        // The project it is linked to stays on the list for those who cannot open it.
        return row.project_id === null || open.some((project) => project.id === row.project_id) ? open : [...open, ...(await this.linked(row.project_id))];
      },
    });
  }

  @Put(':id') @RequirePermission(MAIN, 'warehouses.main.edit')
  async update(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    const data = await this.form(row);
    // A new client without a new project lets go of a project that is not theirs.
    if (row.project_id !== null && data.client_id !== undefined && data.client_id !== row.client_id && (data.project_id === undefined || data.project_id === row.project_id) && (await this.linked(row.project_id))[0]?.client_id !== data.client_id) data.project_id = null;
    await context().db.warehouses.update({ where: { id: row.id }, data: { ...data, updated_at: this.lookups.now() } });
    return this.web.redirect(`/inventory/warehouses/${row.id}`, { success: 'تم تحديث المخزن بنجاح' });
  }

  @Delete(':id') @RequirePermission(MAIN, 'warehouses.main.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    const { db } = context();
    if (await db.inventory_items.count({ where: { warehouse_id: row.id, deleted_at: null, quantity: { gt: 0 } } })) throw new ValidationError({ error: ['لا يمكن حذف مخزن يحتوي على كميات. انقل أو صفِ الأصناف أولاً.'] });
    if (await db.stock_movements.count({ where: { OR: [{ warehouse_id: row.id }, { from_warehouse_id: row.id }, { to_warehouse_id: row.id }] } })) throw new ValidationError({ error: ['لا يمكن حذف مخزن عليه حركات مخزنية سابقة. عطّله (غير نشط) بدلاً من حذفه.'] });
    const now = this.lookups.now();
    await db.warehouses.update({ where: { id: row.id }, data: { deleted_at: now, updated_at: now } });
    return this.web.redirect('/inventory/warehouses', { success: 'تم حذف المخزن بنجاح' });
  }

  private async find(id: string) {
    const row = await context().db.warehouses.findFirst({ where: { ...this.stock.own(), id: BigInt(id), deleted_at: null } });
    if (!row) throw new NotFound();
    return row;
  }
  private linked = (id: bigint) => context().db.$queryRaw<{ id: bigint; name: string; client_id: bigint | null }[]>`select id, name, client_id from projects where id = ${id} and deleted_at is null and ${this.lookups.own('projects')}`;
  private shown = async (row: warehouses) => ({
    id: row.id, name: row.name, code: row.code, location: row.location, type: row.type, type_label: WAREHOUSE_TYPES[row.type] ?? row.type, capacity: row.capacity, client_id: row.client_id, client: (await this.lookups.named('clients', [row.client_id]))(row.client_id),
    description: row.description, is_active: row.is_active,
  });

  /** `some`: a row of a sheet changes only the fields it fills in. */
  private async form(row: warehouses | null = null, some = false): Promise<Prisma.warehousesUncheckedUpdateInput> {
    const client: Check = async (value) => ((await this.lookups.clientExists(value)) ? null : 'العميل/المشروع غير موجود.');
    // Codes are unique in the whole table, deleted warehouses included.
    const free: Check = async (value) => ((await context().db.warehouses.count({ where: { code: text(value), ...(row && { id: { not: row.id } }) } })) ? 'كود المخزن مستخدم من قبل.' : null);
    const body = await validForm((sent) => (some ? (rules: Record<string, Rule>) => only(rules, sent) : (rules: Record<string, Rule>) => rules)({
      name: required(string(255)), type: sometimes(say('نوع المخزن غير صالح.', oneOf(...Object.keys(WAREHOUSE_TYPES)))), client_id: nullable(integer, client), project_id: nullable(integer),
      capacity: nullable(say('السعة يجب أن تكون رقماً صحيحاً.', integer), (value) => (Number(value) < 0 ? 'السعة لا يمكن أن تكون سالبة.' : null), (value, label) => (Number(value) > 2_147_483_647 ? `يجب ألا تتجاوز قيمة ${label} 2147483647.` : null)),
      code: nullable(string(50), free), location: nullable(string(255)), description: nullable(string()), is_active: sometimes(flag),
    }), { name: 'اسم المخزن مطلوب.' });
    const data: Prisma.warehousesUncheckedUpdateInput = Object.fromEntries(['name', 'type', 'code', 'location', 'description'].filter((key) => key in body).map((key) => [key, body[key]]));
    if ('capacity' in body) data.capacity = body.capacity === null ? null : Number(body.capacity);
    const [clientId, projectId] = [idOf(body.client_id), idOf(body.project_id) || null];
    if ('client_id' in body) data.client_id = clientId;
    if ('project_id' in body) data.project_id = projectId;
    if (!some || 'is_active' in body) data.is_active = flagged(body.is_active, true);
    if (projectId === null) return data;

    // The project says who the client is; a new link needs access to the project.
    const refuse = (message: string) => new ValidationError({ project_id: [message] });
    const [project] = projectId === row?.project_id ? await this.linked(projectId) : await this.stock.projects(sql`projects.id = ${projectId}`);
    if (!project) throw refuse('المشروع غير موجود أو لا تملك صلاحية الوصول إليه.');
    if (!project.client_id) throw refuse('المشروع غير مرتبط بعميل. اربط المشروع بعميل أولاً.');
    if (clientId && clientId !== project.client_id) throw refuse('المشروع لا يخص العميل المختار.');
    return { ...data, client_id: project.client_id };
  }
}
