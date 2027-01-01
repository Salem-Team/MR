import { Injectable } from '@nestjs/common';
import { clients, Prisma } from '@prisma/client';
import { context, currentUser, web } from '../../common/context';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { round } from '../../common/numbers';
import { TenantPrisma } from '../../prisma/databases';
import { ClientForms } from '../crm/forms';
import { LeadStatusesService } from '../crm/lead-statuses.service';
import { NAMED, optionNames } from '../crm/people';
import { all, at, ClientScope, SEGMENTS, Sql } from './client-scope';
import { Journey, JourneyService } from './journey.service';
import { currentStage, flowOf, metaOf, stagesOf } from './stages';
import { StagesService } from './stages.service';

const { sql, raw } = Prisma;
const SORTS = ['sort_order', 'created_at', 'updated_at', 'name', 'company', 'email', 'status', 'id'];
const FILTERS = ['search', 'status', 'lead_status_id', 'qualified', 'view', 'branch_id', 'government_entity', 'segment', 'assigned_to', 'source', 'priority', 'created', 'area', 'stage', 'sort', 'direction', 'potential'];
const SIGNED = ['active', 'completed'];
/** PHP's (int) on what an address holds. */
const idFrom = (value: string) => BigInt(/^\s*(\d{1,18})/.exec(value)?.[1] ?? 0);
export const isTrue = (value: unknown) => ['1', 'true', 'on', 'yes'].includes(String(value).toLowerCase());

/** First letters of the first two words. */
export const initials = (name: string) => name.split(' ').filter(Boolean).slice(0, 2).map((word) => [...word][0]).join('');

/** What the pages of the list and of the client's form choose from. */
@Injectable()
export class ClientLists {
  constructor(
    private readonly prisma: TenantPrisma, private readonly scope: ClientScope, private readonly stages: StagesService, private readonly journeys: JourneyService, private readonly statuses: LeadStatusesService, private readonly forms: ClientForms,
  ) {}

  names = (type: string) => optionNames(this.prisma, type);

  /** People to put in charge, marked if they sell. */
  async sellers(where: Prisma.usersWhereInput = {}) {
    const users = await this.prisma.db.users.findMany({ where, orderBy: { name: 'asc' }, take: 500, select: { ...NAMED, role: true } });
    const sales = new Set((await context().db.user_role.findMany({ where: { user_id: { in: users.map((user) => user.id) }, roles: { slug: 'sales', deleted_at: null } }, select: { user_id: true } })).map((row) => row.user_id));
    return users.map(({ id, name, role }) => ({ id, name, is_sales: role === 'sales' || sales.has(id) }));
  }

  /** The helpers of each client, without the person in charge. */
  async helpers(rows: Pick<clients, 'id' | 'assigned_to'>[]) {
    const { tenantId } = currentUser();
    const found = await context().db.client_helpers.findMany({
      where: { client_id: { in: rows.map((row) => row.id) }, users: { deleted_at: null, ...(tenantId === null ? {} : { tenant_id: tenantId }) } }, select: { client_id: true, users: { select: NAMED } },
    });
    return new Map(rows.map((row) => [row.id, found.filter((helper) => helper.client_id === row.id && helper.users.id !== row.assigned_to).map((helper) => helper.users)]));
  }

  /** Who a client added without choosing anyone goes to. */
  private async firstAssignee() {
    const { tenantId } = currentUser();
    const nobody = { id: 0n, tenant_id: tenantId, assigned_to: null, stage_overrides: null } as clients;
    return (await this.journeys.assignee(context().db, new Journey(nobody, await this.stages.all(tenantId), [], []), 'data'))?.id ?? null;
  }

  private async listed(): Promise<{ scoped: Sql; filtered: Sql; order: Sql }> {
    const { query } = web().req;
    const given = (name: string) => { const value = query[name]; return typeof value === 'string' ? value.trim() : ''; };
    const branch = given('branch_id');
    const scoped = all(await this.scope.base(), this.scope.listed(branch ? idFrom(branch) : null), await this.scope.bucket(given('potential') || null));
    const filtered = all(
      scoped,
      ...(given('search') ? [this.scope.search(given('search'))] : []), ...(given('status') ? [sql`clients.status = ${given('status')}`] : []), ...(given('lead_status_id') ? [sql`clients.lead_status_id = ${idFrom(given('lead_status_id'))}`] : []),
      ...(isTrue(given('qualified')) ? [sql`clients.is_qualified`] : []), ...(given('government_entity') ? [sql`clients.company ilike ${`%${given('government_entity')}%`}`] : []),
      this.scope.segment(given('segment')), await this.scope.panel(query),
    );
    // The newest first; a column chosen without a direction goes up.
    const down = (given('direction').toLowerCase() || (given('sort') ? 'asc' : 'desc')) === 'desc';
    const column = SORTS.includes(given('sort')) ? given('sort') : 'sort_order';
    return { scoped, filtered, order: raw(`order by clients.${column} ${down ? 'desc' : 'asc'}, clients.id ${down ? 'desc' : 'asc'}`) };
  }

  /** What the list shows, for its file. There, unlike on the screen, the order goes up unless told otherwise. */
  async exported(limit: number): Promise<bigint[]> {
    const { query } = web().req; const { filtered } = await this.listed();
    const [sort, direction] = [query.sort, query.direction].map((value) => (typeof value === 'string' ? value : ''));
    const column = SORTS.includes(sort!) ? sort! : 'sort_order';
    return this.scope.ids(filtered, raw(`order by clients.${column} ${direction!.toLowerCase() === 'desc' ? 'desc' : 'asc'}, clients.id limit ${limit}`));
  }

  private async rows(ids: bigint[]) {
    const { db } = this.prisma;
    const found = await context().db.clients.findMany({ where: { id: { in: ids } } });
    const rows = ids.map((id) => found.find((row) => row.id === id)!);
    const of = (column: 'branch_id' | 'lead_status_id' | 'assigned_to') => ({ id: { in: [...new Set(rows.map((row) => row[column]))].filter((id) => id !== null) } });
    const [branches, statuses, people, helpers, assignments, signed, stages] = await Promise.all([
      db.branches.findMany({ where: of('branch_id'), select: NAMED }), db.lead_statuses.findMany({ where: of('lead_status_id'), select: { ...NAMED, key: true, color: true } }), db.users.findMany({ where: of('assigned_to'), select: NAMED }),
      this.helpers(rows), db.client_assignments.findMany({ where: { client_id: { in: ids } }, orderBy: { id: 'asc' } }), db.contracts.findMany({ where: { client_id: { in: ids }, status: { in: SIGNED } }, select: { client_id: true } }),
      this.stages.all(currentUser().tenantId),
    ]);
    return rows.map((row) => {
      const own = assignments.filter((assignment) => assignment.client_id === row.id);
      const stage = currentStage(own);
      const status = statuses.find(({ id }) => id === row.lead_status_id) ?? null;
      const hasContract = signed.some((contract) => contract.client_id === row.id);
      return {
        ...row, branch: branches.find(({ id }) => id === row.branch_id) ?? null, lead_status: status, assignee: people.find(({ id }) => id === row.assigned_to) ?? null,
        initials: initials(row.name), has_signed_contract: hasContract, signed: hasContract || status?.key === 'done', helper_ids: helpers.get(row.id)!.map(({ id }) => id),
        workflow_stage_label: stage === 'done' ? 'مكتمل' : stage ? stagesOf(stages, row)[stage]?.name ?? null : null,
        visit_at: stage === 'visit' ? metaOf(own.findLast((assignment) => assignment.stage === 'booking')).visit_at ?? null : null,
      };
    });
  }

  private async totals() {
    const branch = web().req.query.branch_id;
    const where = all(await this.scope.base(), this.scope.listed(typeof branch === 'string' && branch.trim() ? idFrom(branch) : null));
    const [row] = await context().db.$queryRaw<Record<string, bigint>[]>`
      select count(*) total_clients, count(*) filter (where status = 'active') active_clients, count(*) filter (where status = 'inactive') inactive_clients, count(*) filter (where status = 'prospect') prospect_clients from clients where ${where}`;
    return row;
  }

  /** Each follow-up segment now, and its clients by the month they were added. */
  private async overview(scoped: Sql) {
    const now = this.scope.now();
    const month = (back: number) => new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth() - back, 1));
    const months = Prisma.join([5, 4, 3, 2, 1, 0].map((back) => sql`count(*) filter (where clients.created_at >= ${at(month(back))} and clients.created_at < ${at(month(back - 1))})`));
    const segments = await Promise.all(SEGMENTS.map(async (name) => {
      const [row] = await context().db.$queryRaw<{ total: bigint; months: bigint[] }[]>`select count(*) total, array[${months}] months from clients where ${all(scoped, this.scope.segment(name))}`;
      const counts = row!.months.map(Number);
      const [previous, current] = counts.slice(-2) as [number, number];
      return [name, { count: row!.total, months: counts, trend: previous ? round(((current - previous) / previous) * 100, 0) : current ? 100 : 0 }] as const;
    }));
    const stages = await this.statuses.counts(scoped);
    return { total: [...stages.values()].reduce((sum, n) => sum + n, 0), stages: Object.fromEntries([...stages].map(([id, n]) => [id === null ? '' : String(id), n])), segments: Object.fromEntries(segments) };
  }

  private async board(scoped: Sql) {
    const { query } = web().req;
    if (query.view !== 'kanban') return [];
    const search = typeof query.search === 'string' ? query.search.trim() : '';
    const where = all(scoped, sql`clients.lead_status_id is not null`, ...(search ? [this.scope.search(search)] : []), ...(isTrue(query.qualified) ? [sql`clients.is_qualified`] : []));
    // shortcut: the board shows the first 300 clients, as in Laravel; raise it or search when a company passes that.
    const ids = await this.scope.ids(where, sql`order by clients.sort_order limit 300`);
    const rows = await context().db.clients.findMany({ where: { id: { in: ids } }, orderBy: { sort_order: 'asc' }, select: { id: true, name: true, company: true, phone: true, lead_status_id: true, is_qualified: true, source: true, assigned_to: true } });
    const helpers = await this.helpers(rows);
    return rows.map((row) => ({ ...row, helper_ids: helpers.get(row.id)!.map(({ id }) => id) }));
  }

  /** The page of clients or of leads. */
  async page() {
    const { req } = web();
    const user = currentUser();
    const perPage = perPageOf(req, 15);
    const { scoped, filtered, order } = await this.listed();
    const count = await this.scope.count(filtered);
    const ids = await this.scope.ids(filtered, sql`${order} limit ${perPage} offset ${(pageOf(req) - 1) * perPage}`);
    const wantsIds = (req.get('x-inertia-partial-data') ?? '').split(',').includes('all_ids');
    return {
      clients: async () => paginate(req, await this.rows(ids), count, perPage),
      // Sent only when "select all" asks for them, up to what one bulk action takes.
      ...(wantsIds ? { all_ids: () => this.scope.ids(filtered, sql`${order} limit 500`) } : {}),
      stats: () => this.totals(), overview: () => this.overview(scoped), lead_statuses: () => this.statuses.withClients(), kanban_clients: () => this.board(scoped), filters: filtersOf(req, FILTERS),
      governmentEntityFilterOptions: async () => (await context().db.$queryRaw<{ company: string }[]>`select distinct company from clients where ${scoped} and company <> '' order by company limit 400`).map((row) => row.company),
      branches: () => this.prisma.db.branches.findMany({ orderBy: { name: 'asc' }, select: NAMED }), branch_selection_locked: user.branchScope !== null, locked_branch_id: user.branchScope,
      sales_users: () => this.sellers({ role: { not: 'client' } }), activity_types: () => this.names('activity_type'), loss_reasons: () => this.names('loss_reason'), sources: () => this.names('lead_source'), priorities: () => this.names('priority'),
      unit_types: () => this.names('unit_type'), unit_finishings: () => this.names('unit_finishing'), areas: () => this.forms.areas(), client_form: () => this.forms.get(req.query.potential === '1' ? 'lead' : 'client'),
      default_assignee_id: () => this.firstAssignee(),
      stage_options: async () => Object.entries(flowOf(await this.stages.all(user.tenantId))).map(([value, { name }]) => ({ title: name, value })),
    };
  }

  /** What the form for changing a client needs, under the names the screen knows. */
  async editForm(client: clients, mayHelp: boolean) {
    const { db } = this.prisma;
    const user = currentUser();
    const [helpers, branches, form, statuses, sellers] = await Promise.all([
      this.helpers([client]), db.branches.findMany({ orderBy: { name: 'asc' }, select: { ...NAMED, code: true } }), this.kindOf(client).then((kind) => this.forms.get(kind)), this.statuses.active(), this.sellers(),
    ]);
    const options = await Promise.all(['lead_source', 'loss_reason', 'priority', 'unit_type', 'unit_finishing'].map(async (type) => [type, await this.names(type)] as const));
    const { notes: _n, priority: _p, loss_reason: _l, lead_sub_status_id: _s, assigned_to: _a, custom_fields: _c, ...known } = client;
    return {
      client: { ...(user.isPortalClient ? known : client), helper_ids: helpers.get(client.id)!.map(({ id }) => id), follow_up_at: client.follow_up_at && this.scope.iso(client.follow_up_at) }, branches, client_form: form, lead_statuses: statuses, sales_users: sellers,
      crm_options: { ...Object.fromEntries(options), area: await this.forms.areas() }, branch_selection_locked: user.branchScope !== null, locked_branch_id: user.branchScope, can_helpers: mayHelp,
    };
  }
  /** A lead is changed in the lead form until it becomes a client. */
  kindOf = async (client: Pick<clients, 'id' | 'tenant_id'>) => ((await this.scope.isPotential(client)) ? ('lead' as const) : ('client' as const));
}
