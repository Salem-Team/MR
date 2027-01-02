import { Controller, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequireAnyPermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { NOT_FOUND_MESSAGE, ValidationError } from '../../common/errors';
import { amount, distinct, eachOf, every, integer, list, atLeast, nullable, oneOf, positive, required, say, sometimes, string, plainForm, formBody } from '../../common/fields';
import { Cell, Imports, words } from '../../common/imports.service';
import { float } from '../../common/numbers';
import { Screen } from '../../web/screen';
import { Denied, NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { all, any, ClientScope } from '../clients/client-scope';
import { fileUrl } from '../clients/documents';
import { JourneyCompletion } from '../clients/journey-completion.service';
import { JourneyView } from '../clients/journey-view.service';
import { Journey, JourneyService } from '../clients/journey.service';
import { ClientRecords, Work } from '../clients/records.service';
import { COST_TYPES, DEPARTMENTS, STAGE_LABELS, STAGES } from '../clients/stages';
import { StagesService } from '../clients/stages.service';
import { asked, day, Lookups, OPEN_ORDERS } from '../inventory/lookups';
import { StockSheets } from '../inventory/stock-sheets.service';
import { StockService } from '../inventory/stock.service';
import { orderedQuantity, SupplyOrders } from '../inventory/supply-orders.service';
import { SHORT, Studies } from './studies.service';

const { sql, join } = Prisma;
const [SEE, WRITE, TAKE, BRING] = [['workflow.materials.manage', 'workflow.materials.view'], ['workflow.materials.manage', 'workflow.materials.add'], ['workflow.materials.manage', 'workflow.materials.export'], ['workflow.materials.manage', 'workflow.materials.import']] as const;
const ORDER_STATES: Record<string, string> = { requested: 'مطلوب', ordered: 'تم الطلب من المورد', received: 'تم الاستلام', cancelled: 'ملغي' };
const COVER: Record<string, string> = { available: 'متوفر', partial: 'متوفر جزئياً', unavailable: 'غير متوفر' };
/** The only files and events the technical office sees: the type of a file is free text, and a price could be behind any other. */
const FILES = ['2d', '3d', 'site_visit', 'design', 'drawings'];
const EVENTS = ['workflow_updated', 'supply_order_created', 'supply_order_received', 'supply_order_cancelled', 'client_created', 'transferred_to_sales'];
interface Row { id: bigint; name: string; phone: string | null; unit_type: string | null; unit_area: unknown; assigned_at: Date | null; stage: string; person: string | null; materials: bigint; short: bigint }

/** The technical office: what each client's work needs, what is missing, and ordering it. No prices here. */
@Controller()
@Screen('signed-in')
export class TechnicalOfficeController {
  constructor(
    private readonly web: WebService, private readonly studies: Studies, private readonly scope: ClientScope, private readonly journeys: JourneyService, private readonly view: JourneyView, private readonly stages: StagesService,
    private readonly stock: StockService, private readonly supply: SupplyOrders, private readonly records: ClientRecords, private readonly lookups: Lookups, private readonly completion: JourneyCompletion, private readonly sheets: StockSheets, private readonly file: Imports,
  ) {}

  private warehouses = () => context().db.warehouses.findMany({ where: { ...this.stock.own(), is_active: true, deleted_at: null }, orderBy: { id: 'asc' }, select: { id: true, name: true, project_id: true } });
  private rows = async (where: Prisma.Sql, order: Prisma.Sql) => context().db.$queryRaw<Row[]>`select clients.id, clients.name, clients.phone, clients.unit_type, clients.unit_area, a.assigned_at, a.stage,
      (select u.name from users u where u.id = a.user_id and u.deleted_at is null and ${this.scope.own('u')}) as person, (select count(*) from client_materials m where m.client_id = clients.id and ${this.scope.own('m')}) as materials,
      (select count(*) from client_materials m where m.client_id = clients.id and m.availability <> 'available' and ${this.scope.own('m')}) as short
    from client_assignments a join clients on clients.id = a.client_id and ${await this.scope.base()} where a.completed_at is null and ${this.scope.own('a')} and (${where}) order by ${order}`;

  @Get('technical-office') @RequireAnyPermission(...SEE)
  async index(@Res() _res: Response) {
    const user = currentUser();
    const q = asked('q').trim();
    const stages = await this.stages.all(user.tenantId);
    const managed = user.can(DEPARTMENTS.technical_office!.permission) ? Object.keys(stages).filter((key) => stages[key]!.department === 'technical_office') : [];
    const others = Object.keys(STAGES).filter((key) => key !== 'materials');
    // Everyone but admins: their studies, and any added stage they hold. The head of the department follows all of its stages.
    const mine = user.isAdmin ? sql`a.stage = 'materials'` : any(sql`(${this.scope.heldBy(user)}) and a.stage not in (${join(others)})`, managed.length ? sql`a.stage in (${join(managed)})` : sql`false`);
    const like = `%${q}%`;
    const named = any(sql`clients.name like ${like}`, sql`clients.phone like ${like}`);
    const found = q ? any(named, sql`exists (select 1 from client_materials m where m.client_id = clients.id and ${this.scope.own('m')} and m.name like ${like})`) : sql`true`;
    const rows = await this.rows(all(mine, found), sql`a.assigned_at desc, a.id desc limit 200`);
    return this.web.page('TechnicalOffice/Index', {
      requests: rows.map((row) => ({
        id: row.id, name: row.name, phone: row.phone, unit_type: row.unit_type, unit_area: row.unit_area, assigned_at: row.assigned_at && day(row.assigned_at), holder: managed.length ? `${stages[row.stage]?.name ?? row.stage} · ${row.person ?? 'غير موزعة'}` : null,
        materials_count: Number(row.materials), shortage_count: Number(row.short),
      })),
      q, eligible: (await this.studies.openClients(true)).slice(0, 200), stockItems: await this.stock.options(), warehouses: await this.warehouses(), approved: await this.approvedStudies(q ? named : sql`true`),
    });
  }
  /** Finished studies, for those allowed to change them after approval. */
  private async approvedStudies(where: Prisma.Sql) {
    if (!currentUser().can('workflow.materials.edit_approved')) return [];
    const rows = await context().db.$queryRaw<{ id: bigint; name: string; phone: string | null; approved_at: Date }[]>`select clients.id, clients.name, clients.phone, max(a.completed_at) as approved_at from client_assignments a join clients on clients.id = a.client_id and ${await this.scope.base()}
      where ${this.scope.own('a')} and a.stage = 'materials' and (${where}) and exists (select 1 from client_assignments l where l.id = (select max(o.id) from client_assignments o where o.client_id = clients.id and o.stage = 'materials') and l.completed_at is not null and (l.meta::jsonb -> 'returned') = 'false'::jsonb)
      group by clients.id order by approved_at desc, clients.id desc limit 50`;
    return rows.map((row) => ({ ...row, approved_at: day(row.approved_at) }));
  }

  @Get('technical-office/overview') @RequireAnyPermission(...SEE)
  async overview(@Res() _res: Response) {
    const { db } = context();
    const user = currentUser();
    const own = { ...this.stock.own(), ...(await this.studies.own()) };
    const [open, shortages, orders] = await Promise.all([
      this.rows(all(this.studies.openStage(), user.isAdmin ? sql`true` : this.scope.heldBy(user)), sql`a.assigned_at, a.id`), db.client_materials.findMany({ where: { ...own, ...SHORT }, orderBy: { id: 'asc' } }), db.supply_orders.count({ where: { ...own, status: { in: OPEN_ORDERS } } }),
    ]);
    const requests = [...new Map([...open].reverse().map((row) => [row.id, row])).values()].reverse();
    return this.web.page('TechnicalOffice/Overview', {
      kpis: { requests: requests.length, not_started: requests.filter((row) => !row.materials).length, shortages: shortages.length, open_orders: orders },
      // The longest waiting first.
      waiting: requests.slice(0, 8).map((row) => ({ id: row.id, name: row.name, assigned_at: row.assigned_at && day(row.assigned_at), materials_count: Number(row.materials), shortage_count: Number(row.short) })),
      topMissing: [...Map.groupBy(shortages, (m) => `${m.name}|${m.unit}`).values()].map((group) => ({
        name: group[0]!.name, unit: group[0]!.unit, missing: float(group.reduce((total, m) => total + Math.max(0, Number(m.quantity.minus(m.available_qty))), 0)), clients: new Set(group.map((m) => m.client_id)).size,
      })).sort((a, b) => b.clients - a.clients).slice(0, 8),
    });
  }

  /** What is missing, and the orders for it. The inventory shows the same screen. */
  @Get(['technical-office/shortages', 'inventory/shortages']) @RequireAnyPermission(...SEE)
  shortages(@Res() _res: Response) {
    const { db } = context();
    return this.web.page('TechnicalOffice/Shortages', {
      shortages: async () => {
        const rows = await db.client_materials.findMany({ where: { ...this.stock.own(), availability: { not: 'available' } }, orderBy: { id: 'desc' }, take: 500, include: { supply_orders: { select: { number: true, status: true } } } });
        const [client, project] = await Promise.all([this.lookups.named('clients', rows.map((row) => row.client_id)), this.lookups.named('projects', rows.map((row) => row.project_id))]);
        return rows.map((m) => ({
          id: m.id, client_id: m.client_id, client: client(m.client_id)?.name ?? null, project_id: m.project_id, project: project(m.project_id)?.name ?? null, name: m.name, unit: m.unit, quantity: Number(m.quantity), missing: float(m.quantity.minus(m.available_qty)), order_number: m.supply_orders?.number ?? null, order_status: m.supply_orders?.status ?? null,
        }));
      },
      orders: () => this.shortageOrders(), suppliers: () => this.lookups.list('suppliers'), canCost: !currentUser().isMoneyBlind,
      clients: async () => (await this.studies.openClients()).slice(0, 200), stockItems: () => this.stock.options(),
      warehouses: () => this.warehouses(), projects: () => this.stock.projects(), tab: web().req.query.tab === 'orders' ? 'orders' : 'shortages',
    });
  }
  /** Clients whose materials were approved, for those allowed to change them after that. */
  private async approvedClients(ids: bigint[]): Promise<Set<bigint>> {
    if (!ids.length || !currentUser().can('workflow.materials.edit_approved')) return new Set();
    const rows = await context().db.$queryRaw<{ client_id: bigint; approved: boolean | null }[]>`select distinct on (a.client_id) a.client_id, a.completed_at is not null and (a.meta::jsonb -> 'returned') = 'false'::jsonb as approved from client_assignments a
      where ${this.scope.own('a')} and a.stage = 'materials' and a.client_id = any(${ids}::bigint[]) and not exists (select 1 from client_assignments o where o.client_id = a.client_id and o.stage = 'materials' and o.completed_at is null) order by a.client_id, a.id desc`;
    return new Set(rows.filter((row) => row.approved).map((row) => row.client_id));
  }
  private async shortageOrders() {
    const user = currentUser();
    const rows = await context().db.supply_orders.findMany({ where: this.stock.own(), orderBy: { id: 'desc' }, take: 200 });
    const before = this.supply.delayedBefore();
    const [client, supplier, materials, open, approved] = await Promise.all([
      this.lookups.named('clients', rows.map((row) => row.client_id)), this.lookups.named('suppliers', rows.map((row) => row.supplier_id)), this.supply.materials(rows), this.studies.openClients(), this.approvedClients(rows.map((row) => row.client_id)),
    ]);
    const mine = new Set(open.map((row) => row.id));
    return rows.map((row) => {
      const acts = mine.has(row.client_id) || (OPEN_ORDERS.includes(row.status) && client(row.client_id) !== null && approved.has(row.client_id));
      const own = materials.filter((m) => m.supply_order_id === row.id);
      return {
        can_act: acts, can_edit: row.status === 'requested' && (acts || user.isAdmin || row.requested_by === user.id), id: row.id, number: row.number, client: client(row.client_id)?.name ?? null, status: row.status, materials_count: own.length, supplier_id: row.supplier_id,
        requested_at: day(row.requested_at), received_at: day(row.received_at), client_id: row.client_id, notes: row.notes, supplier: supplier(row.supplier_id)?.name ?? null, is_delayed: this.supply.isDelayed(row, before),
        materials: own.map((m) => ({ id: m.id, name: m.name, unit: m.unit, qty: orderedQuantity(m) })),
      };
    });
  }

  // Excel files, in and out

  private missing = (m: { quantity: Prisma.Decimal; available_qty: Prisma.Decimal }) => Math.max(0, float(m.quantity.minus(m.available_qty)));
  @Get('technical-office/export') @RequireAnyPermission(...TAKE)
  async exportRequests(@Res() _res: Response) {
    const user = currentUser();
    const rows = await this.rows(all(this.studies.openStage(), user.isAdmin ? sql`true` : this.scope.heldBy(user)), sql`a.assigned_at desc, a.id desc`);
    return this.sheets.export('study-requests', 'طلبات الدراسة', ['العميل', 'الموبايل', 'الوحدة', 'تاريخ الاستلام', 'الخامات', 'النواقص'], rows.map((row) => [row.name, row.phone, [row.unit_type, row.unit_area].filter(Boolean).join(' · '), row.assigned_at && day(row.assigned_at), row.materials, row.short]));
  }
  @Get('technical-office/template') @RequireAnyPermission(...BRING)
  requestsTemplate(@Res() _res: Response) { return this.sheets.export('study-requests-template', 'طلبات الدراسة', ['العميل', 'الخامة', 'الوحدة', 'الكمية المطلوبة'], [['اسم العميل أو رقمه', 'جبس', 'م2', 100]]); }
  @Get('technical-office/shortages/export') @RequireAnyPermission(...TAKE)
  async exportShortages(@Res() _res: Response) {
    const rows = await context().db.client_materials.findMany({ where: { ...this.stock.own(), ...(await this.studies.own()), ...SHORT }, orderBy: { id: 'desc' }, include: { supply_orders: { select: { number: true, status: true } } } });
    const [client, project] = await Promise.all([this.lookups.named('clients', rows.map((row) => row.client_id)), this.lookups.named('projects', rows.map((row) => row.project_id))]);
    return this.sheets.export('shortages', 'النواقص', ['العميل', 'المشروع', 'الخامة', 'الوحدة', 'المطلوب', 'المتاح', 'الناقص', 'أمر التوريد', 'الحالة'], rows.map((m) => [client(m.client_id)?.name, project(m.project_id)?.name ?? '—', m.name, m.unit, m.quantity, m.available_qty, this.missing(m), m.supply_orders?.number ?? '—', ORDER_STATES[m.supply_orders?.status ?? ''] ?? 'بدون أمر']));
  }
  @Get('technical-office/shortages/template') @RequireAnyPermission(...BRING)
  shortagesTemplate(@Res() _res: Response) { return this.sheets.export('shortages-template', 'نواقص', ['العميل', 'الخامة', 'الوحدة', 'المطلوب'], [['اسم العميل', 'جبس', 'م2', 100]]); }
  @Get('technical-office/supply-orders/export') @RequireAnyPermission(...TAKE)
  async exportOrders(@Res() _res: Response) {
    const rows = await context().db.supply_orders.findMany({ where: { ...this.stock.own(), ...(await this.studies.own()) }, orderBy: { id: 'desc' }, include: { _count: { select: { client_materials: true } } } });
    const client = await this.lookups.named('clients', rows.map((row) => row.client_id));
    return this.sheets.export('supply-orders', 'أوامر التوريد', ['رقم الأمر', 'العميل', 'عدد الخامات', 'تاريخ الطلب', 'الحالة'], rows.map((row) => [row.number, client(row.client_id)?.name, row._count.client_materials, day(row.requested_at), ORDER_STATES[row.status] ?? row.status]));
  }
  @Get('technical-office/supply-orders/template') @RequireAnyPermission(...BRING)
  ordersTemplate(@Res() _res: Response) { return this.sheets.export('supply-orders-template', 'أوامر التوريد', ['العميل (اسم أو رقم)', 'الخامة (رقم أو اسم)', 'الوحدة (اختياري)'], [['اسم العميل', 'جبس', 'م2']]); }
  @Get('technical-office/:client/export') @RequireAnyPermission(...TAKE)
  async exportReview(@Res() _res: Response, @Param('client') id: string) {
    const client = await this.studies.client(id);
    await this.studies.guard(client);
    const rows = await context().db.client_materials.findMany({ where: { ...this.stock.own(), client_id: client.id }, orderBy: { id: 'asc' } });
    return this.sheets.export(`study-${client.id}`, 'حصر الخامات', ['#', 'الخامة', 'الوحدة', 'الكمية المطلوبة', 'الكمية المتاحة', 'الناقص', 'حالة التوفر'], rows.map((m, i) => [i + 1, m.name, m.unit, m.quantity, m.available_qty, this.missing(m), COVER[m.availability] ?? m.availability]));
  }
  @Get('technical-office/:client/template') @RequireAnyPermission(...BRING)
  async reviewTemplate(@Res() _res: Response, @Param('client') id: string) {
    const client = await this.studies.client(id);
    await this.studies.guard(client);
    return this.sheets.export(`study-${client.id}-template`, 'حصر الخامات', ['#', 'الخامة', 'الوحدة', 'الكمية المطلوبة'], [[1, 'جبس', 'م2', 100]]);
  }

  /** A material in each row, through the steps of its form. */
  private bring(find: (client: Cell) => Promise<Journey>, save: (work: Work, journey: Journey) => Promise<unknown>) {
    return this.file.rows(4, async ([client, name, unit, quantity]) => {
      const journey = await find(client ?? null);
      return this.file.asForm({ name, unit, quantity }, () => this.records.transaction((work) => save(work, journey)));
    });
  }
  @Post('technical-office/import') @RequireAnyPermission(...BRING)
  async importRequests(@Res() _res: Response) {
    const clients = await this.studies.openClients(true);
    return this.bring(async (key) => this.journeys.load(await this.studies.picked(clients, key, 'عميل غير موجود ضمن عملائك في مرحلة الخامات أو لديه خامات بالفعل')), (work, journey) => this.studies.add(work, journey));
  }
  @Post('technical-office/shortages/import') @RequireAnyPermission(...BRING)
  async importShortages(@Res() _res: Response) {
    const clients = await this.studies.openClients();
    return this.bring(async (key) => this.journeys.load(await this.studies.picked(clients, key)), (work, journey) => this.studies.addShortage(work, journey));
  }
  /** A material in each row, and one order for each client of the file. */
  @Post('technical-office/supply-orders/import') @RequireAnyPermission(...BRING)
  async importOrders(@Res() _res: Response) {
    const clients = await this.studies.openClients();
    return this.file.run(3, async (lines, errors) => {
      const orders = new Map<bigint, { client: Awaited<ReturnType<Studies['picked']>>; lines: Map<number, bigint> }>();
      const count = await this.file.each(lines, errors, async ([key, material, unit], line) => {
        const client = await this.studies.picked(clients, key ?? null);
        const own = await context().db.client_materials.findMany({ where: { ...this.stock.own(), client_id: client.id }, orderBy: { id: 'asc' } });
        const numbered = own.filter((m) => /^\d+$/.test(words(material)) && String(m.id) === words(material));
        const found = numbered.length ? numbered : own.filter((m) => m.name === words(material) && (unit === null || m.unit === words(unit)));
        const [m] = found;
        if (!m || found.length > 1) throw new ValidationError({ material: [m ? 'اسم الخامة مكرر، استخدم رقم الخامة' : 'خامة غير موجودة للعميل'] });
        if (m.availability === 'available' || m.supply_order_id !== null) throw new ValidationError({ material: ['خامة غير ناقصة أو عليها أمر توريد بالفعل'] });
        const order = orders.get(client.id) ?? { client, lines: new Map<number, bigint>() };
        orders.set(client.id, order);
        order.lines.set(line, m.id);
      });
      if (errors.length) return count;
      for (const { client, lines: own } of orders.values()) {
        const refused: string[] = [];
        await this.file.each(new Map([[0, client]]), refused, () => this.records.transaction((work) => this.studies.order(work, client, [...new Set(own.values())])));
        for (const said of refused) errors.push(...[...own.keys()].map((line) => said.replace('الصف 0', `الصف ${line}`)));
      }
      return count;
    });
  }
  @Post('technical-office/:client/import') @RequireAnyPermission(...BRING)
  async importReview(@Res() _res: Response, @Param('client') id: string) {
    const journey = await this.studies.guard(await this.studies.client(id));
    return this.bring(() => Promise.resolve(journey), (work) => this.studies.addRow(work, journey));
  }

  @Get('technical-office/:client') @RequireAnyPermission(...SEE)
  async show(@Res() _res: Response, @Param('client') id: string) {
    const { db } = context();
    const user = currentUser();
    const client = await this.studies.client(id);
    const journey = await this.journeys.load(client);
    const { open } = journey;
    const held = journey.held(user);
    // The head of the department opens it to hand the stage out, even while one of their staff holds it.
    const candidates = await this.journeys.candidates(db, journey, user);
    if (!held.length && !candidates && !this.studies.canEdit(journey)) throw new Denied();
    const heldStages = held.map((key) => ({ key, label: this.stages.logLabel(journey.all, key) }));
    const own = { ...this.stock.own(), client_id: client.id };
    const [materials, orders, files, events] = await Promise.all([
      db.client_materials.findMany({ where: own, orderBy: { id: 'asc' } }), db.supply_orders.findMany({ where: own, orderBy: { id: 'desc' }, include: { _count: { select: { client_materials: true } } } }), db.client_documents.findMany({ where: own, orderBy: { id: 'desc' } }),
      db.client_activities.findMany({ where: { client_id: client.id, OR: [{ action: { in: EVENTS } }, { action: 'stage_note', new_value: { in: held } }], ...(user.isMoneyBlind && { AND: ['offer', 'boq_pricing'].map((stage) => ({ description: { not: { contains: `«${STAGE_LABELS[stage]}»` } } })) }) }, orderBy: { id: 'desc' }, take: 50 }),
    ]);
    const warehouse = await this.lookups.named('warehouses', materials.map((m) => m.warehouse_id));
    const project = await this.lookups.named('projects', materials.map((m) => m.project_id));
    const rows = materials.map((m) => ({
      id: m.id, name: m.name, spec: m.spec, quantity: Number(m.quantity), unit: m.unit, availability: m.availability, available_qty: Number(m.available_qty), missing: Math.max(0, float(m.quantity.minus(m.available_qty))), supply_order_id: m.supply_order_id, note: m.note, reserved_qty: m.reserved_qty,
      warehouse_id: m.warehouse_id, warehouse: warehouse(m.warehouse_id)?.name ?? null, project_id: m.project_id, project: project(m.project_id)?.name ?? null,
    }));
    const count = (availability: string) => rows.filter((row) => row.availability === availability).length;
    // Once the client approved a 2D drawing, that one only.
    const approved = files.find((file) => file.file_type === '2d' && file.review_status === 'approved')?.id;
    const types = [...FILES, ...heldStages.map(({ label }) => label)];
    const documents = files.filter((file) => types.includes(file.file_type ?? '') && !(approved && file.file_type === '2d' && file.id !== approved)).map((file) => ({ id: file.id, name: file.name, file_type: file.id === approved ? '2D معتمد' : file.file_type, url: fileUrl(file.file_path) }));
    const holder = async (user_id: bigint | null | undefined) => (user_id ? db.users.findFirst({ where: { id: user_id, deleted_at: null, ...this.stock.own() }, select: { id: true, name: true } }) : null);
    const fields = open && held.includes(open.stage) ? this.view.fields(journey, open.stage) : [];
    const next = journey.next('materials');
    const { id: key, name, phone, unit_type, unit_location, unit_finishing, unit_area } = client;
    return this.web.page('TechnicalOffice/Review', {
      stageFields: open && fields.length ? { stage: open.stage, fields, values: this.view.values(journey, open, files) } : null, nextStage: next && (await this.journeys.handover(journey, next)), assignee: candidates ? await holder(open?.user_id) : null, assignCandidates: candidates?.map((person) => ({ id: person.id, name: person.name })) ?? null,
      canEdit: this.studies.canEdit(journey), approved: this.studies.isApproved(journey), client: { id: key, name, phone, unit_type, unit_location, unit_finishing, unit_area }, costType: COST_TYPES[String(journey.meeting.cost_type)] ?? null,
      engineer: (await holder(journey.rows.findLast((row) => row.stage === 'visit' && row.user_id !== null)?.user_id))?.name ?? null, visitFiles: documents, documents,
      activities: events.map((event) => ({ id: event.id, description: event.action === 'stage_note' ? event.old_value : event.description, created_at: event.created_at?.toISOString().slice(0, 19).replace('T', ' ') ?? null })),
      materials: rows, stockItems: await this.stock.options(), warehouses: await this.warehouses(), summary: { total: rows.length, available: count('available'), partial: count('partial'), unavailable: count('unavailable') },
      supplyOrders: orders.map((order) => ({ id: order.id, number: order.number, status: order.status, materials_count: order._count.client_materials, requested_at: day(order.requested_at) })), boqUrl: user.canBoq() ? `${web().origin}/leads/${client.id}/boq` : null,
      heldStages, canFinishStage: open !== null && open.stage !== 'materials' && held.includes(open.stage), canComplete: open?.stage === 'materials' && rows.length > 0 && rows.every((row) => row.availability === 'available' || row.supply_order_id), stages: this.steps(journey.rows),
    });
  }
  /** Three steps, and two more for those who may know that prices exist. */
  private steps(rows: { stage: string; completed_at: Date | null }[]) {
    const status = (stage: string) => { const own = rows.filter((row) => row.stage === stage); return own.some((row) => !row.completed_at) ? 'current' : own.length ? 'done' : 'upcoming'; };
    const step = (key: string, label: string, state = status(key)) => ({ key, label, status: state });
    const steps = [step('data', 'بيانات العميل'), step('visit', 'المعاينة'), step('materials', 'الدراسة الفنية')];
    return currentUser().isMoneyBlind ? steps : [...steps, step('offer', 'العرض'), step('contract', 'التنفيذ', status('offer') === 'done' ? 'current' : 'upcoming')];
  }

  // Materials

  /** A study for a client at the materials stage who has none. */
  @Post('technical-office') @RequireAnyPermission(...WRITE)
  async store(@Res() _res: Response) {
    const { client, journey } = await this.studies.chosen();
    if (await context().db.client_materials.count({ where: { ...this.stock.own(), client_id: client.id } })) throw new ValidationError({ client_id: ['العميل لديه خامات بالفعل'] });
    await this.records.transaction((work) => this.studies.add(work, journey));
    return this.web.redirect(`/technical-office/${client.id}`);
  }
  @Post('technical-office/shortages') @RequireAnyPermission(...WRITE)
  async storeShortage(@Res() _res: Response) {
    const { journey } = await this.studies.chosen();
    await this.records.transaction((work) => this.studies.addShortage(work, journey));
    return this.web.back();
  }
  @Post('technical-office/:client/materials') @RequireAnyPermission(...WRITE)
  async storeMaterial(@Res() _res: Response, @Param('client') id: string) {
    const journey = await this.studies.guard(await this.studies.client(id));
    await this.records.transaction((work) => this.studies.add(work, journey));
    return this.web.back();
  }
  @Patch('technical-office/:client/materials/:material') @RequireAnyPermission(...WRITE)
  async updateMaterial(@Res() _res: Response, @Param('client') id: string, @Param('material') material: string) {
    const client = await this.studies.client(id);
    const row = await context().db.client_materials.findFirst({ where: { ...this.stock.own(), id: BigInt(material) } });
    if (!row) throw new NotFound();
    const journey = await this.studies.guard(client);
    if (row.client_id !== client.id) throw new NotFound(NOT_FOUND_MESSAGE);
    await this.records.transaction((work) => this.studies.change(work, journey, row));
    return this.web.back();
  }

  /** Ends the study. */
  @Post('technical-office/:client/complete') @RequireAnyPermission(...WRITE)
  async complete(@Res() _res: Response, @Param('client') id: string) {
    const client = await this.studies.client(id);
    await this.studies.guard(client);
    await this.completion.complete(client, 'materials');
    return this.web.redirect(formBody().return === 'journey' ? `/leads/${client.id}?tab=journey` : '/technical-office');
  }

  // Supply orders

  @Post('technical-office/:client/supply-order') @RequireAnyPermission(...WRITE)
  async order(@Res() _res: Response, @Param('client') id: string) {
    const client = await this.studies.client(id);
    await this.studies.guard(client);
    const body = await plainForm((sent) => ({ materials: sometimes(list, atLeast(1)), ...eachOf(sent, 'materials', { '': () => sometimes(integer) }) }));
    const picked = body.materials ? Object.values(body.materials).map((value) => BigInt(value as string)) : null;
    await this.records.transaction((work) => this.studies.order(work, client, picked));
    return this.web.back();
  }

  private async openOrder(id: string) {
    const order = await context().db.supply_orders.findFirst({ where: { ...this.stock.own(), id: BigInt(id) } });
    if (!order) throw new NotFound();
    return { order, client: await this.studies.client(String(order.client_id)) };
  }
  @Patch('technical-office/supply-orders/:order') @RequireAnyPermission(...WRITE)
  async moveOrder(@Res() _res: Response, @Param('order') id: string) {
    const { order, client } = await this.openOrder(id);
    await this.studies.guard(client);
    const { status } = await plainForm({ status: required(oneOf('cancelled', 'received')) });
    await this.records.transaction((work) => (status === 'received' ? this.supply.receive(work, order.id, OPEN_ORDERS) : this.supply.cancel(work, order, 'لا يمكن تغيير حالة الأمر')));
    return this.web.back();
  }
  /** Admins and whoever asked for it may change it even after the study was approved. */
  @Put('technical-office/supply-orders/:order') @RequireAnyPermission(...WRITE)
  async editOrder(@Res() _res: Response, @Param('order') id: string) {
    const user = currentUser();
    const { order, client } = await this.openOrder(id);
    const journey = await this.journeys.load(client);
    if (!user.isAdmin && order.requested_by !== user.id && !this.studies.canEdit(journey)) throw new Refused();
    const body = await plainForm((sent) => ({
      notes: nullable(string(1000)), materials: required(list, atLeast(1)),
      ...eachOf(sent, 'materials', { id: (ids) => required(every(integer, distinct(ids))), ordered_qty: () => required(every(amount(-Infinity, 99_999_999), say('الكمية يجب أن تكون أكبر من صفر', positive))) }),
    }), { materials: 'اختر خامة واحدة على الأقل' });
    const lines = new Map(Object.values(body.materials as Record<string, { id: string; ordered_qty: string }>).map((line) => [idOf(line.id)!, Number(line.ordered_qty)]));
    await this.records.transaction((work) => this.studies.changeOrder(work, order, journey, (body.notes as string | null | undefined) ?? null, lines));
    return this.web.back();
  }
}
