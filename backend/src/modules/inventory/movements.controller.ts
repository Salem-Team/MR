import { Controller, Get, Logger, Param, Post, Res } from '@nestjs/common';
import { cost_centers, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, web } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { amount, Check, exists, formBody, integer, nullable, oneOf, required, say, string, text, validForm } from '../../common/fields';
import { round } from '../../common/numbers';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { all } from '../clients/client-scope';
import { ClientRecords, Work } from '../clients/records.service';
import { StockPostings } from '../finance/stock-postings.service';
import { asked, askedId, flagged, Lookups, minutes, MOVEMENT_TYPES, onDays, onField, whole } from './lookups';
import { ids, StockSheets } from './stock-sheets.service';
import { Item, Movement, productKey, REVERSED, StockService } from './stock.service';

const { sql } = Prisma;
const MAIN = 'warehouses.main.view';
type Form = Record<string, unknown>;
const wrong = (field: string, message: string) => new ValidationError({ [field]: [message] });

const SHEET = { item: 'الصنف (كود أو اسم)', warehouse: 'المخزن', type: 'النوع', quantity: 'الكمية', client: 'العميل', notes: 'ملاحظات', cost_center: 'مركز التكلفة' };

/** Stock in, out and counted. */
@Controller('inventory/warehouses')
@Screen('signed-in')
export class MovementsController {
  private readonly log = new Logger('Stock');
  constructor(private readonly web: WebService, private readonly stock: StockService, private readonly records: ClientRecords, private readonly postings: StockPostings, private readonly lookups: Lookups, private readonly sheets: StockSheets) {}

  @Get('movements') @RequirePermission(MAIN, 'warehouses.movements.view')
  index(@Res() _res: Response) {
    return this.web.page('Warehouses/Movements', {
      movements: () => this.list(), warehouses: () => this.stock.activeWarehouses(), typeLabels: MOVEMENT_TYPES, clients: () => this.lookups.list('clients'), projects: async () => (await this.stock.projects()).map(({ id, name }) => ({ id, name })),
      costCenters: () => context().db.cost_centers.findMany({ where: { ...this.stock.own(), is_active: true, deleted_at: null }, orderBy: { name: 'asc' }, select: { id: true, code: true, name: true, project_id: true } }),
      filters: filtersOf(web().req, ['project_id', 'cost_center_id', 'client_id', 'warehouse_id', 'item_id', 'type', 'from_date', 'to_date']),
    });
  }
  private found() {
    const where = [this.lookups.own('stock_movements')];
    for (const [name, column] of [['warehouse_id', sql`warehouse_id`], ['client_id', sql`client_id`], ['project_id', sql`project_id`], ['cost_center_id', sql`cost_center_id`], ['item_id', sql`item_id`]] as const) if (asked(name)) where.push(sql`${column} = ${askedId(name)}`);
    if (asked('type')) where.push(sql`type = ${asked('type')}`);
    where.push(...onDays('movement_date', asked('from_date'), asked('to_date')));
    return all(...where);
  }
  private async list() {
    const { req } = web();
    const perPage = perPageOf(req, 20);
    const { rows, total } = await this.lookups.page<Movement>('stock_movements', this.found(), sql`movement_date desc, id desc`, perPage);
    const reversed = new Set((await context().db.stock_movements.findMany({ where: { ...this.stock.own(), reference_type: REVERSED, reference_id: { in: rows.map((row) => row.id) } }, select: { reference_id: true } })).map((row) => row.reference_id));
    const [items, warehouse, other, user, client, project, center] = await Promise.all([
      context().db.inventory_items.findMany({ where: { id: { in: rows.map((row) => row.item_id) }, deleted_at: null }, select: { id: true, name: true, category: true } }),
      this.lookups.named('warehouses', rows.map((row) => row.warehouse_id), true), this.lookups.named('warehouses', rows.flatMap((row) => [row.from_warehouse_id, row.to_warehouse_id])),
      this.lookups.named('users', rows.map((row) => row.user_id)), this.lookups.named('clients', rows.map((row) => row.client_id)), ...this.charged(rows),
    ]);
    return paginate(req, rows.map((row) => ({
      id: row.id, number: row.number, client: client(row.client_id), project: project(row.project_id)?.name ?? null, cost_center: center(row.cost_center_id)?.name ?? row.cost_center, type: row.type, type_label: MOVEMENT_TYPES[row.type] ?? row.type, quantity: row.quantity, previous_quantity: row.previous_quantity, new_quantity: row.new_quantity, movement_date: row.movement_date, notes: row.notes,
      can_reverse: row.reference_type === null && ['in', 'out', 'adjustment'].includes(row.type) && !reversed.has(row.id), item: items.find((item) => item.id === row.item_id) ?? null,
      warehouse: warehouse(row.warehouse_id), from_warehouse: other(row.from_warehouse_id), to_warehouse: other(row.to_warehouse_id), user: user(row.user_id),
    })), total, perPage);
  }

  /** The names of the projects and cost centers that movements are charged to. */
  private charged = (rows: Movement[]) => [this.lookups.named('projects', rows.map((row) => row.project_id)), this.lookups.named('cost_centers', rows.map((row) => row.cost_center_id))] as const;

  @Get('movements/export') @RequirePermission(MAIN, 'warehouses.movements.view')
  async export(@Res() _res: Response) {
    const rows = await context().db.$queryRaw<Movement[]>`select * from stock_movements where ${this.found()} and ${ids()} order by movement_date desc, id desc`;
    const [items, warehouse, user, client, project, center] = await Promise.all([
      this.lookups.named('inventory_items', rows.map((row) => row.item_id), true), this.lookups.named('warehouses', rows.map((row) => row.warehouse_id), true), this.lookups.named('users', rows.map((row) => row.user_id)), this.lookups.named('clients', rows.map((row) => row.client_id)), ...this.charged(rows),
    ]);
    return this.sheets.export('stock-movements', 'حركة المخزون', ['الرقم', 'التاريخ', 'الصنف', 'المخزن', 'النوع', 'الكمية', 'العميل', 'المستخدم', 'ملاحظات', 'مركز التكلفة', 'المشروع'], rows.map((row) => [
      row.number, minutes(row.movement_date), items(row.item_id)?.name, warehouse(row.warehouse_id)?.name, MOVEMENT_TYPES[row.type] ?? row.type, row.quantity, client(row.client_id)?.name, user(row.user_id)?.name, row.notes, center(row.cost_center_id)?.name ?? row.cost_center, project(row.project_id)?.name,
    ]));
  }
  @Get('movements/template') @RequirePermission(MAIN, 'warehouses.movements.create')
  template(@Res() _res: Response) { return this.sheets.export('stock-movements-template', 'حركة المخزون', Object.values(SHEET), [['اسم الصنف أو كوده', 'اسم المخزن', 'إدخال', 5, '', '', '']]); }
  @Post('movements/import') @RequirePermission(MAIN, 'warehouses.movements.create')
  import(@Res() _res: Response) {
    return this.sheets.import(SHEET, async ({ item: key, warehouse: place, client, ...given }) => {
      const warehouse = place === undefined ? null : this.sheets.active(await this.sheets.warehouse(place)).id;
      const data = this.sheets.keys(given, { type: MOVEMENT_TYPES });
      const clientId = client === undefined ? null : await this.sheets.client(client);
      // The item's row in that warehouse, or else any row of the same product: the movement then falls on its own warehouse, as when it is typed.
      const found = await this.sheets.items(key, key);
      const here = found.filter((row) => row.warehouse_id === warehouse);
      const { id } = this.sheets.one(here.length ? here : [...new Map(found.map((row) => [`${row.name}|${row.category}|${row.unit}`, row])).values()], 'العنصر غير موجود', 'أكثر من صنف بهذا الاسم، استخدم الكود أو حدد المخزن');
      return this.sheets.asForm({ ...data, item_id: String(id), ...(warehouse && { warehouse_id: String(warehouse) }), ...(clientId && { client_id: String(clientId) }) }, async () => {
        const body = await this.form();
        await onField('quantity', () => this.records.transaction((work) => this.record(work, body)));
      });
    });
  }

  @Get('movements/create') @RequirePermission(MAIN, 'warehouses.movements.create')
  create(@Res() _res: Response) {
    const { db } = context();
    return this.web.page('Warehouses/MovementCreate', {
      warehouses: () => this.stock.activeWarehouses(),
      items: () => db.inventory_items.findMany({ where: this.stock.ownItems(), orderBy: [{ name: 'asc' }, { id: 'asc' }], select: { id: true, name: true, category: true, quantity: true, reserved_quantity: true, warehouse_id: true } }),
      clients: () => this.lookups.list('clients'), suppliers: () => this.lookups.list('suppliers'), projects: () => this.stock.projects(),
      // So that choosing a project's warehouse fills in the project and its client.
      projectWarehouses: () => db.$queryRaw`select w.id, w.project_id, p.client_id from warehouses w join projects p on p.id = w.project_id and p.deleted_at is null and ${this.lookups.own('p')} where w.deleted_at is null and w.is_active and ${this.lookups.own('w')} order by w.id`,
      costCenters: () => db.cost_centers.findMany({ where: { ...this.stock.own(), is_active: true, deleted_at: null, project_id: null }, orderBy: { name: 'asc' }, select: { id: true, code: true, name: true, project_id: true } }),
      typeLabels: MOVEMENT_TYPES,
    });
  }

  @Post('movements') @RequirePermission(MAIN, 'warehouses.movements.create')
  async store(@Res() _res: Response) {
    try {
      const body = await this.form();
      await onField('quantity', () => this.records.transaction((work) => this.record(work, body)));
    } catch (error) {
      if (error instanceof ValidationError) this.log.warn(`Movement refused: ${JSON.stringify(error.getResponse())}`);
      throw error;
    }
    const done = { success: 'تم تسجيل الحركة بنجاح' };
    // The issue window inside another page stays where it is.
    return flagged(formBody().stay) ? this.web.back(done) : this.web.redirect('/inventory/warehouses/movements', done);
  }

  /** The project of the warehouse a movement falls on: the chosen one, else the item's. */
  private async projectOfWarehouse(warehouseId: unknown, itemId: unknown = null): Promise<{ id: bigint; client_id: bigint | null } | null> {
    const { db } = context();
    const number = (value: unknown) => (/^\d{1,18}$/.test(text(value)) || typeof value === 'bigint' ? idOf(value) : null);
    const id = number(warehouseId) ?? (number(itemId) && (await db.inventory_items.findFirst({ where: { id: number(itemId)!, AND: [this.stock.ownItems()] }, select: { warehouse_id: true } }))?.warehouse_id);
    const warehouse = id ? await db.warehouses.findFirst({ where: { ...this.stock.own(), id, deleted_at: null }, select: { project_id: true } }) : null;
    return warehouse?.project_id ? db.projects.findFirst({ where: { ...this.stock.own(), id: warehouse.project_id, deleted_at: null }, select: { id: true, client_id: true } }) : null;
  }

  private async form(): Promise<Form> {
    const { req } = web();
    const sent = formBody();
    // A project, or the warehouse of one, says who the client is.
    if (sent.type === 'out' && !sent.client_id) {
      const chosen = /^\d{1,18}$/.test(text(sent.project_id)) ? (await this.stock.projects(sql`projects.id = ${BigInt(text(sent.project_id))}`))[0]?.client_id : null;
      const client = chosen ?? (await this.projectOfWarehouse(sent.warehouse_id, sent.item_id))?.client_id;
      if (client) req.body = { ...(req.body as object), client_id: String(client) };
    }
    const live = { ...this.stock.own(), deleted_at: null };
    const client: Check = async (value) => ((await this.lookups.clientExists(value)) ? null : 'العميل/المشروع غير موجود.');
    return validForm((body) => ({
      type: required(say('نوع الحركة غير صالح.', oneOf('in', 'out', 'adjustment'))), item_id: required(say('العنصر غير موجود.', exists('inventory_items', this.stock.ownItems()))),
      quantity: required(integer, say('الكمية يجب أن تكون 1 على الأقل.', whole(1))), warehouse_id: nullable(say('المخزن غير موجود.', exists('warehouses', live))),
      client_id: (body.type === 'out' ? required : nullable)(integer, client), project_id: nullable(integer), notes: nullable(string()), cost_center: nullable(string(150)), cost_center_id: nullable(integer, exists('cost_centers', live)),
      supplier_id: (body.unit_price ? required : nullable)(integer, say('المورد غير موجود.', exists('suppliers', live))),
      unit_price: (body.supplier_id ? required : nullable)(amount(-Infinity), (value) => (Number(value) < 0.01 ? 'سعر الوحدة يجب أن يكون أكبر من صفر.' : null)),
    }), {
      type: 'نوع الحركة مطلوب.', item_id: 'العنصر مطلوب.', quantity: 'الكمية مطلوبة.', client_id: 'اختيار العميل/المشروع مطلوب في الصرف.', supplier_id: 'اختر المورد لتسجيل قيمة الاستلام.', unit_price: 'أدخل سعر الوحدة للاستلام من مورد.',
    });
  }

  private async record(work: Work, body: Form) {
    const { tx } = work;
    const out = body.type === 'out';
    const quantity = Number(body.quantity);
    const notes = text(body.notes);
    let item: Item = await tx.inventory_items.findUniqueOrThrow({ where: { id: idOf(body.item_id)! } });
    const warehouseId = idOf(body.warehouse_id) ?? item.warehouse_id;
    const clientId = idOf(body.client_id);

    let projectId = (body.type !== 'adjustment' && idOf(body.project_id)) || null;
    if (projectId) {
      const [project] = await this.stock.projects(sql`projects.id = ${projectId}`);
      if (!project) throw wrong('project_id', 'المشروع غير موجود أو لا تملك صلاحية الوصول إليه.');
      // Stock that comes in needs no client, but one that was sent must be the project's.
      if ((out || clientId) && project.client_id !== clientId) throw wrong('project_id', 'المشروع لا يخص العميل المختار.');
    } else if (out) {
      // From a project's own warehouse to its own client: that project bears the cost.
      const own = await this.projectOfWarehouse(warehouseId);
      if (own && own.client_id === clientId) projectId = own.id;
    }

    // Another warehouse than the item's: the movement falls on this product's row there.
    if (warehouseId !== null && warehouseId !== item.warehouse_id) {
      if (body.type === 'in') item = await this.stock.rowIn(tx, item, warehouseId);
      else if (item.warehouse_id !== null) {
        const there = await tx.inventory_items.findFirst({ where: { ...this.stock.sameProduct(item), warehouse_id: warehouseId }, orderBy: { id: 'asc' } });
        if (!there) throw wrong('warehouse_id', 'الصنف غير موجود في هذا المخزن.');
        item = there;
      }
    }

    const label = text(body.cost_center).trim();
    const center = out && !projectId ? await this.center(tx, idOf(body.cost_center_id), label) : null;
    let movement: Movement;
    if (out) {
      movement = await this.stock.take(tx, item, quantity, warehouseId, notes, { client: clientId!, project: projectId, center: center?.id ?? null });
      await this.postings.issue(work, movement, item);
    } else if (body.type === 'in') {
      movement = await this.stock.add(tx, item, quantity, warehouseId, notes);
      const [supplier, price] = [idOf(body.supplier_id), Number(body.unit_price)];
      if (supplier && price) {
        await this.postings.receipt(work, movement, item, supplier, price);
        // shortcut: the average is not taken back when the movement is reversed, as in Laravel. Keep the price on the movement when that matters.
        const [had, old] = [Math.max(0, movement.previous_quantity), Number(item.purchase_price ?? 0)];
        await this.stock.save(tx, item, { purchase_price: round(old > 0 ? (had * old + quantity * price) / (had + quantity) : price) });
      } else await this.postings.adjustment(work, movement, item);
      // After the entry: what a project receives is not a cost that came back to it.
      if (projectId) await this.stock.mark(tx, movement, { project_id: projectId });
    } else {
      movement = await this.stock.adjust(tx, item, quantity, warehouseId, notes);
      await this.postings.adjustment(work, movement, item);
    }
    if (center?.name || label) await this.stock.mark(tx, movement, { cost_center: center?.name ?? label });
  }
  /** A chosen center, or one whose name or code was typed. */
  private async center(tx: Work['tx'], id: bigint | null, label: string): Promise<cost_centers | null> {
    const live = { ...this.stock.own(), deleted_at: null };
    if (id) return tx.cost_centers.findFirst({ where: { ...live, id } });
    return label ? tx.cost_centers.findFirst({ where: { ...live, is_active: true, OR: [{ code: label }, { name: label }] }, orderBy: { id: 'asc' } }) : null;
  }

  /** Writes the opposite movement. The first one is never changed, and is reversed once. */
  @Post('movements/:id/reverse') @RequirePermission(MAIN, 'warehouses.movements.create')
  async reverse(@Res() _res: Response, @Param('id') id: string) {
    const found = await context().db.stock_movements.findFirst({ where: { ...this.stock.own(), id: BigInt(id) } });
    if (!found) throw new NotFound();
    await onField('error', () => this.records.transaction(async (work) => {
      const { tx } = work;
      // Two clicks at once: the second waits here, then finds it reversed.
      await tx.$queryRaw`select id from stock_movements where id = ${found.id} for update`;
      const item = await tx.inventory_items.findFirst({ where: { id: found.item_id, deleted_at: null } });
      const again = await tx.stock_movements.count({ where: { ...this.stock.own(), reference_type: REVERSED, reference_id: found.id } });
      if (again || found.reference_type !== null || !item || !['in', 'out', 'adjustment'].includes(found.type)) throw wrong('error', 'لا يمكن عكس هذه الحركة (معكوسة مسبقاً أو غير قابلة للعكس).');
      const { client_id: client } = found;
      const issued = found.type === 'out' && client !== null;
      // The client gave some of it back already: reversing would put it in the stock twice.
      if (issued && ((await this.stock.dispensed(tx, client)).get(`${client}|${productKey(item.name, item.unit)}`)?.quantity ?? 0) < Math.abs(found.quantity)) throw wrong('error', 'لا يمكن عكس الحركة: العميل رجّع من الكمية دي. عدّل المرتجع أولاً.');
      const note = `عكس الحركة رقم #${found.id}`;
      const movement = found.quantity > 0 ? await this.stock.take(tx, item, found.quantity, found.warehouse_id, note) : await this.stock.add(tx, item, -found.quantity, found.warehouse_id, note);
      await this.postings.reverseMovement(work, found);
      await this.stock.mark(tx, movement, { reference_type: REVERSED, reference_id: found.id, project_id: found.project_id });
      if (found.reserved_consumed > 0 && client !== null) await this.stock.restore(tx, item, client, found.reserved_consumed);
    }));
    return this.web.back({ success: 'تم عكس الحركة بنجاح' });
  }

  @Get('transfers') @RequirePermission(MAIN, 'warehouses.transfers.view')
  transfers(@Res() _res: Response) {
    return this.web.page('Warehouses/Transfers', { transfers: () => this.transferred(), warehouses: () => this.stock.activeWarehouses(), filters: filtersOf(web().req, ['from_warehouse_id', 'to_warehouse_id']) });
  }
  private async transferred() {
    const { req } = web();
    const perPage = perPageOf(req, 20);
    // Each transfer is two movements; the one that went out stands for both.
    const { rows, total } = await this.lookups.page<Movement>('stock_movements', all(this.lookups.own('stock_movements'), sql`type = 'transfer'`, sql`quantity < 0`), sql`movement_date desc, id desc`, perPage);
    const [item, warehouse, user] = await Promise.all([
      this.lookups.named('inventory_items', rows.map((row) => row.item_id)), this.lookups.named('warehouses', rows.flatMap((row) => [row.from_warehouse_id, row.to_warehouse_id])), this.lookups.named('users', rows.map((row) => row.user_id)),
    ]);
    return paginate(req, rows.map((row) => {
      const by = user(row.user_id);
      return { id: row.id, quantity: Math.abs(row.quantity), movement_date: row.movement_date, notes: row.notes, item: item(row.item_id), from_warehouse: warehouse(row.from_warehouse_id), to_warehouse: warehouse(row.to_warehouse_id), user: by && { name: by.name } };
    }), total, perPage);
  }

  @Get('transfers/create') @RequirePermission(MAIN, 'warehouses.transfers.create')
  transferForm(@Res() _res: Response) {
    return this.web.page('Warehouses/TransferCreate', { warehouses: () => this.stock.activeWarehouses(), items: () => this.lookups.inStock() });
  }

  @Post('transfers') @RequirePermission(MAIN, 'warehouses.transfers.create')
  async transfer(@Res() _res: Response) {
    const live = { ...this.stock.own(), deleted_at: null };
    const body = await validForm({
      item_id: required(exists('inventory_items', this.stock.ownItems())), from_warehouse_id: required(exists('warehouses', live)), to_warehouse_id: required(exists('warehouses', live)), quantity: required(whole(1)), notes: nullable(string()),
    });
    const [from, to] = [idOf(body.from_warehouse_id), idOf(body.to_warehouse_id)];
    if (from === to) throw wrong('to_warehouse_id', 'يجب اختيار مخزن هدف مختلف عن المصدر');
    await onField('error', () => this.records.transaction(async ({ tx }) => {
      const item = await tx.inventory_items.findUniqueOrThrow({ where: { id: idOf(body.item_id)! } });
      if (item.warehouse_id !== from) throw wrong('item_id', 'العنصر المحدد غير موجود في المخزن المصدر');
      await this.stock.transfer(tx, item, to!, Number(body.quantity), text(body.notes));
    }));
    return this.web.redirect('/inventory/warehouses/transfers', { success: 'تم التحويل بنجاح' });
  }
}
