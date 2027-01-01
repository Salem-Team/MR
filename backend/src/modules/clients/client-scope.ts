import { Inject, Injectable } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import type { CurrentUser } from '../../auth/current-user';
import { context, currentUser, web } from '../../common/context';
import { iso8601, plainRows, wallClockNow } from '../../common/dates';
import { setting } from '../../common/settings';
import { ENV, Env } from '../../config/env';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { NotFound, Denied, Refused } from '../../web/web-errors';
import { HIDDEN_FROM_BLIND, stagesUpTo } from './stages';
import { StagesService } from './stages.service';

export type Sql = Prisma.Sql;
const { sql, join, empty } = Prisma;
export const all = (...parts: Sql[]) => (parts.length ? join(parts.map((part) => sql`(${part})`), ' and ') : sql`true`);
/** In brackets of its own: beside an "and" written by hand, an open "or" would let rows past every other condition. */
export const any = (...parts: Sql[]) => sql`(${join(parts.map((part) => sql`(${part})`), ' or ')})`;
export const not = (part: Sql) => sql`not (${part})`;
const SIGNED_STATUSES = ['active', 'completed'];
export const SEGMENTS = ['unassigned', 'overdue', 'no_action', 'no_contact', 'duplicates'];
const DAY = 86_400_000;
/** A time for raw SQL, sent as text: as a date PostgreSQL would shift it by the connection's own zone. */
export const at = (time: Date) => sql`${time.toISOString().slice(0, 23)}::timestamp`;
/** A company with no stages yet has nothing before the one asked about. */
const past = (early: string[]) => (early.length ? sql`a.stage not in (${join(early)})` : sql`true`);

/** Which clients a user sees and how the lists narrow them, as conditions on the table `clients`. */
@Injectable()
export class ClientScope {
  constructor(private readonly stages: StagesService, @Inject(ENV) private readonly env: Env) {}

  now = () => wallClockNow(this.env.timezone);
  plain = (row: object) => plainRows(this.env.timezone, row) as Record<string, unknown>;
  iso = (time: Date) => iso8601(this.env.timezone, time);

  /** Rows of the signed-in user's company. */
  own(table: string): Sql {
    const { tenantId } = currentUser();
    return tenantId === null ? sql`true` : sql`${Prisma.raw(table)}.tenant_id = ${tenantId}`;
  }
  private assignment = (where: Sql) => sql`exists (select 1 from client_assignments a where a.client_id = clients.id and ${this.own('a')} and (${where}))`;
  private helper = (userId: bigint) => sql`exists (select 1 from client_helpers h where h.client_id = clients.id and h.user_id = ${userId})`;
  signed = () => any(
    sql`exists (select 1 from contracts c where c.client_id = clients.id and c.deleted_at is null and ${this.own('c')} and c.status in (${join(SIGNED_STATUSES)}))`,
    sql`exists (select 1 from lead_statuses l where l.id = clients.lead_status_id and ${this.own('l')} and l.key = 'done')`,
  );

  /** Left the sales stages, and nothing early or of this user is open. */
  async pastSales(user: CurrentUser): Promise<Sql> {
    const early = join(stagesUpTo(await this.stages.all(user.tenantId), 'booking'));
    return all(this.assignment(sql`a.stage not in (${early})`), not(this.assignment(sql`a.completed_at is null and (a.stage in (${early}) or a.user_id = ${user.id})`)));
  }

  /** What the user may see at all, wherever clients are read. */
  async visibleTo(user: CurrentUser): Promise<Sql> {
    if (user.isPortalClient) return sql`clients.id = ${user.clientId ?? -1n}`;
    if (!user.isSalesOnly) return sql`true`;
    const mine = any(sql`clients.assigned_to = ${user.id}`, this.helper(user.id), this.assignment(sql`a.user_id = ${user.id}`));
    return user.can('clients.view') ? mine : all(mine, any(not(await this.pastSales(user)), this.signed()));
  }

  /** Every query on clients starts from this. */
  base = async () => all(sql`clients.deleted_at is null`, this.own('clients'), await this.visibleTo(currentUser()));

  onOwnWork = (user: CurrentUser) => any(
    sql`clients.assigned_to = ${user.id}`, this.helper(user.id), this.assignment(sql`a.user_id = ${user.id}`),
    sql`exists (select 1 from projects p where p.client_id = clients.id and p.deleted_at is null and ${this.own('p')} and (p.project_manager_id = ${user.id} or p.created_by = ${user.id} or exists (
      select 1 from project_user pu join users u on u.id = pu.user_id and u.deleted_at is null where pu.project_id = p.id and pu.user_id = ${user.id})))`,
  );

  /** The lists also keep to the user's own work or branch; only others may choose a branch. */
  listed(branchId: bigint | null = null): Sql {
    const user = currentUser();
    if (user.limitedToOwnWork) return this.onOwnWork(user);
    const branch = user.branchScope ?? branchId;
    return branch === null ? sql`true` : sql`clients.branch_id = ${branch}`;
  }

  /** Still a lead: has not passed the stage that makes a client, and has not signed. */
  async potential(tenantId: bigint | null): Promise<Sql> {
    const early = stagesUpTo(await this.stages.all(tenantId), String(await setting('crm.client_stage')));
    const meta = (key: string, value: boolean) => sql`(a.meta->${key}::text)::jsonb = ${String(value)}::jsonb`;
    return all(
      this.assignment(sql`true`),
      not(this.assignment(sql`${past(early)} or (a.stage = ${early.at(-1) ?? null} and a.completed_at is not null and (${any(meta('returned', false), meta('finished', true), meta('sent_to_client', true))}))`)),
      not(this.signed()),
    );
  }

  async beforeVisit(tenantId: bigint | null): Promise<Sql> {
    const early = stagesUpTo(await this.stages.all(tenantId), 'booking');
    return all(this.assignment(sql`true`), not(this.assignment(past(early))));
  }

  /** '1' lists leads, 'all' everything, anything else the clients. */
  async bucket(value: string | null): Promise<Sql> {
    const user = currentUser();
    const potential = await this.potential(user.tenantId);
    if (value === '1') return !user.isSalesOnly || user.can('clients.view') ? potential : any(all(potential, not(await this.pastSales(user))), this.signed());
    if (!user.isAdmin && !user.can('leads.view')) return not(await this.beforeVisit(user.tenantId));
    return value === 'all' ? sql`true` : not(potential);
  }

  search(text: string): Sql {
    // A local number (0100...) must find one saved with its country code (+20100...).
    const phone = /^\d+$/.test(text) ? text.replace(/^0+/, '') || text : text;
    const like = `%${text}%`;
    return any(sql`clients.name ilike ${like}`, sql`clients.company ilike ${like}`, sql`clients.email ilike ${like}`, sql`clients.phone ilike ${`%${phone}%`}`);
  }

  async panel(params: Record<string, unknown>): Promise<Sql> {
    const text = (key: string) => (typeof params[key] === 'string' ? (params[key]) : '');
    const { db } = context();
    const { tenantId } = currentUser();
    const parts: Sql[] = [];
    if (/^\d{1,18}$/.test(text('assigned_to'))) {
      const id = BigInt(text('assigned_to'));
      parts.push(any(sql`clients.assigned_to = ${id}`, this.helper(id)));
    }
    for (const [column, type] of [['source', 'lead_source'], ['priority', 'priority']] as const) {
      const name = text(column);
      if (name && (await db.crm_options.count({ where: { type, name, ...(tenantId === null ? {} : { tenant_id: tenantId }) } }))) parts.push(sql`${Prisma.raw(`clients.${column}`)} = ${name}`);
    }
    if (text('area').trim()) parts.push(sql`clients.unit_location = ${text('area').trim()}`);
    const stage = text('stage');
    if (stage && stage in (await this.stages.all(tenantId))) parts.push(this.assignment(sql`a.completed_at is null and a.stage = ${stage}`));
    else if (stage === 'done') {
      parts.push(not(this.assignment(sql`a.completed_at is null`)), this.assignment(sql`(a.meta->'finished')::jsonb = 'true'::jsonb or (a.stage = 'offer' and (a.meta->'sent_to_client')::jsonb = 'true'::jsonb)`));
    }
    const range = this.period(text('created'));
    if (range) parts.push(sql`clients.created_at >= ${at(range[0])} and clients.created_at < ${at(range[1])}`);
    return all(...parts);
  }

  private period(name: string): [Date, Date] | null {
    const now = this.now();
    const today = new Date(now.toISOString().slice(0, 10));
    const month = (back: number) => new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth() - back, 1));
    const tomorrow = new Date(today.getTime() + DAY);
    switch (name) {
      case 'today': return [today, tomorrow];
      case 'week': return [new Date(today.getTime() - 6 * DAY), tomorrow];
      case 'month': return [month(0), month(-1)];
      case 'last_month': return [month(1), month(0)];
      default: return null;
    }
  }

  segment(name: string): Sql {
    const now = this.now();
    const week = new Date(now.getTime() - 7 * DAY);
    // Finished and lost clients need no follow-up.
    const running = sql`not exists (select 1 from lead_statuses l where l.id = clients.lead_status_id and l.key in ('done', 'lost'))`;
    switch (name) {
      case 'unassigned': return sql`clients.assigned_to is null`;
      case 'overdue': return all(running, sql`clients.follow_up_at < ${at(now)}`);
      case 'no_action': return all(running, sql`clients.follow_up_at is null`);
      case 'no_contact': return all(running, sql`clients.created_at < ${at(week)}`, sql`not exists (
        select 1 from client_activities ca where ca.client_id = clients.id and ca.created_at >= ${at(week)} and ca.action in (select o.name from crm_options o where o.type = 'activity_type' and ${this.own('o')}))`);
      case 'duplicates': return sql`exists (select 1 from (select tenant_id, phone from clients where deleted_at is null and phone <> '' group by tenant_id, phone having count(*) > 1) dup where dup.phone = clients.phone and dup.tenant_id = clients.tenant_id)`;
      default: return sql`true`;
    }
  }

  async count(where: Sql): Promise<number> {
    const [row] = await context().db.$queryRaw<{ n: bigint }[]>`select count(*) n from clients where ${where}`;
    return Number(row!.n);
  }
  async ids(where: Sql, tail: Sql = empty): Promise<bigint[]> {
    return (await context().db.$queryRaw<{ id: bigint }[]>`select clients.id from clients where ${where} ${tail}`).map((row) => row.id);
  }
  private matches = async (id: bigint, where: Sql) => (await this.count(all(sql`clients.id = ${id}`, where))) > 0;

  /** The client in the address, if this user sees it. */
  async find(id: string | bigint) {
    const key = BigInt(id);
    const client = (await this.matches(key, await this.base())) ? await context().db.clients.findUnique({ where: { id: key } }) : null;
    if (!client) throw new NotFound();
    // After the visit a sales person only reads the client's file.
    if (web().req.method !== 'GET' && (await this.isReadOnly(client))) throw new Refused();
    return client;
  }

  isPotential = async (client: { id: bigint; tenant_id: bigint | null }) => this.matches(client.id, await this.potential(client.tenant_id));
  /** A salesperson keeps seeing a client who went on to other people, but changes nothing. */
  isReadOnly = async (client: { id: bigint }, user = currentUser()) => user.isSalesOnly && (await this.matches(client.id, await this.pastSales(user)));
  isVisible = async (client: { id: bigint }, user: CurrentUser) => !(user.isSalesOnly || user.isPortalClient) || (await this.matches(client.id, await this.visibleTo(user)));

  /** Open stages this user holds: their own, or as a helper of the client who is allowed to act. */
  heldBy(user: CurrentUser, table = 'a'): Sql {
    const column = (name: string) => Prisma.raw(`${table}.${name}`);
    const helps = sql`exists (select 1 from client_helpers h where h.client_id = ${column('client_id')} and h.user_id = ${user.id})`;
    const own = sql`${column('user_id')} = ${user.id}`;
    return user.can('workflow.helpers.act') ? any(own, user.seesOffer ? helps : sql`${helps} and ${column('stage')} not in (${join(HIDDEN_FROM_BLIND)})`) : own;
  }

  private async reaches(user: CurrentUser, client: { id: bigint; tenant_id: bigint | null; branch_id: bigint | null }): Promise<boolean> {
    if (!(await this.isVisible(client, user))) return false;
    if (user.isBranchManager && (user.facts.branchId === null || user.facts.branchId !== client.branch_id)) return false;
    if (user.limitedToOwnWork && !(await this.matches(client.id, this.onOwnWork(user)))) return false;
    return client.tenant_id === null || client.tenant_id === user.tenantId;
  }
  private async mayOpen(user: CurrentUser, client: { id: bigint; tenant_id: bigint | null; branch_id: bigint | null }): Promise<boolean> {
    if (!(await this.reaches(user, client))) return false;
    if (user.isAdmin || user.isPortalClient || user.can('leads.view')) return true;
    return !(await this.matches(client.id, await this.beforeVisit(client.tenant_id))) || this.matches(client.id, this.assignment(sql`a.completed_at is null and (${this.heldBy(user)})`));
  }

  /** ClientPolicy. */
  async may(action: 'view' | 'update' | 'delete', client: { id: bigint; tenant_id: bigint | null; branch_id: bigint | null }, user = currentUser()): Promise<boolean> {
    if (user.isSuperAdmin) return true;
    if (!(action === 'view' ? user.canOpenClients : user.can(action === 'update' ? 'clients.edit' : 'clients.delete'))) return false;
    return (await this.mayOpen(user, client)) && (action === 'view' || !(await this.isReadOnly(client, user)));
  }

  /** A client for whoever may delete them, also one deleted already. */
  async findDeleted(id: string) {
    const user = currentUser();
    const key = BigInt(id);
    const client = (await this.matches(key, all(this.own('clients'), await this.visibleTo(user)))) ? await context().db.clients.findUnique({ where: { id: key } }) : null;
    if (!client) throw new NotFound(NOT_FOUND_MESSAGE);
    if (!user.isSuperAdmin && !(user.can('clients.delete') && (await this.reaches(user, client)))) throw new Denied();
    return client;
  }

  async open(id: string | bigint, action: 'view' | 'update' | 'delete' = 'view') {
    const client = await this.find(id);
    if (!(await this.may(action, client))) throw new Denied();
    return client;
  }
}
