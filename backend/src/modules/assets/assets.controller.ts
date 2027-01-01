import { Controller, Delete, Get, HttpCode, Param, Post, Put, Res } from '@nestjs/common';
import { assets, Prisma, users } from '@prisma/client';
import type { Response } from 'express';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { Check, date, every, exists, integer, nullable, amount, between, oneOf, parseDay, required, string, text, validForm } from '../../common/fields';
import { float, round, sum } from '../../common/numbers';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { all, any, Sql } from '../clients/client-scope';
import { ClientRecords, Tx, Work } from '../clients/records.service';
import { fileUrl } from '../clients/documents';
import { LedgerService } from '../finance/ledger.service';
import { ASSET_GROUPS } from '../inventory/items.controller';
import { asked, contains, Lookups, minutes, onField } from '../inventory/lookups';
import { only, StockSheets } from '../inventory/stock-sheets.service';
import { StockService } from '../inventory/stock.service';

const { sql, raw } = Prisma;
const [VIEW, CREATE, EDIT, DELETE, ASSIGN, DEPRECIATE] = ['view', 'create', 'edit', 'delete', 'assign', 'depreciate'].map((name) => `assets.main.${name}`) as [string, string, string, string, string, string];
const HOME = '/assets';
const PLACES = { technical_office: 'المكتب الفني', site: 'الموقع', hr: 'الموارد البشرية', management: 'الإدارة', purchasing: 'المشتريات' };
const CONDITIONS = ['new', 'good', 'fair', 'damaged', 'retired'];
const STATUSES = ['available', 'assigned', 'maintenance', 'out_of_order', 'broken', 'retired'];
const [CONDITION_NAMES, STATUS_NAMES] = [{ new: 'جديد', good: 'جيد', fair: 'مقبول', damaged: 'تالف', retired: 'متقاعد' }, { available: 'نشط', assigned: 'معهود', maintenance: 'صيانة', out_of_order: 'متعطل', broken: 'تالف', retired: 'متقاعد' }] as Record<string, string>[] as [Record<string, string>, Record<string, string>];
const SHEET = {
  asset_tag: 'كود الأصل', item: 'الصنف', warehouse: 'المخزن', serial_number: 'الرقم التسلسلي', condition: 'حالة الأصل', status: 'الوضع', assigned_to: 'المستلم (البريد أو الاسم)', location: 'الموقع', notes: 'ملاحظات',
};
/** Out of use: does not go back to the stock, and is not depreciated. */
const ASSET = 'App\\Models\\Asset';
const FINISHED = ['broken', 'retired'];
const DEPRECIATION = 'App\\Models\\AssetDepreciation';
const MOST = 999_999_999_999;
const money = (value: Prisma.Decimal | null) => value && value.toFixed(2);
type Item = Prisma.inventory_itemsGetPayload<object>;

/** Things the company owns, who holds each and what it is worth: App\Models\Asset. An asset belongs to the company of its stock item, since Laravel does not write the company on it. */
@Controller()
@Screen('signed-in')
export class AssetsController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly records: ClientRecords, private readonly stock: StockService, private readonly ledger: LedgerService, private readonly lookups: Lookups, private readonly sheets: StockSheets) {}

  private get ownOnly() { const user = currentUser(); return !user.isAdmin && ['employee', 'branch_manager'].includes(user.role); }
  private scope = () => all(sql`assets.deleted_at is null`, sql`exists (select 1 from inventory_items where inventory_items.id = assets.inventory_item_id and ${this.stock.itemsSql()})`, ...(this.ownOnly ? [sql`assets.assigned_to = ${currentUser().id}`] : []));
  private staff = () => this.prisma.db.users.findMany({ where: { status: 'active' }, orderBy: [{ name: 'asc' }, { id: 'asc' }], select: { id: true, name: true, email: true } });
  private people = async () => (this.ownOnly ? [] : this.staff());
  private async find(id: string) {
    const asset = await context().db.assets.findFirst({ where: { id: BigInt(id), deleted_at: null, inventory_items: this.stock.ownItems() }, include: { inventory_items: true, users: true } });
    if (!asset) throw new NotFound();
    return asset;
  }
  private holder = (user: users | null) => (user && !user.deleted_at ? { id: user.id, name: user.name, email: user.email } : null);

  @Get('assets') @RequirePermission(VIEW)
  async index(@Res() _res: Response) {
    const { req } = web();
    const { db } = context();
    const item = (where: Sql) => sql`exists (select 1 from inventory_items i where i.id = assets.inventory_item_id and i.deleted_at is null and (${where}))`;
    const [status, place, search, group, category] = [asked('status'), asked('place'), asked('search'), asked('group'), asked('category')];
    const found = all(this.scope(), ...(status ? [sql`assets.status = ${status}`] : []), ...(place ? [sql`assets.place = ${place}`] : []), ...(search ? [any(contains(search, 'assets.asset_tag', 'assets.serial_number', 'assets.location'), item(contains(search, 'i.name', 'i.category')), sql`exists (select 1 from users u where u.id = assets.assigned_to and u.deleted_at is null and u.name ilike ${`%${search}%`})`)] : []));
    const counts = await db.$queryRaw<{ asset_group: string | null; n: bigint }[]>`select i.asset_group, count(*) as n from assets join inventory_items i on i.id = assets.inventory_item_id where ${found} group by i.asset_group`;
    const tabs = Object.fromEntries([...Object.keys(ASSET_GROUPS), 'none'].map((key) => [key, 0]));
    for (const row of counts) tabs[row.asset_group !== null && row.asset_group in ASSET_GROUPS ? row.asset_group : 'none']! += Number(row.n);
    const inGroup = all(found, group === 'none' ? sql`not ${item(sql`i.asset_group is not null`)}` : group in ASSET_GROUPS ? item(sql`i.asset_group = ${group}`) : sql`true`);
    const categories = async (where: Sql) => (await db.$queryRaw<{ category: string | null }[]>`select distinct inventory_items.category from inventory_items where ${this.stock.itemsSql()} and ${where} order by 1`).map((row) => row.category).filter((name) => name && name !== '0');
    const where = all(inGroup, category ? item(sql`i.category = ${category}`) : sql`true`);
    const sort = asked('sort_by');
    const by = ['name', 'category'].includes(sort) ? sql`(select ${raw(`i.${sort}`)} from inventory_items i where i.id = assets.inventory_item_id)` : raw(`assets.${['asset_tag', 'status'].includes(sort) ? sort : 'created_at'}`);
    const direction = raw(asked('sort_direction') === 'asc' ? 'asc' : 'desc');
    const perPage = perPageOf(req, 15);
    const { rows, total } = await this.lookups.page<assets>('assets', where, sql`${by} ${direction}, assets.id ${direction}`, perPage);
    const ids = <T,>(list: (T | null)[]) => [...new Set(list.filter((id): id is T => id !== null))];
    const [items, holders, statuses] = await Promise.all([
      db.inventory_items.findMany({ where: { id: { in: ids(rows.map((row) => row.inventory_item_id)) } }, select: { id: true, name: true, category: true, image: true } }),
      db.users.findMany({ where: { id: { in: ids(rows.map((row) => row.assigned_to)) }, deleted_at: null }, select: { id: true, name: true, email: true } }),
      db.$queryRaw<{ status: string; n: bigint }[]>`select assets.status, count(*) as n from assets where ${this.scope()} group by assets.status`,
    ]);
    const count = (name: string) => Number(statuses.find((row) => row.status === name)?.n ?? 0);
    return this.web.page('Assets/Index', {
      assets: paginate(req, rows.map(({ id, inventory_item_id, asset_tag, serial_number, condition, status: state, assigned_to, assigned_at, location, place: at, notes, created_at, updated_at }) => ({
        id, inventory_item_id, asset_tag, serial_number, condition, status: state, assigned_to, assigned_at, location, place: at, notes, created_at, updated_at, inventory_item: items.find((row) => row.id === inventory_item_id) ?? null, assigned_user: holders.find((row) => row.id === assigned_to) ?? null,
      })), total, perPage),
      stats: { total_assets: sum(statuses.map((row) => Number(row.n))), ...Object.fromEntries(STATUSES.map((name) => [name, count(name)])) },
      categories: await categories(group && group !== 'all' ? sql`exists (select 1 from assets where assets.inventory_item_id = inventory_items.id and ${inGroup})` : sql`true`),
      groupTabs: [['all', 'الكل', sum(Object.values(tabs))], ...Object.entries(ASSET_GROUPS).map(([key, { label }]) => [key, label, tabs[key]]), ['none', 'غير مصنّف', tabs.none]].map(([key, label, n]) => ({ key, label, count: n })),
      users: await this.people(), places: PLACES, filters: filtersOf(req, ['search', 'status', 'category', 'group', 'place', 'sort_by', 'sort_direction']),
    });
  }

  /** AST-000012 or SN2026-000012: the highest number anywhere plus one, since a tag is unique across companies and deleted rows. */
  private async free(column: 'asset_tag' | 'serial_number', prefix: string, tx: Tx = context().db) {
    const taken = await tx.assets.findMany({ where: { [column]: { startsWith: `${prefix}-` } }, select: { [column]: true } }) as unknown as Record<string, string>[];
    const highest = taken.reduce((most, row) => Math.max(most, Number(row[column]!.slice(prefix.length + 1).replace(/\D/g, '')) || 0), 0);
    return `${prefix}-${String(highest + 1).padStart(6, '0')}`;
  }
  private freeTag = (tx?: Tx) => this.free('asset_tag', 'AST', tx);
  private freeSerial = (tx?: Tx) => this.free('serial_number', `SN${this.records.now().getUTCFullYear()}`, tx);
  @Post('assets/generate-tag') @HttpCode(200) @RequirePermission(VIEW)
  async tag(@Res() _res: Response) { return this.web.json({ generatedTag: await this.freeTag() }); }
  @Post('assets/generate-serial') @HttpCode(200) @RequirePermission(VIEW)
  async serial(@Res() _res: Response) { return this.web.json({ generatedSerial: await this.freeSerial() }); }

  @Get('assets/create') @RequirePermission(VIEW, CREATE)
  async create(@Res() _res: Response) {
    return this.web.page('Assets/Create', {
      inventoryItems: await context().db.inventory_items.findMany({ where: { ...this.stock.ownItems(), quantity: { gt: 0 } }, orderBy: [{ name: 'asc' }, { id: 'asc' }], select: { id: true, name: true, category: true, quantity: true, reserved_quantity: true } }),
      users: await this.staff(), selectedInventoryItem: Number(/^\d{1,15}/.exec(asked('inventory_item_id'))?.[0] ?? 0) || null,
      generatedAssetTag: await this.freeTag(), generatedSerialNumber: await this.freeSerial(), canSeePrice: !currentUser().isMoneyBlind, places: PLACES,
    });
  }

  private somebody = (): Check => exists('users', { tenant_id: currentUser().tenantId, deleted_at: null });
  private shared = () => ({ condition: required(oneOf(...CONDITIONS)), assigned_to: nullable(this.somebody()), location: nullable(string()), place: nullable(oneOf(...Object.keys(PLACES))), notes: nullable(string()) });
  /** "Available" and "assigned" follow from having a holder: the form sends "available" along with a chosen one. */
  private stateFor = (status: string, holder: bigint | null) => (['available', 'assigned'].includes(status) ? (holder ? 'assigned' : 'available') : status);
  private log = (tx: Tx, asset: bigint, action: string, user: bigint | null, notes: string | null) => {
    const now = this.records.now();
    return tx.asset_custody_logs.create({ data: { asset_id: asset, action, user_id: user, performed_by: currentUser().id, notes, created_at: now, updated_at: now } });
  };
  private async moved(tx: Tx, { id, assigned_to: holder }: Pick<assets, 'id' | 'assigned_to'>, previous: bigint | null) {
    if (holder === previous) return;
    await this.log(tx, id, !holder ? 'returned' : !previous ? 'assigned' : 'transferred', holder ?? previous, null);
  }
  private given = (body: Record<string, unknown>) => Object.fromEntries(['condition', 'location', 'place', 'notes'].filter((key) => body[key] !== undefined).map((key) => [key, body[key] === null ? null : text(body[key])]));

  @Post('assets') @RequirePermission(VIEW, CREATE)
  async store(@Res() _res: Response) {
    await this.register();
    return this.web.redirect(HOME, { success: 'تم إنشاء الأصل بنجاح' });
  }
  private async register() {
    const unused: Check = async (value, label) => ((await context().db.assets.count({ where: { asset_tag: text(value) } })) ? `قيمة ${label} مستخدمة من قبل.` : null);
    const { condition, ...rest } = this.shared();
    const body = await validForm({ inventory_item_id: required(exists('inventory_items', this.stock.ownItems())), asset_tag: nullable(string(255), unused), serial_number: nullable(string(255)), condition, status: nullable(oneOf(...STATUSES)), ...rest });
    await this.records.transaction(async ({ tx }) => {
      const item = await this.stock.lock(tx, { id: idOf(body.inventory_item_id)! } as Item);
      if (item.quantity <= 0) throw new ValidationError({ inventory_item_id: ['لا يوجد مخزون متاح لهذا العنصر'] });
      const [holder, now] = [idOf(body.assigned_to), this.records.now()];
      const asset = await tx.assets.create({ data: {
        ...this.given(body), condition: text(body.condition), inventory_item_id: item.id, asset_tag: text(body.asset_tag) || (await this.freeTag(tx)), serial_number: text(body.serial_number) || (await this.freeSerial(tx)),
        status: this.stateFor(text(body.status) || 'available', holder), assigned_to: holder, assigned_at: holder === null ? null : now, tenant_id: item.tenant_id, created_at: now, updated_at: now,
      } });
      await this.moved(tx, asset, null);
      const movement = await onField('inventory_item_id', () => this.stock.take(tx, item, 1, null, `تسجيل أصل ${asset.asset_tag}`));
      await this.stock.mark(tx, movement, { reference_type: ASSET, reference_id: asset.id });
    });
  }

  @Get('assets/export') @RequirePermission(VIEW)
  async export(@Res() _res: Response) {
    const { db } = context();
    const ids = (await db.$queryRaw<{ id: bigint }[]>`select assets.id from assets where ${this.scope()}`).map((row) => row.id);
    const rows = await db.assets.findMany({ where: { id: { in: ids } }, orderBy: [{ created_at: { sort: 'desc', nulls: 'first' } }, { id: 'desc' }], include: { inventory_items: true, users: true } });
    const warehouse = await this.lookups.named('warehouses', rows.map((row) => row.inventory_items.warehouse_id));
    return this.sheets.export('assets', 'الأصول', Object.values(SHEET), rows.map(({ inventory_items: item, users, ...row }) => [
      row.asset_tag, ...(item.deleted_at ? [null, null] : [item.name, warehouse(item.warehouse_id)?.name]), row.serial_number, CONDITION_NAMES[row.condition] ?? row.condition, STATUS_NAMES[row.status] ?? row.status, users && !users.deleted_at ? users.email : null, row.location, row.notes,
    ]));
  }
  @Get('assets/template') @RequirePermission(VIEW, CREATE)
  template(@Res() _res: Response) { return this.sheets.export('assets-template', 'الأصول', Object.values(SHEET), [['', 'لابتوب', 'اسم المخزن', '', 'جديد', 'نشط', '', '', '']]); }
  /** An asset is known by its tag, then by its serial number. The name of its item does not tell one from another. */
  @Post('assets/import') @RequirePermission(VIEW, CREATE)
  import(@Res() _res: Response) {
    return this.sheets.import(SHEET, async ({ item: name, warehouse: place, ...given }) => {
      const { db } = context();
      const data = this.sheets.keys(given, { condition: CONDITION_NAMES, status: STATUS_NAMES });
      if (data.assigned_to !== undefined) {
        const people = await db.users.findMany({ where: { tenant_id: currentUser().tenantId, status: 'active', deleted_at: null, OR: [{ email: data.assigned_to }, { name: data.assigned_to }] }, select: { id: true } });
        data.assigned_to = String(this.sheets.one(people, 'المستلم غير موجود', 'أكثر من موظف بنفس الاسم، استخدم البريد').id);
      }
      const known = (where: Sql) => db.$queryRaw<{ id: bigint; assigned_to: bigint | null }[]>`select assets.id, assets.assigned_to from assets where ${this.scope()} and ${where} order by assets.id`;
      let matches = data.asset_tag === undefined ? [] : await known(sql`assets.asset_tag = ${data.asset_tag}`);
      if (!matches.length && data.serial_number !== undefined) matches = await known(sql`assets.serial_number = ${data.serial_number}`);
      const asset = this.sheets.unique(matches, 'أكثر من أصل بنفس الرقم التسلسلي، حدد كود الأصل');
      if (asset) {
        this.sheets.mayEdit(EDIT);
        const rules = only(this.changing(), data);
        // An empty holder leaves the asset with whoever has it.
        return this.apply(asset.id, { assigned_to: asset.assigned_to, ...(await this.sheets.form(data, rules)) });
      }
      const warehouse = place === undefined ? null : await this.sheets.warehouse(place);
      const item = this.sheets.one(await this.sheets.items(name, name, warehouse?.id), 'الصنف غير موجود', 'الصنف موجود في أكثر من مخزن، حدد المخزن');
      return this.sheets.asForm({ inventory_item_id: String(item.id), ...data }, () => this.register());
    });
  }

  @Get('assets/:id') @RequirePermission(VIEW)
  async show(@Param('id') id: string, @Res() _res: Response) {
    const asset = await this.find(id);
    const { inventory_items: item } = asset;
    const user = currentUser();
    if (this.ownOnly && asset.assigned_to !== user.id) throw new Refused();
    const { db } = context();
    const logs = await db.asset_custody_logs.findMany({ where: { asset_id: asset.id }, orderBy: { id: 'desc' }, take: 50, include: { users_asset_custody_logs_user_idTousers: { select: { name: true, deleted_at: true } } } });
    return this.web.page('Assets/Show', {
      places: PLACES,
      asset: {
        id: asset.id, asset_tag: asset.asset_tag, serial_number: asset.serial_number, condition: asset.condition, status: asset.status, place: asset.place, location: asset.location, notes: asset.notes, assigned_at: asset.assigned_at && asset.assigned_at.toISOString().slice(0, 19).replace('T', ' '),
        inventory_item: { id: item.id, name: item.name, category: item.category, brand: item.brand, model: item.model, image: item.image && fileUrl(item.image) }, assigned_user: this.holder(asset.users),
      },
      finance: user.isMoneyBlind ? null : {
        purchase_price: money(asset.purchase_price), scrap_value: money(asset.scrap_value), depreciation_method: asset.depreciation_method, useful_life_months: asset.useful_life_months, depreciation_start_date: asset.depreciation_start_date && dayText(asset.depreciation_start_date),
        additions: (await db.asset_additions.findMany({ where: { asset_id: asset.id }, orderBy: [{ added_on: 'asc' }, { id: 'asc' }] })).map((row) => ({ id: row.id, added_on: dayText(row.added_on), amount: float(row.amount), description: row.description })),
        depreciations: (await db.asset_depreciations.findMany({ where: { asset_id: asset.id }, orderBy: { period: 'desc' }, select: { id: true, period: true, amount: true, journal_entry_id: true } })).map((row) => ({ ...row, amount: money(row.amount) })),
      },
      users: await this.people(), custody_logs: logs.map(({ id: key, action, notes, created_at, users_asset_custody_logs_user_idTousers: who }) => ({ id: key, action, user: who && !who.deleted_at ? who.name : null, notes, at: minutes(created_at) })),
    });
  }
  @Get('assets/:id/edit') @RequirePermission(VIEW, EDIT)
  async edit(@Param('id') id: string, @Res() _res: Response) {
    const { inventory_items: item, ...asset } = await this.find(id);
    return this.web.page('Assets/Edit', {
      places: PLACES, users: await this.staff(),
      asset: { id: asset.id, inventory_item_id: asset.inventory_item_id, asset_tag: asset.asset_tag, serial_number: asset.serial_number, condition: asset.condition, status: asset.status, assigned_to: asset.assigned_to, place: asset.place, location: asset.location, notes: asset.notes, inventory_item: { id: item.id, name: item.name, category: item.category } },
    });
  }

  /** Changes an asset as it is now, not as it was when the page opened. */
  private change = (id: bigint, work: (work: Work, asset: assets) => Promise<unknown>) => this.records.transaction(async (one) => {
    await one.tx.$queryRaw`select id from assets where id = ${id} for update`;
    await work(one, await one.tx.assets.findUniqueOrThrow({ where: { id } }));
  });
  private save = (tx: Tx, id: bigint, data: Prisma.assetsUncheckedUpdateInput) => tx.assets.update({ where: { id }, data: { ...data, updated_at: this.records.now() } });

  @Put('assets/:id') @RequirePermission(VIEW, EDIT)
  async update(@Param('id') id: string, @Res() _res: Response) {
    const { id: key } = await this.find(id);
    await this.apply(key, await validForm(this.changing()));
    return this.web.redirect(`/inventory/assets/${key}`, { success: 'تم تحديث الأصل بنجاح' });
  }
  private changing() { const { condition, ...rest } = this.shared(); return { condition, status: required(oneOf(...STATUSES)), ...rest }; }
  private async apply(key: bigint, body: Record<string, unknown>) {
    const holder = idOf(body.assigned_to);
    await this.change(key, async ({ tx }, asset) => {
      const saved = await this.save(tx, key, { ...this.given(body), assigned_to: holder, ...(holder !== asset.assigned_to && { assigned_at: holder === null ? null : this.records.now() }), status: this.stateFor(body.status === undefined ? asset.status : text(body.status), holder) });
      await this.moved(tx, saved, asset.assigned_to);
    });
  }

  private async hand(id: string, action: 'assigned' | 'returned' | 'transferred', success: string) {
    const { id: key } = await this.find(id);
    const body = await validForm({ ...(action === 'returned' ? {} : { user_id: required(this.somebody()) }), notes: nullable(string()) });
    const [to, notes] = [idOf(body.user_id), body.notes === undefined || body.notes === null ? null : text(body.notes)];
    let taken = false;
    await this.change(key, async ({ tx }, asset) => {
      if (action === 'assigned' && asset.assigned_to) { taken = true; return; }
      await this.save(tx, key, { assigned_to: to, assigned_at: to === null ? null : this.records.now(), status: FINISHED.includes(asset.status) ? asset.status : to ? 'assigned' : 'available' });
      await this.log(tx, key, action, to ?? asset.assigned_to, notes);
    });
    return taken ? this.web.backWithErrors({ error: ['الأصل معين بالفعل لمستخدم آخر'] }) : this.web.back({ success });
  }
  @Post('assets/:id/assign') @RequirePermission(VIEW, ASSIGN)
  assign(@Param('id') id: string, @Res() _res: Response) { return this.hand(id, 'assigned', 'تم تعيين الأصل بنجاح'); }
  @Post('assets/:id/unassign') @RequirePermission(VIEW, ASSIGN)
  unassign(@Param('id') id: string, @Res() _res: Response) { return this.hand(id, 'returned', 'تم إرجاع الأصل بنجاح'); }
  @Post('assets/:id/transfer') @RequirePermission(VIEW, ASSIGN)
  transfer(@Param('id') id: string, @Res() _res: Response) { return this.hand(id, 'transferred', 'تم نقل الأصل بنجاح'); }

  /** Making an asset took one unit off its stock item, and only deleting it brings that back, unless it is broken or retired. */
  @Delete('assets/:id') @RequirePermission(VIEW, DELETE)
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    const { id: key } = await this.find(id);
    await this.change(key, async ({ tx }, asset) => {
      if (asset.deleted_at) throw new NotFound();
      if (!FINISHED.includes(asset.status) && !['damaged', 'retired'].includes(asset.condition)) {
        const movement = await this.stock.add(tx, await this.stock.lock(tx, { id: asset.inventory_item_id } as Item), 1, null, `حذف أصل ${asset.asset_tag}`);
        await this.stock.mark(tx, movement, { reference_type: ASSET, reference_id: key });
      }
      await this.save(tx, key, { deleted_at: this.records.now() });
    });
    return this.web.redirect(HOME, { success: 'تم حذف الأصل بنجاح' });
  }

  // Depreciation

  @Put('assets/:id/depreciation') @RequirePermission(VIEW, DEPRECIATE)
  async terms(@Param('id') id: string, @Res() _res: Response) {
    const { id: key } = await this.find(id);
    const body = await validForm((sent) => ({
      purchase_price: required(amount(0.01, MOST)), scrap_value: required(every(amount(0, Infinity), (value, label) => (Number(text(value)) < Number(text(sent.purchase_price)) ? null : `يجب أن تكون قيمة ${label} أصغر من ${text(sent.purchase_price)}.`))),
      depreciation_method: required(oneOf('straight_line', 'declining_balance')), useful_life_months: required(integer, between(1, 1200)), depreciation_start_date: required(date),
    }));
    await this.save(context().db, key, { purchase_price: text(body.purchase_price), scrap_value: text(body.scrap_value), depreciation_method: text(body.depreciation_method), useful_life_months: Number(body.useful_life_months), depreciation_start_date: parseDay(body.depreciation_start_date)! });
    return this.web.back({ success: 'تم حفظ بيانات الإهلاك' });
  }
  @Post('assets/:id/additions') @RequirePermission(VIEW, DEPRECIATE)
  async addition(@Param('id') id: string, @Res() _res: Response) {
    const { id: key } = await this.find(id);
    const body = await validForm({ added_on: required(date), amount: required(amount(0.01, MOST)), description: required(string(255)) });
    const now = this.records.now();
    await context().db.asset_additions.create({ data: { asset_id: key, added_on: parseDay(body.added_on)!, amount: text(body.amount), description: text(body.description), user_id: currentUser().id, created_at: now, updated_at: now } });
    return this.web.back({ success: 'تمت إضافة القيمة للأصل' });
  }

  /** What one month takes off this asset; zero when there is nothing to take. */
  private async share(tx: Tx, asset: assets, end: Date): Promise<number> {
    const { depreciation_method: method, useful_life_months: months, purchase_price: price, depreciation_start_date: start } = asset;
    if (!method || !months || !float(price) || !start || start > end) return 0;
    const [added, done] = await Promise.all([tx.asset_additions.aggregate({ where: { asset_id: asset.id, added_on: { lte: end } }, _sum: { amount: true } }), tx.asset_depreciations.aggregate({ where: { asset_id: asset.id }, _sum: { amount: true }, _count: true })]);
    return depreciation({ method, months, cost: float(price) + float(added._sum.amount), scrap: float(asset.scrap_value), posted: float(done._sum.amount), times: done._count });
  }
  @Post('assets/depreciate') @RequirePermission(VIEW, DEPRECIATE)
  async depreciate(@Res() _res: Response) {
    const today = new Date(dayText(this.records.now()));
    const month = dayText(today).slice(0, 7);
    const body = await validForm({ period: required(every((value, label) => (/^\d{4}-(0[1-9]|1[0-2])$/.test(text(value)) ? null : `صيغة ${label} غير صحيحة.`), (value, label) => (text(value) <= month ? null : `يجب أن يكون ${label} قبل أو يساوي ${month}.`))) });
    const period = text(body.period);
    const end = new Date(Date.UTC(Number(period.slice(0, 4)), Number(period.slice(5)), 0));
    const count = await onField('period', () => this.records.transaction(async (work) => {
      const { tx } = work;
      const due = await tx.$queryRaw<{ id: bigint }[]>`select assets.id from assets where ${all(sql`assets.deleted_at is null`, sql`exists (select 1 from inventory_items where inventory_items.id = assets.inventory_item_id and ${this.stock.itemsSql()})`)} and assets.depreciation_method is not null and assets.status not in ('retired', 'broken')
        and not exists (select 1 from asset_depreciations d where d.asset_id = assets.id and d.period = ${period}) order by assets.id for update`;
      let made = 0;
      for (const { id } of due) {
        const { inventory_items: item, ...asset } = await tx.assets.findUniqueOrThrow({ where: { id }, include: { inventory_items: { select: { name: true, tenant_id: true } } } });
        const value = await this.share(tx, asset, end);
        // Another run may have taken this month while this one waited.
        if (value <= 0 || (await tx.asset_depreciations.count({ where: { asset_id: id, period } }))) continue;
        const [now, tenantId] = [this.records.now(), asset.tenant_id ?? item.tenant_id ?? currentUser().tenantId];
        const row = await tx.asset_depreciations.create({ data: { asset_id: id, period, amount: value, created_at: now, updated_at: now } });
        const description = `إهلاك ${period} - ${asset.asset_tag ?? ''} ${item.name}`;
        const [cost, taken] = [await this.ledger.accountOrCreate(work, tenantId, 'expenses', '5500', 'مصروف إهلاك الأصول'), await this.ledger.accountOrCreate(work, tenantId, 'assets', '1590', 'مجمع إهلاك الأصول')];
        const reference: [string, bigint] = [DEPRECIATION, row.id];
        await this.ledger.book(work, { tenantId, date: end < today ? end : today, description, narration: 'قيد تلقائي من إهلاك الأصول', reference }, [{ account: cost.id, description, debit: value, credit: 0, center: null }, { account: taken.id, description, debit: 0, credit: value, center: null }]);
        await tx.asset_depreciations.update({ where: { id: row.id }, data: { journal_entry_id: (await this.ledger.live(tx, reference))[0]!.id } });
        made++;
      }
      return made;
    }));
    return this.web.back({ success: count ? `تم قيد إهلاك ${count} أصل` : 'لا يوجد إهلاك مستحق لهذا الشهر' });
  }

  // The addresses assets had inside the stock

  @Get('inventory/assets/create') @RequirePermission(OWN_RULE)
  oldCreate(@Res() _res: Response) { const { originalUrl } = web().req; return this.web.redirect(`/assets/create${originalUrl.includes('?') ? originalUrl.slice(originalUrl.indexOf('?')) : ''}`); }
  @Get('inventory/assets/:id') @RequirePermission(OWN_RULE)
  oldShow(@Param('id') id: string, @Res() _res: Response) { return this.web.redirect(`/assets/${id}`); }
  @Get('inventory/assets/:id/edit') @RequirePermission(OWN_RULE)
  oldEdit(@Param('id') id: string, @Res() _res: Response) { return this.web.redirect(`/assets/${id}/edit`); }
}

/** App\Services\Finance\AssetDepreciationService::amountFor: equal shares of what is left, or twice the equal share of the value in the books, with the rest in the last month. */
export function depreciation({ method, months, cost, scrap, posted, times }: { method: string; months: number; cost: number; scrap: number; posted: number; times: number }): number {
  const left = Math.max(months - times, 1);
  const remaining = round(cost - posted - scrap);
  if (remaining <= 0) return 0;
  if (left === 1) return remaining;
  return round(Math.min(method === 'declining_balance' ? ((cost - posted) * 2) / months : remaining / left, remaining));
}
