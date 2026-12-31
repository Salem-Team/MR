import { Injectable } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import { context, currentUser, web } from '../../common/context';
import { Exports } from '../../common/exports.service';
import { Rule, validForm } from '../../common/fields';
import { Imports, keyIn, words, wrong } from '../../common/imports.service';
import { harmless } from '../../common/sheets';
import { all, Sql } from '../clients/client-scope';
import { Lookups } from './lookups';
import { Item, StockService } from './stock.service';

const { sql, join } = Prisma;
export const YES_NO: Record<string, string> = { 1: 'نعم', 0: 'لا' };
/** The filled cells of a row, by the names of its columns. */
export type Row = Record<string, string>;
/** The rules of the fields that were filled in: an empty cell clears nothing. */
export const only = (rules: Record<string, Rule>, data: Record<string, unknown>) => Object.fromEntries(Object.entries(rules).filter(([name]) => name in data));
/** The rows picked on the screen, or all of them. */
export function ids(): Sql {
  const { ids: picked } = web().req.query;
  if (typeof picked !== 'string' || !picked.trim()) return sql`true`;
  return sql`id in (${join(picked.split(',').map((one) => BigInt(/^\s*(\d{1,18})/.exec(one)?.[1] ?? 0)))})`;
}

/** The Excel files of the stock. What is taken out can be changed and brought back: App\Http\Controllers\Inventory\SheetController. */
@Injectable()
export class StockSheets {
  constructor(private readonly file: Imports, private readonly exports: Exports, private readonly lookups: Lookups, private readonly stock: StockService) {}

  export(name: string, title: string, columns: string[], rows: unknown[][]) {
    return this.exports.sheets(name, [{ title, columns, rows: rows.map((row) => row.slice(0, columns.length).map((value) => (typeof value === 'string' ? harmless(value) : value))) }]);
  }
  /** `needed`: the titles the file must begin with. */
  import(columns: Record<string, string>, row: (data: Row) => Promise<unknown>, needed = Object.values(columns)) {
    const names = Object.keys(columns);
    // The mark that keeps a cell from running as a formula was put there by the export.
    return this.file.rows(names.length, (cells) => row(Object.fromEntries(names.flatMap((name, i) => (cells[i] === null ? [] : [[name, words(cells[i]).replace(/^'(?=\s*[=+\-@])/u, '')]])))), needed);
  }
  asForm = <T>(data: Row, work: () => Promise<T>) => this.file.asForm(data, work);
  form = (data: Row, rules: Record<string, Rule>) => this.file.asForm(data, () => validForm(rules));
  /** The keys behind Arabic labels. Any other word is left for the form to refuse. */
  keys = (data: Row, labels: Record<string, Record<string, string>>): Row => ({ ...data, ...Object.fromEntries(Object.entries(labels).filter(([name]) => name in data).map(([name, list]) => [name, String(keyIn(list, data[name]))])) });

  mayEdit(permission: string) { if (!currentUser().can(permission)) wrong('الصف يحدّث سجلاً موجوداً ولا تملك صلاحية التعديل'); }
  unique<T>(found: T[], many: string): T | undefined { if (found.length > 1) wrong(many); return found[0]; }
  one<T>(found: T[], missing: string, many: string): T { return this.unique(found, many) ?? wrong(missing); }

  /** By its code, the one shown for an item without any included, or else by its name, in that warehouse if one is given. */
  async items(code?: string, name?: string, warehouse?: bigint): Promise<Item[]> {
    const find = (where: Prisma.inventory_itemsWhereInput) => context().db.inventory_items.findMany({ where: { AND: [this.stock.ownItems(), where] }, orderBy: { id: 'asc' } });
    if (code !== undefined) {
      const found = await find({ asset_tag: code });
      if (found.length) return found;
      const shown = /^IT-(\d{1,18})$/i.exec(code)?.[1];
      const item = shown ? await find({ id: BigInt(shown) }) : [];
      if (item.length) return item;
    }
    return name === undefined ? [] : find({ name, ...(warehouse !== undefined && { warehouse_id: warehouse }) });
  }
  async warehouse(key: string) {
    const find = (where: Prisma.warehousesWhereInput) => context().db.warehouses.findMany({ where: { ...this.stock.own(), deleted_at: null, ...where }, select: { id: true, is_active: true } });
    const found = await find({ code: key });
    return this.one(found.length ? found : await find({ name: key }), 'المخزن غير موجود', 'أكثر من مخزن بنفس الاسم، استخدم الكود');
  }
  active<T extends { is_active: boolean }>(warehouse: T): T { if (!warehouse.is_active) wrong('المخزن غير نشط'); return warehouse; }
  async client(key: string): Promise<bigint> {
    const find = async (where: Sql) => context().db.$queryRaw<{ id: bigint }[]>`select id from clients where ${all(await this.lookups.clients(), where)}`;
    const found = await find(sql`clients.name = ${key}`);
    return this.one(found.length || !/^\d{1,18}$/.test(key) ? found : await find(sql`clients.id = ${BigInt(key)}`), 'العميل/المشروع غير موجود', 'اسم العميل مكرر، استخدم رقم العميل').id;
  }
}
