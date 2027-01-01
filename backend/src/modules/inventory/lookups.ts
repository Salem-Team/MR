import { Injectable } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { Check, integer, between, parseDay } from '../../common/fields';
import { pageOf } from '../../common/paginate';
import { idOf } from '../clients/checks';
import { all, any, ClientScope, Sql } from '../clients/client-scope';
import { Rejected } from '../finance/ledger.service';
import { StockService } from './stock.service';

const { sql, join, raw } = Prisma;
type Named = 'cost_centers' | 'warehouses' | 'inventory_items' | 'users' | 'projects' | 'suppliers' | 'clients';
export interface Name { id: bigint; name: string }
export const MOVEMENT_TYPES: Record<string, string> = { in: 'إدخال', out: 'إخراج', transfer: 'تحويل', adjustment: 'تسوية', damage: 'تالف' };
export const WAREHOUSE_TYPES: Record<string, string> = { main: 'رئيسي', site: 'موقع مشروع', sub: 'فرعي' };
export const RETURN_TYPES: Record<string, string> = { returned: 'رجعت للمخزن', external: 'شراء من الخارج' };
export const OPEN_ORDERS = ['requested', 'ordered'];
export const DELAYED_AFTER_DAYS = 7;
export const DAY = 86_400_000;

/** One word of the address, trimmed; empty when it is missing. */
export const asked = (name: string) => { const value = web().req.query[name]; return typeof value === 'string' ? value.trim() : ''; };
/** An id in the address. Anything else that was typed there finds nothing. */
export const askedId = (name: string) => { const value = asked(name); return value ? (/^\d{1,18}$/.test(value) ? BigInt(value) : 0n) : null; };
/** (int) of a number in the address; 0 means none. */
export const askedNumber = (name: string) => { const id = /^\d{1,18}/.exec(asked(name))?.[0]; return id && BigInt(id) > 0n ? BigInt(id) : null; };
export const minutes = (time: Date | null) => time && time.toISOString().slice(0, 16).replace('T', ' ');
export const day = (time: Date | null) => time && dayText(time);
/** A whole quantity that fits the stock columns. */
export const whole = (min: number): Check => async (value, label) => (await integer(value, label)) ?? between(min, 2_147_483_647)(value, label);
export const flagged = (value: unknown, fallback = false) => (value === undefined ? fallback : [true, 1, '1', 'true', 'on', 'yes'].includes(value as never));
export const contains = (words: string, ...columns: string[]) => any(...columns.map((column) => sql`${raw(column)} ilike ${`%${words}%`}`));
export const onDays = (column: string, from: string, to: string): Sql[] => [
  ...(parseDay(from) ? [sql`${raw(column)}::date >= ${dayText(parseDay(from)!)}::date`] : []), ...(parseDay(to) ? [sql`${raw(column)}::date <= ${dayText(parseDay(to)!)}::date`] : []),
];

/** Shows a refusal of the stock or of the books on this field of the form. */
export async function onField<T>(field: string, work: () => Promise<T>, everything = false): Promise<T> {
  try { return await work(); } catch (error) {
    if (error instanceof Rejected || (everything && error instanceof ValidationError)) throw new ValidationError({ [field]: [error.message] });
    throw error;
  }
}

/** Names and pages of rows for the inventory screens, within what the user may see. */
@Injectable()
export class Lookups {
  constructor(private readonly scope: ClientScope, private readonly stock: StockService) {}

  private async visible(table: Named, trashed: boolean): Promise<Sql> {
    if (table === 'clients') return this.scope.base();
    return all(table === 'inventory_items' ? sql`true` : this.scope.own(table), trashed ? sql`true` : sql`${raw(table)}.deleted_at is null`);
  }
  /** What the ids stand for. Rows deleted since are left out, unless asked for. */
  async named(table: Named, ids: (bigint | null | undefined)[], trashed = false): Promise<(id: bigint | null | undefined) => Name | null> {
    const wanted = [...new Set(ids.filter((id) => id !== null && id !== undefined))];
    if (!wanted.length) return () => null;
    const rows = await context().db.$queryRaw<Name[]>`select id, name from ${raw(table)} where id in (${join(wanted)}) and ${await this.visible(table, trashed)}`;
    const found = new Map(rows.map((row) => [row.id, row]));
    return (id) => found.get(id!) ?? null;
  }
  /** All of them by name, to choose from. */
  list = async (table: Exclude<Named, 'inventory_items' | 'projects'>, where: Sql = sql`true`, limit: number | null = null) =>
    context().db.$queryRaw<Name[]>`select id, name from ${raw(table)} where ${await this.visible(table, false)} and ${where} order by name ${limit === null ? Prisma.empty : sql`limit ${limit}`}`;
  clientExists = async (id: unknown) => (await context().db.$queryRaw<unknown[]>`select 1 from clients where id = ${idOf(id)} and ${await this.scope.base()}`).length > 0;

  /** One page of a table, with the number of all rows. */
  async page<T>(table: string, where: Sql, order: Sql, perPage: number, name = 'page'): Promise<{ rows: T[]; total: number }> {
    const { db } = context();
    const [rows, [count]] = await Promise.all([
      db.$queryRaw<T[]>`select ${raw(table)}.* from ${raw(table)} where ${where} order by ${order} limit ${perPage} offset ${(pageOf(web().req, name) - 1) * perPage}`,
      db.$queryRaw<{ n: bigint }[]>`select count(*) n from ${raw(table)} where ${where}`,
    ]);
    return { rows, total: Number(count!.n) };
  }

  /** Items there is something of, with their warehouse. */
  async inStock(reserved = false) {
    const rows = await context().db.inventory_items.findMany({ where: { AND: [this.stock.ownItems()], quantity: { gt: 0 } }, orderBy: [{ name: 'asc' }, { id: 'asc' }], select: { id: true, name: true, category: true, quantity: true, ...(reserved && { reserved_quantity: true }), warehouse_id: true } });
    const warehouse = await this.named('warehouses', rows.map((row) => row.warehouse_id));
    return rows.map((row) => ({ ...row, warehouse: warehouse(row.warehouse_id) }));
  }

  /** A project is optional, but a chosen one is this client's and open to the user. */
  async projectOfClient(clientId: bigint, id: bigint | null): Promise<bigint | null> {
    if (!id) return null;
    if (!(await this.stock.projects(sql`projects.client_id = ${clientId} and projects.id = ${id}`)).length) throw new ValidationError({ project_id: ['المشروع لا يخص هذا العميل'] });
    return id;
  }

  own = (table: string) => this.scope.own(table);
  clients = () => this.scope.base();
  now = () => this.scope.now();
  tenant = () => currentUser().tenantId;
}
