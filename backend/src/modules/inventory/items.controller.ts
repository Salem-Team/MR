import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { amount, Check, distinct, eachOf, every, flag, formBody, integer, list, nullable, oneOf, required, Rule, say, sometimes, string, text, validForm } from '../../common/fields';
import { sum } from '../../common/numbers';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { PublicFiles } from '../../common/public-files';
import { image, kinds, maxKilobytes, namedByKind, Upload } from '../../common/uploads';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { all, Sql } from '../clients/client-scope';
import { fileUrl } from '../clients/documents';
import { ClientRecords, Work } from '../clients/records.service';
import { StockPostings } from '../finance/stock-postings.service';
import { asked, contains, flagged, Lookups, onField, whole } from './lookups';
import { only, StockSheets } from './stock-sheets.service';
import { FREE, freeOf, Item, lowStockLimit, StockService } from './stock.service';

const { sql, raw } = Prisma;
const VIEW = ['warehouses.main.view', 'warehouses.items.view'];
const UNITS = ['قطعة', 'وحدة', 'سيارة', 'جهاز', 'طقم', 'متر', 'متر مربع', 'متر مكعب', 'كجم', 'طن', 'لتر', 'شيكارة', 'كرتونة'];
const CATEGORIES = ['خامات بناء', 'كهرباء', 'سباكة', 'دهانات', 'سيراميك', 'عدد وأدوات', 'أثاث'];
export const ASSET_GROUPS: Record<string, { label: string; subtypes: string[] }> = {
  vehicles: { label: 'سيارات', subtypes: ['ملاكي', 'نقل', 'ربع نقل', 'ميكروباص', 'موتوسيكل'] },
  site_equipment: { label: 'معدات موقع', subtypes: ['خلاطة', 'مولد', 'ضاغط هوا', 'هزاز خرسانة'] },
  power_tools: { label: 'عدد كهربائية', subtypes: ['شنيور', 'هيلتي', 'صاروخ', 'منشار'] },
  painting: { label: 'معدات دهان', subtypes: ['ماكينة رش', 'صنفرة'] },
  wiring: { label: 'معدات سلك وكهرباء', subtypes: ['أجهزة قياس', 'سحب سلك', 'ماكينة لحام'] },
  office: { label: 'أجهزة مكتب', subtypes: ['لابتوب', 'شاشة', 'طابعة', 'موبايل'] },
};
const FIELDS = ['name', 'category', 'description', 'brand', 'model', 'purchase_price', 'depreciation_rate', 'unit', 'is_asset', 'asset_group'] as const;
const money = (value: Prisma.Decimal | null) => value && value.toFixed(2);

/** The columns of the item sheet. The price is last, and is not there for those who may not see money. */
const SHEET = {
  code: 'الكود', name: 'الصنف', category: 'الفئة', unit: 'الوحدة', warehouse: 'المخزن', quantity: 'الكمية', brand: 'الماركة', model: 'الموديل', description: 'الوصف', depreciation_rate: 'نسبة الإهلاك', purchase_price: 'سعر الشراء',
};

/** Items of the stock, a row for each warehouse that has one. */
@Controller('inventory/items')
@Screen('signed-in')
@RequirePermission(...VIEW)
export class ItemsController {
  constructor(private readonly web: WebService, private readonly stock: StockService, private readonly records: ClientRecords, private readonly postings: StockPostings, private readonly lookups: Lookups, private readonly sheets: StockSheets, private readonly files: PublicFiles) {}

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const user = currentUser();
    if (req.query.tab === 'assets' && user.can('assets.main.view')) {
      const kept = Object.entries({ search: 'asset_search', status: 'asset_status', group: 'asset_group', category: 'asset_category' }).filter(([, name]) => asked(name)).map(([key, name]) => [key, asked(name)] as [string, string]);
      return this.web.redirect(`/assets${kept.length ? `?${new URLSearchParams(kept).toString()}` : ''}`);
    }
    return this.web.page('Inventory/Index', {
      inventoryItems: () => this.list(), inventoryStats: () => this.stats(),
      categories: () => context().db.$queryRaw<{ name: string; count: bigint }[]>`select category as name, count(*) as count from inventory_items where ${this.stock.itemsSql()} and category <> '' group by category order by count(*) desc, category`,
      filters: filtersOf(req, ['search', 'category', 'sort_by', 'sort_direction', 'stock_status', 'per_page']),
    });
  }

  private async list() {
    const { req } = web();
    const limit = await lowStockLimit();
    const where = [this.stock.itemsSql()];
    if (asked('search')) where.push(contains(asked('search'), 'name', 'category', 'brand', 'model', 'asset_tag', 'description'));
    if (asked('category')) where.push(sql`category = ${asked('category')}`);
    const status: Record<string, Sql> = {
      unavailable: sql`${FREE} <= 0`, partial: limit === null ? sql`false` : sql`${FREE} > 0 and ${FREE} <= ${limit}`, available: sql`${FREE} > ${Math.max(limit ?? 0, 0)}`,
    };
    const chosen = { out: 'unavailable', low: 'partial' }[asked('stock_status')] ?? asked('stock_status');
    if (Object.hasOwn(status, chosen)) where.push(status[chosen]!);
    const sort = ['name', 'category', 'quantity'].includes(asked('sort_by')) ? asked('sort_by') : 'created_at';
    const direction = raw(asked('sort_direction') === 'asc' ? 'asc' : 'desc');
    const perPage = perPageOf(req, 10);
    const { rows, total } = await this.lookups.page<Item>('inventory_items', all(...where), sql`${raw(sort)} ${direction}, id desc`, perPage);
    const warehouse = await this.lookups.named('warehouses', rows.map((row) => row.warehouse_id));
    return paginate(req, rows.map((row) => ({
      id: row.id, code: row.asset_tag || `IT-${String(row.id).padStart(5, '0')}`, name: row.name, category: row.category, unit: row.unit, warehouse: warehouse(row.warehouse_id)?.name ?? null, quantity: row.quantity, reserved: row.reserved_quantity,
      min_level: limit, stock_status: freeOf(row) <= 0 ? 'unavailable' : limit !== null && freeOf(row) <= limit ? 'partial' : 'available', is_low_stock: limit !== null && freeOf(row) <= limit,
      brand: row.brand, model: row.model, depreciation_rate: money(row.depreciation_rate), description: row.description, image: row.image && fileUrl(row.image), created_at: row.created_at, ...this.price(row),
    })), total, perPage);
  }

  private async stats() {
    const limit = await lowStockLimit();
    const [found] = await context().db.$queryRaw<Record<'total' | 'out' | 'partial' | 'low' | 'units' | 'categories', bigint | null>[]>`select count(*) as total, count(*) filter (where ${FREE} <= 0) as out,
      count(*) filter (where ${FREE} > 0 and ${FREE} <= ${limit}::int) as partial, count(*) filter (where ${FREE} <= ${limit}::int) as low, sum(quantity) as units, count(distinct category) as categories from inventory_items where ${this.stock.itemsSql()}`;
    const [total, out, partial] = [Number(found!.total), Number(found!.out), Number(found!.partial)];
    return {
      total_items: total, available: Math.max(total - out - partial, 0), partial, out_of_stock: out, total_quantity: Number(found!.units ?? 0), categories_count: Number(found!.categories), low_stock_count: Number(found!.low), low_stock_enabled: limit !== null, min_level: limit,
    };
  }

  @Get('create') @RequirePermission('warehouses.main.view', 'warehouses.items.create')
  async create(@Res() _res: Response) {
    return this.web.page('Inventory/Inventory/Create', { categories: () => this.categories(), warehouses: () => this.warehouses(), ...this.options(), canSeePrice: !currentUser().isMoneyBlind });
  }

  @Post() @RequirePermission('warehouses.main.view', 'warehouses.items.create')
  async store(@Res() _res: Response) {
    const warehouses = await this.warehouses();
    const known: Check = (value) => (warehouses.some(({ id }) => String(id) === text(value)) ? null : 'المخزن غير موجود.');
    const body = await validForm((sent) => ({
      ...this.rules(sent), image: nullable(every(image, kinds('jpeg', 'png', 'gif', 'svg', 'webp'), maxKilobytes(10_240))), quantity: required(whole(0)), stock: nullable(list),
      ...eachOf(sent, 'stock', { warehouse_id: (given) => required(say('المخزن مكرر.', distinct(given)), known), quantity: () => required(whole(0)) }),
    }), { asset_group: 'اختر نوع الأصل.', 'stock.*.warehouse_id': 'اختر المخزن.', 'stock.*.quantity': 'اكتب الكمية.' });
    const rows = Object.values((body.stock ?? {}) as Record<string, { warehouse_id: unknown; quantity: unknown }>);
    const stock = rows.length ? rows.map((row) => ({ warehouse: idOf(row.warehouse_id), quantity: Number(row.quantity) })) : [{ warehouse: null, quantity: Number(body.quantity) }];
    const data = { ...this.sent(body), is_asset: flagged(body.is_asset), ...(!flagged(body.is_asset) && { asset_group: null }) } as Prisma.inventory_itemsUncheckedCreateInput;
    const { item, existed } = await this.records.transaction(async (work) => {
      const path = await this.picture(work, body);
      const saved = await this.stock.createItem(work.tx, { ...data, ...(path && { image: path }) }, stock);
      // An item that was there keeps the picture it has.
      if (path && !(await work.tx.inventory_items.count({ where: { image: path } }))) work.after.push(() => this.files.remove(path));
      return saved;
    });
    // The asset form adds the item it needs, and goes on with it.
    if (web().req.get('referer')?.includes('/assets/create')) return this.web.redirect(`/assets/create?inventory_item_id=${item.id}`, { success: 'تم إضافة العنصر بنجاح. يمكنك الآن اختياره من القائمة.' });
    return this.web.redirect('/inventory/items', { success: existed ? 'الصنف موجود بالفعل، تمت إضافة الكمية على رصيده' : 'تم إضافة العنصر بنجاح' });
  }

  private columns = () => Object.values(SHEET).slice(0, currentUser().isMoneyBlind ? -1 : undefined);
  @Get('export')
  async export(@Res() _res: Response) {
    const rows = await context().db.inventory_items.findMany({ where: this.stock.ownItems(), orderBy: [{ name: 'asc' }, { id: 'asc' }] });
    const warehouse = await this.lookups.named('warehouses', rows.map((row) => row.warehouse_id));
    return this.sheets.export('items', 'الأصناف', this.columns(), rows.map((row) => [
      row.asset_tag || `IT-${String(row.id).padStart(5, '0')}`, row.name, row.category, row.unit, warehouse(row.warehouse_id)?.name, row.quantity, row.brand, row.model, row.description, row.depreciation_rate?.toFixed(2), row.purchase_price?.toFixed(2),
    ]));
  }
  @Get('template') @RequirePermission('warehouses.main.view', 'warehouses.items.create')
  template(@Res() _res: Response) { return this.sheets.export('items-template', 'الأصناف', this.columns(), [['', 'جبس', 'خامات', 'م2', 'اسم المخزن', 10, '', '', '', '', 50]]); }
  /** A row whose item is there changes it, but never its quantity: that takes a movement. */
  @Post('import') @RequirePermission('warehouses.main.view', 'warehouses.items.create')
  import(@Res() _res: Response) {
    return this.sheets.import(SHEET, async ({ code, warehouse: place, ...data }) => {
      const warehouse = place === undefined ? null : await this.sheets.warehouse(place);
      let matches = await this.sheets.items(code, data.name, warehouse?.id);
      if (!matches.length && data.name !== undefined && data.category !== undefined) {
        matches = (await this.stock.matching(context().db, data)).filter((row) => !warehouse || row.warehouse_id === warehouse.id);
        // It stays written as it is registered.
        if (matches.length) { delete data.name; delete data.category; delete data.unit; }
      }
      const item = this.sheets.unique(matches, 'أكثر من صنف بنفس الاسم، حدد الكود أو المخزن');
      const active = () => (warehouse ? this.sheets.active(warehouse).id : null);
      if (item) {
        this.sheets.mayEdit('warehouses.items.edit');
        delete data.quantity;
        const changes = this.sent(await this.sheets.form(data, only(this.rules(data), data))) as Prisma.inventory_itemsUncheckedUpdateInput;
        if (warehouse && item.warehouse_id === null) changes.warehouse_id = active();
        return this.records.transaction(({ tx }) => this.stock.save(tx, item, changes));
      }
      const body = await this.sheets.form({ quantity: '0', ...data }, { ...this.rules(data), quantity: required(whole(0)) });
      const tag = code !== undefined && !/^IT-\d+$/i.test(code) ? { asset_tag: code } : {};
      const first = [{ warehouse: active(), quantity: Number(body.quantity) }];
      return this.records.transaction(({ tx }) => this.stock.createItem(tx, { ...this.sent(body), ...tag } as Prisma.inventory_itemsUncheckedCreateInput, first));
    }, this.columns());
  }

  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const item = await this.find(id);
    const limit = await lowStockLimit();
    const { db } = context();
    const stock = await db.inventory_items.findMany({ where: this.stock.sameProduct(item), orderBy: { id: 'asc' }, select: { id: true, warehouse_id: true, quantity: true, reserved_quantity: true } });
    const warehouse = await this.lookups.named('warehouses', stock.map((row) => row.warehouse_id));
    const assets = await db.assets.findMany({ where: { inventory_item_id: item.id, deleted_at: null }, orderBy: { id: 'asc' }, select: { id: true, asset_tag: true, serial_number: true, status: true, users: { select: { id: true, name: true, email: true, deleted_at: true } } } });
    return this.web.page('Inventory/Inventory/Show', {
      item: {
        ...this.shown(item), reserved: item.reserved_quantity, is_low_stock: limit !== null && freeOf(item) <= limit,
        // Laravel sends the whole user of each asset, phone and salary included; the screen shows only these.
        assets: assets.map(({ users, ...asset }) => ({ ...asset, assigned_user: users && !users.deleted_at ? { id: users.id, name: users.name, email: users.email } : null })),
        stock: stock.map((row) => ({ id: row.id, warehouse: warehouse(row.warehouse_id)?.name ?? null, quantity: row.quantity, reserved: row.reserved_quantity })),
      },
      warehouses: () => this.warehouses(),
    });
  }

  @Get(':id/edit') @RequirePermission('warehouses.main.view', 'warehouses.items.edit')
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const item = await this.find(id);
    return this.web.page('Inventory/Inventory/Edit', { item: { ...this.shown(item), asset_group: item.asset_group }, categories: () => this.categories(), warehouses: () => this.warehouses(), ...this.options() });
  }

  @Put(':id') @RequirePermission('warehouses.main.view', 'warehouses.items.edit')
  async update(@Res() _res: Response, @Param('id') id: string) {
    const item = await this.find(id);
    const warehouses = await this.warehouses();
    const body = await validForm((sent) => ({
      ...this.rules(sent), image: nullable(every(image, kinds('jpeg', 'png', 'gif', 'svg'), maxKilobytes(2048))),
      quantity: currentUser().can('warehouses.movements.create') ? required(whole(0)) : sometimes(integer, say('تغيير الكمية يتطلب صلاحية تسجيل حركات المخزون.', oneOf(String(item.quantity)))),
      warehouse_id: nullable(oneOf(...warehouses.map((row) => String(row.id)))),
    }), { asset_group: 'اختر نوع الأصل.' });
    const data = { ...this.sent(body), ...('is_asset' in body && !flagged(body.is_asset) && { asset_group: null }) } as Prisma.inventory_itemsUncheckedUpdateInput;
    // Only an item without a warehouse is given one here; after that it moves by transfer.
    if (item.warehouse_id === null && idOf(body.warehouse_id)) data.warehouse_id = idOf(body.warehouse_id);
    await onField('quantity', () => this.records.transaction(async (work) => {
      await this.stock.lock(work.tx, item);
      const path = await this.picture(work, body);
      await this.stock.save(work.tx, item, { ...data, ...(path && { image: path }) });
      // The same item in another warehouse may show the same picture.
      if (path && item.image && !(await work.tx.inventory_items.count({ where: { image: item.image } }))) work.after.push(() => this.files.remove(item.image));
      const quantity = body.quantity === undefined ? item.quantity : Number(body.quantity);
      if (quantity !== item.quantity) await this.postings.adjustment(work, await this.stock.adjust(work.tx, item, quantity, null, 'تعديل من بطاقة الصنف'), item);
    }));
    return this.web.redirect('/inventory/items', { success: 'تم تحديث العنصر بنجاح' });
  }

  @Delete(':id') @RequirePermission('warehouses.main.view', 'warehouses.items.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const item = await this.find(id);
    if (!(await this.records.transaction(({ tx }) => this.stock.remove(tx, item)))) throw new ValidationError({ error: [`لا يمكن حذف الصنف «${item.name}» لأن له رصيداً أو حركات مخزنية.`] });
    return this.web.redirect('/inventory/items', { success: 'تم حذف العنصر بنجاح' });
  }

  @Post(':id/distribute') @RequirePermission('warehouses.main.view', 'warehouses.transfers.create')
  async distribute(@Res() _res: Response, @Param('id') id: string) {
    const item = await this.find(id);
    if (item.warehouse_id === null) throw new ValidationError({ rows: ['حدد مخزن الصنف أولاً.'] });
    const others = (await this.warehouses()).filter((row) => row.id !== item.warehouse_id).map((row) => String(row.id));
    const body = await validForm((sent) => ({
      rows: required(list), ...eachOf(sent, 'rows', { warehouse_id: (given) => required(distinct(given), say('المخزن غير صالح.', oneOf(...others))), quantity: () => required(whole(1)) }),
    }), { rows: 'اكتب كمية لمخزن واحد على الأقل.' });
    const rows = Object.values(body.rows as Record<string, { warehouse_id: unknown; quantity: unknown }>);
    const total = sum(rows.map((row) => row.quantity));
    await onField('rows', () => this.records.transaction(async ({ tx }) => {
      await this.stock.lock(tx, item);
      if (total > item.quantity) throw new ValidationError({ rows: [`المطلوب ${total} أكبر من الموجود ${item.quantity}.`] });
      for (const row of rows) await this.stock.transfer(tx, item, idOf(row.warehouse_id)!, Number(row.quantity), 'توزيع على المخازن');
    }));
    return this.web.back({ success: 'تم التوزيع بنجاح' });
  }

  @Post(':id/adjust-stock') @RequirePermission('warehouses.main.view', 'warehouses.movements.create')
  async adjust(@Res() _res: Response, @Param('id') id: string) {
    const item = await this.find(id);
    const body = await validForm({ mode: required(oneOf('add', 'remove', 'set')), quantity: required(whole(0)), reason: required(string(500)) });
    const quantity = Number(body.quantity);
    const reason = text(body.reason);
    await onField('quantity', () => this.records.transaction(async (work) => {
      const { tx } = work;
      const movement = body.mode === 'add' ? await this.stock.add(tx, item, quantity, null, reason) : body.mode === 'remove' ? await this.stock.take(tx, item, quantity, null, reason) : await this.stock.adjust(tx, item, quantity, null, reason);
      await this.postings.adjustment(work, movement, item);
    }));
    return this.web.back({ success: 'تم تعديل الكمية بنجاح' });
  }

  private async find(id: string) {
    const item = await context().db.inventory_items.findFirst({ where: { id: BigInt(id), AND: [this.stock.ownItems()] } });
    if (!item) throw new NotFound();
    return item;
  }

  private price = (item: Item) => (currentUser().isMoneyBlind ? {} : { purchase_price: money(item.purchase_price) });
  private shown = (item: Item) => ({
    id: item.id, name: item.name, category: item.category, quantity: item.quantity, description: item.description, brand: item.brand, model: item.model, depreciation_rate: money(item.depreciation_rate),
    image: item.image && fileUrl(item.image), unit: item.unit, is_asset: item.is_asset, warehouse_id: item.warehouse_id, ...this.price(item),
  });

  private warehouses = async () => (await this.stock.activeWarehouses()).map(({ id, name }) => ({ id, name }));
  private distinct = async (column: 'category' | 'unit') => (await context().db.$queryRaw<{ value: string }[]>`select distinct ${raw(column)} as value from inventory_items where ${this.stock.itemsSql()} and ${raw(column)} not in ('', '0') order by 1`).map((row) => row.value);
  private categories = () => this.distinct('category');
  private options = () => ({
    units: async () => [...new Set([...UNITS, ...(await this.distinct('unit'))])], assetGroups: ASSET_GROUPS, defaultCategories: CATEGORIES,
    groupCategories: async () => {
      const rows = await context().db.$queryRaw<{ asset_group: string; category: string | null }[]>`select distinct asset_group, category from inventory_items where ${this.stock.itemsSql()} and asset_group is not null order by 1, 2`;
      return Object.fromEntries([...Map.groupBy(rows, (row) => row.asset_group)].map(([group, found]) => [group, found.map((row) => row.category).filter((name) => name && name !== '0')]));
    },
  });

  private rules(sent: Record<string, unknown>): Record<string, Rule> {
    const group = say('نوع الأصل غير صحيح.', oneOf(...Object.keys(ASSET_GROUPS)));
    const long = nullable(string(255));
    return {
      name: required(string(255)), category: required(string(100)), description: nullable(string()), brand: long, model: long,
      purchase_price: currentUser().isMoneyBlind ? nullable((_, label) => `${label} غير مسموح به.`) : nullable(amount()), depreciation_rate: nullable(amount(0, 100)), unit: nullable(string(50)), is_asset: sometimes(flag),
      asset_group: flagged(sent.is_asset) ? required(group) : nullable(group),
    };
  }
  private async picture(work: Work, body: ReturnType<typeof formBody>) {
    if (!(body.image instanceof Upload)) return null;
    const path = await this.files.keep(body.image, 'inventory', namedByKind(body.image));
    work.undo!.push(() => this.files.remove(path));
    return path;
  }
  /** The fields that were sent, and no others. */
  private sent = (body: ReturnType<typeof formBody>) => Object.fromEntries(FIELDS.filter((key) => key in body && !(key === 'purchase_price' && currentUser().isMoneyBlind)).map((key) => [key, key === 'is_asset' ? flagged(body[key]) : body[key]]));
}
