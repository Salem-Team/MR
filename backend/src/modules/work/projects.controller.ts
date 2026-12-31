import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { Prisma, projects } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { countStatus } from '../../common/dashboard';
import { ValidationError } from '../../common/errors';
import { amount, exists, integer, matches, nullable, oneOf, parseDay, plainForm, present, required, string, text } from '../../common/fields';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { NotificationsService } from '../../common/notifications.service';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { boqTotals } from '../clients/boq';
import { idOf } from '../clients/checks';
import { all, any, Sql } from '../clients/client-scope';
import { ClientRecords, Work } from '../clients/records.service';
import { NAMED } from '../crm/people';
import { LARGEST } from '../finance/paper-form';
import { asked, askedNumber, contains } from '../inventory/lookups';
import { PROJECT_STATUSES } from './labels';
import { ProjectCosts } from './project-costs.service';
import { DESIGNS, ProjectFile } from './project-file.service';
import { ProjectSettings, STAGE_STATES } from './project-settings.service';
import { day, hidesBudget, mapOrList, progressOf, Projects, seesActual } from './projects.service';

const { sql, raw } = Prisma;
const EDIT = 'work.projects.edit';
const FREEZE = 'work.projects.boq_freeze';
const DAY_ONLY = /^\d{4}-\d{2}-\d{2}$/;
/** Choosing "all" in the list takes no more than one export does. */
export const MOST_IDS = 500;
export const wantsIds = () => (web().req.get('x-inertia-partial-data') ?? '').split(',').includes('all_ids');
/** Came from one of the pages of project management, which stay open after a row is deleted. */
export function cameFrom(pattern: RegExp): boolean {
  const { req, session } = web();
  return pattern.test(req.get('referer') ?? session.string('_previous.url') ?? '');
}
export const MANAGEMENT_PAGE = /\/projects\/(overview|phases|execution|costs|reports)(\?|$)/;
const ORDERS: Record<string, Sql> = {
  code: sql`projects.code`, name: sql`projects.name`, status: sql`projects.status`, start_date: sql`projects.start_date`, end_date: sql`projects.end_date`, dates: sql`projects.start_date`, created_at: sql`projects.created_at`,
  progress: sql`case when projects.status = 'completed' then 100 else projects.progress end`, client: sql`(select coalesce(c.name, c.company) from clients c where c.id = projects.client_id)`,
  branch: sql`(select b.name from clients c join branches b on b.id = c.branch_id where c.id = projects.client_id)`,
};

/** The list of projects, the page of each, and the changes made on it. Saving the form itself carries files and stays in Laravel, as do export, import, files and the chat. */
@Controller('projects')
@Screen('signed-in')
@RequirePermission('work.projects.view')
export class ProjectsController {
  constructor(
    private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly projects: Projects, private readonly file: ProjectFile, private readonly costs: ProjectCosts, private readonly settings: ProjectSettings,
    private readonly records: ClientRecords, private readonly notifications: NotificationsService,
  ) {}

  private async filters(): Promise<Sql> {
    const parts = [this.projects.visible()];
    const [search, status, branch] = [asked('search'), asked('status'), askedNumber('branch_id')];
    if (search) parts.push(any(contains(search, 'projects.name', 'projects.code', 'projects.government_entity', 'projects.city'), await this.projects.client(contains(search, 'clients.name', 'clients.company'))));
    if (status) parts.push(status === 'late' ? sql`projects.status not in ('completed', 'cancelled') and projects.end_date < ${this.projects.today()}::date` : sql`projects.status = ${status}`);
    for (const column of ['government_entity', 'city']) if (asked(column)) parts.push(contains(asked(column), `projects.${column}`));
    if (branch) parts.push(await this.projects.client(sql`clients.branch_id = ${branch}`));
    return all(...parts);
  }
  private values = async (column: 'government_entity' | 'city') => (await context().db.$queryRaw<{ value: string }[]>`select distinct ${raw(`projects.${column}`)} as value from projects where ${this.projects.visible()} and ${raw(`projects.${column}`)} <> '' order by value limit 400`).map((row) => row.value);

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const user = currentUser();
    const { db } = context();
    const perPage = perPageOf(req, 15);
    const where = await this.filters();
    const order = sql`order by ${ORDERS[asked('sort_by')] ?? ORDERS.created_at!} ${raw(asked('sort_direction') === 'asc' ? 'asc' : 'desc')}, projects.id desc`;
    const [rows, [count], [stats]] = await Promise.all([
      this.projects.rows(where, sql`${order} limit ${perPage} offset ${(pageOf(req) - 1) * perPage}`), db.$queryRaw<{ n: bigint }[]>`select count(*) n from projects where ${where}`,
      db.$queryRaw<Record<string, bigint>[]>`select count(*) total, ${Prisma.join(Object.keys(PROJECT_STATUSES).map((status) => sql`count(*) filter (where status = ${status}) as ${raw(status)}`))} from projects where ${this.projects.visible()}`,
    ]);
    const loaded = await this.projects.load(rows);
    const can = { create: user.can('work.projects.create'), edit: user.can(EDIT), delete: user.can('work.projects.delete') };
    const [edited] = asked('edit') && can.edit ? await this.projects.rows(all(this.projects.visible(), sql`projects.id = ${askedNumber('edit')}`)) : [];
    const { of } = await this.projects.taskFacts();
    return this.web.page('Work/Projects/Index', {
      project_form: async () => (edited ? this.file.form((await this.projects.load([edited]))[0]!) : asked('create') && can.create ? this.file.form(null) : null),
      ...(wantsIds() ? { all_ids: async () => (await db.$queryRaw<{ id: bigint }[]>`select projects.id from projects where ${where} ${order} limit ${MOST_IDS}`).map((row) => row.id) } : {}),
      canExport: user.can('work.projects.export'),
      projects: paginate(req, loaded.map(({ manager, team, tasks, client, ...row }) => ({
        ...row, ...(hidesBudget(row) ? { budget: null, consumed_budget_amount: null } : { consumed_budget_amount: row.consumed_budget_amount.toFixed(2) }),
        start_date: day(row.start_date), end_date: day(row.end_date), renewal_reminder_date: day(row.renewal_reminder_date), progress: progressOf(row, tasks), client, project_manager: manager && { id: manager.id, name: manager.name },
        team_members: team.map(({ id, name, project_id, role, created_at, updated_at }) => ({ id, name, pivot: { project_id, user_id: id, role, created_at, updated_at } })), tasks: tasks.map((task) => ({ ...task, ...of(task) })),
      })), Number(count!.n), perPage),
      costs: async () => (seesActual() ? mapOrList((await this.costs.rows(loaded)).map((row) => [String(row.id), row])) : null),
      stats, filters: filtersOf(req, ['search', 'status', 'government_entity', 'city', 'branch_id', 'sort_by', 'sort_direction']),
      governmentEntityFilterOptions: () => this.values('government_entity'), cityFilterOptions: () => this.values('city'), branchOptions: () => this.prisma.db.branches.findMany({ where: { is_active: true }, orderBy: { name: 'asc' }, select: NAMED }), can,
    });
  }

  /** The form is a window over the list; the old address opens it. */
  @Get('create') @RequirePermission('work.projects.view', 'work.projects.create')
  create(@Res() _res: Response) {
    const client = asked('client_id');
    return this.web.redirect(`/projects?create=1${client && `&client_id=${encodeURIComponent(client)}`}`);
  }
  @Get(':id/edit') @RequirePermission('work.projects.view', EDIT)
  async edit(@Param('id') id: string, @Res() _res: Response) {
    if (!(await this.prisma.db.projects.count({ where: { id: BigInt(id) } }))) throw new NotFound();
    return this.web.redirect(`/projects/${id}?edit=1`);
  }
  @Get(':id')
  async show(@Param('id') id: string, @Res() _res: Response) { return this.web.page('Work/Projects/Show', await this.file.page(await this.projects.open(id))); }

  // Changes

  private log = (work: Work, project: projects, action: string, words: string, names: { old?: string; new?: string } = {}) => (project.client_id ? this.records.log(work, project.client_id, { action, description: words, ...names, subject: ['Project', project.id] }) : null);
  private named = ({ name, code }: projects) => `${name} (${code})`;

  @Patch(':id/status') @RequirePermission(EDIT)
  async status(@Param('id') id: string, @Res() _res: Response) {
    const project = await this.projects.open(id);
    const form = await plainForm((body) => ({
      status: required(oneOf(...Object.keys(PROJECT_STATUSES))), cancel_reason: (body.status === 'cancelled' && project.status !== 'cancelled' ? required : nullable)(string(1000)),
    }), { cancel_reason: 'سبب إلغاء المشروع مطلوب' });
    const status = text(form.status);
    if (status !== project.status) {
      const reason = status === 'cancelled' ? text(form.cancel_reason) : '';
      await this.records.transaction(async (work) => {
        const tasks = await this.prisma.within(work.tx).tasks.findMany({ where: { project_id: project.id, status: { not: 'cancelled' } }, select: { progress: true } });
        await work.tx.projects.update({ where: { id: project.id }, data: { status, progress: status === 'completed' ? 100 : progressOf(project, tasks), updated_at: this.projects.now() } });
        await countStatus(work, project.tenant_id, 'projects', project.status, status, this.projects.now());
        this.projects.statusChanged(work, project.id, project.status, { status, ...(reason && { cancel_reason: reason }) });
        await this.log(work, project, 'project_updated', `تم تحديث مشروع: ${this.named(project)}${reason && ` — سبب الإلغاء: ${reason}`}`, { new: project.name });
      });
      await this.notifications.sendToHolders('work.projects.view', { type: 'activity', title: 'تم تحديث مشروع', message: this.named(project), path: `/projects/${project.id}`, label: 'عرض المشروع' });
    }
    return this.web.back({ success: 'تم تحديث حالة المشروع' });
  }

  @Patch(':id/stages') @RequirePermission(EDIT)
  async stage(@Param('id') id: string, @Res() _res: Response) {
    const { id: key } = await this.projects.open(id);
    const form = await plainForm({ stage: required(string()), state: required(oneOf(...STAGE_STATES)) });
    const [stage, state] = [text(form.stage), text(form.state)];
    await this.records.transaction(async ({ tx }) => {
      await tx.$queryRaw`select id from projects where id = ${key} for update`;
      const project = await tx.projects.findUniqueOrThrow({ where: { id: key } });
      if (!(await this.settings.stagesOf([project]))[0]!.some((one) => one.key === stage && one.editable)) throw new ValidationError({ stage: ['هذه المرحلة تتحدد تلقائياً أو لم تعد موجودة'] });
      const states = (project.stage_states ?? {}) as Record<string, string>;
      if (states[stage] !== state) await tx.projects.update({ where: { id: key }, data: { stage_states: { ...states, [stage]: state }, updated_at: this.projects.now() } });
    });
    return this.web.back({ success: 'تم تحديث المرحلة' });
  }

  @Put(':id/design/:type') @RequirePermission(EDIT)
  async design(@Param('id') id: string, @Param('type') type: string, @Res() _res: Response) {
    const project = await this.projects.open(id);
    if (!(type in DESIGNS)) throw new NotFound();
    const { tenant_id: tenantId } = project;
    const form = await plainForm({ status: nullable(oneOf('not_started', 'in_progress', 'done')), assignee_id: nullable(integer, exists('users', { tenant_id: tenantId })), due_date: nullable(matches(DAY_ONLY), (value, label) => (parseDay(value) ? null : `صيغة ${label} غير صحيحة.`)) });
    const now = this.projects.now();
    const data = {
      ...(form.status === undefined ? {} : { status: form.status as string | null }), ...(form.assignee_id === undefined ? {} : { assignee_id: idOf(form.assignee_id) }), ...(form.due_date === undefined ? {} : { due_date: parseDay(form.due_date) }), tenant_id: tenantId, updated_at: now,
    };
    await context().db.project_design_stages.upsert({ where: { project_id_type: { project_id: project.id, type } }, update: data, create: { ...data, project_id: project.id, type, created_at: now } });
    return this.web.back({ success: 'تم حفظ المرحلة' });
  }

  /** Only projects under a contract have an estimate of their own. */
  private async withContract(id: string): Promise<projects> {
    const project = await this.projects.open(id);
    if (!currentUser().canBoq()) throw new Refused();
    if (!(await this.prisma.db.contracts.count({ where: { project_id: project.id } }))) throw new NotFound();
    return project;
  }
  /** Without amounts: people who may not see the estimate read the client's log too. */
  private logEstimate = (work: Work, project: projects, words: string) => this.log(work, project, 'project_updated', `${words} لمشروع: ${this.named(project)}`);
  private newest = (work: Work, id: bigint) => this.prisma.within(work.tx).project_boqs.findFirst({ where: { project_id: id }, orderBy: { id: 'desc' } });

  @Post(':id/boq/freeze') @RequirePermission(FREEZE)
  async freeze(@Param('id') id: string, @Res() _res: Response) {
    const project = await this.withContract(id);
    const { db } = context();
    const client = (await this.projects.clients([project.client_id])).get(project.client_id!);
    const boq = client && (await db.client_boqs.findUnique({ where: { client_id: client.id } }));
    const items = boq ? await db.client_boq_items.findMany({ where: { client_boq_id: boq.id }, orderBy: [{ group_no: 'asc' }, { sort: 'asc' }] }) : [];
    if (!boq || !items.length) throw new ValidationError({ boq: [boq ? 'مقايسة العميل بلا بنود: أضف البنود ثم جمّد.' : 'لا توجد مقايسة للعميل: أنشئ المقايسة ثم جمّد.'] });
    const now = this.projects.now();
    await this.records.transaction(async (work) => {
      await work.tx.project_boqs.create({ data: {
        project_id: project.id, tenant_id: project.tenant_id, number: boq.number, issued_at: boq.issued_at, admin_pct: boq.admin_pct, vat_pct: boq.vat_pct, discount: boq.discount, total: boqTotals(boq, items).total,
        items: items.map(({ group_no, group_name, code, sub_statement, description, unit, qty, unit_price, notes, extra }) => ({ group_no, group_name, code, sub_statement, description, unit, qty: qty.toFixed(3), unit_price: unit_price.toFixed(2), notes, extra })),
        estimated_cost: (await this.newest(work, project.id))?.estimated_cost ?? null, frozen_by: currentUser().id, frozen_at: now, created_at: now, updated_at: now,
      } });
      await this.logEstimate(work, project, 'تم تجميد المقايسة');
    });
    return this.web.back({ success: 'تم تجميد المقايسة' });
  }

  @Patch(':id/boq/estimated-cost') @RequirePermission(FREEZE)
  async estimatedCost(@Param('id') id: string, @Res() _res: Response) {
    const project = await this.withContract(id);
    const form = await plainForm({ estimated_cost: present((value, label) => (value === null ? null : amount(0, LARGEST)(value, label))) });
    await this.records.transaction(async (work) => {
      const newest = await this.newest(work, project.id);
      if (!newest) throw new ValidationError({ boq: ['جمّد المقايسة أولاً.'] });
      await work.tx.project_boqs.update({ where: { id: newest.id }, data: { estimated_cost: form.estimated_cost === null ? null : text(form.estimated_cost), updated_at: this.projects.now() } });
      await this.logEstimate(work, project, 'تم تعديل التكلفة التقديرية');
    });
    return this.web.back({ success: 'تم حفظ التكلفة التقديرية' });
  }

  @Delete(':id') @RequirePermission('work.projects.delete')
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    const project = await this.projects.open(id);
    await this.records.transaction(async (work) => {
      const { tx } = work;
      const where = { project_id: project.id, deleted_at: null };
      const center = await tx.cost_centers.findFirst({ where, select: { id: true } });
      const held = [
        ['عقود', await tx.contracts.count({ where })], ['مستخلصات', await tx.progress_claims.count({ where })], ['فواتير', await tx.invoices.count({ where })], ['مصروفات', await tx.expenses.count({ where })],
        ['صرف خامات', await tx.stock_movements.count({ where: { project_id: project.id } })], ['قيود يومية', center ? await tx.journal_entry_lines.count({ where: { cost_center_id: center.id } }) : 0],
      ].filter(([, count]) => count).map(([name]) => name);
      if (held.length) throw new ValidationError({ error: [`لا يمكن حذف المشروع «${project.name}» لأن له ${held.join('، ')}. غيّر حالته إلى «ملغي» بدلاً من حذفه.`] });
      await this.log(work, project, 'project_deleted', `تم حذف مشروع: ${project.name}`, { old: project.name });
      const now = this.projects.now();
      await tx.projects.update({ where: { id: project.id }, data: { deleted_at: now, updated_at: now } });
      await countStatus(work, project.tenant_id, 'projects', project.status, null, now);
    });
    const flash = { success: 'تم حذف المشروع بنجاح' };
    return cameFrom(MANAGEMENT_PAGE) ? this.web.back(flash) : this.web.redirect('/projects', flash);
  }
}
