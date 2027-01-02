import { Injectable } from '@nestjs/common';
import { client_material_returns, client_materials, inventory_items, Prisma, stock_movements } from '@prisma/client';
import { context, currentUser } from '../../common/context';
import { round } from '../../common/numbers';
import { setting } from '../../common/settings';
import { all, ClientScope, Sql } from '../clients/client-scope';
import type { Tx } from '../clients/records.service';
import { Rejected } from '../finance/ledger.service';
import { inTurn } from '../../prisma/queue';

const { sql } = Prisma;
export type Item = inventory_items;
export type Movement = stock_movements;
type Material = client_materials;
export const RETURN = 'App\\Models\\ClientMaterialReturn';
export const DAMAGE = 'App\\Models\\DamageRecord';
export const COUNT = 'App\\Models\\StockCount';
export const SUPPLY_ORDER = 'App\\Models\\SupplyOrder';
export const REVERSED = 'stock_movement';
export const FREE = sql`(quantity - coalesce(reserved_quantity, 0))`;

/** Names and units are compared without case and extra spaces. */
export const normalize = (value: string | null | undefined) => (value ?? '').trim().replace(/\s+/g, ' ').toLowerCase();
/** A product as it is meant: how its name was typed, with marks, kinds of alef, spaces and case, makes no other product. */
const spelling = (value: string | null | undefined) => (value ?? '').replace(/[\u064B-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/[\s\u00A0]+/g, ' ').trim().toLowerCase();
export const productKey = (name: string | null, unit: string | null) => `${normalize(name)}|${normalize(unit)}`;
export const freeOf = (item: Pick<Item, 'quantity' | 'reserved_quantity'>) => item.quantity - item.reserved_quantity;
const freeIn = (items: Pick<Item, 'quantity' | 'reserved_quantity'>[]) => items.reduce((total, item) => total + Math.max(0, freeOf(item)), 0);
/** The low stock limit of the settings; null when the feature is off. */
export async function lowStockLimit(): Promise<number | null> {
  const value = await setting('inventory.low_stock_threshold');
  return value === null || value === undefined || value === '' ? null : Math.trunc(Number(value)) || 0;
}

/**
 * Stock on hand and what clients' materials reserve of it: WarehouseService, ReservationService and InventoryStockAvailability of Laravel.
 * Items given to these methods are brought up to date in place, as Laravel's models are.
 */
@Injectable()
export class StockService {
  constructor(private readonly scope: ClientScope) {}

  now = () => this.scope.now();

  // What belongs to the company

  /** Laravel reads items of every tenant in the database. An item is the company's own by its warehouse, or by the tenant it was added under. */
  ownItems(): Prisma.inventory_itemsWhereInput {
    const { tenantId } = currentUser();
    return { deleted_at: null, ...(tenantId === null ? {} : { AND: [{ OR: [{ tenant_id: null }, { tenant_id: tenantId }] }, { OR: [{ warehouse_id: null }, { warehouses: { tenant_id: tenantId } }] }] }) };
  }
  /** The same for raw SQL on `inventory_items`. */
  itemsSql(trashed = false): Sql {
    const { tenantId } = currentUser();
    const live = trashed ? sql`true` : sql`inventory_items.deleted_at is null`;
    if (tenantId === null) return live;
    return all(live, sql`inventory_items.tenant_id is null or inventory_items.tenant_id = ${tenantId}`, sql`inventory_items.warehouse_id is null or exists (select 1 from warehouses w where w.id = inventory_items.warehouse_id and w.tenant_id = ${tenantId})`);
  }
  own = () => { const { tenantId } = currentUser(); return tenantId === null ? {} : { tenant_id: tenantId }; };
  /** Live warehouses in use, for the lists to choose from. Laravel keeps this list for five minutes; here it is always as it stands. */
  activeWarehouses = () => context().db.warehouses.findMany({ where: { ...this.own(), deleted_at: null, is_active: true }, orderBy: { name: 'asc' }, select: { id: true, name: true, code: true, project_id: true } });

  /** Projects the user manages or is on the team of, as a condition on `projects`. */
  ownProjects(): Sql {
    const user = currentUser();
    return sql`projects.project_manager_id = ${user.id} or exists (select 1 from project_user pu join users u on u.id = pu.user_id and u.deleted_at is null and ${this.scope.own('u')} where pu.project_id = projects.id and pu.user_id = ${user.id})`;
  }
  /** Projects the user works with. */
  accessibleProjects(): Sql {
    const user = currentUser();
    return all(sql`projects.deleted_at is null`, this.scope.own('projects'), user.limitedToOwnProjects || !user.can('work.projects.view') ? this.ownProjects() : sql`true`);
  }
  projects = (where: Sql = sql`true`) => context().db.$queryRaw<{ id: bigint; name: string; client_id: bigint | null }[]>`select id, name, client_id from projects where ${all(this.accessibleProjects(), where)} order by name`;

  // Availability

  /** Items of this name and unit in the company's active warehouses. One without a unit stands for any unit, unless another has the very unit. */
  async items(tx: Tx, name: string, unit: string | null, tenantId: bigint | null, warehouseId: bigint | null = null): Promise<Item[]> {
    if (tenantId === null) return [];
    const wanted = normalize(name);
    const measured = normalize(unit);
    const rows = await tx.inventory_items.findMany({
      where: { deleted_at: null, warehouses: { tenant_id: tenantId, is_active: true, deleted_at: null }, ...(warehouseId === null ? {} : { warehouse_id: warehouseId }), OR: [{ unit: null }, ...(measured ? [{ unit: { not: null } }] : [])] }, orderBy: { id: 'asc' },
    });
    const named = rows.filter((item) => normalize(item.name) === wanted);
    const exact = measured ? named.filter((item) => item.unit !== null && item.unit.trim().toLowerCase() === measured) : [];
    return exact.length ? exact : named.filter((item) => item.unit === null);
  }
  /** What is free of a product; one the stock does not know has none. */
  free = async (tx: Tx, name: string, unit: string | null, tenantId: bigint | null, warehouseId: bigint | null) => freeIn(await this.items(tx, name, unit, tenantId, warehouseId));
  /** Items to choose a material from, one per name and unit, with what is free in each warehouse. */
  async options() {
    const { tenantId } = currentUser();
    if (tenantId === null) return [];
    const rows = await context().db.inventory_items.findMany({ where: { deleted_at: null, warehouses: { tenant_id: tenantId, is_active: true, deleted_at: null } }, orderBy: [{ name: 'asc' }, { id: 'asc' }], include: { warehouses: { select: { name: true } } } });
    return [...Map.groupBy(rows, (item) => productKey(item.name, item.unit)).values()].map((group) => ({
      name: group[0]!.name, unit: group[0]!.unit, free: freeIn(group),
      spec: [...(group.map((item) => [item.brand, item.model, item.description].filter((part) => part && part !== '0').join(' - ')).find(Boolean) ?? '')].slice(0, 255).join(''),
      warehouses: [...Map.groupBy(group, (item) => item.warehouse_id!)].map(([id, items]) => ({ id, name: items[0]!.warehouses!.name, free: freeIn(items) })),
    }));
  }

  // Rows

  /** Movements are numbered in one series, and one change can touch many items: taking turns before the first item keeps two of them from waiting for each other. */
  private inTurn = (tx: Tx) => inTurn(tx, `stock:${currentUser().tenantId}`);
  /** Waits for other changes to this item, and reads it as they left it. */
  lock = async (tx: Tx, item: Item) => { await this.inTurn(tx); await tx.$queryRaw`select id from inventory_items where id = ${item.id} for update`; return Object.assign(item, await tx.inventory_items.findUniqueOrThrow({ where: { id: item.id } })); };
  private set = async (tx: Tx, item: Item, data: Prisma.inventory_itemsUncheckedUpdateInput) => Object.assign(item, await tx.inventory_items.update({ where: { id: item.id }, data: { ...data, updated_at: this.now() } }));

  /** Saves the item's own fields. A name or unit change frees what was reserved under the old one, and a negative quantity becomes zero. */
  async save(tx: Tx, item: Item, data: Prisma.inventory_itemsUncheckedUpdateInput) {
    const before = { ...item };
    await this.set(tx, item, { ...data, ...(item.quantity < 0 && { quantity: 0 }) });
    if (productKey(item.name, item.unit) !== productKey(before.name, before.unit)) await this.unreserve(tx, item, before.name, before.unit);
    return item;
  }
  private async unreserve(tx: Tx, item: Item, name: string, unit: string | null) {
    const held = item.reserved_quantity;
    if (held <= 0) return;
    await this.set(tx, item, { reserved_quantity: 0 });
    await this.rehome(tx, item.warehouse_id, name, unit, held);
  }
  async remove(tx: Tx, item: Item) {
    await this.lock(tx, item);
    if (item.quantity > 0 || (await tx.stock_movements.count({ where: { item_id: item.id } }))) return false;
    await this.set(tx, item, { deleted_at: this.now() });
    await this.unreserve(tx, item, item.name, item.unit);
    return true;
  }

  // Movements

  private async nextNumber(tx: Tx, tenantId: bigint | null): Promise<string> {
    await this.inTurn(tx);
    const prefix = `MV-${this.now().getUTCFullYear()}-`;
    const [last] = await tx.$queryRaw<{ number: string }[]>`select number from stock_movements where tenant_id is not distinct from ${tenantId} and number like ${`${prefix}%`} order by length(number) desc, number desc limit 1`;
    return prefix + String((last ? parseInt(last.number.slice(prefix.length), 10) || 0 : 0) + 1).padStart(4, '0');
  }
  /** Changes the quantity and writes the movement that explains it. */
  private async move(tx: Tx, item: Item, quantity: number, data: Pick<Prisma.stock_movementsUncheckedCreateInput, 'type'> & Partial<Prisma.stock_movementsUncheckedCreateInput>): Promise<Movement> {
    const previous = item.quantity;
    await this.set(tx, item, { quantity: { increment: quantity } });
    const { id: userId, tenantId } = currentUser();
    const now = this.now();
    const center = await this.centerOf(tx, data.project_id as bigint | null | undefined);
    return tx.stock_movements.create({ data: {
      warehouse_id: item.warehouse_id, ...data, ...(center && { cost_center_id: center }), tenant_id: tenantId, number: await this.nextNumber(tx, tenantId), item_id: item.id, quantity, previous_quantity: previous, new_quantity: item.quantity, user_id: userId, movement_date: now, created_at: now, updated_at: now,
    } });
  }
  /** The cost center of a project. A movement of a project carries it. */
  centerOf = async (tx: Tx, projectId: bigint | null | undefined) => (projectId ? (await tx.cost_centers.findFirst({ where: { project_id: projectId, deleted_at: null }, select: { id: true } }))?.id ?? null : null);
  async mark(tx: Tx, movement: Movement, data: Omit<Prisma.stock_movementsUncheckedUpdateInput, 'project_id'> & { project_id?: bigint | null }) {
    const center = data.project_id === movement.project_id ? null : await this.centerOf(tx, data.project_id);
    return Object.assign(movement, await tx.stock_movements.update({ where: { id: movement.id }, data: { ...data, ...(center && { cost_center_id: center }), updated_at: this.now() } }));
  }

  async add(tx: Tx, item: Item, quantity: number, warehouseId: bigint | null = null, notes = ''): Promise<Movement> {
    if (quantity <= 0) throw new Rejected('الكمية يجب أن تكون أكبر من صفر');
    await this.lock(tx, item);
    return this.move(tx, item, quantity, { type: 'in', warehouse_id: warehouseId ?? item.warehouse_id, notes });
  }
  private async enough(item: Item, quantity: number) {
    if (quantity <= 0) throw new Rejected('الكمية يجب أن تكون أكبر من صفر');
    if (item.quantity < quantity && !(await setting('inventory.allow_negative_stock'))) throw new Rejected(`الكمية المتاحة غير كافية. المتاح: ${item.quantity}`);
  }
  /** Takes stock out. What goes to a client uses up what their materials had reserved; posting its cost is the caller's step. */
  async take(tx: Tx, item: Item, quantity: number, warehouseId: bigint | null = null, notes = '', to: { client: bigint; project: bigint | null; center: bigint | null } | null = null): Promise<Movement> {
    await this.lock(tx, item);
    await this.enough(item, quantity);
    const movement = await this.move(tx, item, -quantity, { type: 'out', warehouse_id: warehouseId ?? item.warehouse_id, notes, client_id: to?.client ?? null, project_id: to?.project ?? null, cost_center_id: to?.center ?? null });
    const used = to ? await this.consume(tx, item, to.client, quantity) : 0;
    if (used) await this.mark(tx, movement, { reserved_consumed: used });
    await this.trim(tx, item);
    return movement;
  }
  /** To a counted quantity. */
  async adjust(tx: Tx, item: Item, target: number, warehouseId: bigint | null = null, notes = ''): Promise<Movement> {
    await this.lock(tx, item);
    const difference = target - item.quantity;
    if (!difference) throw new Rejected('لا يوجد فرق في الكمية');
    return difference > 0 ? this.add(tx, item, difference, warehouseId, notes || 'تسوية جرد') : this.take(tx, item, -difference, warehouseId, notes || 'تسوية جرد');
  }
  async transfer(tx: Tx, item: Item, toId: bigint, quantity: number, notes = '') {
    const from = item.warehouse_id!;
    if (from === toId) throw new Rejected('المخزن المصدر والهدف لا يمكن أن يكونا نفس المخزن');
    await this.lock(tx, item);
    await this.enough(item, quantity);
    const both = { type: 'transfer', from_warehouse_id: from, to_warehouse_id: toId, notes };
    await this.move(tx, item, -quantity, { ...both, warehouse_id: from });
    const target = await this.rowIn(tx, item, toId);
    await this.lock(tx, target);
    await this.move(tx, target, quantity, { ...both, warehouse_id: toId });
    // After the stock arrived, so that the reservation can follow it.
    await this.trim(tx, item);
  }

  /** The row of the same product in every warehouse. */
  sameProduct = (item: Pick<Item, 'name' | 'category' | 'unit'>): Prisma.inventory_itemsWhereInput => ({ ...this.ownItems(), name: item.name, category: item.category, unit: item.unit });
  /** This product's row in a warehouse. A row with no warehouse yet is given this one. */
  async rowIn(tx: Tx, item: Item, warehouseId: bigint): Promise<Item> {
    if (item.warehouse_id === null) await this.save(tx, item, { warehouse_id: warehouseId });
    if (item.warehouse_id === warehouseId) return item;
    const found = await tx.inventory_items.findFirst({ where: { deleted_at: null, warehouse_id: warehouseId, name: item.name, category: item.category, unit: item.unit }, orderBy: { id: 'asc' } });
    const { name, category, unit, is_asset, asset_group, brand, model, description, purchase_price, depreciation_rate, image } = item;
    return found ?? this.create(tx, { warehouse_id: warehouseId, name, category, unit, is_asset, asset_group, brand, model, description, purchase_price, depreciation_rate, image });
  }
  create(tx: Tx, data: Prisma.inventory_itemsUncheckedCreateInput) {
    const now = this.now();
    return tx.inventory_items.create({ data: { ...data, quantity: 0, tenant_id: currentUser().tenantId, created_at: now, updated_at: now } });
  }
  /** The rows of this product in every warehouse, however it was typed. Without a unit it is the one that is registered, when there is only one. */
  async matching(tx: Pick<Tx, 'inventory_items'>, data: { name?: string | null; category?: string | null; unit?: string | null }): Promise<Item[]> {
    // shortcut: reads every item to compare them, as Laravel does. Keep the spelling in an indexed column when there are many thousands.
    const rows = (await tx.inventory_items.findMany({ where: this.ownItems(), orderBy: { id: 'asc' } })).filter((item) => spelling(item.name) === spelling(data.name) && spelling(item.category) === spelling(data.category));
    const unit = spelling(data.unit);
    return !unit && new Set(rows.map((item) => spelling(item.unit))).size === 1 ? rows : rows.filter((item) => spelling(item.unit) === unit);
  }
  /** A new item, with a row and an opening balance in each warehouse. A product the first warehouse already has gets the quantity, and only its empty fields are filled. In another warehouse it is written as it is registered. */
  async createItem(tx: Tx, given: Prisma.inventory_itemsUncheckedCreateInput, stock: { warehouse: bigint | null; quantity: number }[]): Promise<{ item: Item; existed: boolean }> {
    const { warehouse } = stock[0]!;
    const same = warehouse === null ? [] : await this.matching(tx, given);
    const data = same[0] ? { ...given, name: same[0].name, category: same[0].category, unit: same[0].unit } : given;
    const existing = same.find((row) => row.warehouse_id === warehouse) ?? null;
    const blank = (value: unknown) => value === null || value === undefined || value === '';
    if (existing) {
      const fields = ['brand', 'model', 'description', 'purchase_price', 'depreciation_rate', 'image', ...(existing.is_asset ? ['asset_group'] : [])] as const;
      const missing = Object.fromEntries(fields.filter((key) => blank(existing[key as keyof Item]) && !blank(data[key as keyof typeof data])).map((key) => [key, data[key as keyof typeof data]]));
      if (Object.keys(missing).length) await this.save(tx, existing, missing);
    }
    const item = existing ?? (await this.create(tx, { ...data, warehouse_id: warehouse }));
    for (const [index, { warehouse: id, quantity }] of stock.entries()) {
      const row = index === 0 ? item : await this.rowIn(tx, item, id!);
      if (quantity > 0) await this.add(tx, row, quantity, null, 'رصيد افتتاحي');
    }
    return { item, existed: existing !== null };
  }

  // Reservations: what is free is the quantity less what is reserved, and never below zero.

  private tenantOfWarehouse = async (tx: Tx, id: bigint | null) => (id === null ? null : (await tx.warehouses.findFirst({ where: { id, deleted_at: null }, select: { tenant_id: true } }))?.tenant_id ?? null);
  private reserveOn = (tx: Tx, item: Item, quantity: number) => this.set(tx, item, { reserved_quantity: { increment: quantity } });

  /** Reserves up to this quantity and answers how much it found. */
  private async reserve(tx: Tx, name: string, unit: string | null, tenantId: bigint | null, quantity: number, warehouseId: bigint | null = null): Promise<number> {
    let left = quantity;
    for (const item of await this.items(tx, name, unit, tenantId, warehouseId)) {
      const part = Math.min(left, Math.max(0, freeOf(item)));
      if (part > 0) { await this.reserveOn(tx, item, part); left -= part; }
    }
    return quantity - left;
  }
  private async release(tx: Tx, name: string, unit: string | null, tenantId: bigint | null, quantity: number, warehouseId: bigint | null) {
    let left = quantity;
    // A material without a warehouse does not free the share of those tied to one.
    const kept = new Map<bigint, number>();
    if (warehouseId === null) for (const m of await this.holding(tx, tenantId, name, unit)) if (m.warehouse_id !== null) kept.set(m.warehouse_id, (kept.get(m.warehouse_id) ?? 0) + m.reserved_qty);
    for (const item of await this.items(tx, name, unit, tenantId, warehouseId)) {
      const stays = Math.min(item.reserved_quantity, kept.get(item.warehouse_id!) ?? 0);
      if (stays > 0) kept.set(item.warehouse_id!, kept.get(item.warehouse_id!)! - stays);
      const part = Math.min(left, item.reserved_quantity - stays);
      if (part > 0) { await this.reserveOn(tx, item, -part); left -= part; }
    }
  }
  private setMaterial = (tx: Tx, material: Material, data: Prisma.client_materialsUncheckedUpdateInput) => tx.client_materials.update({ where: { id: material.id }, data: { ...data, updated_at: this.now() } }).then((row) => Object.assign(material, row));
  /** `warehouseId` is the one it was reserved in, when the material has moved since. */
  async releaseMaterial(tx: Tx, material: Material, warehouseId = material.warehouse_id) {
    if (material.reserved_qty <= 0) return;
    await this.release(tx, material.name, material.unit, material.tenant_id, material.reserved_qty, warehouseId);
    await this.setMaterial(tx, material, { reserved_qty: 0 });
  }
  /** Stock issued to a client uses up their reservation, on materials of this warehouse first. */
  private async consume(tx: Tx, item: Item, clientId: bigint, quantity: number): Promise<number> {
    const tenantId = await this.tenantOfWarehouse(tx, item.warehouse_id);
    let left = quantity;
    const rank = (m: Material) => (m.warehouse_id === item.warehouse_id ? 0 : m.warehouse_id === null ? 1 : 2);
    const mine = (await this.holding(tx, tenantId, item.name, item.unit)).filter((m) => m.client_id === clientId).sort((a, b) => rank(a) - rank(b));
    for (const m of mine) {
      const part = Math.min(left, m.reserved_qty);
      if (part <= 0) continue;
      await this.setMaterial(tx, m, { reserved_qty: { decrement: part }, delivered_qty: { increment: part } });
      const here = m.warehouse_id !== null && m.warehouse_id !== item.warehouse_id ? 0 : Math.min(part, item.reserved_quantity);
      if (here > 0) await this.reserveOn(tx, item, -here);
      if (part > here) await this.release(tx, item.name, item.unit, tenantId, part - here, m.warehouse_id);
      left -= part;
    }
    Object.assign(item, await tx.inventory_items.findUniqueOrThrow({ where: { id: item.id } }));
    return quantity - left;
  }
  /** An issue was reversed: what the client had received is reserved for them again. */
  async restore(tx: Tx, item: Item, clientId: bigint, quantity: number) {
    const tenantId = await this.tenantOfWarehouse(tx, item.warehouse_id);
    if (tenantId === null) return;
    const rows = await tx.client_materials.findMany({ where: { tenant_id: tenantId, client_id: clientId, delivered_qty: { gt: 0 } }, orderBy: { id: 'desc' } });
    let left = quantity;
    for (const m of rows.filter((row) => productKey(row.name, row.unit) === productKey(item.name, item.unit))) {
      const part = Math.min(left, m.delivered_qty);
      if (part <= 0) return;
      await this.setMaterial(tx, m, { delivered_qty: { decrement: part } });
      await this.syncMaterial(tx, m);
      left -= part;
    }
  }
  /** Less stock than is reserved: the rest moves to the same product elsewhere, or is taken off the materials. */
  private async trim(tx: Tx, item: Item) {
    const over = item.reserved_quantity - Math.max(0, item.quantity);
    if (over <= 0) return;
    await this.reserveOn(tx, item, -over);
    await this.rehome(tx, item.warehouse_id, item.name, item.unit, over);
  }
  private async rehome(tx: Tx, warehouseId: bigint | null, name: string, unit: string | null, quantity: number) {
    const tenantId = await this.tenantOfWarehouse(tx, warehouseId);
    let lost = quantity - (await this.reserve(tx, name, unit, tenantId, quantity, warehouseId));
    if (lost <= 0) return;
    const holding = await this.holding(tx, tenantId, name, unit);
    // What was reserved in this very warehouse is not made up from another.
    const bound = holding.filter((m) => m.warehouse_id === warehouseId);
    const covered = (await this.items(tx, name, unit, tenantId, warehouseId)).reduce((total, item) => total + item.reserved_quantity, 0);
    const short = Math.min(lost, Math.max(0, bound.reduce((total, m) => total + m.reserved_qty, 0) - covered));
    await this.cut(tx, bound, short);
    lost -= short;
    if (lost > 0) await this.cut(tx, holding.filter((m) => m.warehouse_id === null), lost - (await this.reserve(tx, name, unit, tenantId, lost)));
  }
  private async cut(tx: Tx, materials: Material[], quantity: number) {
    let left = quantity;
    for (const m of materials) {
      if (left <= 0) return;
      const part = Math.min(left, m.reserved_qty);
      await this.hold(tx, m, m.reserved_qty - part);
      left -= part;
    }
  }
  /** Clients' materials that reserve this product, newest first. */
  private async holding(tx: Tx, tenantId: bigint | null, name: string, unit: string | null): Promise<Material[]> {
    if (tenantId === null) return [];
    const rows = await tx.client_materials.findMany({ where: { tenant_id: tenantId, reserved_qty: { gt: 0 } }, orderBy: { id: 'desc' } });
    return rows.filter((m) => productKey(m.name, m.unit) === productKey(name, unit));
  }
  /** Sets what a material reserves, and what follows from it: how much is available. */
  hold(tx: Tx, material: Material, reserved: number) {
    const available = Math.min(Number(material.available_qty), reserved + material.delivered_qty);
    return this.setMaterial(tx, material, { reserved_qty: reserved, available_qty: available, availability: available <= 0 ? 'unavailable' : available >= Number(material.quantity) ? 'available' : 'partial' });
  }
  /** Reserves again what the stock covers of a material; what was delivered is not reserved twice. */
  async syncMaterial(tx: Tx, material: Material, warehouseId = material.warehouse_id) {
    await this.releaseMaterial(tx, material, warehouseId);
    const wanted = Math.ceil(Number(material.available_qty)) - material.delivered_qty;
    await this.setMaterial(tx, material, { reserved_qty: wanted > 0 ? await this.reserve(tx, material.name, material.unit, material.tenant_id, wanted, material.warehouse_id) : 0 });
  }
  /** Saves a material, with its reservation and, while its order is open, what is still to be supplied. */
  async saveMaterial(tx: Tx, material: Material, given: Prisma.client_materialsUncheckedUpdateInput & { quantity?: number; available_qty: number; supply_order_id?: bigint | null }) {
    const data = { quantity: Number(material.quantity), supply_order_id: material.supply_order_id, ...given };
    const moved = data.quantity !== Number(material.quantity) || data.supply_order_id !== material.supply_order_id;
    const open = moved && data.supply_order_id !== null && (await this.orderOpen(tx, data.supply_order_id));
    await this.setMaterial(tx, material, { ...data, ...(open && { ordered_qty: Math.max(0, round(data.quantity - data.available_qty)) }) });
    await this.syncMaterial(tx, material);
  }
  orderOpen = async (tx: Tx, id: bigint) => ['requested', 'ordered'].includes((await tx.supply_orders.findUnique({ where: { id }, select: { status: true } }))?.status ?? '');

  // What went out to clients

  /** Movements to clients that were not reversed, with their items, whether or not these still exist. */
  private issued(tx: Tx, clientId: bigint | null) {
    return tx.$queryRaw<{ client_id: bigint; project_id: bigint | null; quantity: number; name: string; unit: string | null }[]>`
      select m.client_id, m.project_id, m.quantity, i.name, i.unit from stock_movements m join inventory_items i on i.id = m.item_id
      where ${all(this.scope.own('m'), sql`m.type = 'out'`, clientId === null ? sql`m.client_id is not null` : sql`m.client_id = ${clientId}`, sql`not exists (select 1 from stock_movements r where ${all(this.scope.own('r'), sql`r.reference_type = ${REVERSED}`, sql`r.reference_id = m.id`)})`)} order by m.id`;
  }
  /** Net quantity each client got of each product: the most that can come back. */
  async dispensed(tx: Tx, clientId: bigint | null = null, except: bigint | null = null) {
    const out = new Map<string, { client_id: bigint; name: string; unit: string; quantity: number }>();
    for (const row of await this.issued(tx, clientId)) {
      const key = `${row.client_id}|${productKey(row.name, row.unit)}`;
      const entry = out.get(key) ?? { client_id: row.client_id, name: row.name, unit: row.unit ?? '', quantity: 0 };
      out.set(key, { ...entry, quantity: entry.quantity + Math.abs(row.quantity) });
    }
    const returns = await tx.client_material_returns.findMany({ where: { ...this.own(), type: 'returned', ...(clientId === null ? {} : { client_id: clientId }), ...(except === null ? {} : { id: { not: except } }) }, select: { client_id: true, name: true, unit: true, quantity: true } });
    for (const row of returns) { const entry = out.get(`${row.client_id}|${productKey(row.name, row.unit)}`); if (entry) entry.quantity -= row.quantity; }
    return out;
  }
  /** The project of a return, when everything the client got of this product went to one project. */
  async projectOf(tx: Tx, row: Pick<client_material_returns, 'client_id' | 'name' | 'unit'>): Promise<bigint | null> {
    const projects = new Set((await this.issued(tx, row.client_id)).filter((m) => productKey(m.name, m.unit) === productKey(row.name, row.unit)).map((m) => m.project_id));
    return projects.size === 1 ? [...projects][0]! : null;
  }
}
