import { Controller, Get, Res } from '@nestjs/common';
import { Prisma, tasks } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { matches, nullable } from '../../common/fields';
import { float, round, sum } from '../../common/numbers';
import { pageOf, paginate, perPageOf } from '../../common/paginate';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { all, any, ClientScope } from '../clients/client-scope';
import { DocumentRules, fileSize, fileUrl } from '../clients/documents';
import { NAMED } from '../crm/people';
import { inList } from '../finance/finance-scope';
import { groupBy } from '../finance/money-reports';
import { askedFilters } from '../finance/paper-form';
import { asked, askedNumber } from '../inventory/lookups';
import { StockService } from '../inventory/stock.service';
import { CLOSED, CONTRACT_STATUSES } from './labels';
import { ProjectCosts } from './project-costs.service';
import { attachmentLinks } from './project-file.service';
import { ProjectSettings } from './project-settings.service';
import { MOST_IDS, wantsIds } from './projects.controller';
import { counted, day, Loaded, mapOrList, Projects, shownProgress, url } from './projects.service';

const { sql } = Prisma;
const ASSET_STATUSES: Record<string, string> = { available: 'متاح', assigned: 'معين', maintenance: 'في الصيانة', out_of_order: 'متعطل', broken: 'تالف', retired: 'متقاعد' };
const DAY_ONLY = /^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/;
const compare = (a: string | number, b: string | number) => (a < b ? -1 : a > b ? 1 : 0);
const monthOf = (time: Date, back = 0) => new Date(Date.UTC(time.getUTCFullYear(), time.getUTCMonth() - back, 1));
const rowCan = (prefix: string) => ({ edit: currentUser().can(`${prefix}.edit`), delete: currentUser().can(`${prefix}.delete`) });
const options = (projects: Loaded[]) => projects.map(({ id, name }) => ({ id, name }));
const idsOf = (projects: Loaded[]) => projects.map((project) => project.id);
const clientsOf = (projects: Loaded[]) => [...new Set(projects.flatMap((project) => project.client_id ?? []))];
/** One page of rows already in memory. A page past the end shows the last one. */
function pageOfRows<T, R>(rows: T[], shown: (rows: T[]) => R[]) {
  const { req } = web();
  const perPage = perPageOf(req, 15);
  const current = Math.min(pageOf(req), Math.max(1, Math.ceil(rows.length / perPage)));
  return paginate(req, shown(rows.slice((current - 1) * perPage, current * perPage)), rows.length, perPage, 'page', current);
}

/**
 * The pages of project management. They only read, begin with the projects this user works with, and send no amounts to people who may not see them.
 * shortcut: the projects are read whole and then cut into pages, as in Laravel; page the query itself past a few hundred.
 */
@Controller('projects')
@Screen('signed-in')
@RequirePermission('work.projects.view')
export class ProjectManagementController {
  constructor(
    private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly projects: Projects, private readonly costs: ProjectCosts, private readonly settings: ProjectSettings,
    private readonly scope: ClientScope, private readonly stock: StockService, private readonly documents: DocumentRules,
  ) {}

  private all = async () => this.projects.load(await this.projects.rows(this.projects.visible(), sql`order by projects.id desc`));
  private row(project: Loaded) {
    const { id, code, name, client_id, client, status } = project;
    const end = day(project.end_date);
    return { id, code, name, client_id, client: client && (client.company || client.name), status, progress: shownProgress(project), start_date: day(project.start_date), end_date: end, late: end !== null && end < this.projects.today() && !CLOSED.includes(status) };
  }
  private tasks = (projects: Loaded[], where: Prisma.tasksWhereInput = {}) => this.prisma.db.tasks.findMany({ where: { project_id: { in: idsOf(projects) }, ...where }, orderBy: { id: 'asc' } });

  /** Tasks finished each month: in the months of the period, twelve at most, else in the last six. */
  private monthly(rows: tasks[], from = '', to = '') {
    const end = monthOf(to ? new Date(to) : this.projects.now());
    const start = from ? monthOf(new Date(from)) : monthOf(end, 5);
    const months = Math.min(12, Math.max(1, (end.getUTCFullYear() - start.getUTCFullYear()) * 12 + end.getUTCMonth() - start.getUTCMonth() + 1));
    const first = from || dayText(start);
    const done = counted(rows.filter((row) => row.status === 'completed' && row.completed_at && dayText(row.completed_at) >= first && (!to || dayText(row.completed_at) <= to)).map((row) => dayText(row.completed_at!).slice(0, 7)));
    return Array.from({ length: months }, (_, i) => { const month = dayText(monthOf(end, months - 1 - i)).slice(0, 7); return { month, count: done.get(month) ?? 0 }; });
  }

  @Get('overview')
  async overview(@Res() _res: Response) {
    const projects = await this.all();
    const rows = projects.map((project) => this.row(project));
    const tasks = currentUser().can('work.tasks.view') ? await this.tasks(projects) : null;
    const today = this.projects.today();
    const count = (status: string) => rows.filter((row) => row.status === status).length;
    const running = rows.filter((row) => row.status !== 'cancelled');
    const late = rows.filter((row) => row.late);
    return this.web.page('Work/ProjectManagement/Overview', {
      kpis: { total: rows.length, design: count('planning'), execution: count('in_progress'), completed: count('completed'), late: late.length },
      statusCounts: mapOrList([...counted(rows.map((row) => row.status))]),
      performance: {
        avg_progress: rows.length ? round(sum(running.map((row) => row.progress)) / Math.max(1, running.length), 0) : null, tasks_total: tasks && tasks.filter((task) => task.status !== 'cancelled').length,
        tasks_completed: tasks && tasks.filter((task) => task.status === 'completed').length, tasks_overdue: tasks && tasks.filter((task) => !CLOSED.includes(task.status) && task.due_date && dayText(task.due_date) < today).length,
      },
      monthly: tasks && this.monthly(tasks), lateProjects: late.sort((a, b) => compare(a.end_date!, b.end_date!)).slice(0, 8), canCreate: currentUser().can('work.projects.create'),
    });
  }

  @Get('phases')
  async board(@Res() _res: Response) {
    const tab = asked('tab') === 'gantt' ? 'gantt' : 'phases';
    const projects = await this.all();
    const stages = tab === 'phases' ? await this.settings.stagesOf(projects) : [];
    return this.web.page('Work/ProjectManagement/Board', {
      tab, projects: tab === 'gantt' ? projects.map((project) => this.row(project)) : pageOfRows(projects.map((project, i) => ({ project, phases: stages[i] })), (rows) => rows.map(({ project, phases }) => ({ ...this.row(project), phases }))),
      today: this.projects.today(), projectCan: rowCan('work.projects'),
    });
  }

  @Get('execution')
  async execution(@Res() _res: Response) {
    const user = currentUser();
    const tabs = [...(user.can('work.tasks.view') ? ['tasks'] : []), ...(user.can('assets.main.view') || user.can('warehouses.movements.view') ? ['resources'] : []), 'partners'];
    const tab = tabs.includes(asked('tab')) ? asked('tab') : tabs[0]!;
    const projects = await this.all();
    return this.web.page('Work/ProjectManagement/Execution', {
      tab, tabs, ...(tab === 'tasks' ? await this.taskTab(projects) : {}), ...(tab === 'resources' && user.can('assets.main.view') ? await this.assetTab(projects) : {}),
      ...(tab === 'resources' && user.can('warehouses.movements.view') ? await this.materialTab(projects) : {}), ...(tab === 'partners' && user.can('warehouses.suppliers.view') ? await this.supplierTab(projects) : {}),
    });
  }

  private async taskTab(projects: Loaded[]) {
    const { req } = web();
    const { db } = this.prisma;
    const projectId = askedNumber('project_id');
    const perPage = perPageOf(req, 15);
    const where = { project_id: { in: idsOf(projects).filter((id) => projectId === null || id === projectId) } };
    const [counts, rows, { late }] = await Promise.all([
      db.tasks.groupBy({ by: ['status'], where, _count: { _all: true } }), db.tasks.findMany({ where, orderBy: [{ updated_at: 'desc' }, { id: 'desc' }], skip: (pageOf(req) - 1) * perPage, take: perPage }), this.projects.taskFacts(),
    ]);
    const people = await this.projects.users(rows.map((row) => row.assigned_to));
    return {
      taskCounts: mapOrList(counts.map((row) => [row.status, row._count._all])),
      tasks: paginate(req, rows.map((row) => ({
        id: row.id, name: row.name, status: row.status, project: projects.find((project) => project.id === row.project_id)!.name, assignee: people.get(row.assigned_to!)?.name ?? null, due_date: day(row.due_date), overdue: late(row), priority: row.priority, description: row.description,
      })), sum(counts.map((row) => row._count._all)), perPage),
      taskCan: rowCan('work.tasks'), projectId, projectOptions: options(projects),
      ...(currentUser().can('work.tasks.create') ? { taskProjects: (await this.projects.withAssignable(inList(sql`projects.id`, idsOf(projects)))).map(({ id, name, assignable_users }) => ({ id, name, assignable_users })) } : {}),
    };
  }

  /** No asset is tied to a project: these are what its manager and team hold. */
  private async assetTab(projects: Loaded[]) {
    const { req } = web();
    const { db } = context();
    const user = currentUser();
    const perPage = perPageOf(req, 15);
    const people = [...new Set(projects.flatMap((project) => [project.project_manager_id ?? [], project.team.map((member) => member.id)].flat()))];
    // Laravel would show the assets of every company in the database here.
    const own = { deleted_at: null, inventory_items: this.companyItems() };
    const item = { inventory_items: { select: { name: true, deleted_at: true } } } as const;
    const nameOf = (row: { inventory_items: { name: string; deleted_at: Date | null } }) => (row.inventory_items.deleted_at ? null : row.inventory_items.name);
    const [rows, count, holders] = await Promise.all([
      db.assets.findMany({ where: { ...own, assigned_to: { in: people } }, orderBy: [{ assigned_at: { sort: 'desc', nulls: 'first' } }, { id: 'desc' }], skip: (pageOf(req, 'assets_page') - 1) * perPage, take: perPage, include: item }),
      db.assets.count({ where: { ...own, assigned_to: { in: people } } }), this.prisma.db.users.findMany({ where: { id: { in: people } }, orderBy: { name: 'asc' }, select: NAMED }),
    ]);
    const assign = user.can('assets.main.assign');
    const free = assign ? await db.assets.findMany({ where: { ...own, status: 'available' }, orderBy: { id: 'asc' }, include: item }) : [];
    return {
      assets: paginate(req, rows.map((row) => ({ id: row.id, name: nameOf(row), tag: row.asset_tag, status: ASSET_STATUSES[row.status] ?? row.status, holder: holders.find((holder) => holder.id === row.assigned_to)?.name ?? null, since: day(row.assigned_at) })), count, perPage, 'assets_page'),
      assetCan: { ...rowCan('assets.main'), return: assign }, ...(assign ? { assignForm: { assets: free.map((row) => ({ id: row.id, name: `${nameOf(row) ?? ''} ${row.asset_tag ?? ''}`.trim() })), holders } } : {}),
    };
  }
  private companyItems() { const { deleted_at: _, ...own } = this.stock.ownItems(); return own; }

  /** Issued to these projects and received in their stores. An old issue that names no project shows by its client. */
  private async materialTab(projects: Loaded[]) {
    const { req } = web();
    const { db } = context();
    const user = currentUser();
    const perPage = perPageOf(req, 15);
    const stores = await db.warehouses.findMany({ where: { ...this.stock.own(), project_id: { in: idsOf(projects) } }, select: { id: true, project_id: true } });
    const where = any(
      this.costs.issuedTo(idsOf(projects)), all(sql`stock_movements.project_id is null and stock_movements.type = 'out'`, inList(sql`stock_movements.client_id`, clientsOf(projects))), this.costs.incomingTo(stores.map((store) => store.id)),
    );
    const [rows, count] = await Promise.all([this.costs.movements(where, sql`limit ${perPage} offset ${(pageOf(req) - 1) * perPage}`), this.costs.countMovements(where)]);
    const clients = await this.projects.clients(rows.map((row) => row.client_id));
    const reverses = user.can('warehouses.main.view') && user.can('warehouses.movements.create');
    return {
      ...(wantsIds() ? { all_ids: async () => (await this.costs.movements(where, sql`limit ${MOST_IDS}`)).map((row) => row.id) } : {}),
      materials: paginate(req, rows.map((row) => {
        const store = row.type === 'out' ? undefined : stores.find((one) => one.id === row.warehouse_id);
        const own = store && projects.find((project) => project.id === store.project_id);
        const named = projects.find((project) => project.id === row.project_id);
        const client = clients.get(row.client_id!) ?? own?.client ?? named?.client;
        return { ...this.costs.shown(row), project: named?.name ?? own?.name ?? null, client: client ? client.company || client.name : null, reversible: row.type === 'out' && row.reference_type === null };
      }), count, perPage),
      canExportMovements: user.can('warehouses.main.view'), canReverse: reverses,
      ...(reverses ? { issueForm: {
        projects: projects.filter((project) => project.client_id !== null).map(({ id, name, client_id }) => ({ id, name, client_id })),
        items: await db.inventory_items.findMany({ where: this.stock.ownItems(), orderBy: [{ name: 'asc' }, { id: 'asc' }], select: { id: true, name: true, unit: true } }),
      } } : {}),
    };
  }

  private async supplierTab(projects: Loaded[]) {
    const { db } = this.prisma;
    const user = currentUser();
    const orders = await db.supply_orders.findMany({ where: { supplier_id: { not: null }, client_id: { in: clientsOf(projects) } }, orderBy: { id: 'asc' }, select: { supplier_id: true, client_id: true } });
    const found = await db.suppliers.findMany({ where: { id: { in: orders.map((order) => order.supplier_id!) } }, select: { id: true, name: true, category: true, phone: true, status: true } });
    const rows = [...groupBy(orders, (order) => order.supplier_id!)].flatMap(([id, own]) => {
      const supplier = found.find((one) => one.id === id);
      return supplier ? [{ ...supplier, orders: own.length, projects: projects.filter((project) => own.some((order) => order.client_id === project.client_id)).map((project) => project.name) }] : [];
    });
    return { ...(wantsIds() ? { all_ids: rows.slice(0, MOST_IDS).map((row) => row.id) } : {}), suppliers: pageOfRows(rows, (page) => page), canCreateSupplier: user.can('warehouses.suppliers.create'), canEditSupplier: user.can('warehouses.suppliers.edit') };
  }

  @Get('costs')
  async money(@Res() _res: Response) {
    const user = currentUser();
    const tabs = [...(user.isMoneyBlind ? [] : ['costs', ...(user.can('work.contracts.view') ? ['contracts'] : [])]), 'documents'];
    const tab = tabs.includes(asked('tab')) ? asked('tab') : tabs[0]!;
    const projects = await this.all();
    const projectId = askedNumber('project_id');
    const selected = projects.filter((project) => projectId === null || project.id === projectId);
    return this.web.page('Work/ProjectManagement/Costs', {
      tab, tabs, projectId, projectOptions: options(projects), ...(await (tab === 'costs' ? this.costTab(selected) : tab === 'contracts' ? this.contractTab(selected) : this.documentTab(selected))),
    });
  }

  private async costTab(selected: Loaded[]) {
    const user = currentUser();
    const rows = await this.costs.rows(selected);
    return {
      rows: pageOfRows(rows, (page) => page), canCreateExpense: ['finance.dashboard.view', 'finance.expenses.view', 'finance.expenses.create'].every((slug) => user.can(slug)), canApproveExpense: user.can('finance.expenses.approve'),
      showEstimate: user.canBoq(), showActual: user.can('finance.expenses.view'), projectCan: rowCan('work.projects'),
    };
  }

  private async contractTab(selected: Loaded[]) {
    const { req } = web();
    const { db } = this.prisma;
    const user = currentUser();
    const perPage = perPageOf(req, 15);
    const where = { project_id: { in: idsOf(selected) } };
    const [rows, count] = await Promise.all([db.contracts.findMany({ where, orderBy: { id: 'desc' }, skip: (pageOf(req) - 1) * perPage, take: perPage }), db.contracts.count({ where })]);
    return {
      ...(wantsIds() ? { all_ids: async () => (await db.contracts.findMany({ where, orderBy: { id: 'desc' }, take: MOST_IDS, select: { id: true } })).map((row) => row.id) } : {}),
      canCreateContract: user.can('work.contracts.create'), canExport: user.can('work.contracts.export'), contractCan: rowCan('work.contracts'),
      contracts: paginate(req, rows.map((row) => ({
        id: row.id, number: row.contract_number, subject: row.subject || row.title, project: selected.find((project) => project.id === row.project_id)!.name, value: float(row.value), currency: row.currency, status: CONTRACT_STATUSES[row.status] ?? row.status, end_date: day(row.end_date),
      })), count, perPage),
    };
  }

  /** Files of the projects, and those of their clients for people who may open the client. */
  private async documentTab(selected: Loaded[]) {
    const { db } = context();
    const user = currentUser();
    const edits = user.can('work.projects.edit');
    const at = (time: Date | null) => time && Date.parse(this.projects.iso(time)) / 1000;
    const [files, known] = await Promise.all([
      db.project_attachments.findMany({ where: { project_id: { in: idsOf(selected) }, design_type: null }, orderBy: { id: 'asc' } }), this.projects.clients(clientsOf(selected)).then((found) => db.clients.findMany({ where: { id: { in: [...found.keys()] } } })),
    ]);
    const clients = new Map<bigint, { name: string; edits: boolean }>();
    for (const client of known) if (await this.scope.may('view', client)) clients.set(client.id, { name: client.company || client.name, edits: await this.scope.may('update', client) });
    const hidden = this.documents.hiddenTypes(false);
    const documents = await db.client_documents.findMany({ where: { client_id: { in: [...clients.keys()] }, ...(hidden.length ? { OR: [{ file_type: null }, { file_type: { notIn: hidden } }] } : {}) }, orderBy: { id: 'asc' } });
    const people = await this.projects.users([...files, ...documents].map((file) => file.uploaded_by));
    const uploader = (id: bigint | null) => people.get(id!)?.name ?? null;
    const rows = [
      ...files.map((file) => ({
        id: file.id, source: 'project', name: file.original_filename, size: fileSize(file.file_size, true), project: selected.find((project) => project.id === file.project_id)!.name, uploader: uploader(file.uploaded_by), date: day(file.created_at), at: at(file.created_at),
        ...attachmentLinks(file), delete_url: edits ? url(`/projects/${file.project_id}/attachments/${file.id}`) : null,
      })),
      ...documents.map((file) => {
        const client = clients.get(file.client_id)!;
        const link = fileUrl(file.file_path);
        return {
          id: file.id, source: 'client', name: file.name || file.original_filename, size: fileSize(file.file_size), project: `مستندات العميل: ${client.name}`, uploader: uploader(file.uploaded_by), date: day(file.created_at), at: at(file.created_at),
          view_url: link, download_url: link, delete_url: client.edits ? url(`/leads/${file.client_id}/documents/${file.id}`) : null,
        };
      }),
    ].sort((a, b) => compare(b.at ?? 0, a.at ?? 0));
    return { documents: pageOfRows(rows, (page) => page), canUpload: edits };
  }

  @Get('reports')
  async reports(@Res() _res: Response) {
    const user = currentUser();
    const everything = await this.all();
    await askedFilters({ from: nullable(matches(DAY_ONLY)), to: nullable(matches(DAY_ONLY)) });
    const [projectId, status, from, to] = [askedNumber('project_id'), asked('status'), asked('from'), asked('to')];
    // In the period: begun before its end, and not closed before its start.
    const selected = everything.filter((project) => (projectId === null || project.id === projectId) && (!status || project.status === status) && (!to || dayText(project.start_date) <= to)
      && !(from && CLOSED.includes(project.status) && project.end_date && dayText(project.end_date) < from));
    const tasks = user.can('work.tasks.view') ? await this.tasks(selected) : null;
    const people = await this.projects.users((tasks ?? []).map((task) => task.assigned_to));
    const load = tasks && counted(tasks.filter((task) => !CLOSED.includes(task.status)).map((task) => people.get(task.assigned_to!)?.name ?? 'غير مسند'));
    return this.web.page('Work/ProjectManagement/Reports', {
      filters: { project_id: projectId, status, from, to }, projectOptions: options(everything), progress: selected.map((project) => this.row(project)), costs: user.isMoneyBlind ? null : await this.costs.rows(selected), showEstimate: !user.isMoneyBlind && user.canBoq(),
      taskStatus: tasks && mapOrList([...counted(tasks.map((task) => task.status))]), monthly: tasks && this.monthly(tasks, from, to), resources: load && [...load].map(([name, count]) => ({ name, count })).sort((a, b) => b.count - a.count).slice(0, 15),
    });
  }
}
