import { Controller, Get, Res } from '@nestjs/common';
import { client_material_returns, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { writeCsv } from '../../common/sheets';
import { labelOf } from '../../common/validation';
import { parseDay } from '../../common/fields';
import { float, round, sum } from '../../common/numbers';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { all, at, Sql } from '../clients/client-scope';
import { asked, askedId, askedNumber, contains, DAY, day, flagged, Lookups, minutes, MOVEMENT_TYPES, onDays, RETURN_TYPES, WAREHOUSE_TYPES } from './lookups';
import { FREE, lowStockLimit, RETURN, REVERSED, StockService, SUPPLY_ORDER } from './stock.service';

const { sql, raw } = Prisma;
const REPORTS: Record<string, string> = {
  balances: 'أرصدة المخزون', movement: 'حركة صنف', shortage: 'النواقص', supply: 'أوامر التوريد', consumption: 'استهلاك المشاريع', assets: 'الأصول والعهد', returns: 'المرتجعات', projects: 'حركة المشاريع', review: 'مراجعة الكميات',
};
const ORDER_STATUSES: Record<string, string> = { requested: 'مطلوب', ordered: 'تم الطلب', received: 'تم الاستلام', cancelled: 'ملغي' };
const ASSET_STATUSES = { available: 'متاح', assigned: 'مسلّم', maintenance: 'صيانة', out_of_order: 'خارج الخدمة', broken: 'تالف', retired: 'مُخرج' };
const KINDS: Record<string, string> = { [SUPPLY_ORDER]: 'استلام توريد', [RETURN]: 'مرتجع', [REVERSED]: 'عكس حركة' };
const FILTERS = ['warehouse_id', 'search', 'low_only', 'item_id', 'from', 'to', 'status', 'supplier_id', 'assigned_to', 'project_id', 'by_project'];
const MONTHS = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];

type Row = Record<string, unknown>;
/** A report as one query, how its rows are ordered, its columns, and what a page of rows looks like. */
interface Report { query: Sql; order: Sql; columns: Record<string, string>; rows: (page: Row[]) => Row[] | Promise<Row[]> }
const startOf = (time: Date) => new Date(dayText(time));
const endOf = (time: Date) => new Date(startOf(time).getTime() + DAY - 1);
const monthOf = (time: Date, more = 0) => new Date(Date.UTC(time.getUTCFullYear(), time.getUTCMonth() + more, 1));
const id = (value: unknown) => value as bigint | null;

/** The stock's first page and its reports. Exports stay in Laravel. */
@Controller('inventory')
@Screen('signed-in')
export class InventoryReportsController {
  constructor(private readonly web: WebService, private readonly stock: StockService, private readonly lookups: Lookups) {}

  private own = (table: string) => this.lookups.own(table);
  private count = async (table: string, where: Sql) => Number((await context().db.$queryRaw<{ n: bigint }[]>`select count(*) n from ${raw(table)} where ${where}`)[0]!.n);
  private live = (table: string) => all(this.own(table), sql`${raw(table)}.deleted_at is null`);

  // The first page

  @Get() @RequirePermission('warehouses.main.view')
  async dashboard(@Res() _res: Response) {
    const { db } = context();
    const [warehouse, client] = [askedNumber('warehouse_id'), askedNumber('client_id')];
    const today = startOf(this.stock.now());
    const from = startOf(parseDay(asked('from')) ?? new Date(today.getTime() - 6 * DAY));
    const to = endOf(parseDay(asked('to')) ?? today);
    const during = (column: string) => sql`${raw(column)} between ${at(from)} and ${at(to)}`;
    const limit = await lowStockLimit();
    const items = all(this.stock.itemsSql(), ...(warehouse ? [sql`warehouse_id = ${warehouse}`] : []));
    const orders = all(this.own('supply_orders'), sql`status in ('requested', 'ordered')`, ...(client ? [sql`client_id = ${client}`] : []));
    const returns = all(this.own('client_material_returns'), during('created_at'), ...(warehouse ? [sql`warehouse_id = ${warehouse}`] : []), ...(client ? [sql`client_id = ${client}`] : []));
    const lacking = all(this.own('client_materials'), sql`availability <> 'available'`, sql`exists (select 1 from client_assignments a where a.client_id = client_materials.client_id and a.stage = 'materials' and a.completed_at is null and ${this.own('a')})`, ...(client ? [sql`client_id = ${client}`] : []));

    const kpis = async () => {
      const [[stock], [back], openOrders, newOrders, warehouses, moved] = await Promise.all([
        db.$queryRaw<{ items: bigint; fresh: bigint; low: bigint; value: Prisma.Decimal }[]>`select count(*) as items, count(*) filter (where ${during('created_at')}) as fresh, count(*) filter (where ${FREE} <= ${limit}::int) as low, coalesce(sum(purchase_price * quantity), 0) as value from inventory_items where ${items}`,
        db.$queryRaw<{ rows: bigint; units: bigint | null }[]>`select count(*) as rows, sum(quantity) filter (where type = 'returned') as units from client_material_returns where ${returns}`,
        this.count('supply_orders', orders), this.count('supply_orders', all(orders, during('created_at'))), this.count('warehouses', this.live('warehouses')), this.count('stock_movements', all(this.own('stock_movements'), ...onDays('movement_date', dayText(today), dayText(today)))),
      ]);
      return {
        returns: back!.rows, returned_qty: Number(back!.units ?? 0), items: stock!.items, new_items: stock!.fresh, low_stock: stock!.low, warehouses, open_supply_orders: openOrders, new_supply_orders: newOrders, movements_today: moved, ...(!currentUser().isMoneyBlind && { stock_value: Number(stock!.value) }),
      };
    };
    return this.web.page('Inventory/Dashboard', {
      kpis, filters: { warehouse_id: warehouse, client_id: client, from: dayText(from), to: dayText(to) }, warehouseOptions: () => this.lookups.list('warehouses'), clientOptions: () => this.lookups.list('clients', sql`true`, 500), lowStockEnabled: limit !== null,
      recentMovements: async () => {
        const here = warehouse ? [sql`stock_movements.warehouse_id = ${warehouse} or from_warehouse_id = ${warehouse} or to_warehouse_id = ${warehouse}`] : [];
        const rows = await db.$queryRaw<Row[]>`select stock_movements.*, i.name as item, i.unit as item_unit from stock_movements left join inventory_items i on i.id = item_id where ${all(this.own('stock_movements'), during('movement_date'), ...here, ...(client ? [sql`client_id = ${client}`] : []))} order by movement_date desc, stock_movements.id desc limit 8`;
        const names = await this.names(rows, 'warehouse', 'client', 'user');
        return rows.map((row) => ({ id: row.id, number: row.number, type: row.type, quantity: row.quantity, item: row.item, unit: row.item_unit, ...names(row), date: day(row.movement_date as Date) }));
      },
      recentReturns: async () => {
        const rows = await db.$queryRaw<(client_material_returns & Row)[]>`select * from client_material_returns where ${returns} order by id desc limit 8`;
        const names = await this.names(rows, 'client', 'warehouse', 'user');
        return rows.map((row) => ({ id: row.id, date: day(row.created_at), name: row.name, unit: row.unit, quantity: row.quantity, type: RETURN_TYPES[row.type] ?? row.type, ...names(row) }));
      },
      techRequests: async () => {
        const rows = await db.$queryRaw<Row[]>`select * from client_materials where ${lacking} order by client_id, id limit 8`;
        const names = await this.names(rows, 'client');
        return rows.map((m) => ({ id: m.id, ...names(m), name: m.name, unit: m.unit, quantity: float(m.quantity), available_qty: float(m.available_qty), shortage: Math.max(0, round(float(m.quantity) - float(m.available_qty))), availability: m.availability }));
      },
      techRequestsCount: () => this.count('client_materials', lacking), supply: async () => ({ suppliers: await this.count('suppliers', this.live('suppliers')), open_orders: await this.count('supply_orders', orders) }),
      stockByWarehouse: () => db.$queryRaw`select warehouses.id, warehouses.name, type, is_active, count(i.id) as items_count, coalesce(sum(i.quantity), 0) as quantity from warehouses left join inventory_items i on i.warehouse_id = warehouses.id and i.deleted_at is null where ${this.live('warehouses')} group by warehouses.id order by warehouses.name, warehouses.id`,
      warehouseTypes: WAREHOUSE_TYPES,
    });
  }

  /** The names behind the ids of these rows, by what they are. */
  private async names(rows: Row[], ...what: ('warehouse' | 'client' | 'user' | 'project' | 'supplier')[]) {
    const found = await Promise.all(what.map((one) => this.lookups.named(`${one}s`, rows.map((row) => id(row[`${one}_id`])))));
    return (row: Row) => Object.fromEntries(what.map((one, i) => [one, found[i]!(id(row[`${one}_id`]))?.name ?? null]));
  }

  // Reports

  /** The days asked for, when they are days. */
  private checkDays() {
    const errors = Object.fromEntries(['from', 'to'].filter((name) => asked(name) && !(/^\d{4}-\d{2}-\d{2}$/.test(asked(name)) && parseDay(asked(name)))).map((name) => [name, [`صيغة ${labelOf(name)} غير صحيحة.`]]));
    if (Object.keys(errors).length) throw new ValidationError(errors);
  }
  private named = () => (Object.hasOwn(REPORTS, asked('report')) ? asked('report') : 'balances');
  // shortcut: the longest file; rows past it are left out, as in Laravel. Send it in parts when a company has more.
  @Get('reports/export') @RequirePermission('warehouses.reports.export')
  async export(@Res() _res: Response) {
    this.checkDays();
    const report = this.named();
    const { query, order, columns, rows } = await this.build(report);
    const found = await rows(await context().db.$queryRaw<Row[]>`select * from (${query}) report order by ${order} limit 10000`);
    return this.web.download(`inventory-${report}-${dayText(this.stock.now()).replaceAll('-', '')}.csv`, 'text/csv; charset=UTF-8', Buffer.from(writeCsv(Object.values(columns), found.map((row) => Object.keys(columns).map((key) => row[key])))));
  }
  @Get('reports') @RequirePermission('warehouses.reports.view')
  async reports(@Res() _res: Response) {
    const { req } = web();
    this.checkDays();
    const canSeePrice = !currentUser().isMoneyBlind;
    if (!('report' in req.query)) {
      const options = Object.fromEntries(['warehouses', 'items', 'suppliers', 'employees', 'supplyStatuses', 'assetStatuses', 'returnTypes', 'projects'].map((name) => [name, []]));
      return this.web.page('Inventory/Reports/Index', {
        mode: 'hub', report: null, reports: REPORTS, columns: [], rows: { data: [], total: 0, current_page: 1, per_page: 20 }, filters: filtersOf(req, ['from', 'to']), options, canSeePrice, stats: () => this.stats(), dash: () => this.dash(),
      });
    }
    const report = this.named();
    const built = await this.build(report);
    return this.web.page('Inventory/Reports/Index', {
      mode: 'report', report, reports: REPORTS, columns: Object.entries(built.columns).map(([key, title]) => ({ title, key, sortable: false })), filters: filtersOf(req, FILTERS), canSeePrice,
      rows: async () => {
        const perPage = perPageOf(req, 20);
        const { db } = context();
        const [page, [total]] = await Promise.all([
          db.$queryRaw<Row[]>`select * from (${built.query}) report order by ${built.order} limit ${perPage} offset ${(pageOf(req) - 1) * perPage}`, db.$queryRaw<{ n: bigint }[]>`select count(*) n from (${built.query}) report`,
        ]);
        return paginate(req, await built.rows(page), Number(total!.n), perPage);
      },
      options: async () => ({
        warehouses: await this.lookups.list('warehouses'), items: report === 'movement' ? await context().db.$queryRaw`select id, name from inventory_items where ${this.stock.itemsSql()} order by name, id limit 500` : [],
        suppliers: report === 'supply' ? await this.lookups.list('suppliers') : [], employees: report === 'assets' ? await this.lookups.list('users') : [], supplyStatuses: ORDER_STATUSES, assetStatuses: ASSET_STATUSES, returnTypes: RETURN_TYPES,
        projects: ['projects', 'review'].includes(report) ? (await this.stock.projects()).map(({ id: key, name }) => ({ id: key, name })) : [],
      }),
    });
  }

  private build = async (report: string): Promise<Report> => {
    switch (report) {
      case 'movement': return this.movement();
      case 'supply': return this.supply();
      case 'consumption': return this.consumption();
      case 'assets': return this.assets();
      case 'returns': return this.returns();
      case 'projects': return this.projects();
      case 'review': return this.review();
      default: return this.balances(report === 'shortage', await lowStockLimit());
    }
  };
  private during = (column: string) => onDays(column, asked('from'), asked('to'));
  private only = (name: string, column = name) => (asked(name) ? [sql`${raw(column)} = ${askedId(name)}`] : []);

  private balances(shortage: boolean, limit: number | null): Report {
    const priced = !currentUser().isMoneyBlind && !shortage;
    const where = [this.stock.itemsSql(), ...this.only('warehouse_id')];
    if (asked('search')) where.push(contains(asked('search'), 'name', 'category'));
    if (shortage || flagged(asked('low_only'))) where.push(sql`${FREE} <= ${Math.max(limit ?? 0, 0)}`);
    return {
      query: sql`select * from inventory_items where ${all(...where)}`, order: sql`name, id`,
      columns: { name: 'الصنف', warehouse: 'المخزن', quantity: 'الكمية', reserved: 'المحجوز', available: 'المتاح', unit: 'الوحدة', min_level: 'الحد الأدنى', ...(shortage && { needed: 'المطلوب توفيره' }), ...(priced && { value: 'القيمة' }) },
      rows: async (page) => {
        const names = await this.names(page, 'warehouse');
        return page.map((row) => {
          const available = Number(row.quantity) - Number(row.reserved_quantity);
          return { id: row.id, name: row.name, ...names(row), quantity: row.quantity, reserved: row.reserved_quantity, available, unit: row.unit, min_level: limit, ...(shortage && { needed: Math.max((limit ?? 0) - available, 0) }), ...(priced && { value: round(float(row.purchase_price) * Number(row.quantity)) }) };
        });
      },
    };
  }

  private movement(): Report {
    return {
      query: sql`select * from stock_movements where ${all(this.own('stock_movements'), sql`item_id = ${askedId('item_id') ?? 0n}`, this.ofOwnItems(), ...this.during('movement_date'))}`, order: sql`movement_date desc, id desc`,
      columns: { number: 'الرقم', date: 'التاريخ', type: 'النوع', quantity: 'الكمية', warehouse: 'المخزن', client: 'العميل', notes: 'ملاحظة', balance: 'الرصيد بعد' },
      rows: async (page) => {
        const names = await this.names(page, 'warehouse', 'client');
        return page.map((row) => ({ id: row.id, number: row.number, date: minutes(row.movement_date as Date), type: MOVEMENT_TYPES[row.type as string] ?? row.type, quantity: row.quantity, ...names(row), notes: row.notes, balance: row.new_quantity }));
      },
    };
  }
  private ofOwnItems = () => sql`exists (select 1 from inventory_items where inventory_items.id = stock_movements.item_id and ${this.stock.itemsSql()})`;

  private supply(): Report {
    const where = [this.own('supply_orders'), ...(asked('status') ? [sql`status = ${asked('status')}`] : []), ...this.only('supplier_id'), ...this.during('requested_at')];
    return {
      query: sql`select *, (select count(*) from client_materials m where m.supply_order_id = supply_orders.id and ${this.own('m')}) as items_count from supply_orders where ${all(...where)}`, order: sql`requested_at desc, id desc`,
      columns: { number: 'الرقم', status: 'الحالة', client: 'العميل', supplier: 'المورد', requested_at: 'تاريخ الطلب', received_at: 'تاريخ الاستلام', items_count: 'عدد البنود' },
      rows: async (page) => {
        const names = await this.names(page, 'client', 'supplier');
        return page.map((row) => ({ id: row.id, number: row.number, status: ORDER_STATUSES[row.status as string] ?? row.status, ...names(row), requested_at: day(row.requested_at as Date), received_at: day(row.received_at as Date | null), items_count: row.items_count }));
      },
    };
  }

  /** A movement that was reversed, and the one that reversed it, cancel out. */
  private lasting = () => all(this.own('stock_movements'), sql`reference_type is null or reference_type <> ${REVERSED}`, sql`not exists (select 1 from stock_movements r where r.reference_type = ${REVERSED} and r.reference_id = stock_movements.id)`);

  private consumption(): Report {
    return {
      query: sql`select client_id, item_id, sum(abs(quantity)) as total_qty, count(*) as moves from stock_movements where ${all(this.lasting(), sql`type = 'out'`, ...this.during('movement_date'), ...this.only('warehouse_id'))} group by client_id, item_id`, order: sql`client_id, item_id`,
      columns: { client: 'المشروع/العميل', item: 'الصنف', total_qty: 'الكمية المصروفة', moves: 'عدد الحركات' },
      rows: async (page) => {
        const [client, item] = await Promise.all([this.lookups.named('clients', page.map((row) => id(row.client_id))), this.lookups.named('inventory_items', page.map((row) => id(row.item_id)))]);
        return page.map((row) => ({ client: client(id(row.client_id))?.name ?? 'بدون عميل', item: item(id(row.item_id))?.name ?? '-', total_qty: row.total_qty, moves: row.moves }));
      },
    };
  }

  private returns(): Report {
    const where = [this.own('client_material_returns'), ...(Object.hasOwn(RETURN_TYPES, asked('status')) ? [sql`type = ${asked('status')}`] : []), ...this.only('warehouse_id'), ...this.during('created_at')];
    return {
      query: sql`select * from client_material_returns where ${all(...where)}`, order: sql`id desc`,
      columns: { date: 'التاريخ', client: 'العميل', item: 'الخامة', quantity: 'الكمية', unit: 'الوحدة', type: 'النوع', warehouse: 'المخزن', user: 'المستخدم', note: 'ملاحظة' },
      rows: async (page) => {
        const names = await this.names(page, 'client', 'warehouse', 'user');
        return page.map((row) => ({ id: row.id, date: day(row.created_at as Date), item: row.name, quantity: row.quantity, unit: row.unit, type: RETURN_TYPES[row.type as string] ?? row.type, ...names(row), note: row.note }));
      },
    };
  }

  /** What each project received, used and gave back. */
  private projects(): Report {
    const where = [this.own('stock_movements'), this.onOpenProjects(), ...this.only('project_id'), ...this.during('movement_date')];
    return {
      query: sql`select stock_movements.*, i.name as item from stock_movements left join inventory_items i on i.id = item_id where ${all(...where)}`, order: sql`movement_date desc, id desc`,
      columns: { number: 'الرقم', date: 'التاريخ', project: 'المشروع', type: 'العملية', item: 'الصنف', quantity: 'الكمية', warehouse: 'المخزن', notes: 'ملاحظة' },
      rows: async (page) => {
        const names = await this.names(page, 'project', 'warehouse');
        return page.map((row) => ({ id: row.id, number: row.number, date: minutes(row.movement_date as Date), type: KINDS[row.reference_type as string] ?? MOVEMENT_TYPES[row.type as string] ?? row.type, item: row.item, quantity: Math.abs(Number(row.quantity)), ...names(row), notes: row.notes }));
      },
    };
  }
  private onOpenProjects = () => sql`exists (select 1 from projects where projects.id = stock_movements.project_id and ${this.stock.accessibleProjects()})`;

  /** Quantities of each item over all warehouses, or of each item on each project. Transfers do not count. */
  private review(): Report {
    const byProject = flagged(asked('by_project')) || Boolean(asked('project_id'));
    const moved = all(this.lasting(), sql`type <> 'transfer'`, ...this.during('movement_date'), ...(byProject ? [this.onOpenProjects(), ...this.only('project_id')] : []));
    const project = byProject ? sql`, project_id` : Prisma.empty;
    const search = asked('search') ? [contains(asked('search'), 'name', 'category')] : [];
    const total = (column: string) => sql`coalesce(sum(m.${raw(column)}), 0) as ${raw(column)}`;
    return {
      query: sql`with m as (select item_id${project}, sum(case when coalesce(reference_type, '') <> ${RETURN} and quantity > 0 then quantity else 0 end) as received, sum(case when coalesce(reference_type, '') <> ${RETURN} and quantity < 0 then -quantity else 0 end) as issued,
          sum(case when reference_type = ${RETURN} then quantity else 0 end) as returned from stock_movements where ${moved} group by item_id${project})
        select min(inventory_items.id) as id, name, category, unit, ${total('received')}, ${total('issued')}, ${total('returned')}, sum(case when inventory_items.deleted_at is null then quantity else 0 end) as balance${project}
        from inventory_items ${byProject ? sql`join` : sql`left join`} m on m.item_id = inventory_items.id where ${all(this.stock.itemsSql(true), ...search)} group by name, category, unit${project}
        ${byProject ? Prisma.empty : sql`having min(case when inventory_items.deleted_at is null then 0 else 1 end) = 0 or count(m.item_id) > 0`}`,
      order: byProject ? sql`project_id, name, id` : sql`name, id`,
      columns: byProject
        ? { project: 'المشروع', name: 'الصنف', unit: 'الوحدة', received: 'المستلم للمشروع', issued: 'المنصرف للمشروع', returned: 'المرتجع من المشروع', remaining: 'المتبقي من المستلم (السالب = صرف من المخزون العام)' }
        : { name: 'الصنف', unit: 'الوحدة', received: 'الوارد', issued: 'المنصرف', returned: 'المرتجع', balance: 'الرصيد الحالي' },
      rows: async (page) => {
        const named = await this.lookups.named('projects', page.map((row) => id(row.project_id)), true);
        return page.map((row) => {
          const [received, issued, returned] = [row.received, row.issued, row.returned].map(Number) as [number, number, number];
          return { id: `${id(row.project_id) ?? ''}-${row.id as bigint}`, project: named(id(row.project_id))?.name ?? null, name: row.name, unit: row.unit, received, issued, returned, balance: Number(row.balance), remaining: received - (issued - returned) };
        });
      },
    };
  }

  private ownAssets(): Sql {
    const user = currentUser();
    const mine = !user.isAdmin && ['employee', 'branch_manager'].includes(user.role) ? [sql`assets.assigned_to = ${user.id}`] : [];
    return all(sql`assets.deleted_at is null`, sql`exists (select 1 from inventory_items where inventory_items.id = assets.inventory_item_id and ${this.stock.itemsSql()})`, ...mine);
  }
  private assets(): Report {
    const where = [this.ownAssets(), ...(asked('status') ? [sql`assets.status = ${asked('status')}`] : []), ...this.only('assigned_to'), ...this.during('assigned_at'), ...(asked('search') ? [contains(asked('search'), 'asset_tag', 'serial_number')] : [])];
    return {
      query: sql`select * from assets where ${all(...where)}`, order: sql`id desc`,
      columns: { asset_tag: 'الكود', item: 'الصنف', serial_number: 'الرقم التسلسلي', status: 'الحالة', employee: 'الموظف', assigned_at: 'تاريخ التسليم', location: 'الموقع' },
      rows: async (page) => {
        const [item, user] = await Promise.all([this.lookups.named('inventory_items', page.map((row) => id(row.inventory_item_id))), this.lookups.named('users', page.map((row) => id(row.assigned_to)))]);
        return page.map((row) => ({ id: row.id, asset_tag: row.asset_tag, item: item(id(row.inventory_item_id))?.name ?? null, serial_number: row.serial_number, status: row.status, employee: user(id(row.assigned_to))?.name ?? null, assigned_at: day(row.assigned_at as Date | null), location: row.location }));
      },
    };
  }

  // The reports' first page

  /** The chosen days, else the last thirty. */
  private period(): [Date, Date] {
    const chosen = { from: parseDay(asked('from')), to: parseDay(asked('to')) };
    const to = chosen.to ? endOf(chosen.to) : this.stock.now();
    return [startOf(chosen.from ?? new Date(to.getTime() - 30 * DAY)), to];
  }
  private moves = (...where: Sql[]) => all(this.own('stock_movements'), this.ofOwnItems(), ...where);

  private async stats() {
    const { db } = context();
    const [since, until] = this.period();
    const limit = Math.max((await lowStockLimit()) ?? 0, 0);
    const [[items], [moves], [orders], [assets], suppliers] = await Promise.all([
      db.$queryRaw<{ n: bigint; units: bigint | null; value: Prisma.Decimal | null; low: bigint }[]>`select count(*) n, sum(quantity) as units, sum(purchase_price * quantity) as value, count(*) filter (where ${FREE} <= ${limit}) as low from inventory_items where ${this.stock.itemsSql()}`,
      db.$queryRaw<{ n: bigint; received: bigint | null; issued: bigint | null }[]>`select count(*) n, sum(abs(quantity)) filter (where type = 'in') as received, sum(abs(quantity)) filter (where type = 'out') as issued from stock_movements where ${this.moves(sql`movement_date between ${at(since)} and ${at(until)}`)}`,
      db.$queryRaw<{ n: bigint; open: bigint }[]>`select count(*) n, count(*) filter (where status in ('requested', 'ordered')) as open from supply_orders where ${this.own('supply_orders')}`,
      db.$queryRaw<{ n: bigint; assigned: bigint }[]>`select count(*) n, count(*) filter (where status = 'assigned') as assigned from assets where ${this.ownAssets()}`, this.count('suppliers', this.live('suppliers')),
    ]);
    return {
      items: items!.n, units: Number(items!.units ?? 0), value: currentUser().isMoneyBlind ? null : round(float(items!.value)), low: items!.low, moves_30d: moves!.n, in_30d: Number(moves!.received ?? 0), out_30d: Number(moves!.issued ?? 0),
      supply_open: orders!.open, supply_total: orders!.n, assets: assets!.n, assets_assigned: assets!.assigned, suppliers,
    };
  }

  private async dash() {
    const { db } = context();
    const [since, until] = this.period();
    // Whoever sees no amounts gets the same picture in quantities.
    const price = currentUser().isMoneyBlind ? sql`1` : sql`coalesce(purchase_price, 0)`;
    const groups = (await db.$queryRaw<{ name: string; v: Prisma.Decimal }[]>`select coalesce(nullif(category, ''), 'أخرى') as name, sum(${price} * quantity) as v from inventory_items where ${this.stock.itemsSql()} group by 1 order by v desc, name`).map((row) => ({ name: row.name, value: Number(row.v) }));
    const total = round(sum(groups.map((row) => row.value)));
    const top = groups.slice(0, 4);
    const rest = round(total - sum(top.map((row) => row.value)));
    if (rest > 0) top.push({ name: 'أخرى', value: rest });

    // The value at the end of a month is today's, less what moved after it.
    const last = monthOf(until);
    const changes = await db.$queryRaw<{ month: string; v: Prisma.Decimal }[]>`select to_char(movement_date, 'YYYY-MM') as month, sum((new_quantity - previous_quantity) * ${price}) as v from stock_movements join inventory_items on inventory_items.id = stock_movements.item_id
      where ${this.moves(sql`movement_date >= ${at(monthOf(last, -5))}`)} group by 1`;
    let running = total;
    const months = [];
    for (let month = monthOf(this.stock.now()); month >= monthOf(last, -5); month = monthOf(month, -1)) {
      if (month <= last) months.unshift({ label: MONTHS[month.getUTCMonth()], value: round(Math.max(running, 0), 0), from: dayText(month), to: dayText(new Date(monthOf(month, 1).getTime() - DAY)) });
      running -= Number(changes.find((row) => row.month === dayText(month).slice(0, 7))?.v ?? 0);
    }

    const during = (from: Date, to: Date, before = false) => this.moves(sql`movement_date >= ${at(from)}`, before ? sql`movement_date < ${at(to)}` : sql`movement_date <= ${at(to)}`);
    const latest = await db.$queryRaw<Row[]>`select stock_movements.*, i.name as item from stock_movements left join inventory_items i on i.id = item_id where ${asked('from') || asked('to') ? during(since, until) : this.moves()} order by movement_date desc, stock_movements.id desc limit 5`;
    const names = await this.names(latest, 'warehouse', 'client', 'user');
    const length = Math.floor((until.getTime() - since.getTime()) / 1000) * 1000;
    const [now, before] = await Promise.all([this.count('stock_movements', during(since, until)), this.count('stock_movements', during(new Date(since.getTime() - length), since, true))]);
    return {
      warehouses: await this.count('warehouses', this.live('warehouses')), categories: top.map((row) => ({ ...row, pct: total > 0 ? round((row.value / total) * 100, 0) : 0 })), months,
      most_moved: await db.$queryRaw`select i.id, i.name, i.image, count(*) as count from stock_movements join inventory_items i on i.id = item_id where ${during(since, until)} group by i.id order by count(*) desc, i.id limit 4`,
      latest: latest.map((row) => {
        const { client: project, ...others } = names(row);
        return { id: row.id, item_id: row.item_id, date: minutes(row.movement_date as Date)!.replaceAll('-', '/'), type: row.type, type_label: MOVEMENT_TYPES[row.type as string] ?? row.type, item: row.item, qty: Math.abs(Number(row.quantity)), ...others, project };
      }),
      moves_trend: before > 0 ? round(((now - before) / before) * 100, 0) : null,
    };
  }
}
