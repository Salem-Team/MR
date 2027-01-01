import { Inject, Injectable, Logger } from '@nestjs/common';
import { clients, Prisma } from '@prisma/client';
import type { CurrentUser } from '../../auth/current-user';
import { UsersService } from '../../auth/users.service';
import { text } from '../../common/fields';
import { ActivityService } from '../../common/activity.service';
import { context, currentUser, web } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { setting } from '../../common/settings';
import { NotificationsService } from '../../common/notifications.service';
import { ENV, Env } from '../../config/env';
import { iso8601 } from '../../common/dates';
import { ClientScope } from './client-scope';
import { StagesService } from './stages.service';

export type Tx = Prisma.TransactionClient;
/** What a change has to do once it is stored: notifications and the audit trail. */
/** `undo`: what a failure must take back outside the database, such as stored files. */
export interface Work { tx: Tx; after: (() => Promise<unknown>)[]; undo?: (() => Promise<unknown>)[] }
export type ClientData = Omit<Prisma.clientsUncheckedUpdateInput, 'id' | 'custom_fields' | 'project_names'> & { custom_fields?: unknown; project_names?: unknown };
export interface Entry { action: string; description: string; userId?: bigint | null; old?: string | null; new?: string | null; subject?: [string, bigint?]; at?: Date }

const CLIENT = 'App\\Models\\Client';
const comparable = (value: unknown): string => JSON.stringify(value ?? null, (_, v: unknown) => (typeof v === 'bigint' ? Number(v) : v));
export const filled = (value: unknown) => value !== null && value !== undefined && /\S/.test(value as string);
/** An empty JSON column is told apart from the JSON value null. */
const stored = ({ ...data }: ClientData) => {
  for (const column of ['custom_fields', 'project_names'] as const) if (data[column] === null) data[column] = Prisma.DbNull;
  return data;
};
const LOST_REASON = 'سبب الخسارة مطلوب عند تحويل العميل المحتمل إلى خسارة';

/** Phone numbers as sign-in names: digits only, Egyptian ones without the country code. */
export function phoneLogin(value: string | null): string | null {
  const given = (value ?? '').trim().replace(/[٠-٩]/g, (d) => String(d.charCodeAt(0) - 0x660)).replace(/[۰-۹]/g, (d) => String(d.charCodeAt(0) - 0x6f0));
  const digits = given.replace(/\D/g, '').replace(/^00/, '');
  if (digits.length < 7 || digits.length > 15) return null;
  if (/^201\d{9}$/.test(digits)) return `0${digits.slice(2)}`;
  if (/^(\+|00)/.test(given)) return `+${digits}`;
  return digits.startsWith('0') ? digits : `${digits.length >= 11 ? '+' : '0'}${digits}`;
}

/** A deal moves forward along these, never back. */
const DEAL_STAGES = ['qualification', 'proposal', 'negotiation', 'won', 'lost'];

/** Every change to a client goes through here, so that the rules of App\Models\Client hold on every path. */
@Injectable()
export class ClientRecords {
  private readonly failures = new Logger('Clients');

  constructor(
    private readonly scope: ClientScope, private readonly stages: StagesService, private readonly users: UsersService, private readonly notifications: NotificationsService,
    private readonly activity: ActivityService, @Inject(ENV) private readonly env: Env,
  ) {}

  now = () => this.scope.now();
  iso = (time: Date) => iso8601(this.env.timezone, time);

  /** Runs the changes together, then sends what they announced. */
  async transaction<T>(work: (work: Work) => Promise<T>, timeout = 20_000): Promise<T> {
    const after: Work['after'] = [];
    const undo: NonNullable<Work['undo']> = [];
    const result = await context().db.$transaction((tx) => work({ tx, after, undo }), { timeout }).catch(async (error: unknown) => { for (const task of undo) await task(); throw error; });
    const { after: waiting } = context();
    if (waiting) waiting.push(...after);
    else for (const task of after) await task();
    return result;
  }

  /** Something that follows a change without being part of it: when it fails it is undone on its own and reported. */
  async attempt(work: Work, failure: string, follow: () => Promise<unknown>) {
    const planned = work.after.length;
    await work.tx.$executeRaw`savepoint follow`;
    try {
      await follow();
      await work.tx.$executeRaw`release savepoint follow`;
    } catch (error) {
      await work.tx.$executeRaw`rollback to savepoint follow`;
      work.after.length = planned;
      this.failures.error(failure, error instanceof Error ? error.stack : String(error));
    }
  }

  /** Other requests on this client wait until this one is done. */
  async lock({ tx }: Work, id: bigint): Promise<clients> {
    await tx.$queryRaw`select id from clients where id = ${id} for update`;
    return tx.clients.findUniqueOrThrow({ where: { id } });
  }

  log = ({ tx }: Pick<Work, 'tx'>, clientId: bigint, { action, description, userId, old, new: next, subject, at }: Entry) => tx.client_activities.create({ data: {
    client_id: clientId, user_id: userId === undefined ? currentUser().id || null : userId, action, description, old_value: old ?? null, new_value: next ?? null, subject_type: subject?.[0] ?? null, subject_id: subject?.[1] ?? null, created_at: at ?? this.now(),
  } });

  /** An alert in someone's list; a path only where they may follow it. */
  tell = (work: Work, userId: bigint, title: string, message: string, path: string | null) => work.after.push(() => this.notifications.send([userId], { type: 'activity', title, message, path, label: null, literal: true }));

  private notifyAssigned(work: Work, client: Pick<clients, 'id' | 'name'>, userId: bigint) {
    if (userId === currentUser().id) return;
    work.after.push(async () => {
      const account = await this.users.find(userId);
      if (account && (await this.scope.isVisible(client, account.user))) await this.notifications.send([userId], { type: 'activity', title: 'عميل مسند إليك', message: `تم إسناد العميل ${client.name} إليك`, path: `/clients/${client.id}`, label: null, literal: true });
    });
  }

  private statusKey = async (tx: Tx, id: bigint | null) => (id === null ? null : (await tx.lead_statuses.findUnique({ where: { id }, select: { key: true } }))?.key ?? null);

  /** The reason a move to "lost" needs, if the settings ask for one. */
  needsLossReason = async (statusId: bigint | null, tx: Tx = context().db) => statusId !== null && Boolean(await setting('crm.require_loss_reason')) && (await this.statusKey(tx, statusId)) === 'lost';

  private async lossBlocker(tx: Tx, id: bigint): Promise<string | null> {
    const [found] = await tx.$queryRaw<{ unpaid: boolean; contract: boolean; project: boolean }[]>`select
      exists (select 1 from invoices i where i.client_id = ${id} and i.deleted_at is null and i.status not in ('draft', 'cancelled', 'paid') and round(i.total
        - coalesce((select sum(n.amount) from credit_notes n where n.invoice_id = i.id and n.deleted_at is null and n.status = 'applied'), 0)
        - coalesce((select sum(p.amount) from payments p where p.invoice_id = i.id and p.deleted_at is null and p.status = 'completed'), 0), 2) > 0) unpaid,
      exists (select 1 from contracts c where c.client_id = ${id} and c.deleted_at is null and c.status = 'active') contract,
      exists (select 1 from projects p where p.client_id = ${id} and p.deleted_at is null and p.status not in ('completed', 'cancelled')) project`;
    return found!.unpaid ? 'عليه فواتير غير محصلة' : found!.contract ? 'له عقد نشط' : found!.project ? 'له مشروع قائم' : null;
  }

  private async checkMove(tx: Tx, client: clients, next: clients) {
    const [from, to] = [await this.statusKey(tx, client.lead_status_id), await this.statusKey(tx, next.lead_status_id)];
    const why = to === 'lost' ? await this.lossBlocker(tx, client.id) : null;
    if (why) {
      const message = `لا يمكن تحويل العميل «${next.name}» إلى خسارة لأن ${why}. حصّل أو ألغِ أولاً.`;
      throw new ValidationError({ lead_status_id: [message], error: [message] });
    }
    if (!filled(next.loss_reason) && (await this.needsLossReason(next.lead_status_id, tx))) throw new ValidationError({ loss_reason: [LOST_REASON] });
    if (from === 'lost' && !(await setting('crm.allow_reopen_lost'))) throw new ValidationError({ lead_status_id: ['لا يمكن إعادة فتح عميل مفقود (حسب إعدادات إدارة العملاء)'] });
    if (from === 'done' && !(await setting('crm.allow_leave_done'))) throw new ValidationError({ lead_status_id: ['لا يمكن نقل عميل بعد إتمام الصفقة (حسب إعدادات إدارة العملاء)'] });
    return to;
  }

  /** The client's own sign-in account. Accounts older than the link are found by email. */
  portalUser(client: Pick<clients, 'id' | 'email'>, tx: Tx = context().db) {
    const email = (client.email ?? '').trim().toLowerCase();
    const { tenantId } = currentUser();
    return tx.users.findFirst({
      where: { role: 'client', deleted_at: null, ...(tenantId === null ? {} : { tenant_id: tenantId }), OR: [{ portal_client_id: client.id }, ...(email ? [{ portal_client_id: null, email: { equals: email, mode: 'insensitive' as const } }] : [])] },
      orderBy: { portal_client_id: { sort: 'desc', nulls: 'first' } },
    });
  }

  /** The sign-in name due to this client, refused when it is missing or taken. */
  async portalLogin(client: Pick<clients, 'email' | 'phone'>, tx: Tx, current: bigint | null = null): Promise<string> {
    const byEmail = filled(client.email);
    const login = byEmail ? client.email!.trim().toLowerCase() : phoneLogin(client.phone);
    if (login === null) throw new ValidationError({ phone: ['اكتب رقم هاتف صحيح أو بريداً إلكترونياً لحساب دخول العميل'] });
    if (await tx.users.count({ where: { email: login, ...(current === null ? {} : { id: { not: current } }) } })) {
      throw new ValidationError(byEmail
        ? { email: ['يوجد مستخدم مسجّل بهذا البريد — استخدم بريداً مختلفاً أو اربط حساباً موجوداً من إدارة المستخدمين.'] }
        : { phone: ['رقم الهاتف مستخدم في حساب دخول آخر — استخدم رقماً مختلفاً أو أضف بريداً إلكترونياً.'] });
    }
    return login;
  }

  private logNote = (work: Work, id: bigint, note: string, at?: Date) => this.log(work, id, { action: 'note', description: note, ...(at ? { at } : {}) });
  /** A note written before notes were logged is kept in the log when a newer one takes its place. */
  private async keepUnloggedNote(work: Work, client: clients) {
    if (!filled(client.notes) || (await work.tx.client_activities.count({ where: { client_id: client.id, action: 'note', description: client.notes! } }))) return;
    await this.log(work, client.id, { action: 'note', description: client.notes!, userId: null, at: client.updated_at ?? this.now() });
  }
  async addNote(work: Work, client: clients, note: string): Promise<clients> {
    if (note !== client.notes) return this.update(work, client, { notes: note });
    await this.keepUnloggedNote(work, client);
    await this.logNote(work, client.id, note);
    return client;
  }

  /** Closing a sale marks its open deal as won, or adds one. */
  private async winDeal({ tx }: Work, client: clients) {
    const own = { client_id: client.id, tenant_id: client.tenant_id, deleted_at: null };
    const now = this.now();
    const open = await tx.deals.findFirst({ where: { ...own, stage: { notIn: ['won', 'lost'] } }, orderBy: { id: 'desc' }, select: { id: true } });
    if (open) await tx.deals.update({ where: { id: open.id }, data: { stage: 'won', updated_at: now } });
    else if (!(await tx.deals.count({ where: { ...own, stage: 'won' } }))) {
      await tx.deals.create({ data: {
        client_id: client.id, tenant_id: client.tenant_id, title: `صفقة ${client.name}`, stage: 'won', currency: text((await setting('crm.default_currency')) ?? 'EGP'), owner_id: client.assigned_to, created_by: currentUser().id, created_at: now, updated_at: now,
      } });
    }
  }

  /** The client's only open deal takes the quote or contract, and moves on to that stage. */
  async linkDeal({ tx }: Work, { id, client_id, tenant_id }: { id: bigint; client_id: bigint | null; tenant_id: bigint | null }, link: 'price_quote_id' | 'contract_id', stage: string) {
    if (client_id === null) return;
    const open = await tx.deals.findMany({ where: { tenant_id, client_id, stage: { notIn: ['won', 'lost'] }, deleted_at: null }, take: 2 });
    const [deal] = open;
    if (open.length !== 1 || !deal) return;
    const moves = DEAL_STAGES.indexOf(stage) > DEAL_STAGES.indexOf(deal.stage);
    if (deal[link] && !moves) return;
    await tx.deals.update({ where: { id: deal.id }, data: { [link]: deal[link] ?? id, ...(moves && { stage }), updated_at: this.now() } });
  }

  /** Closes the open stage as it stands. */
  async closeOpen(work: Work, client: clients, reason: string | null): Promise<boolean> {
    const open = await work.tx.client_assignments.findFirst({ where: { client_id: client.id, completed_at: null }, orderBy: { id: 'desc' } });
    if (!open) return false;
    const now = this.now();
    await work.tx.client_assignments.update({ where: { id: open.id }, data: { completed_at: now, updated_at: now } });
    const label = this.stages.logLabel(await this.stages.all(client.tenant_id, work.tx), open.stage);
    await this.log(work, client.id, { action: 'workflow_closed', description: `أغلق مرحلة «${label}»${reason ? `: ${reason}` : ''}` });
    return true;
  }

  /** Stores what really changed, with everything a change brings along. Returns the client as stored. */
  async update(work: Work, client: clients, given: ClientData): Promise<clients> {
    const { tx } = work;
    const changes = Object.fromEntries(Object.entries(given).filter(([key, value]) => value !== undefined && comparable(value) !== comparable(client[key as keyof clients]))) as ClientData;
    let next = { ...client, ...changes } as clients;
    const moved = 'lead_status_id' in changes;
    if (moved && next.lead_sub_status_id !== null && !(await tx.lead_sub_statuses.count({ where: { id: next.lead_sub_status_id, lead_status_id: next.lead_status_id ?? -1n } }))) {
      changes.lead_sub_status_id = null;
      next = { ...next, lead_sub_status_id: null };
    }
    if (!Object.keys(changes).length) return client;

    const status = moved ? await this.checkMove(tx, client, next) : null;
    if ('email' in changes || 'phone' in changes) {
      const portal = await this.portalUser(client, tx);
      if (portal) await tx.users.update({ where: { id: portal.id }, data: { email: await this.portalLogin(next, tx, portal.id), portal_client_id: client.id, updated_at: this.now() } });
    }
    if ('notes' in changes) await this.keepUnloggedNote(work, client);

    const saved = await tx.clients.update({ where: { id: client.id }, data: { ...stored(changes), updated_at: this.now() } as Prisma.clientsUncheckedUpdateInput });
    if ('assigned_to' in changes && saved.assigned_to) this.notifyAssigned(work, saved, saved.assigned_to);
    if (moved) {
      if (status === 'lost' && !(await this.closeOpen(work, saved, saved.loss_reason)) && filled(saved.loss_reason)) await this.log(work, saved.id, { action: 'workflow_closed', description: `سبب الخسارة: ${saved.loss_reason}` });
      const [from, to] = [client.lead_status_id, saved.lead_status_id];
      const names = new Map((await tx.lead_statuses.findMany({ where: { id: { in: [from, to].filter((id) => id !== null) } }, select: { id: true, name: true } })).map((s) => [s.id, s.name]));
      const name = (id: bigint | null) => (id === null ? undefined : names.get(id));
      work.after.push(() => this.activity.audit({ type: CLIENT, id: saved.id, action: 'lead_status_changed', before: { lead_status_id: from && Number(from) }, after: { lead_status_id: to && Number(to) }, description: null }));
      await this.log(work, saved.id, { action: 'lead_status_changed', description: `تم تغيير المرحلة${from ? ` من ${name(from) ?? '—'}` : ''} إلى ${name(to) ?? '—'}`, old: name(from) ?? null, new: name(to) ?? null });
    }
    if ('notes' in changes && filled(saved.notes)) await this.logNote(work, saved.id, saved.notes!);
    if (status === 'done') await this.winDeal(work, saved);
    return saved;
  }

  /** The next in turn, when new clients are shared out. */
  private async nextInTurn(tx: Tx, tenantId: bigint | null): Promise<bigint | null> {
    const [row] = await tx.$queryRaw<{ turn: number; team_ids: number[] | null; user_ids: number[] | null }[]>`update crm_auto_assignments set turn = turn + 1 where tenant_id = ${tenantId} and enabled returning turn::int turn, team_ids, user_ids`;
    if (!row) return null;
    const [teams, users] = [row.team_ids ?? [], row.user_ids ?? []];
    const chosen = teams.length || users.length
      ? [...users.map(BigInt), ...(await tx.crm_team_user.findMany({ where: { crm_teams: { id: { in: teams.map(BigInt) }, is_active: true } }, select: { user_id: true } })).map((m) => m.user_id)] : null;
    const pool = await tx.users.findMany({ where: { tenant_id: tenantId, status: 'active', deleted_at: null, role: { notIn: ['client', 'partner'] }, ...(chosen ? { id: { in: chosen } } : {}) }, orderBy: { id: 'asc' }, select: { id: true } });
    return pool.length ? pool[(row.turn - 1) % pool.length]!.id : null;
  }

  /** Stores a new client. `chosen` is who was asked for, rather than who the turn gave. The journey starts separately. */
  async create(work: Work, data: ClientData & { name: string }): Promise<{ client: clients; chosen: bigint | null; lost: boolean }> {
    const { tx } = work;
    const user = currentUser();
    const { _max } = await tx.clients.aggregate({ _max: { sort_order: true }, where: { deleted_at: null, ...(user.tenantId === null ? {} : { tenant_id: user.tenantId }) } });
    const chosen = (data.assigned_to as bigint | null | undefined) ?? (user.isSalesOnly ? user.id : null);
    const now = this.now();
    const status = await this.statusKey(tx, (data.lead_status_id as bigint | null | undefined) ?? null);
    const subFits = data.lead_sub_status_id ? await tx.lead_sub_statuses.count({ where: { id: data.lead_sub_status_id as bigint, lead_status_id: (data.lead_status_id as bigint | null | undefined) ?? -1n } }) : 0;
    const client = await tx.clients.create({ data: {
      ...stored(data), ...(data.lead_sub_status_id && !subFits ? { lead_sub_status_id: null } : {}), tenant_id: user.tenantId, sort_order: _max.sort_order === null ? 0 : _max.sort_order + 1,
      assigned_to: chosen ?? (await this.nextInTurn(tx, user.tenantId)), created_at: data.created_at ?? now, updated_at: now,
    } as Prisma.clientsUncheckedCreateInput });
    return { client, chosen, lost: status === 'lost' };
  }
  /** What follows a new client once its journey has started. */
  async created(work: Work, client: clients) {
    if (filled(client.notes)) await this.logNote(work, client.id, client.notes!, client.created_at!);
    if ((await this.statusKey(work.tx, client.lead_status_id)) === 'done') await this.winDeal(work, client);
  }

  /** null keeps the helpers, unless the person in charge changed. Returns whether anyone was added or removed. */
  private async syncHelpers(work: Work, client: clients, given: bigint[] | null, primaryChanged: boolean): Promise<boolean> {
    if (given === null && !primaryChanged) return false;
    const held = (await work.tx.client_helpers.findMany({ where: { client_id: client.id }, select: { user_id: true } })).map((h) => h.user_id);
    const ids = client.assigned_to ? [...new Set(given ?? held)].filter((id) => id !== client.assigned_to) : [];
    const [added, removed] = [ids.filter((id) => !held.includes(id)), held.filter((id) => !ids.includes(id))];
    if (removed.length) await work.tx.client_helpers.deleteMany({ where: { client_id: client.id, user_id: { in: removed } } });
    if (added.length) await work.tx.client_helpers.createMany({ data: added.map((userId) => ({ client_id: client.id, user_id: userId })) });
    for (const id of added) this.notifyAssigned(work, client, id);
    return added.length > 0 || removed.length > 0;
  }

  /** Sets the helpers after the client is stored, and logs any change of hands. */
  async syncAssignees(work: Work, client: clients, helperIds: bigint[] | null, previous: bigint | null) {
    const primaryChanged = previous !== client.assigned_to;
    if (!(await this.syncHelpers(work, client, helperIds, primaryChanged)) && !primaryChanged) return;
    const { tenantId } = currentUser();
    const own = { deleted_at: null, ...(tenantId === null ? {} : { tenant_id: tenantId }) };
    const primary = client.assigned_to ? (await work.tx.users.findFirst({ where: { id: client.assigned_to, ...own }, select: { name: true } }))?.name ?? `#${client.assigned_to}` : 'غير مسند';
    const helpers = (await work.tx.client_helpers.findMany({ where: { client_id: client.id, user_id: { not: client.assigned_to ?? 0n }, users: own }, select: { users: { select: { name: true } } } })).map((h) => h.users.name).join('، ');
    await this.log(work, client.id, { action: 'assignment_changed', description: `تم إسناد العميل إلى: ${primary}${helpers ? ` (مساعدين: ${helpers})` : ''}` });
  }

  async qualify(client: clients, qualified: boolean) {
    const user = currentUser();
    await this.transaction(async (work) => {
      await this.update(work, client, qualified ? { is_qualified: true, qualified_at: this.now(), qualified_by: user.id } : { is_qualified: false, qualified_at: null, qualified_by: null });
      work.after.push(() => this.activity.audit({ type: CLIENT, id: client.id, action: qualified ? 'qualified' : 'unqualified', description: null }));
    });
  }

  /** Whether this user could open the client's file. */
  mayOpen = (client: clients, user: CurrentUser) => this.scope.may('view', client, user);

  /** The totals above the list, kept two minutes by Laravel. */
  countsChanged = () => web().cache.forget(`clients_index_stats:${currentUser().tenantId ?? ''}`);
}
