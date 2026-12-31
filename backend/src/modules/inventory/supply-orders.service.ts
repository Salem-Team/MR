import { Injectable } from '@nestjs/common';
import { client_materials, Prisma, supply_orders } from '@prisma/client';
import { context, currentUser } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { amount, eachOf, integer, list, nullable, say, plainForm } from '../../common/fields';
import { round, truthy } from '../../common/numbers';
import { setting } from '../../common/settings';
import { idOf } from '../clients/checks';
import { ClientRecords, Tx, Work } from '../clients/records.service';
import { StockPostings } from '../finance/stock-postings.service';
import { DAY, DELAYED_AFTER_DAYS, OPEN_ORDERS } from './lookups';
import { StockService, SUPPLY_ORDER } from './stock.service';

const wrong = (message: string, ...fields: string[]) => new ValidationError(Object.fromEntries(fields.map((field) => [field, [message]])));
/** What an order asks for. Orders older than that column take what is missing now. */
export const orderedQuantity = (m: { quantity: Prisma.Decimal; available_qty: Prisma.Decimal; ordered_qty: Prisma.Decimal | null }) => Number(m.ordered_qty ?? (Number(m.quantity) - Number(m.available_qty) || m.quantity));
/** The stock counts whole units, so a part of one is refused rather than rounded up. */
export function assertWhole(name: string, quantity: number, field: string) {
  if (Math.abs(quantity - Math.round(quantity)) > 0.00001) throw wrong(`كمية «${name}» (${round(quantity)}) فيها كسر، والمخزون بالأعداد الصحيحة. عدّل الكمية إلى عدد صحيح`, field);
}

/** What happens to a supply order, whichever screen asks: App\Models\SupplyOrder and SupplyOrderReceiving. */
@Injectable()
export class SupplyOrders {
  constructor(private readonly stock: StockService, private readonly records: ClientRecords, private readonly postings: StockPostings) {}

  delayedBefore = () => new Date(this.stock.now().getTime() - DELAYED_AFTER_DAYS * DAY);
  isDelayed = (row: supply_orders, before = this.delayedBefore()) => OPEN_ORDERS.includes(row.status) && row.requested_at < before;
  materials = (rows: { id: bigint }[], tx: Tx = context().db) => tx.client_materials.findMany({ where: { ...this.stock.own(), supply_order_id: { in: rows.map((row) => row.id) } }, orderBy: { id: 'asc' } });

  /** Waits for whoever else is changing the order, and reads it as they left it. */
  async lock(tx: Tx, id: bigint): Promise<supply_orders> {
    await tx.$queryRaw`select id from supply_orders where id = ${id} for update`;
    return tx.supply_orders.findUniqueOrThrow({ where: { id } });
  }

  async cancel(work: Work, order: supply_orders, refusal: string) {
    const { tx } = work;
    const now = this.stock.now();
    const { count } = await tx.supply_orders.updateMany({ where: { id: order.id, status: 'requested' }, data: { status: 'cancelled', received_at: null, updated_at: now } });
    if (!count) throw wrong(refusal, 'status');
    // What goes back to the stock is no longer available to the material.
    for (const material of await this.materials([order], tx)) {
      if (material.reserved_qty <= 0) continue;
      await this.stock.releaseMaterial(tx, material);
      await this.stock.hold(tx, material, 0);
    }
    await tx.client_materials.updateMany({ where: { ...this.stock.own(), supply_order_id: order.id }, data: { supply_order_id: null, updated_at: now } });
    await this.records.log(work, order.client_id, { action: 'supply_order_cancelled', description: `إلغاء أمر التوريد ${order.number}` });
  }

  /** Marks the order received and brings its materials into the stock, once: supplier and unit prices come from the form. */
  async receive(work: Work, id: bigint, from: string[]) {
    const { tx } = work;
    const order = await this.lock(tx, id);
    if (!from.includes(order.status)) throw wrong('لا يمكن تغيير حالة الأمر', 'status');
    const body = await plainForm((sent) => ({
      supplier_id: nullable(integer), unit_costs: nullable(list), ...eachOf(sent, 'unit_costs', { '': () => nullable(async (value, label) => (await amount(-Infinity, 999_999_999)(value, label)) ?? (await say('سعر الوحدة يجب أن يكون أكبر من صفر', amount(0.01, Infinity))(value, label))) }),
    }));
    const chosen = idOf(body.supplier_id);
    if (chosen && !(await tx.suppliers.count({ where: { ...this.stock.own(), id: chosen, deleted_at: null } }))) throw wrong('المورد غير موجود', 'supplier_id');
    const now = this.stock.now();
    const received = await tx.supply_orders.update({ where: { id }, data: { status: 'received', received_at: now, updated_at: now, ...(chosen && { supplier_id: chosen }) } });
    await this.stockUp(work, received, new Map(Object.entries((body.unit_costs ?? {}) as Record<string, unknown>).filter(([, cost]) => truthy(cost)).map(([key, cost]) => [key, Number(cost)])));
    await this.records.log(work, order.client_id, { action: 'supply_order_received', description: `استلام أمر التوريد ${order.number}` });
  }

  private async stockUp(work: Work, order: supply_orders, costs: Map<string, number>) {
    const { tx } = work;
    if (await tx.stock_movements.count({ where: { reference_type: SUPPLY_ORDER, reference_id: order.id } })) return;
    if (!order.supplier_id) throw wrong('حدد المورد قبل استلام أمر التوريد', 'supplier_id', 'error');
    // The order's own project, else the client's when they have only one.
    const projects = await tx.projects.findMany({ where: { client_id: order.client_id, deleted_at: null }, select: { id: true }, take: 2 });
    const project = order.project_id ?? (projects.length === 1 ? projects[0]!.id : null);
    let total = 0;
    for (const m of await this.materials([order], tx)) {
      const warehouse = await this.warehouseFor(tx, m);
      const quantity = orderedQuantity(m);
      assertWhole(m.name, quantity, 'status');
      const [name, unit] = [m.name.trim(), m.unit.trim()];
      const item = (await this.stock.items(tx, m.name, m.unit, order.tenant_id, warehouse))[0] ?? (await this.stock.create(tx, { warehouse_id: warehouse, name, unit }));
      if (!item.unit?.trim()) await this.stock.save(tx, item, { unit });
      const given = costs.get(String(m.id));
      const cost = given ?? Number(item.purchase_price ?? 0);
      if (cost <= 0) throw wrong(`أدخل سعر الوحدة للخامة «${m.name}» قبل الاستلام`, 'unit_costs', 'error');
      if (given !== undefined) {
        const [had, old] = [Math.max(0, item.quantity), Number(item.purchase_price ?? 0)];
        await this.stock.save(tx, item, { purchase_price: round(old > 0 ? (had * old + quantity * cost) / (had + quantity) : cost) });
      }
      const movement = await this.stock.add(tx, item, Math.round(quantity), warehouse, `استلام أمر التوريد ${order.number}`);
      await this.stock.mark(tx, movement, { reference_type: SUPPLY_ORDER, reference_id: order.id, project_id: project });
      total += round(quantity * cost);
    }
    await this.postings.supplied(work, order, round(total));
    await this.refresh(tx, order.client_id);
  }

  /** The material's warehouse while it is in use, else the one of the settings, else the first. */
  private async warehouseFor(tx: Tx, m: client_materials): Promise<bigint> {
    const active = { ...this.stock.own(), is_active: true, deleted_at: null };
    const find = async (id: unknown) => (id ? (await tx.warehouses.findFirst({ where: { ...active, id: BigInt(id as string) }, select: { id: true } }))?.id : undefined);
    const id = (await find(m.warehouse_id)) ?? (await find(await setting('inventory.receiving_warehouse_id'))) ?? (await tx.warehouses.findFirst({ where: active, orderBy: { id: 'asc' }, select: { id: true } }))?.id;
    if (!id) throw wrong('لا يوجد مخزن نشط لاستلام أمر التوريد. أنشئ مخزناً أولاً', 'status');
    return id;
  }

  /** How much of a material the stock covers. What the client already received counts as available to them. */
  async measure(tx: Tx, { name, unit, quantity, warehouse }: { name: string; unit: string; quantity: number; warehouse: bigint | null }, delivered = 0) {
    const available = Math.min((await this.stock.free(tx, name, unit, currentUser().tenantId, warehouse)) + delivered, quantity);
    return { available_qty: available, availability: available <= 0 ? 'unavailable' : available >= quantity ? 'available' : 'partial' };
  }
  /** The stock has arrived, so what the client was missing is measured again. */
  private async refresh(tx: Tx, clientId: bigint) {
    for (const m of await tx.client_materials.findMany({ where: { client_id: clientId, availability: { not: 'available' } }, orderBy: { id: 'asc' } })) {
      await this.stock.releaseMaterial(tx, m);
      const quantity = Number(m.quantity);
      const usable = m.warehouse_id === null || (await tx.warehouses.count({ where: { ...this.stock.own(), id: m.warehouse_id, is_active: true, deleted_at: null } }));
      // An old row the form would refuse today stays as it is.
      if (quantity > 0 && m.name.trim() && m.unit.trim() && usable) await this.stock.saveMaterial(tx, m, await this.measure(tx, { name: m.name, unit: m.unit, quantity, warehouse: m.warehouse_id }, m.delivered_qty));
      else await this.stock.syncMaterial(tx, m);
    }
  }
}
