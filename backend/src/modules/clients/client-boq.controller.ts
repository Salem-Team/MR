import { Controller, Get, Param, Put, Res } from '@nestjs/common';
import { clients, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { amount, between, date, eachOf, integer, list, maxItems, nullable, oneOf, parseDay, plainForm, required, string, text } from '../../common/fields';
import { Exports, PDF_FAILED } from '../../common/exports.service';
import type { Html } from '../../common/html';
import { PdfPrinter } from '../../common/pdf';
import { float, truthy } from '../../common/numbers';
import { setting } from '../../common/settings';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { Denied, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { saveSetting, settingsChanged } from '../crm/forms';
import { boqTotals, BoqItem, Column, columnActions, columnsOf, COLUMN_TYPES, Scope, shownItem } from './boq';
import { guideTrades } from './boq-guide';
import { ClientPapers } from './client-papers.service';
import { ClientScope } from './client-scope';
import { JourneyService } from './journey.service';
import { JourneyView } from './journey-view.service';
import { ClientRecords, filled } from './records.service';

const COLUMN_RIGHTS: Record<Scope, string> = { boq: 'clients.boq.columns', boq_guide: 'clients.boq.guide.columns' };
const MESSAGES = { 'items.*.group_name': 'اكتب اسم المجموعة قبل الحفظ', 'items.*.description': 'اكتب بيان الأعمال لكل بند', 'items.*.unit': 'اكتب الوحدة لكل بند' };
const any = amount(0, Infinity);
const percent = amount(0, 100);
type SentItem = Record<string, unknown> & { extra?: Record<string, unknown> | null };

/** A client's bill of quantities, its files and the guide to its accounts. */
@Controller('leads/:id/boq')
@Screen('signed-in')
@RequirePermission(OWN_RULE)
export class ClientBoqController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly scope: ClientScope, private readonly records: ClientRecords, private readonly journeys: JourneyService, private readonly view: JourneyView, private readonly papers: ClientPapers, private readonly exports: Exports, private readonly printer: PdfPrinter) {}

  private async open(id: string, action: 'view' | 'edit', guide = false): Promise<clients> {
    const client = await this.scope.find(id);
    if (!currentUser().canOpenClients) throw new Denied();
    if (guide && !this.mayUseGuide()) throw new Refused();
    if (!currentUser().canBoq(action)) throw new Refused();
    if (!(await this.scope.may('view', client))) throw new Denied();
    return client;
  }
  private columns = async (scope: Scope) => columnsOf(scope, await setting(`${scope}.columns`));
  private mayUseGuide = () => currentUser().can('clients.boq.guide');

  @Get()
  async show(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.open(id, 'view');
    const user = currentUser();
    const { db } = this.prisma;
    const [boq, journey] = await Promise.all([db.client_boqs.findFirst({ where: { client_id: client.id }, include: { client_boq_items: { orderBy: [{ group_no: 'asc' }, { sort: 'asc' }] } } }), this.journeys.load(client)]);
    let items: BoqItem[] = boq?.client_boq_items ?? [];
    // Before anyone starts, the technical office's quantities wait there to be priced. They are stored only when saved.
    if (!items.length) {
      items = (await db.client_materials.findMany({ where: { client_id: client.id }, orderBy: { id: 'asc' } })).map((material) => ({
        id: null, group_no: 1, group_name: 'حصر المكتب الفني', code: null, sub_statement: null, notes: null, extra: null, description: `${material.name} ${material.spec ?? ''}`.trim(), unit: material.unit, qty: material.quantity, unit_price: 0,
      }));
    }
    const rates = boq ?? { admin_pct: await setting('boq.default_admin_pct'), vat_pct: await setting('boq.default_vat_pct'), discount: 0 };
    return this.web.page('Clients/Boq', {
      client: {
        id: client.id, name: client.name, phone: client.phone, address: client.address, site: client.unit_location || client.address, project_name: ((client.project_names ?? []) as unknown[]).find(truthy) ?? null,
        cost_type: journey.meeting.cost_type ?? null, code: client.id, work_type: client.activity_type, area: client.unit_area,
      },
      contractDocumentUrl: await this.view.contractUrl(journey),
      boq: {
        id: boq?.id ?? null, number: boq?.number ?? null, issued_at: boq?.issued_at?.toISOString().slice(0, 10) ?? null, status: boq?.status ?? 'draft', admin_pct: float(rates.admin_pct), vat_pct: float(rates.vat_pct), discount: float(rates.discount),
        supervision_pct: boq?.supervision_pct ? float(boq.supervision_pct) : null, notes: boq?.notes ?? null, items: items.map(shownItem), totals: boqTotals(rates, items),
      },
      trades: [...(await guideTrades()).keys()], canEdit: user.canBoq('edit'), canGuide: this.mayUseGuide(), columns: await this.columns('boq'), guideColumns: this.mayUseGuide() ? await this.columns('boq_guide') : [],
      columnPerms: Object.fromEntries(Object.entries(COLUMN_RIGHTS).map(([scope, right]) => [scope, Object.fromEntries(['add', 'edit', 'delete'].map((action) => [action, user.can(`${right}.${action}`)]))])),
    });
  }
  private asked() { return text(web().req.query.format ?? 'pdf').toLowerCase(); }
  private async pdf(name: string, page: Html, landscape = false) {
    const bytes = await this.printer.print(page, { landscape });
    return bytes ? this.exports.send(name, 'pdf', bytes) : this.web.back({ error: PDF_FAILED });
  }
  @Get('export')
  async export(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.open(id, 'view');
    const { sections, 'sections[]': list = sections } = web().req.query;
    if (this.asked() === 'excel') return this.exports.sheets(`boq-${client.id}`, [await this.papers.boqSheet(client, list)]);
    return this.pdf(`boq-${client.id}`, await this.papers.boqPage(client, list));
  }
  @Get('guide')
  async guide(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.open(id, 'view', true);
    if (this.asked() === 'excel') return this.exports.sheets(`boq-guide-${client.id}`, [{ title: 'دليل الحسابات', ...(await this.papers.guide(client)) }]);
    const page = await this.papers.guidePage(client);
    return this.asked() === 'view' ? this.web.printed(String(page)) : this.pdf(`boq-guide-${client.id}`, page, true);
  }

  @Put()
  async update(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.open(id, 'edit');
    const body = await plainForm((form) => ({
      number: nullable(string(60)), issued_at: nullable(date), status: required(oneOf('draft', 'issued')), admin_pct: required(percent), vat_pct: required(percent), discount: nullable(any), supervision_pct: nullable(percent),
      notes: nullable(string()), work_type: nullable(string(255)), project_name: nullable(string(150)), items: nullable(list),
      ...eachOf(form, 'items', {
        group_no: () => required(integer, between(1, Infinity)), group_name: () => required(string(255)), code: () => nullable(string(60)), description: () => required(string()), unit: () => required(string(30)), qty: () => required(any),
        unit_price: () => required(any), sub_statement: () => nullable(string(255)), notes: () => nullable(string(2000)), extra: () => nullable(list),
      }),
      ...Object.fromEntries(Object.entries((form.items ?? {}) as Record<string, SentItem | null>).flatMap(([key, item]) => Object.entries(eachOf(form, `items.${key}.extra`, item?.extra ? { '': () => nullable(string(1000)) } : {})))),
    }), MESSAGES);
    const custom = (await this.columns('boq')).filter((column) => !column.system).map((column) => column.key);
    const names = ((client.project_names ?? []) as unknown[]).filter(truthy);
    names[0] = body.project_name ?? null;
    await this.records.transaction(async (work) => {
      const { tx } = work;
      // Shown at the top of the BOQ, and kept on the client so that their file agrees.
      await this.records.update(work, client, { activity_type: (body.work_type ?? null), project_names: names.filter(truthy) });
      const now = this.records.now();
      const money = (value: unknown) => (value === null || value === undefined ? null : text(value));
      const data = {
        number: (body.number ?? null) as string | null, issued_at: parseDay(body.issued_at), status: text(body.status), admin_pct: text(body.admin_pct), vat_pct: text(body.vat_pct), discount: money(body.discount) ?? 0, supervision_pct: money(body.supervision_pct),
        notes: (body.notes ?? null) as string | null, updated_at: now,
      };
      // Its number comes from its id, and an upsert would skip one.
      const old = await tx.client_boqs.findUnique({ where: { client_id: client.id }, select: { id: true } });
      const boq = old ? await tx.client_boqs.update({ where: { id: old.id }, data }) : await tx.client_boqs.create({ data: { ...data, tenant_id: client.tenant_id, client_id: client.id, created_at: now } });
      if (!filled(boq.number)) await tx.client_boqs.update({ where: { id: boq.id }, data: { number: `Q-${now.getUTCFullYear()}-${String(boq.id).padStart(4, '0')}` } });
      await tx.client_boq_items.deleteMany({ where: { client_boq_id: boq.id } });
      await tx.client_boq_items.createMany({ data: Object.values((body.items ?? {}) as Record<string, SentItem>).map((item, sort) => {
        const extra = Object.fromEntries(Object.entries(item.extra ?? {}).filter(([key, value]) => custom.includes(key) && filled(value)));
        const optional = (field: string) => (item[field] ?? null) as string | null;
        return {
          client_boq_id: boq.id, group_no: Number(item.group_no), group_name: item.group_name as string, code: optional('code'), description: item.description as string, unit: item.unit as string, qty: text(item.qty), unit_price: text(item.unit_price), sort,
          sub_statement: optional('sub_statement'), notes: optional('notes'), extra: Object.keys(extra).length ? (extra as Prisma.InputJsonValue) : Prisma.DbNull, created_at: now, updated_at: now,
        };
      }) });
    });
    return this.web.back({ success: 'تم حفظ المقايسة' });
  }

  @Put('columns')
  async saveColumns(@Res() _res: Response, @Param('id') id: string) {
    await this.open(id, 'view');
    const body = await plainForm({ scope: required(oneOf('boq', 'boq_guide')), columns: required(list, maxItems(40)) });
    const scope = body.scope as Scope;
    if (scope === 'boq_guide' && !this.mayUseGuide()) throw new Refused();
    const old = await this.columns(scope);
    const next = this.readColumns(old, Object.values(body.columns as object) as Record<string, unknown>[]);
    for (const action of columnActions(old, next)) if (!currentUser().can(`${COLUMN_RIGHTS[scope]}.${action}`)) throw new Refused();
    await saveSetting(context().db, `${scope}.columns`, next, this.records.now());
    await settingsChanged();
    return this.web.json({ columns: columnsOf(scope, next) });
  }
  private readColumns(old: Column[], sent: Record<string, unknown>[]): Column[] {
    const refuse = (message: string): never => { throw new ValidationError({ columns: [message] }); };
    const next = new Map<string, Column>();
    for (const [order, given] of sent.entries()) {
      const [key, label, type] = [text(given?.key), text(given?.label).trim(), given?.type === undefined || given.type === null ? 'text' : text(given.type)];
      if (!label || [...label].length > 60 || !COLUMN_TYPES.includes(type) || !/^[a-z][a-z0-9_]{0,39}$/.test(key) || next.has(key)) refuse('تعريف عمود غير صالح');
      const known = old.find((column) => column.key === key);
      const system = known?.system ?? false;
      next.set(key, { key, label, type: system ? known!.type : type, visible: truthy(given.visible ?? true), order, system, default: system ? '' : [...text(given.default).trim()].slice(0, 200).join('') });
      if (!known && !key.startsWith('c_')) refuse('مفتاح العمود المخصص يجب أن يبدأ بـ c_');
    }
    if (old.some((column) => column.system && !next.has(column.key))) refuse('لا يمكن حذف عمود أساسي');
    return [...next.values()];
  }
}
