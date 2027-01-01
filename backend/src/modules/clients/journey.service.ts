import { Injectable } from '@nestjs/common';
import { client_assignments, clients, Prisma, contracts, price_quotes } from '@prisma/client';
import type { CurrentUser } from '../../auth/current-user';
import { UsersService } from '../../auth/users.service';
import { text } from '../../common/fields';
import { context, currentUser } from '../../common/context';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { NotificationsService } from '../../common/notifications.service';
import { round } from '../../common/numbers';
import { Denied } from '../../web/web-errors';
import { holders } from '../crm/forms';
import { ClientRecords, filled, Tx, Work } from './records.service';
import { activeStages, COST_TYPES, currentStage, DEPARTMENTS, ENTRIES, HIDDEN_FROM_BLIND, isBaseStage, mergedInto, metaOf, MONEY_STAGES, Stages, stagesOf } from './stages';
import { StagesService } from './stages.service';

export type Meta = Record<string, unknown>;
const { sql, empty } = Prisma;
const refuse = (field: string, message: string): never => { throw new ValidationError({ [field]: [message] }); };
/** The opposite of PHP's empty(). */
export const has = (value: unknown) => Boolean(value) && value !== '0' && !(Array.isArray(value) && !value.length);
export interface Person { id: bigint; name: string }

/** A client's journey as it stood when it was read: the stages, and the rows of the ones reached. */
export class Journey {
  readonly open: client_assignments | null;
  constructor(readonly client: clients, readonly all: Stages, readonly rows: client_assignments[], private readonly helperIds: bigint[]) {
    this.open = rows.findLast((row) => !row.completed_at) ?? null;
  }

  get stages(): Stages { return stagesOf(this.all, this.client); }
  get keys() { return Object.keys(this.stages); }
  get current() { return currentStage(this.rows); }
  /** The newest row of a stage. */
  last = (stage: string) => this.rows.findLast((row) => row.stage === stage) ?? null;
  merged = (key: string) => mergedInto(this.stages, key);
  isActive = (key: string) => Boolean(this.stages[key]?.active);

  holds(user: CurrentUser, row: client_assignments | null = this.open): boolean {
    if (!row) return false;
    return row.user_id === user.id || (user.can('workflow.helpers.act') && this.helperIds.includes(user.id) && (user.seesOffer || !HIDDEN_FROM_BLIND.includes(row.stage)));
  }
  holdsStage = (user: CurrentUser, ...stages: string[]) => this.rows.some((row) => !row.completed_at && stages.includes(row.stage) && this.holds(user, row));
  /** By permission, or because the stage is theirs on this client. */
  can = (user: CurrentUser, stage: string, action: 'view' | 'act' | 'note') => user.canStage(stage, action) || this.holdsStage(user, stage);
  /** The open stage of this user, and what was merged into it. */
  held(user: CurrentUser): string[] {
    const row = this.rows.findLast((r) => !r.completed_at && this.holds(user, r));
    return row ? [row.stage, ...this.merged(row.stage)].filter((key) => user.seesOffer || !HIDDEN_FROM_BLIND.includes(key)) : [];
  }
  visible(user: CurrentUser): string[] {
    const held = this.held(user);
    const seen = (key: string) => this.isActive(key) && user.canStage(key, 'view') && (user.seesOffer || !HIDDEN_FROM_BLIND.includes(key));
    return this.keys.filter((key) => held.includes(key) || seen(key));
  }

  /** Stages before the one the journey began at: done without rows, and still open to going back to. */
  get passed(): string[] {
    const entry = this.rows.findLast((row) => has(metaOf(row).entry))?.stage;
    return entry && this.keys.includes(entry) ? this.keys.slice(0, this.keys.indexOf(entry)) : [];
  }
  /** The last stage in use before this one that the client went through. */
  previous(stage: string): string | null {
    const flow = activeStages(this.stages);
    const seen = [...this.rows.map((row) => row.stage), ...this.passed];
    return flow.slice(0, Math.max(0, flow.indexOf(stage))).findLast((key) => seen.includes(key)) ?? null;
  }
  next = (stage: string) => { const { stages, keys } = this; return keys.slice(keys.indexOf(stage) + 1).find((key) => stages[key]!.active) ?? null; };

  /** Someone who entered after the meeting has the cost type on the stage they entered at. */
  get meeting(): Meta { return (this.last('meeting')?.meta ?? this.rows.findLast((row) => filled(metaOf(row).cost_type))?.meta ?? {}) as Meta; }
  get isBoq() { return this.meeting.cost_type === 'boq'; }
  /** One fee per client: it stays after going back to the visit. */
  get visitFee() { return this.rows.findLast((row) => row.stage === 'visit' && (filled(metaOf(row).fee_amount) || has(metaOf(row).fee_free))) ?? null; }
  get price3d() { return this.rows.findLast((row) => row.stage === 'price3d' && filled(metaOf(row).price_amount)) ?? null; }
  /** The person who took the fee or wrote it down sees it, even if amounts are hidden from them. */
  seesFee(user: CurrentUser) {
    const { fee_amount: amount, fee_holder: holder, fee_by: by } = metaOf(this.visitFee);
    return !user.isMoneyBlind || !filled(amount) || [holder, by].some((id) => Number(id) === Number(user.id));
  }
}

export const mayReassign = (user: CurrentUser) => user.isAdmin || user.can('workflow.reassign');
export const mayConfirmFees = (user: CurrentUser) => !user.isMoneyBlind && (user.hasRole('accountant') || user.isAdmin || user.can('finance.payments.create'));

/** Moves clients along their journey: App\Services\ClientWorkflowService. Finishing a stage and taking its money are in JourneyCompletion. */
@Injectable()
export class JourneyService {
  constructor(private readonly records: ClientRecords, private readonly stages: StagesService, private readonly users: UsersService, private readonly notifications: NotificationsService) {}

  async load(client: clients, tx: Tx = context().db): Promise<Journey> {
    const [all, rows, helpers] = await Promise.all([
      this.stages.all(client.tenant_id, tx), tx.client_assignments.findMany({ where: { client_id: client.id }, orderBy: { id: 'asc' } }), tx.client_helpers.findMany({ where: { client_id: client.id }, select: { user_id: true } }),
    ]);
    return new Journey(client, all, rows, helpers.map((helper) => helper.user_id));
  }

  /** One change at a time per client, on the journey as it stands once the earlier one is stored. */
  change = <T>(client: Pick<clients, 'id'>, work: (journey: Journey, work: Work) => Promise<T>) => this.records.transaction(async (own) => work(await this.load(await this.records.lock(own, client.id), own.tx), own));

  label = (journey: Pick<Journey, 'all'>, stage: string) => this.stages.logLabel(journey.all, stage);
  log = (work: Work, client: Pick<clients, 'id'>, description: string, action = 'workflow_updated') => this.records.log(work, client.id, { action, description });
  setRow = ({ tx }: Work, id: bigint, data: { meta?: Meta; completed_at?: Date; user_id?: bigint; assigned_at?: Date }) => tx.client_assignments.update({ where: { id }, data: { ...data, meta: data.meta as Prisma.InputJsonValue | undefined, updated_at: this.records.now() } });

  // Who a stage goes to.
  private people = (tx: Tx, tenantId: bigint | null, where: Prisma.Sql) => tx.$queryRaw<Person[]>`
    select u.id, u.name from users u where u.deleted_at is null and u.tenant_id = ${tenantId} and u.status = 'active' and (${where})
    order by (select count(*) from client_assignments ca where ca.user_id = u.id and ca.completed_at is null), u.id`;
  private inRole = (slug: string | null) => sql`u.role = ${slug} or exists (select 1 from user_role ur join roles r on r.id = ur.role_id and r.deleted_at is null where ur.user_id = u.id and r.slug = ${slug})`;
  private holding = (slug: string) => sql`u.id in (${holders(slug)})`;
  /** Stages about money go only to people who see amounts. */
  private async trusted(stage: string, people: Person[]) {
    if (!MONEY_STAGES.includes(stage)) return people;
    const seers = await Promise.all(people.map(async ({ id }) => (await this.users.find(id))?.user.seesOffer));
    return people.filter((_, i) => seers[i]);
  }
  private doers = (tx: Tx, { client, all }: Journey, stage: string, only: Prisma.Sql = empty) => this.people(tx, client.tenant_id, sql`(${isBaseStage(stage) ? this.holding(`clients.stage.${stage}.act`) : this.inRole(all[stage]!.role)}) ${only}`);
  /** The least busy first. Admins hold every permission, and do not count as managers. */
  private async managers(tx: Tx, { client, all }: Journey, stage: string): Promise<Person[]> {
    const department = DEPARTMENTS[all[stage]?.department ?? ''];
    return department ? this.trusted(stage, await this.people(tx, client.tenant_id, this.holding(department.permission))) : [];
  }
  private async admin(tx: Tx, { client }: Journey): Promise<Person | null> {
    for (const role of ['admin', 'superadmin']) {
      const [first] = (await this.people(tx, client.tenant_id, this.inRole(role))).sort((a, b) => Number(a.id - b.id));
      if (first) return first;
    }
    return null;
  }
  /** The department's manager, who hands the stage out; without a department, the least busy person who does this work. */
  async assignee(tx: Tx, journey: Journey, stage: string): Promise<Person | null> {
    if (journey.all[stage]?.department) return (await this.managers(tx, journey, stage))[0] ?? this.admin(tx, journey);
    const people = await this.doers(tx, journey, stage);
    return (stage === 'booking' && people.find(({ id }) => id === journey.client.assigned_to)) || (people[0] ?? null);
  }
  /** The staff a department manager may choose from; null for anyone who is not limited to a department. */
  async candidates(tx: Tx, journey: Journey, user: CurrentUser): Promise<Person[] | null> {
    const stage = journey.open?.stage;
    const department = stage ? DEPARTMENTS[journey.all[stage]?.department ?? ''] : null;
    if (!stage || !department || mayReassign(user) || !user.can(department.permission)) return null;
    let people = await this.doers(tx, journey, stage);
    // Without a 2D designer the visiting engineer does the drawing.
    if (stage === 'design2d' && !people.length) people = await this.doers(tx, journey, 'visit');
    const unique = new Map([...people, ...(await this.managers(tx, journey, stage))].map((person) => [person.id, person]));
    return (await this.trusted(stage, [...unique.values()])).sort((a, b) => (a.name < b.name ? -1 : a.name > b.name ? 1 : 0));
  }
  /** The next stage and the job it goes to, without naming anyone. */
  async handover(journey: Journey, key: string) {
    const { db } = context();
    const stage = journey.stages[key]!;
    const department = DEPARTMENTS[journey.all[key]?.department ?? '']?.label ?? null;
    const job = async () => {
      if (!(await this.assignee(db, journey, key))) return 'لا يوجد موظف مناسب، تبقى بلا مسؤول';
      const role = await db.roles.findFirst({ where: { slug: stage.role ?? '', deleted_at: null }, select: { name: true, name_ar: true } });
      return role?.name_ar || role?.name || stage.role;
    };
    return { label: stage.name, department, receiver: department === null ? await job() : (await this.managers(db, journey, key)).length ? `مدير ${department}` : `الأدمن (لم يُحدَّد مدير لقسم ${department})` };
  }

  // Changes.
  async begin(work: Work, journey: Journey, stage: string, by: CurrentUser | null, given: Person | null = null, log?: string): Promise<client_assignments> {
    const { client } = journey;
    const holder = given ?? (await this.assignee(work.tx, journey, stage));
    // A stage done again starts from the values of its last attempt.
    const { fields } = metaOf(journey.last(stage));
    const now = this.records.now();
    const row = await work.tx.client_assignments.create({ data: {
      tenant_id: client.tenant_id, client_id: client.id, stage, user_id: holder?.id ?? null, assigned_at: now, created_at: now, updated_at: now, ...(has(fields) ? { meta: { fields } as Prisma.InputJsonValue } : {}),
    } });
    await this.handTo(work, journey, row, by, log ?? `فتح مرحلة «${this.label(journey, stage)}»${holder ? ` للمسؤول ${holder.name}` : ' بلا مسؤول'}`);
    if (!holder) work.after.push(() => this.notifications.important('عميل بلا مسؤول', `لا يوجد موظف مناسب لمرحلة «${this.label(journey, stage)}» للعميل ${client.name}`, `/clients/${client.id}`, 'عرض', { self: true, literal: true }));
    return row;
  }

  /** The salesperson stays the client's owner; otherwise whoever holds the stage becomes it. */
  private async handTo(work: Work, journey: Journey, row: Pick<client_assignments, 'stage' | 'user_id'>, by: CurrentUser | null, log: string) {
    const { client } = journey;
    const { tx } = work;
    const keep = row.stage !== 'booking' && client.assigned_to !== null && (await tx.$queryRaw<object[]>`select 1 from users u where u.id = ${client.assigned_to} and u.deleted_at is null and u.status = 'active' and (${this.inRole('sales')})`).length > 0;
    if (!keep && row.user_id !== null && row.user_id !== client.assigned_to) {
      await tx.clients.update({ where: { id: client.id }, data: { assigned_to: row.user_id, updated_at: this.records.now() } });
      client.assigned_to = row.user_id;
    }
    await this.log(work, client, log);
    if (row.user_id === null || row.user_id === by?.id) return;
    const queue = row.stage === 'offer' && !(await this.managers(tx, journey, 'offer')).some(({ id }) => id === row.user_id);
    this.records.tell(work, row.user_id, 'عميل في مرحلتك', row.stage === 'offer' ? `وصلك عميل في مرحلة العرض: ${client.name}` : `مرحلة «${this.label(journey, row.stage)}» للعميل ${client.name}`, queue ? '/finance/workflow-queue' : `/clients/${client.id}`);
  }

  private async markEntry(work: Work, { client }: Journey, row: client_assignments, entry: string, costType: string | null) {
    await this.setRow(work, row.id, { meta: { ...metaOf(row), entry, ...(costType ? { cost_type: costType } : {}) } });
    await this.log(work, client, `بداية الرحلة: ${ENTRIES[entry]!.label}${costType ? ` (التسعير ${COST_TYPES[costType]})` : ''}`);
  }

  /** Begins at the data stage, or further on for a client who already has designs. Does nothing while a stage is open. */
  async start(work: Work, client: clients, holderId: bigint | null = null, entry: string | null = null, costType: string | null = null) {
    const journey = await this.load(await this.records.lock(work, client.id), work.tx);
    if (journey.open) return;
    const me = currentUser();
    let holder = holderId === null ? null : await work.tx.users.findFirst({ where: { id: holderId, tenant_id: client.tenant_id, deleted_at: null }, select: { id: true, name: true } });
    const chosen = holder && (await this.users.find(holder.id))?.user;
    // A chosen salesperson takes the visit booking; the data stage goes to a moderator if there is one.
    if (chosen?.hasRole('sales') && !chosen.isSuperAdmin) {
      const mine = me.hasRole('moderator') && !me.isSuperAdmin ? await work.tx.users.findUnique({ where: { id: me.id }, select: { id: true, name: true } }) : null;
      holder = mine ?? (await this.assignee(work.tx, journey, 'data')) ?? holder;
    }
    if (!entry) return void (await this.begin(work, journey, 'data', null, holder));
    const { stage } = ENTRIES[entry]!;
    if (!journey.isActive(stage)) refuse('entry', 'مرحلة البداية لهذا الاختيار محذوفة من الرحلة');
    await this.markEntry(work, journey, await this.begin(work, journey, stage, me, stage === 'booking' ? holder : null), entry, costType);
  }

  /** Moves a client already on the way forward, by what they have. */
  enter = (client: clients, entry: string, costType: string | null) => this.change(client, async (journey, work) => {
    const { open, keys } = journey;
    if (!open && journey.rows.length) refuse('entry', 'رحلة هذا العميل اكتملت');
    const { stage } = ENTRIES[entry]!;
    if (!journey.isActive(stage) || (open && keys.indexOf(stage) <= keys.indexOf(open.stage))) refuse('entry', 'العميل وصل لهذه المرحلة أو تجاوزها؛ استخدم الإرجاع');
    // The open stage was not done: its row goes, unless something was written in it.
    if (open && has(open.meta) && Object.keys(open.meta as object).length) await this.setRow(work, open.id, { completed_at: this.records.now(), meta: { ...metaOf(open), returned: true } });
    else if (open) await work.tx.client_assignments.delete({ where: { id: open.id } });
    await this.markEntry(work, journey, await this.begin(work, journey, stage, currentUser()), entry, costType);
  });

  reassign = (client: clients, to: bigint) => this.change(client, async (journey, work) => {
    const me = currentUser();
    const { open } = journey;
    const own = await this.candidates(work.tx, journey, me);
    if (own === null && !(open && isBaseStage(open.stage) && me.canStage(open.stage, 'reassign')) && !mayReassign(me)) throw new Denied();
    if (!open) return;
    if (own && !own.some(({ id }) => id === to)) refuse('to', 'اختر موظفاً من قسمك مؤهلاً لهذه المرحلة');
    const [person, account] = await Promise.all([work.tx.users.findUniqueOrThrow({ where: { id: to }, select: { name: true, status: true, role: true, tenant_id: true } }), this.users.find(to)]);
    if (person.tenant_id !== client.tenant_id || person.status !== 'active' || person.role === 'client' || (MONEY_STAGES.includes(open.stage) && !account?.user.seesOffer)) refuse('to', 'المستخدم غير مناسب لهذه المرحلة');
    await this.setRow(work, open.id, { user_id: to, assigned_at: this.records.now() });
    await this.handTo(work, journey, { stage: open.stage, user_id: to }, me, `أعاد تعيين مرحلة «${this.label(journey, open.stage)}» إلى ${person.name}`);
  });

  /** Admins go back to any stage; whoever holds the open one only to the stage before. */
  rewind = (client: clients, stage: string) => this.change(client, async (journey, work) => {
    const me = currentUser();
    const { open, keys } = journey;
    if (!mayReassign(me) && !(isBaseStage(stage) && me.canStage(stage, 'rewind')) && !(open && journey.holds(me) && me.canStage(open.stage, 'rewind') && stage === journey.previous(open.stage))) throw new Denied();
    if (!journey.isActive(stage) || (open && keys.indexOf(stage) >= keys.indexOf(open.stage))) refuse('stage', 'مرحلة غير صالحة للإرجاع');
    if (open) await this.setRow(work, open.id, { completed_at: this.records.now(), meta: { ...metaOf(open), returned: true } });
    const last = journey.rows.findLast((row) => row.stage === stage && row.user_id !== null)?.user_id;
    // A department's stage goes back to its manager.
    const before = last && !journey.all[stage]?.department ? await work.tx.users.findFirst({ where: { id: last, deleted_at: null, status: 'active' }, select: { id: true, name: true } }) : null;
    await this.begin(work, journey, stage, me, before, `أرجع العميل إلى مرحلة «${this.label(journey, stage)}»`);
  });

  /** Merging a stage for this client: whoever stands on it moves on. The holder stays if they do that work too. */
  async move(work: Work, journey: Journey, from: string, to: string) {
    const open = journey.rows.filter((row) => !row.completed_at);
    const last = open.at(-1);
    if (last?.stage !== from) return;
    const department = journey.all[to]?.department;
    const stays = !department || department === journey.all[from]?.department;
    const [same] = stays && last.user_id !== null ? await this.trusted(to, await this.doers(work.tx, journey, to, sql`and u.id = ${last.user_id}`)) : [];
    const holder = same ?? (await this.assignee(work.tx, journey, to)) ?? (await this.admin(work.tx, journey));
    for (const row of open) await this.setRow(work, row.id, { completed_at: this.records.now(), meta: { ...metaOf(row), returned: false } });
    await this.begin(work, journey, to, currentUser(), holder, `دمج مرحلة «${this.label(journey, from)}»: انتقل العميل إلى «${this.label(journey, to)}»`);
  }

  /** The client goes no further: the journey closes where it stands. Going back to any stage opens it again. */
  end = (client: clients, stage: string, reason: string | null) => this.change(client, async (journey, work) => {
    const { open } = journey;
    if (open?.stage !== stage) return refuse('stage', 'هذه المرحلة ليست مفتوحة الآن، حدّث الصفحة');
    await this.setRow(work, open.id, { completed_at: this.records.now(), meta: { ...metaOf(open), finished: true, returned: false } });
    await this.log(work, client, `أنهى رحلة العميل عند مرحلة «${this.label(journey, stage)}»${reason ? `: ${reason}` : ''}`, 'workflow_closed');
    await this.followUp(work, journey.client);
  });

  /** The offer is with the client, so they leave the first status for "follow up". Winning is the sales team's call. */
  async followUp(work: Work, client: clients) {
    const statuses = await work.tx.lead_statuses.findMany({ where: { tenant_id: client.tenant_id, OR: [{ is_default: true }, { key: 'follow_up', is_active: true }] }, select: { id: true, key: true, is_default: true, is_active: true } });
    const next = statuses.find((status) => status.key === 'follow_up' && status.is_active);
    if (next && (client.lead_status_id === null || client.lead_status_id === statuses.find((status) => status.is_default)?.id)) await this.records.update(work, client, { lead_status_id: next.id });
  }

  /** The client's contract is running: they are a client now, and whatever the journey still had before the materials is behind them. */
  async advanceToContract(work: Work, id: bigint) {
    let client = await this.records.lock(work, id);
    if (client.status === 'prospect') client = await this.records.update(work, client, { status: 'active' });
    const journey = await this.load(client, work.tx);
    const { open, keys } = journey;
    const [from, materials] = [open ? keys.indexOf(open.stage) : -1, keys.indexOf('materials')];
    if (!open || from < 0 || materials < 0 || (from >= materials && open.stage !== 'offer')) return;
    await this.setRow(work, open.id, { completed_at: this.records.now() });
    await this.log(work, client, `تخطى مرحلة «${this.label(journey, open.stage)}» لأن العقد أصبح سارياً`);
    // What is still owed for the 3D design waits on the finance screen.
    const { price3d } = journey;
    if (price3d && !has(metaOf(price3d).paid_at)) await this.setRow(work, price3d.id, { meta: { ...metaOf(price3d), reopened_at: this.records.iso(this.records.now()) } });
    const next = keys.slice(open.stage === 'offer' ? from + 1 : materials).find((key) => journey.isActive(key));
    if (next) await this.begin(work, journey, next, currentUser());
    else await this.setRow(work, open.id, { meta: { ...metaOf(open), finished: true } });
  }

  /** Everyone who could sit with the client, the owners first. */
  async attendees(tenantId: bigint | null) {
    const users = await context().db.users.findMany({ where: { tenant_id: tenantId, status: 'active', deleted_at: null, role: { notIn: ['client', 'partner'] } }, orderBy: { name: 'asc' }, select: { id: true, name: true } });
    const rows = await Promise.all(users.map(async ({ id, name }) => ({ id, name, owner: (await this.users.find(id))!.user.isAdmin })));
    return rows.sort((a, b) => Number(b.owner) - Number(a.owner));
  }

  /** Sets the meeting, then records that it took place and how the work is priced. Only what was sent changes. */
  recordMeeting = (client: clients, { held, ...data }: Meta) => this.change(client, async (journey, work) => {
    const me = currentUser();
    const { open } = journey;
    if (open?.stage !== 'meeting') return refuse('meeting_at', 'العميل ليس في مرحلة اجتماع المالك');
    if (!mayReassign(me) && !journey.holds(me)) throw new Denied();
    const old = metaOf(open);
    const meta: Meta = { ...old, ...data };
    if (has(held)) {
      if (!filled(meta.meeting_at)) refuse('meeting_at', 'حدد موعد الاجتماع أولاً');
      meta.held_at ??= this.records.iso(this.records.now());
    }
    await this.setRow(work, open.id, { meta });
    await this.log(work, client, has(held) ? 'أكد أن اجتماع المالك تم' : 'سجّل بيانات اجتماع المالك');
    if (['meeting_at', 'attendee_id'].every((key) => text(meta[key]) === text(old[key])) || !has(meta.meeting_at) || !has(meta.attendee_id)) return;
    const mode = ({ online: ' (أونلاين)', offline: ' (أوفلاين)' } as Record<string, string>)[String(meta.meeting_mode)] ?? '';
    const attendee = BigInt(meta.attendee_id as string);
    const account = await this.users.find(attendee);
    if (account) work.after.push(async () => this.notifications.send([attendee], {
      type: 'activity', title: 'ميعاد ميتنج مع عميل', message: `تم تحديد ميعاد ميتنج هتقعد فيه مع العميل ${client.name} يوم ${String(meta.meeting_at)}${mode}${filled(meta.notes) ? ` — ${String(meta.notes)}` : ''}`,
      path: (await this.mayOpen(client, account.user)) ? `/clients/${client.id}` : null, label: null, literal: true,
    }));
  });
  private mayOpen = (client: clients, user: CurrentUser) => this.records.mayOpen(client, user);

  /** The person on the visit, or an admin. */
  mayReview = (journey: Journey, user: CurrentUser, stage = 'visit') => mayReassign(user) || journey.holdsStage(user, stage);

  recordVisitFee = (client: clients, amount: number) => this.change(client, async (journey, work) => {
    const me = currentUser();
    const { open } = journey;
    if (!this.mayReview(journey, me)) throw new Denied();
    if (open?.stage !== 'visit') return refuse('amount', 'العميل ليس في مرحلة المعاينة');
    const row = journey.visitFee ?? open;
    const { fee_free: free, ...meta } = metaOf(row);
    if (has(meta.fee_confirmed_at)) refuse('amount', 'أكد المحاسب استلام المبلغ ولا يمكن تعديله');
    if (has(free) && !me.isAdmin) refuse('amount', 'المعاينة مسجلة مجانية');
    const holder = journey.holds(me) ? me.id : meta.fee_holder ?? open.user_id ?? me.id;
    await this.setRow(work, row.id, { meta: { ...meta, fee_amount: amount, fee_holder: Number(holder), fee_by: Number(me.id), fee_at: meta.fee_at ?? dayText(this.records.now()) } });
    // Without the amount: people who may not see amounts read the log.
    await this.log(work, client, 'سجّل تحصيل رسوم المعاينة');
    await this.tellAccountants(work, client, 'رسوم معاينة بانتظار الاستلام', `رسوم معاينة العميل ${client.name} بانتظار تأكيد استلامك`);
  });
  async tellAccountants(work: Work, client: clients, title: string, message: string) {
    for (const { id } of await this.people(work.tx, client.tenant_id, this.inRole('accountant'))) this.records.tell(work, id, title, message, '/finance/workflow-queue');
  }

  waiveVisitFee = (client: clients) => this.change(client, async (journey, work) => {
    if (!currentUser().isAdmin) throw new Denied();
    const { open } = journey;
    if (open?.stage !== 'visit') return refuse('stage', 'العميل ليس في مرحلة المعاينة');
    const row = journey.visitFee ?? open;
    const { fee_amount: _a, fee_holder: _h, fee_by: _b, fee_at: _t, ...meta } = metaOf(row);
    if (has(meta.fee_confirmed_at)) refuse('stage', 'تم استلام رسوم المعاينة بالفعل');
    await this.setRow(work, row.id, { meta: { ...meta, fee_free: true } });
    await this.log(work, client, 'سجّل المعاينة مجانية');
  });

  /** The accountant sets the price of the 3D design, and corrects it until it is paid. */
  recordPrice3d = (client: clients, amount: number) => this.change(client, async (journey, work) => {
    const me = currentUser();
    if (!mayConfirmFees(me)) throw new Denied();
    if (journey.open?.stage !== 'price3d') return refuse('amount', 'العميل ليس في مرحلة عرض سعر 3D');
    const row = journey.price3d ?? journey.open;
    const meta = metaOf(row);
    if (has(meta.paid_at)) refuse('amount', 'تم استلام المبلغ ولا يمكن تعديله');
    await this.setRow(work, row.id, { meta: { ...meta, price_amount: amount, price_by: Number(me.id), price_at: meta.price_at ?? dayText(this.records.now()) } });
    await this.log(work, client, 'سجّل عرض سعر 3D');
  });

  private offers = (journey: Journey) => ({ client_id: journey.client.id, deleted_at: null, ...(currentUser().tenantId === null ? {} : { tenant_id: currentUser().tenantId }) });
  /** What the client is sent at the end: the BOQ contract, or a quote with a total. */
  async offerDocument(journey: Journey, tx: Tx = context().db): Promise<{ contract: contracts } | { quote: price_quotes } | null> {
    const newest = { where: this.offers(journey), orderBy: { id: 'desc' as const } };
    if (journey.isBoq) { const contract = await tx.contracts.findFirst({ ...newest, where: { ...newest.where, execution_type: 'boq' } }); return contract && { contract }; }
    const quote = await tx.price_quotes.findFirst(newest);
    return quote && round(Number(quote.total)) > 0 ? { quote } : null;
  }
  hasOfferDocument = async (journey: Journey) => (await this.offerDocument(journey)) !== null;
}
