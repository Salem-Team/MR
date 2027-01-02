import { Injectable } from '@nestjs/common';
import { clients, Prisma, workflow_stages } from '@prisma/client';
import type { CurrentUser } from '../../auth/current-user';
import { context, currentUser } from '../../common/context';
import { NOT_FOUND_MESSAGE, ValidationError } from '../../common/errors';
import { Check, distinct, eachOf, flag, formBody, list, matches, maxItems, nullable, oneOf, plainForm, present, required, Rule, say, string, text } from '../../common/fields';
import { setting } from '../../common/settings';
import { truthy } from '../../common/numbers';
import { NotFound, Refused } from '../../web/web-errors';
import { randomKey } from '../crm/random-key';
import { Journey, JourneyService } from './journey.service';
import { ClientRecords, Tx, Work } from './records.service';
import { activeStages, CONDITIONS, defaultFor, DEPARTMENTS, FIELD_STATES, FIELD_TYPES, flowOf, isBaseStage, JOURNEY, metaOf, STAGE_LABELS, StageField, StageOverrides, Stages, STAGES } from './stages';
import { NO_DEPARTMENT, StagesService } from './stages.service';

export const stageAbilities = (user: CurrentUser) => Object.fromEntries(['add', 'edit', 'delete', 'merge'].map((action) => [action, user.isAdmin || user.can(`clients.stages.${action}`)])) as Record<'add' | 'edit' | 'delete' | 'merge', boolean>;
const refuse = (message: string): never => { throw new ValidationError({ stage: [message] }); };
const missing = () => new NotFound(NOT_FOUND_MESSAGE);
const MESSAGES = { name: 'اسم المرحلة مطلوب', role: 'الدور المسؤول مطلوب', 'fields.*.label': 'اسم الحقل مطلوب', 'fields.*.options': 'أضف اختياراً واحداً على الأقل لحقل القائمة' };
type Body = Record<string, unknown>;
type SentField = { id?: string | null; label: string; type: string; state: string; options?: string[] | null };

/** Stages kept for all clients (`tenant`) and what one client changes about them. */
@Injectable()
export class StageEditor {
  constructor(private readonly records: ClientRecords, private readonly stages: StagesService, private readonly journeys: JourneyService) {}

  /** The company of the settings screens. */
  tenant(also?: 'add' | 'delete'): bigint {
    const user = currentUser();
    const can = stageAbilities(user);
    if (!can.edit || user.tenantId === null || (also && !can[also])) throw new Refused();
    return user.tenantId;
  }

  /** The first change turns the stages in the code into rows. */
  private async materialize(tx: Tx, tenantId: bigint) {
    if (await tx.workflow_stages.count({ where: { tenant_id: tenantId } })) return;
    const now = this.records.now();
    await tx.workflow_stages.createMany({ data: Object.keys(STAGES).map((key, position) => ({ tenant_id: tenantId, key, name: STAGE_LABELS[key]!, position, created_at: now, updated_at: now })) });
  }
  async forEveryone(tenantId: bigint, work: (tx: Tx, all: Stages) => Promise<unknown>) {
    await this.records.transaction(async ({ tx }) => { await this.materialize(tx, tenantId); await work(tx, await this.stages.all(tenantId, tx)); });
    await this.records.countsChanged();
  }
  async forClient(client: clients, needs: ('add' | 'edit' | 'delete' | 'merge')[], change: (work: Work, journey: Journey) => Promise<unknown>) {
    const can = stageAbilities(currentUser());
    if (!needs.every((need) => can[need])) throw new Refused();
    await this.records.transaction(async (work) => {
      await this.materialize(work.tx, client.tenant_id!);
      await change(work, await this.journeys.load(await this.records.lock(work, client.id), work.tx));
    });
    await this.records.countsChanged();
  }

  /** A shared stage, or one of this client's own. */
  async row(tx: Tx, tenantId: bigint, key: string, client?: Pick<clients, 'id'>): Promise<workflow_stages> {
    const row = await tx.workflow_stages.findFirst({ where: { tenant_id: tenantId, key, ...(client ? { OR: [{ client_id: null }, { client_id: client.id }] } : {}) } });
    if (!row) throw missing();
    return row;
  }
  private save = (tx: Tx, row: Pick<workflow_stages, 'id'>, data: Prisma.workflow_stagesUpdateInput) => tx.workflow_stages.update({ where: { id: row.id }, data: { ...data, updated_at: this.records.now() } });

  // One client's own version.
  private override = async ({ tx }: Work, { client }: Journey, part: keyof StageOverrides, value: object) => {
    const parts = Object.entries({ ...((client.stage_overrides ?? {}) as object), [part]: value }).filter(([, held]) => Object.keys(held).length);
    const next = parts.length ? Object.fromEntries(parts) : null;
    await tx.clients.update({ where: { id: client.id }, data: { stage_overrides: (next as Prisma.InputJsonValue | null) ?? Prisma.DbNull, updated_at: this.records.now() } });
    client.stage_overrides = next;
  };
  private part = <K extends keyof StageOverrides>({ client }: Journey, name: K) => ((client.stage_overrides ?? {}) as StageOverrides)[name];
  /** What equals the shared stage is not stored. */
  private async state(work: Work, journey: Journey, key: string, active: boolean, into: string | null = null) {
    const { [key]: _, ...states } = this.part(journey, 'state') ?? {};
    await this.override(work, journey, 'state', { ...states, ...(!active || !journey.all[key]!.active ? { [key]: { active, merged_into: into } } : {}) });
  }

  add = (client: clients) => this.forClient(client, ['add'], (work, journey) => this.addTo(work, journey));

  /** One form, one stage of its own for each chosen client: all of them, or none. */
  async addToEach(chosen: clients[]) {
    if (!stageAbilities(currentUser()).add) throw new Refused();
    await this.records.transaction(async (work) => {
      await this.materialize(work.tx, chosen[0]!.tenant_id!);
      // The same order every time, so that two of these do not wait on each other.
      for (const client of [...chosen].sort((a, b) => (a.id < b.id ? -1 : 1))) {
        const journey = await this.journeys.load(await this.records.lock(work, client.id), work.tx);
        await this.addTo(work, journey).catch((error: unknown) => {
          throw error instanceof ValidationError ? new ValidationError({ stage: [`${client.name}: ${error.message}`] }) : error;
        });
      }
    });
    await this.records.countsChanged();
  }

  private async addTo(work: Work, journey: Journey) {
    const { client } = journey;
    const sent = formBody();
    const key = truthy(sent.key) ? text(sent.key) : this.removedBase(journey.stages, sent.name);
    if (key) {
      if (!journey.stages[key]) throw missing();
      return this.state(work, journey, key, true);
    }
    const body = await this.stageForm(work.tx, client.tenant_id!, null, journey);
    const made = await this.create(work.tx, client.tenant_id!, client.id, body);
    // At the end of this client's journey, not after its place in the shared order.
    const order = this.part(journey, 'order');
    if (order?.length) await this.override(work, journey, 'order', [...order, made.key]);
  }

  change = (client: clients, key: string) => this.forClient(client, ['edit'], async (work, journey) => {
    const row = await this.row(work.tx, client.tenant_id!, key, client);
    const rules = await this.rules(work.tx, client.tenant_id!, key, journey);
    if (row.client_id) {
      const body = await plainForm(rules, MESSAGES);
      return this.save(work.tx, row, this.columns(body));
    }
    const body = await plainForm({ name: rules.name!, icon: rules.icon! }, MESSAGES);
    for (const [field, part] of [['name', 'names'], ['icon', 'icons']] as const) {
      if (!(field in body)) continue;
      const { [key]: _, ...values } = this.part(journey, part) ?? {};
      const value = body[field] as string | null;
      await this.override(work, journey, part, value !== null && value !== row[field] ? { ...values, [key]: value } : values);
    }
  });

  reorder = (client: clients) => this.forClient(client, ['edit'], async (work, journey) => {
    const active = activeStages(journey.stages);
    const keys = await this.orderedKeys(active);
    const frozen = this.frozen(journey);
    if (keys.slice(0, frozen).join() !== active.slice(0, frozen).join()) refuse('لا يمكن تغيير ترتيب المراحل التي وصل لها العميل أو تقديم مرحلة قبلها');
    const all = journey.stages;
    const order = Object.keys(all).map((key) => (all[key]!.active ? keys.shift()! : key));
    await this.override(work, journey, 'order', order.join() === Object.keys(defaultFor(journey.all, client)).join() ? [] : order);
    // The client's own stages keep the place of the shared one before them: being a lead is worked out from it.
    const rows = await work.tx.workflow_stages.findMany({ where: { tenant_id: client.tenant_id! }, select: { id: true, key: true, client_id: true, position: true } });
    let place = 0;
    for (const key of order) {
      const row = rows.find((r) => r.key === key)!;
      if (row.client_id === null) place = row.position;
      else await this.save(work.tx, row, { position: place });
    }
  });

  remove = (client: clients, key: string) => {
    const merging = truthy(text(formBody().merge_into));
    return this.forClient(client, merging ? ['delete', 'merge'] : ['delete'], async (work, journey) => {
      await this.row(work.tx, client.tenant_id!, key, client);
      await this.assertDeletable(key);
      if (!merging) {
        if (journey.rows.some((row) => row.stage === key && !row.completed_at)) refuse('لا يمكن حذف المرحلة: العميل واقف فيها الآن. أنهِها أولاً');
        return this.state(work, journey, key, false);
      }
      const targets = activeStages(journey.stages).filter((stage) => stage !== key);
      const into = (await plainForm({ merge_into: required(string(), say('اختر مرحلة عاملة أخرى للدمج فيها', oneOf(...targets))) })).merge_into as string;
      if (!journey.stages[key]!.active) refuse('المرحلة محذوفة بالفعل');
      await this.journeys.move(work, journey, key, into);
      await this.state(work, journey, key, false, into);
    });
  };

  // Shared stages.
  addShared = (tenantId: bigint) => this.forEveryone(tenantId, async (tx, all) => {
    const key = this.removedBase(all, formBody().name);
    if (key) return this.save(tx, await this.row(tx, tenantId, key), { active: true, merged_into: null });
    return this.create(tx, tenantId, null, await this.stageForm(tx, tenantId));
  });

  /** The client whose own stage this is, if the user may see them. */
  ownerOf = async (row: workflow_stages, open: (id: bigint) => Promise<clients>) => (row.client_id ? open(row.client_id) : null);

  rename = (tenantId: bigint, key: string, open: (id: bigint) => Promise<clients>) => this.forEveryone(tenantId, async (tx) => {
    const row = await this.row(tx, tenantId, key);
    const owner = await this.ownerOf(row, open);
    const { name } = await this.rules(tx, tenantId, key, owner ? await this.journeys.load(owner, tx) : undefined);
    await this.save(tx, row, { name: (await plainForm({ name: name! }, MESSAGES)).name as string });
  });

  removeShared = (tenantId: bigint, key: string) => this.forEveryone(tenantId, async (tx) => {
    const row = await this.row(tx, tenantId, key);
    if (row.client_id) throw missing();
    await this.assertDeletable(key, true);
    if (await tx.client_assignments.count({ where: { tenant_id: tenantId, stage: key, completed_at: null } })) refuse('لا يمكن حذف المرحلة: يوجد عملاء فيها الآن. أنهِ مرحلتهم أولاً');
    await this.save(tx, row, { active: false });
  });

  reorderShared = (tenantId: bigint) => this.forEveryone(tenantId, async (tx) => {
    const every = await tx.workflow_stages.findMany({ where: { tenant_id: tenantId }, orderBy: [{ position: 'asc' }, { id: 'asc' }] });
    const shared = every.filter((row) => !row.client_id);
    const keys = await this.orderedKeys(shared.filter((row) => row.active).map((row) => row.key));
    // A removed stage keeps its place, to come back to it.
    const places = new Map(shared.map((row, i) => [row.active ? keys.shift()! : row.key, i]));
    let before = 0;
    for (const row of every) {
      if (!row.client_id) before = places.get(row.key)!;
      const position = before;
      if (position !== row.position) await this.save(tx, row, { position });
    }
  });

  async saveFields(tenantId: bigint, key: string, open: (id: bigint) => Promise<clients>) {
    if (!(await this.stages.all(tenantId))[key]) throw missing();
    const { department, role } = await this.rules(context().db, tenantId, key);
    const conditions = CONDITIONS[key] ?? {};
    const body = await plainForm((sent) => ({
      ...this.fieldRules(sent, present), conditions: present(list), ...eachOf(sent, 'conditions', { key: () => required(oneOf(...Object.keys(conditions))), label: () => nullable(string(100)), on: () => required(flag) }),
      department: department!, ...(isBaseStage(key) ? {} : { role: { ...role!, presence: 'filled' as const } }),
    }), MESSAGES);
    await this.records.transaction(async ({ tx }) => {
      await this.materialize(tx, tenantId);
      const row = await this.row(tx, tenantId, key);
      await this.ownerOf(row, open);
      const old = ((row.config ?? {}) as { fields?: StageField[] }).fields;
      const changed = Object.values(body.conditions as object).flatMap(({ key: name, label, on }: { key: string; label?: string | null; on: unknown }) => {
        const values = { ...(truthy(on) ? {} : { off: true }), ...(label && label !== conditions[name] ? { label } : {}) };
        return Object.keys(values).length ? [[name, values] as const] : [];
      });
      await this.save(tx, row, {
        config: { fields: this.fields(body.fields, old), conditions: changed.length ? Object.fromEntries(changed) : [] } as unknown as Prisma.InputJsonValue,
        ...('department' in body ? { department: (body.department as string | null) ?? NO_DEPARTMENT } : {}), ...(!isBaseStage(key) && 'role' in body ? { role: body.role as string } : {}),
      });
    });
  }

  /** How many stages, from the start to the last one reached, may not move. */
  frozen(journey: Journey): number {
    const touched = journey.rows.filter((row) => !row.completed_at || !truthy(metaOf(row).returned)).map((row) => row.stage);
    const { stages, keys } = journey;
    return keys.slice(0, keys.findLastIndex((key) => touched.includes(key)) + 1).filter((key) => stages[key]!.active).length;
  }

  private async assertDeletable(key: string, everyone = false) {
    if (key === 'data') refuse('مرحلة البيانات هي بداية الرحلة ولا يمكن حذفها');
    if ((everyone || key !== 'booking') && key === (await setting('crm.client_stage'))) refuse('هذه المرحلة تحوّل المحتمل إلى عميل. اختر مرحلة أخرى من إعدادات إدارة العملاء أولاً');
  }

  /** Naming a removed built-in stage brings it back, because its name is reserved. An added one does not come back. */
  private removedBase = (all: Stages, name: unknown) => Object.keys(all).find((key) => !all[key]!.active && isBaseStage(key) && [all[key]!.name, STAGE_LABELS[key]].includes(name as string)) ?? null;

  private async orderedKeys(active: string[]): Promise<string[]> {
    const { keys } = await plainForm((sent) => ({ keys: required(list), ...eachOf(sent, 'keys', { '': (all) => required(string(), distinct(all)) }) }));
    const given = Object.values(keys as object) as string[];
    if (given.length !== active.length || given.some((key) => !active.includes(key)) || given[0] !== 'data') refuse('ترتيب غير صالح: البيانات أولاً وكل المراحل مرة واحدة. حدّث الصفحة');
    return given;
  }

  private columns = (body: Body) => Object.fromEntries(['name', 'role', 'icon', 'department'].filter((key) => key in body).map((key) => [key, body[key]]));
  private async create(tx: Tx, tenantId: bigint, clientId: bigint | null, body: Body) {
    const { _max } = await tx.workflow_stages.aggregate({ _max: { position: true }, where: { tenant_id: tenantId } });
    const now = this.records.now();
    return tx.workflow_stages.create({ data: {
      ...this.columns(body), name: body.name as string, tenant_id: tenantId, client_id: clientId, key: `c_${randomKey(10)}`, position: (_max.position ?? 0) + 1,
      config: { fields: this.fields(body.fields), conditions: [] } as unknown as Prisma.InputJsonValue, created_at: now, updated_at: now,
    } });
  }

  /** A field of another type gets a new id: its old values stay stored and are not read as the new type. An amount never changes type, because accounting follows its id. */
  private fields(sent: unknown, old: StageField[] = []): StageField[] {
    return (Object.values(sent ?? {}) as SentField[]).map((field) => {
      const before = old.find((held) => held.id === field.id);
      const type = before?.type === 'money' ? 'money' : field.type;
      return { id: before?.type === type ? before.id : `f_${randomKey(8)}`, label: field.label, type, state: field.state, options: type === 'choice' ? [...new Set(field.options ?? [])] : [] };
    });
  }
  private fieldRules(sent: Body, presence: (...checks: Check[]) => Rule): Record<string, Rule> {
    const sentFields = (sent.fields ?? {}) as Record<string, { type?: unknown }>;
    return {
      fields: presence(list, maxItems(30)),
      ...eachOf(sent, 'fields', {
        id: (all) => nullable(string(), matches(/^f_[a-z0-9]{8}$/), distinct(all)), label: () => required(string(100)), type: () => required(oneOf(...Object.keys(FIELD_TYPES))), state: () => required(oneOf(...Object.keys(FIELD_STATES))),
      }),
      ...Object.fromEntries(Object.keys(sentFields).map((i) => [`fields.${i}.options`, (sentFields[i]?.type === 'choice' ? required : nullable)(list, maxItems(50))])),
      ...Object.assign({}, ...Object.keys(sentFields).map((i) => eachOf(sent, `fields.${i}.options`, { '': () => required(string(100)) }))) as Record<string, Rule>,
    };
  }
  private stageForm = async (tx: Tx, tenantId: bigint, key: string | null = null, journey?: Journey) => {
    const rules = await this.rules(tx, tenantId, key, journey);
    return plainForm((sent) => ({ ...rules, ...this.fieldRules(sent, nullable) }), MESSAGES);
  };

  /** Built-in names are reserved: they are file types, and hiding amounts in the log depends on them. */
  private async rules(tx: Tx, tenantId: bigint, key: string | null = null, journey?: Journey): Promise<Record<string, Rule>> {
    const all = await this.stages.all(tenantId, tx);
    const inUse = journey ? Object.fromEntries(Object.entries(journey.stages).filter(([, stage]) => stage.active)) : flowOf(all);
    const names = Object.keys(inUse).filter((other) => other !== key).map((other) => inUse[other]!.name);
    const reserved = [...Object.values(STAGE_LABELS), ...Object.values(JOURNEY), '2d', '3d'].filter((name) => key === null || name !== STAGE_LABELS[key]);
    const roles = await tx.roles.findMany({ where: { is_active: true, slug: { not: 'client' }, deleted_at: null }, select: { slug: true } });
    // One of the department's roles, or the one the stage already had.
    const fits: Check = (role) => {
      const allowed = DEPARTMENTS[text(formBody().department)]?.roles;
      return allowed && !allowed.includes(role as string) && role !== (key === null ? null : all[key]?.role) ? 'الدور لا يتبع القسم المختار' : null;
    };
    return {
      name: required(string(60), (name) => {
        const wrong = [/[«»]/.test(name as string) && 'الاسم لا يقبل العلامتين « »', reserved.includes(name as string) && 'الاسم محجوز، اختر اسماً آخر', names.includes(name as string) && 'الاسم مستخدم لمرحلة أخرى'].filter((message) => message !== false);
        return wrong.length ? wrong : null;
      }),
      role: required(string(), say('دور غير صالح', oneOf(...roles.map((role) => role.slug))), fits), icon: nullable(string(60), matches(/^tabler-[a-z0-9-]+$/)), department: nullable(string(), say('قسم غير صالح', oneOf(...Object.keys(DEPARTMENTS)))),
    };
  }
}
