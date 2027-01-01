import { Controller, Get, Param, Post, Put, Res } from '@nestjs/common';
import { client_material_returns, client_materials } from '@prisma/client';
import type { Response } from 'express';
import { RequireAnyPermission } from '../../auth/auth.guard';
import { context, currentUser } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { exists, integer, nullable, oneOf, plainForm, required, Rule, string, text } from '../../common/fields';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { ClientRecords, Tx, Work } from '../clients/records.service';
import { StockPostings } from '../finance/stock-postings.service';
import { day, Lookups, onField, RETURN_TYPES, whole } from './lookups';
import { StockSheets } from './stock-sheets.service';
import { normalize, productKey, RETURN, StockService } from './stock.service';

type Return = client_material_returns;
interface Change { type: string; quantity: number; warehouse: bigint | null; note: string | null; project: bigint | null }
const VIEW = ['workflow.materials.manage', 'workflow.materials.view'];
const ADD = ['workflow.materials.manage', 'workflow.materials.add'];
const NEEDED = { warehouse_id: 'المخزن مطلوب في هذه الحالة.' };
const SHEET = { client: 'العميل', name: 'الخامة', unit: 'الوحدة', type: 'النوع', quantity: 'الكمية', warehouse: 'المخزن', note: 'ملاحظة' };
const wrong = (field: string, message: string) => new ValidationError({ [field]: [message] });
const keyOf = (clientId: bigint, name: string, unit: string | null) => `${clientId}|${normalize(name)}|${normalize(unit)}`;

/** Material a client gave back to the stock, or bought elsewhere. */
@Controller('inventory/returns')
@Screen('signed-in')
export class ReturnsController {
  constructor(private readonly web: WebService, private readonly stock: StockService, private readonly records: ClientRecords, private readonly postings: StockPostings, private readonly lookups: Lookups, private readonly sheets: StockSheets) {}

  @Get() @RequireAnyPermission(...VIEW)
  index(@Res() _res: Response) {
    const { db } = context();
    return this.web.page('Inventory/Returns', {
      returns: async () => {
        const rows = await db.client_material_returns.findMany({ where: this.stock.own(), orderBy: { id: 'desc' }, take: 500 });
        const [client, warehouse, user] = await Promise.all([this.lookups.named('clients', rows.map((row) => row.client_id)), this.lookups.named('warehouses', rows.map((row) => row.warehouse_id)), this.lookups.named('users', rows.map((row) => row.user_id))]);
        return rows.map((row) => ({
          id: row.id, date: day(row.created_at), client: client(row.client_id)?.name ?? null, key: keyOf(row.client_id, row.name, row.unit), client_id: row.client_id, name: row.name, unit: row.unit, type: row.type, quantity: row.quantity, request_qty: row.request_qty,
          warehouse_id: row.warehouse_id, warehouse: warehouse(row.warehouse_id)?.name ?? null, user: user(row.user_id)?.name ?? null, note: row.note, project_id: row.project_id,
        }));
      },
      products: () => this.products(),
      warehouses: () => db.warehouses.findMany({ where: { ...this.stock.own(), is_active: true, deleted_at: null }, orderBy: { id: 'asc' }, select: { id: true, name: true } }),
      projects: () => this.stock.projects(),
    });
  }

  /** What can be returned: everything the client got from the stock, and what they asked for. */
  private async products() {
    const { db } = context();
    const products = new Map<string, { client_id: bigint; name: string; unit: string; requested: number; delivered_qty: number; warehouse_id: bigint | null; dispensed: number }>();
    for (const m of await db.client_materials.findMany({ where: this.stock.own(), orderBy: [{ delivered_qty: 'desc' }, { id: 'desc' }] })) {
      const key = keyOf(m.client_id, m.name, m.unit);
      if (!products.has(key)) products.set(key, { client_id: m.client_id, name: m.name, unit: m.unit, requested: Number(m.quantity), delivered_qty: m.delivered_qty, warehouse_id: m.warehouse_id, dispensed: 0 });
    }
    for (const [key, { quantity, ...row }] of await this.stock.dispensed(db)) products.set(key, { ...(products.get(key) ?? { ...row, requested: 0, delivered_qty: 0, warehouse_id: null }), dispensed: Math.max(0, quantity) });
    const client = await this.lookups.named('clients', [...products.values()].map((row) => row.client_id));
    return [...products].map(([key, row]) => ({ ...row, key, client: client(row.client_id)?.name ?? null }));
  }

  @Post() @RequireAnyPermission(...ADD)
  async store(@Res() _res: Response) {
    await this.add(await plainForm(this.adding, NEEDED));
    return this.web.back();
  }
  private adding = (sent: Record<string, unknown>): Record<string, Rule> => ({ client_id: required(integer, exists('clients', this.stock.own())), name: required(string(255)), unit: nullable(string(50)), ...this.rules(sent) });
  private async add(body: Record<string, unknown>) {
    const clientId = idOf(body.client_id)!;
    const change = { ...this.change(body), project: await this.project(clientId, body.project_id) };
    await onField('quantity', () => this.records.transaction(async (work) => {
      const client = await this.lock(work, clientId);
      const now = this.stock.now();
      const row = await work.tx.client_material_returns.create({ data: {
        tenant_id: client.tenant_id!, client_id: clientId, name: text(body.name), unit: text(body.unit), type: change.type, quantity: change.quantity, user_id: currentUser().id, note: change.note, project_id: change.project, created_at: now, updated_at: now,
      } });
      await this.apply(work, row, change);
    }));
  }

  @Get('export') @RequireAnyPermission(...VIEW)
  async export(@Res() _res: Response) {
    const rows = await context().db.client_material_returns.findMany({ where: this.stock.own(), orderBy: { id: 'desc' }, take: 500 });
    const [client, warehouse, user] = await Promise.all([this.lookups.named('clients', rows.map((row) => row.client_id)), this.lookups.named('warehouses', rows.map((row) => row.warehouse_id)), this.lookups.named('users', rows.map((row) => row.user_id))]);
    return this.sheets.export('material-returns', 'المرتجع', ['التاريخ', 'العميل', 'الخامة', 'الوحدة', 'النوع', 'الكمية', 'المخزن', 'المستخدم', 'ملاحظة'], rows.map((row) => [
      day(row.created_at), client(row.client_id)?.name, row.name, row.unit, RETURN_TYPES[row.type] ?? row.type, row.quantity, warehouse(row.warehouse_id)?.name, user(row.user_id)?.name, row.note,
    ]));
  }
  @Get('template') @RequireAnyPermission(...ADD)
  template(@Res() _res: Response) { return this.sheets.export('material-returns-template', 'المرتجع', Object.values(SHEET), [['اسم العميل أو رقمه', 'جبس', 'م2', 'رجعت للمخزن', 5, 'اسم المخزن', '']]); }
  @Post('import') @RequireAnyPermission(...ADD)
  import(@Res() _res: Response) {
    return this.sheets.import(SHEET, async ({ client, warehouse, ...given }) => {
      const data: Record<string, string> = this.sheets.keys(given, { type: RETURN_TYPES });
      if (client !== undefined) data.client_id = String(await this.sheets.client(client));
      if (warehouse !== undefined) data.warehouse_id = String((await this.sheets.warehouse(warehouse)).id);
      return this.add(await this.sheets.form(data, this.adding(data)));
    });
  }

  @Put(':id') @RequireAnyPermission(...ADD)
  async update(@Res() _res: Response, @Param('id') id: string) {
    const where = { ...this.stock.own(), id: BigInt(id) };
    const found = await context().db.client_material_returns.findFirst({ where });
    if (!found) throw new NotFound();
    const body = await plainForm((sent) => this.rules(sent), NEEDED);
    const change = { ...this.change(body), project: 'project_id' in body ? await this.project(found.client_id, body.project_id) : found.project_id };
    await onField('quantity', () => this.records.transaction((work) => this.correct(work, found, change)));
    return this.web.back();
  }

  /** Takes back what the return did, then does the new one. A note alone moves nothing. */
  private async correct(work: Work, found: Return, change: Change) {
    const { tx } = work;
    await this.lock(work, found.client_id);
    const row = await tx.client_material_returns.findUniqueOrThrow({ where: { id: found.id } });
    const warehouse = change.type === 'returned' ? change.warehouse : null;
    const before = row.project_id;
    const moves = row.type !== change.type || row.quantity !== change.quantity || row.warehouse_id !== warehouse;
    if (moves) {
      if (row.request_qty && !row.client_material_id) throw wrong('quantity', 'الخامة اتحذفت من طلب العميل، يمكن تعديل الملاحظة فقط');
      await this.revert(work, row);
      row.project_id = change.project;
      await this.apply(work, row, { ...change, warehouse });
    }
    await this.set(tx, row, { note: change.note, project_id: change.project });
    if (!change.project) return;
    const own = { reference_type: RETURN, reference_id: row.id };
    await tx.stock_movements.updateMany({ where: { ...this.stock.own(), ...own }, data: { project_id: change.project, cost_center_id: await this.stock.centerOf(tx, change.project), updated_at: this.stock.now() } });
    if (moves || change.project === before) return;
    // Only the project changed: the entry moves to its cost center.
    const last = await tx.stock_movements.findFirst({ where: { ...this.stock.own(), ...own }, orderBy: { id: 'desc' }, include: { inventory_items: true } });
    if (!last || last.quantity <= 0) return;
    await this.postings.reverseIssueReturn(work, row.id);
    await this.postings.issueReturn(work, row, last.inventory_items, last.quantity, change.project);
  }

  private set = async (tx: Tx, row: Return, data: Partial<Return>) => Object.assign(row, await tx.client_material_returns.update({ where: { id: row.id }, data: { ...data, updated_at: this.stock.now() } }));
  private async lock(work: Work, clientId: bigint) {
    if (!(await this.lookups.clientExists(clientId))) throw new NotFound();
    return this.records.lock(work, clientId);
  }

  private async apply(work: Work, row: Return, change: Change) {
    const { tx } = work;
    const back = change.type === 'returned';
    const material = await this.material(tx, row);
    const most = back ? (await this.stock.dispensed(tx, row.client_id, row.id)).get(`${row.client_id}|${productKey(row.name, row.unit)}`)?.quantity ?? 0 : material ? Math.floor(Number(material.quantity) - material.delivered_qty) : 0;
    if (change.quantity < 1 || change.quantity > most) throw wrong('quantity', `أقصى كمية مسموحة: ${Math.max(0, most)}`);
    if (back) await this.move(work, row, change.warehouse, change.quantity);

    // What the client gives back beyond what they asked for only enters the stock.
    const part = back ? Math.min(change.quantity, material?.delivered_qty ?? 0) : change.quantity;
    let [cut, unlinked]: [number, bigint | null] = [0, null];
    if (part > 0 && material) {
      const before = Number(material.available_qty);
      const quantity = Number(material.quantity) - part;
      const available = back ? Math.max(0, before - part) : Math.min(before, quantity);
      const data = this.supplied(quantity, available, material.delivered_qty - (back ? part : 0), material.supply_order_id);
      cut = before - available;
      if (data.availability === 'available' && material.supply_order_id && (await this.stock.orderOpen(tx, material.supply_order_id))) { unlinked = material.supply_order_id; data.supply_order_id = null; }
      await this.stock.saveMaterial(tx, material, data);
    }
    await this.set(tx, row, { type: change.type, quantity: change.quantity, warehouse_id: back ? change.warehouse : null, client_material_id: material?.id ?? null, request_qty: part, available_cut: cut as never, unlinked_supply_order_id: unlinked });
  }

  private async revert(work: Work, row: Return) {
    const { tx } = work;
    const back = row.type === 'returned';
    if (back) await this.move(work, row, row.warehouse_id, -row.quantity);
    if (!row.request_qty) return;
    const material = await tx.client_materials.findUniqueOrThrow({ where: { id: row.client_material_id! } });
    const quantity = Number(material.quantity) + row.request_qty;
    const order = material.supply_order_id ?? (row.unlinked_supply_order_id && (await this.stock.orderOpen(tx, row.unlinked_supply_order_id)) ? row.unlinked_supply_order_id : null);
    await this.stock.saveMaterial(tx, material, this.supplied(quantity, Math.min(quantity, Number(material.available_qty) + Number(row.available_cut)), material.delivered_qty + (back ? row.request_qty : 0), order));
  }
  private supplied = (quantity: number, available: number, delivered: number, order: bigint | null) => ({
    quantity, available_qty: available, delivered_qty: delivered, supply_order_id: order, availability: available >= quantity ? 'available' : available <= 0 ? 'unavailable' : 'partial',
  });
  /** The client's own material this return is about: the one they received most of. */
  private async material(tx: Tx, row: Return): Promise<client_materials | null> {
    const rows = await tx.client_materials.findMany({ where: { ...this.stock.own(), client_id: row.client_id }, orderBy: [{ delivered_qty: 'desc' }, { id: 'desc' }] });
    return rows.find((m) => productKey(m.name, m.unit) === productKey(row.name, row.unit)) ?? null;
  }

  /** Into the stock, or out of it again when the return is corrected, with its entry. */
  private async move(work: Work, row: Return, warehouseId: bigint | null, quantity: number) {
    const { tx } = work;
    const items = warehouseId ? await this.stock.items(tx, row.name, row.unit, row.tenant_id, warehouseId) : [];
    const item = items.find((one) => one.quantity >= -quantity) ?? items[0];
    if (!item) throw wrong('warehouse_id', 'الصنف غير موجود في هذا المخزن');
    const reference = { reference_type: RETURN, reference_id: row.id };
    const note = `مرتجع خامة رقم #${row.id}${quantity < 0 ? ' (تعديل)' : ''}`;
    const project = quantity < 0
      ? (await tx.stock_movements.findFirst({ where: { ...this.stock.own(), ...reference }, orderBy: { id: 'desc' }, select: { project_id: true } }))?.project_id ?? null
      : row.project_id ?? (await this.stock.projectOf(tx, row));
    const movement = quantity > 0 ? await this.stock.add(tx, item, quantity, warehouseId, note) : await this.stock.take(tx, item, -quantity, warehouseId, note);
    // The reference keeps it from being reversed on the movements screen, which would leave the client's order as it is.
    await this.stock.mark(tx, movement, { ...reference, project_id: project });
    await (quantity > 0 ? this.postings.issueReturn(work, row, item, quantity, project) : this.postings.reverseIssueReturn(work, row.id));
  }

  private change = (body: Record<string, unknown>) => ({ type: text(body.type), quantity: Number(body.quantity), warehouse: idOf(body.warehouse_id), note: (body.note as string | undefined) ?? null });
  private project = (clientId: bigint, id: unknown) => this.lookups.projectOfClient(clientId, idOf(id));
  private rules = (sent: Record<string, unknown>): Record<string, Rule> => ({
    type: required(oneOf('returned', 'external')), quantity: required(whole(1)), warehouse_id: (sent.type === 'returned' ? required : nullable)(integer, exists('warehouses', { ...this.stock.own(), is_active: true, deleted_at: null })),
    note: nullable(string(1000)), project_id: nullable(integer),
  });
}
