import { Injectable } from '@nestjs/common';
import { Prisma, projects, tasks } from '@prisma/client';
import { ActivityService } from '../../common/activity.service';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { round } from '../../common/numbers';
import { setting } from '../../common/settings';
import { TenantPrisma } from '../../prisma/databases';
import { NotFound, Refused } from '../../web/web-errors';
import { boqTotals } from '../clients/boq';
import { all, ClientScope, Sql } from '../clients/client-scope';
import type { Tx, Work } from '../clients/records.service';
import { NAMED, ROSTER } from '../crm/people';
import { askedId, DAY } from '../inventory/lookups';
import { StockService } from '../inventory/stock.service';

const { sql, join } = Prisma;
export const PROJECT = 'App\\Models\\Project';
export interface Person { id: bigint; name: string }
export interface Member extends Person { email: string }
interface TeamRow extends Member { project_id: bigint; role: string | null; created_at: Date | null; updated_at: Date | null }
export interface Client extends Person { company: string | null; branch_id: bigint | null; branch: Person | null }
type Progress = Pick<tasks, 'id' | 'project_id' | 'status' | 'progress'>;
/** A project with what most screens show of it. */
export type Loaded = projects & { client: Client | null; manager: Member | null; team: TeamRow[]; tasks: Progress[]; contracts_exists: boolean };

export const seesContracts = () => currentUser().can('work.contracts.view') && !currentUser().isMoneyBlind;
export const seesActual = () => !currentUser().isMoneyBlind && currentUser().can('finance.expenses.view');
/** The budget of a project with a contract is the contract's value. */
export const hidesBudget = ({ contracts_exists: has }: Pick<Loaded, 'contracts_exists'>) => has && !seesContracts();
export const url = (path: string) => web().origin + path;
export const day = (value: Date | null) => value && dayText(value);
/** `{}` of PHP: an empty list. */
export const mapOrList = (entries: (readonly [string, unknown])[]) => (entries.length ? Object.fromEntries(entries) : []);
/** How often each value comes up, under the value. */
export function counted(values: string[]) {
  const counts = new Map<string, number>();
  for (const value of values) counts.set(value, (counts.get(value) ?? 0) + 1);
  return counts;
}
/** The average of its tasks, without the cancelled ones; its own number while it has none. */
export const progressOf = (project: Pick<projects, 'progress'>, rows: Pick<tasks, 'progress'>[]) => (rows.length ? Math.max(0, Math.min(100, round(rows.reduce((total, row) => total + row.progress, 0) / rows.length, 0))) : project.progress);
export const shownProgress = (project: Loaded) => (project.status === 'completed' ? 100 : progressOf(project, project.tasks));

/** Which projects a user works with and what belongs to them: App\Models\Project. */
@Injectable()
export class Projects {
  constructor(private readonly prisma: TenantPrisma, private readonly scope: ClientScope, private readonly stock: StockService, private readonly activity: ActivityService) {}

  now = () => this.scope.now();
  today = () => dayText(this.now());
  iso = (time: Date) => this.scope.iso(time);
  own = (table: string) => this.scope.own(table);
  live = () => all(sql`projects.deleted_at is null`, this.own('projects'));
  /** What the lists show, as a condition on `projects`. */
  visible = (): Sql => all(this.live(), currentUser().isPortalClient ? sql`projects.client_id = ${currentUser().clientId ?? -1n}` : currentUser().limitedToOwnProjects ? this.stock.ownProjects() : sql`true`);
  /** The project has a client this user sees, who meets the condition on `clients`. */
  client = async (where: Sql) => sql`exists (select 1 from clients where clients.id = projects.client_id and ${await this.scope.base()} and (${where}))`;

  rows = (where: Sql, tail: Sql = Prisma.empty) => context().db.$queryRaw<projects[]>`select projects.* from projects where ${where} ${tail}`;
  private async is(id: bigint, where: Sql) { return (await context().db.$queryRaw<unknown[]>`select 1 from projects where projects.id = ${id} and ${where}`).length > 0; }
  /** The project in the address, if this user works with it. */
  async open(id: string): Promise<projects> {
    const project = await this.prisma.db.projects.findFirst({ where: { id: BigInt(id) } });
    if (!project) throw new NotFound();
    if (!(await this.is(project.id, this.visible()))) throw new Refused('Unauthorized: لا يمكنك الوصول إلى هذا المشروع.');
    return project;
  }
  /** Listens to the project's conversation: whoever sees the project, or works on it without the permission to open it. */
  talksIn = (id: bigint) => (currentUser().isPortalClient || currentUser().can('work.projects.view') ? this.is(id, this.visible()) : this.takesPart(id));
  /** Manages the project or is on its team. */
  takesPart = (id: bigint) => this.is(id, all(this.live(), this.stock.ownProjects()));

  async clients(ids: (bigint | null)[]): Promise<Map<bigint, Client>> {
    const wanted = [...new Set(ids)].filter((id) => id !== null);
    if (!wanted.length) return new Map();
    const rows = await context().db.$queryRaw<Client[]>`select id, name, company, branch_id from clients where id in (${join(wanted)}) and ${await this.scope.base()}`;
    const branches = await this.prisma.db.branches.findMany({ where: { id: { in: rows.flatMap((row) => row.branch_id ?? []) } }, select: NAMED });
    return new Map(rows.map((row) => [row.id, { ...row, branch: branches.find((branch) => branch.id === row.branch_id) ?? null }]));
  }
  async users(ids: (bigint | null)[]): Promise<Map<bigint, Member>> {
    const wanted = [...new Set(ids)].filter((id) => id !== null);
    return new Map((wanted.length ? await this.prisma.db.users.findMany({ where: { id: { in: wanted } }, select: { ...NAMED, email: true } }) : []).map((user) => [user.id, user]));
  }
  private team = (ids: bigint[]) => context().db.$queryRaw<TeamRow[]>`select u.id, u.name, u.email, pu.project_id, pu.role, pu.created_at, pu.updated_at from project_user pu join users u on u.id = pu.user_id and u.deleted_at is null and ${this.own('u')}
    where pu.project_id in (${join(ids)}) order by pu.id`;

  async load(rows: projects[]): Promise<Loaded[]> {
    if (!rows.length) return [];
    const ids = rows.map((row) => row.id);
    const [clients, managers, team, list, contracts] = await Promise.all([
      this.clients(rows.map((row) => row.client_id)), this.users(rows.map((row) => row.project_manager_id)), this.team(ids),
      this.prisma.db.tasks.findMany({ where: { project_id: { in: ids }, status: { not: 'cancelled' } }, orderBy: { id: 'asc' }, select: { id: true, project_id: true, status: true, progress: true } }),
      this.prisma.db.contracts.findMany({ where: { project_id: { in: ids } }, distinct: ['project_id'], select: { project_id: true } }),
    ]);
    const [teams, work, signed] = [Map.groupBy(team, (member) => member.project_id), Map.groupBy(list, (task) => task.project_id), new Set(contracts.map((contract) => contract.project_id))];
    return rows.map((row) => ({
      ...row, client: clients.get(row.client_id!) ?? null, manager: managers.get(row.project_manager_id!) ?? null, team: teams.get(row.id) ?? [], tasks: work.get(row.id) ?? [], contracts_exists: signed.has(row.id),
    }));
  }

  /** The manager and the team, the only people its tasks may go to. */
  assignable({ manager, team }: Pick<Loaded, 'manager' | 'team'>): Member[] {
    const people = new Map([...(manager ? [manager] : []), ...team].map(({ id, name, email }) => [id, { id, name, email }]));
    return [...people.values()].sort((a, b) => (a.name < b.name ? -1 : a.name > b.name ? 1 : 0));
  }
  /** Projects by name, with the people their tasks may go to. */
  async withAssignable(where: Sql) {
    const rows = await this.load(await this.rows(where, sql`order by projects.name`));
    return rows.map((row) => ({ id: row.id, name: row.name, code: row.code, client_id: row.client_id, assignable_users: this.assignable(row) }));
  }
  /** Clients to choose from, in the order of their register. One that is already chosen is always among them. */
  async pickClients(include: bigint | null) {
    const rows = await context().db.$queryRaw<{ id: bigint; name: string; company: string | null; email: string | null; sort_order: number }[]>`
      select id, name, company, email, sort_order from clients where ${await this.scope.base()} and (${this.scope.listed(askedId('branch_id'))} or id is not distinct from ${include}::bigint) order by sort_order, id`;
    return rows.map((row) => ({ ...row, client_number: row.sort_order + 1 }));
  }
  roster = () => this.prisma.db.users.findMany({ where: ROSTER, orderBy: { name: 'asc' }, select: NAMED });

  /** How late a task is, and its code, as every task carries them. */
  async taskFacts() {
    const [prefix, open] = [await setting('projects.task_prefix'), await setting('projects.non_overdue_statuses')];
    const now = this.now();
    const today = new Date(this.today());
    const late = ({ due_date: due, status }: { due_date?: Date | null; status: string }) => Boolean(due && due < today && !(open as string[]).includes(status));
    return {
      late, prefix: String(prefix),
      of: (task: Pick<tasks, 'id' | 'status'> & Partial<Pick<tasks, 'due_date' | 'created_at'>>) => ({
        is_overdue: late(task), overdue_days: late(task) ? Math.round((today.getTime() - task.due_date!.getTime()) / DAY) : 0,
        code: `${prefix as string}${(task.created_at ?? now).getUTCFullYear()}-${String(task.id).padStart(4, '0')}`,
      }),
    };
  }

  // Changes

  /** The client's bill of quantities with its lines, for whoever sees the client. */
  async estimateOf(clientId: bigint | null, tx: Tx = context().db) {
    const boq = clientId !== null && (await this.clients([clientId])).size ? await tx.client_boqs.findUnique({ where: { client_id: clientId } }) : null;
    return boq && { boq, items: await tx.client_boq_items.findMany({ where: { client_boq_id: boq.id }, orderBy: [{ group_no: 'asc' }, { sort: 'asc' }] }) };
  }
  newestEstimate = (work: Work, id: bigint) => this.prisma.within(work.tx).project_boqs.findFirst({ where: { project_id: id }, orderBy: { id: 'desc' } });
  /** The project keeps a copy of the client's estimate as it is now. */
  async freeze(work: Work, project: projects, { boq, items }: NonNullable<Awaited<ReturnType<Projects['estimateOf']>>>) {
    const now = this.now();
    await work.tx.project_boqs.create({ data: {
      project_id: project.id, tenant_id: project.tenant_id, number: boq.number, issued_at: boq.issued_at, admin_pct: boq.admin_pct, vat_pct: boq.vat_pct, discount: boq.discount, total: boqTotals(boq, items).total,
      items: items.map(({ group_no, group_name, code, sub_statement, description, unit, qty, unit_price, notes, extra }) => ({ group_no, group_name, code, sub_statement, description, unit, qty: qty.toFixed(3), unit_price: unit_price.toFixed(2), notes, extra })),
      estimated_cost: (await this.newestEstimate(work, project.id))?.estimated_cost ?? null, frozen_by: currentUser().id, frozen_at: now, created_at: now, updated_at: now,
    } });
  }

  statusChanged = (work: Work, id: bigint, from: string, after: Record<string, unknown>) => work.after.push(() => this.activity.audit({ type: PROJECT, id, action: 'status_changed', before: { status: from }, after, description: null }));

  /** After a task changed: the project's progress follows, and a finished project with work left is in progress again. */
  async tasksChanged(work: Work, projectId: bigint) {
    const db = this.prisma.within(work.tx);
    const project = await db.projects.findFirst({ where: { id: projectId } });
    if (!project) return;
    const rows = await db.tasks.findMany({ where: { project_id: projectId, status: { not: 'cancelled' } }, select: { status: true, progress: true } });
    const reopened = project.status === 'completed' && rows.some((row) => row.status !== 'completed');
    const progress = progressOf(project, rows);
    if (progress === project.progress && !reopened) return;
    await db.projects.update({ where: { id: projectId }, data: { progress, ...(reopened ? { status: 'in_progress' } : {}), updated_at: this.now() } });
    if (reopened) this.statusChanged(work, projectId, 'completed', { status: 'in_progress' });
  }
}
