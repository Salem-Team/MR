import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import { Prisma, roadmaps } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { after, date, eachOf, exists, integer, list, nullable, oneOf, parseDay, required, sometimes, string, text, validForm } from '../../common/fields';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { all } from '../clients/client-scope';
import { ClientRecords, Tx } from '../clients/records.service';
import { fromOn } from '../finance/paper-form';
import { asked, askedNumber } from '../inventory/lookups';
import { day } from './projects.service';
import { Roadmaps, STATUS_LABELS, TYPE_LABELS } from './roadmaps.service';

const { sql } = Prisma;
const HOME = '/work/roadmap';
const [VIEW, CREATE, EDIT, DELETE] = ['view', 'create', 'edit', 'delete'].map((action) => `work.roadmap.${action}`) as [string, string, string, string];
const PROJECT = { id: true, name: true, code: true };
type Form = Record<string, unknown>;
/** What the form carried of these texts. */
const words = (form: Form, ...names: string[]) => Object.fromEntries(names.filter((name) => form[name] !== undefined).map((name) => [name, form[name] as string | null]));
const days = (form: Form, ...names: string[]) => Object.fromEntries(names.filter((name) => form[name] !== undefined).map((name) => [name, parseDay(form[name])]));
/** A column that cannot be empty keeps what it has when the form sends nothing for it. */
const kept = (form: Form, ...names: string[]) => Object.fromEntries(names.filter((name) => text(form[name])).map((name) => [name, name === 'order' ? Number(text(form[name])) : text(form[name])]));
/** Days without a time: the page sends them back as it got them. */
const plainDays = (roadmap: roadmaps) => ({ start_date: day(roadmap.start_date), end_date: day(roadmap.end_date) });
const own = () => ({ tenant_id: currentUser().tenantId ?? undefined });

@Controller('work/roadmap')
@Screen('signed-in')
export class RoadmapsController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly roadmaps: Roadmaps, private readonly records: ClientRecords) {}

  @Get() @RequirePermission(VIEW)
  async index(@Res() _res: Response) {
    const { req } = web();
    const [perPage, visible, type, status, projectId] = [perPageOf(req, 15), this.roadmaps.visible(), asked('type'), asked('status'), asked('project_id')];
    const where = all(visible, type ? sql`roadmaps.type = ${type}` : sql`true`, status ? sql`roadmaps.status = ${status}` : sql`true`, projectId ? sql`roadmaps.project_id = ${askedNumber('project_id') ?? 0n}` : sql`true`);
    const [rows, [count], named] = await Promise.all([
      this.roadmaps.rows(where, sql`order by roadmaps.created_at desc, roadmaps.id desc limit ${perPage} offset ${(pageOf(req) - 1) * perPage}`), context().db.$queryRaw<{ n: bigint }[]>`select count(*) as n from roadmaps where ${where}`,
      currentUser().limitedToOwnProjects ? this.roadmaps.rows(visible) : null,
    ]);
    const projects = await this.prisma.db.projects.findMany({ where: { id: { in: rows.flatMap((row) => row.project_id ?? []) } }, select: PROJECT });
    return this.web.page('Work/Roadmaps/Index', {
      roadmaps: paginate(req, rows.map((row) => ({ ...row, project: projects.find(({ id }) => id === row.project_id) ?? null })), Number(count!.n), perPage),
      projects: await this.prisma.db.projects.findMany({ where: named ? { id: { in: named.flatMap((row) => row.project_id ?? []) } } : {}, orderBy: { name: 'asc' }, select: PROJECT }), filters: filtersOf(req, ['type', 'project_id', 'status']),
    });
  }

  private projects = () => this.prisma.db.projects.findMany({ orderBy: { id: 'asc' }, select: PROJECT });
  @Get('create') @RequirePermission(CREATE)
  async create(@Res() _res: Response) { return this.web.page('Work/Roadmaps/Create', { projects: await this.projects() }); }

  /** Opening it also sets right a progress that no longer fits its phases. */
  @Get(':id') @RequirePermission(VIEW)
  async show(@Param('id') id: string, @Res() _res: Response) {
    const found = await this.roadmaps.see(id);
    const roadmap = await this.roadmaps.refresh(found);
    const [project, users, parts] = await Promise.all([
      roadmap.project_id && this.prisma.db.projects.findFirst({ where: { id: roadmap.project_id }, select: PROJECT }), this.prisma.db.users.findMany({ orderBy: { name: 'asc' }, select: { id: true, name: true, email: true } }), this.roadmaps.page(roadmap),
    ]);
    return this.web.page('Work/Roadmaps/Show', {
      roadmap: {
        id: roadmap.id, name: roadmap.name, description: roadmap.description, type: roadmap.type, type_label: TYPE_LABELS[roadmap.type] ?? roadmap.type, project: project || null, status: roadmap.status, status_label: STATUS_LABELS[roadmap.status] ?? roadmap.status,
        progress: roadmap.progress, ...plainDays(roadmap), ...parts, created_at: roadmap.created_at, updated_at: roadmap.updated_at,
      }, users,
    });
  }
  @Get(':id/edit') @RequirePermission(EDIT)
  async edit(@Param('id') id: string, @Res() _res: Response) {
    const roadmap = await this.roadmaps.open(id);
    return this.web.page('Work/Roadmaps/Edit', { roadmap: { ...roadmap, ...plainDays(roadmap) }, projects: await this.projects() });
  }

  // The roadmap itself

  private form = () => validForm((body) => ({
    name: required(string(255)), description: nullable(string()), type: required(oneOf('company', 'project')), project_id: (body.type === 'project' ? required : nullable)(exists('projects', own())),
    status: required(oneOf('draft', 'active', 'completed', 'cancelled')), start_date: required(date), end_date: nullable(date, after(body.start_date)),
  }), { project_id: 'المشروع مطلوب في هذه الحالة.' });
  private read = (form: Form) => ({
    ...words(form, 'description'), ...days(form, 'end_date'), ...(form.project_id === undefined ? {} : { project_id: idOf(form.project_id) }), name: text(form.name), type: text(form.type), status: text(form.status), start_date: parseDay(form.start_date)!, updated_at: this.roadmaps.now(),
  });

  @Post() @RequirePermission(CREATE)
  async store(@Res() _res: Response) {
    const data = this.read(await this.form());
    await context().db.roadmaps.create({ data: { ...data, progress: 0, created_by: currentUser().id, tenant_id: currentUser().tenantId, created_at: data.updated_at } });
    return this.web.redirect(HOME, { success: 'تم إنشاء الخارطة الزمنية بنجاح' });
  }
  @Put(':id') @RequirePermission(EDIT)
  async update(@Param('id') id: string, @Res() _res: Response) {
    const roadmap = await this.roadmaps.open(id);
    await context().db.roadmaps.update({ where: { id: roadmap.id }, data: this.read(await this.form()) });
    return this.back(roadmap, 'تم تحديث الخارطة الزمنية بنجاح');
  }
  @Delete(':id') @RequirePermission(DELETE)
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    const roadmap = await this.roadmaps.open(id);
    const now = this.roadmaps.now();
    await context().db.roadmaps.update({ where: { id: roadmap.id }, data: { deleted_at: now, updated_at: now } });
    return this.web.redirect(HOME, { success: 'تم حذف الخارطة الزمنية بنجاح' });
  }
  private back = ({ id }: roadmaps, success: string) => this.web.redirect(`${HOME}/${id}`, { success });

  // Phases. Progress is never taken from a form.

  private phaseForm = () => validForm({ name: required(string(255)), description: nullable(string()), target_date: required(date), status: nullable(oneOf('pending', 'in_progress', 'completed', 'cancelled')), order: nullable(integer) });
  private async phaseOf(roadmap: roadmaps, id: string) {
    const phase = await context().db.roadmap_phases.findUnique({ where: { id: BigInt(id) } });
    if (!phase) throw new NotFound();
    if (phase.roadmap_id !== roadmap.id) throw new NotFound(NOT_FOUND_MESSAGE);
    return phase;
  }
  @Post(':id/phases') @RequirePermission(EDIT)
  async addPhase(@Param('id') id: string, @Res() _res: Response) {
    const roadmap = await this.roadmaps.open(id);
    const form = await this.phaseForm();
    const now = this.roadmaps.now();
    await this.records.transaction(async ({ tx }) => {
      await this.roadmaps.lock(tx, roadmap);
      const last = await tx.roadmap_phases.aggregate({ where: { roadmap_id: roadmap.id }, _max: { order: true } });
      await tx.roadmap_phases.create({ data: {
        ...words(form, 'description'), order: (last._max.order ?? 0) + 1, ...kept(form, 'order'), name: text(form.name), target_date: parseDay(form.target_date)!, roadmap_id: roadmap.id, tenant_id: currentUser().tenantId, progress: 0, status: 'pending', created_at: now, updated_at: now,
      } });
    });
    return this.back(roadmap, 'تم إنشاء المرحلة بنجاح');
  }
  @Put(':id/phases/:phase') @RequirePermission(EDIT)
  async changePhase(@Param('id') id: string, @Param('phase') phaseId: string, @Res() _res: Response) {
    const roadmap = await this.roadmaps.open(id);
    const phase = await this.phaseOf(roadmap, phaseId);
    const form = await this.phaseForm();
    await this.records.transaction(async ({ tx, after: later }) => {
      await this.roadmaps.lock(tx, roadmap);
      await tx.roadmap_phases.update({ where: { id: phase.id }, data: { ...words(form, 'description'), ...kept(form, 'order', 'status'), name: text(form.name), target_date: parseDay(form.target_date)! } });
      const settled = await this.roadmaps.settlePhase(tx, phase.id);
      await this.roadmaps.settle(tx, roadmap);
      if (settled.progress >= 100 && settled.status === 'completed') later.push(() => this.roadmaps.tell('phase', roadmap, settled));
    });
    return this.back(roadmap, 'تم تحديث المرحلة بنجاح');
  }
  /** Its tasks go with it. */
  @Delete(':id/phases/:phase') @RequirePermission(EDIT)
  async removePhase(@Param('id') id: string, @Param('phase') phaseId: string, @Res() _res: Response) {
    const roadmap = await this.roadmaps.open(id);
    const phase = await this.phaseOf(roadmap, phaseId);
    await this.records.transaction(async ({ tx }) => {
      await this.roadmaps.lock(tx, roadmap);
      await tx.roadmap_phases.delete({ where: { id: phase.id } });
      await this.roadmaps.settle(tx, roadmap);
    });
    return this.back(roadmap, 'تم حذف المرحلة بنجاح');
  }

  // Tasks

  private async taskOf(roadmap: roadmaps, id: string) {
    const task = await context().db.roadmap_tasks.findFirst({ where: { id: BigInt(id), deleted_at: null } });
    if (!task) throw new NotFound();
    if (task.roadmap_id !== roadmap.id) throw new NotFound(NOT_FOUND_MESSAGE);
    return task;
  }
  private taskForm = (roadmap: roadmaps, isNew: boolean) => validForm((body) => ({
    name: required(string(255)), description: nullable(string()),
    ...(isNew ? { phase_id: nullable(exists('roadmap_phases', { roadmap_id: roadmap.id })), parent_task_id: nullable(exists('roadmap_tasks', { roadmap_id: roadmap.id })), task_id: nullable(exists('tasks', own())) }
      : { status: nullable(oneOf('todo', 'in_progress', 'review', 'completed', 'cancelled')) }),
    start_date: nullable(date), due_date: nullable(date, ...(text(body.start_date) ? [fromOn(body, 'due_date', 'start_date')] : [])), priority: (isNew ? required : nullable)(oneOf('low', 'medium', 'high', 'urgent')),
    assignees: nullable(list), ...eachOf(body, 'assignees', { '': () => sometimes(exists('users', own())) }), order: nullable(integer),
  }));
  private async assign(tx: Tx, taskId: bigint, form: Form) {
    const now = this.roadmaps.now();
    const people = [...new Set(Object.values(form.assignees ?? {}).map((id) => BigInt(text(id))))];
    await tx.roadmap_task_assignees.createMany({ data: people.map((id) => ({ roadmap_task_id: taskId, user_id: id, role: 'primary', assigned_by: currentUser().id, assigned_at: now, tenant_id: currentUser().tenantId, created_at: now, updated_at: now })) });
  }
  @Post(':id/tasks') @RequirePermission(EDIT)
  async addTask(@Param('id') id: string, @Res() _res: Response) {
    const roadmap = await this.roadmaps.open(id);
    const form = await this.taskForm(roadmap, true);
    const now = this.roadmaps.now();
    const phaseId = idOf(form.phase_id);
    await this.records.transaction(async ({ tx }) => {
      await this.roadmaps.lock(tx, roadmap);
      const last = await tx.roadmap_tasks.aggregate({ where: { ...(phaseId ? {} : { roadmap_id: roadmap.id }), phase_id: phaseId, deleted_at: null }, _max: { order: true } });
      const task = await tx.roadmap_tasks.create({ data: {
        ...words(form, 'description'), ...days(form, 'start_date', 'due_date'), order: (last._max.order ?? 0) + 1, ...kept(form, 'order'), name: text(form.name), priority: text(form.priority), phase_id: phaseId, parent_task_id: idOf(form.parent_task_id), task_id: idOf(form.task_id),
        roadmap_id: roadmap.id, tenant_id: currentUser().tenantId, progress: 0, status: 'todo', created_by: currentUser().id, created_at: now, updated_at: now,
      } });
      await this.roadmaps.climb(tx, roadmap, task);
      await this.assign(tx, task.id, form);
    });
    return this.back(roadmap, 'تم إنشاء المهمة بنجاح');
  }
  /** Who worked on it hears that it is finished or late, before others take their place. */
  @Put(':id/tasks/:task') @RequirePermission(EDIT)
  async changeTask(@Param('id') id: string, @Param('task') taskId: string, @Res() _res: Response) {
    const roadmap = await this.roadmaps.open(id);
    const task = await this.taskOf(roadmap, taskId);
    const form = await this.taskForm(roadmap, false);
    await this.records.transaction(async ({ tx, after: later }) => {
      await this.roadmaps.lock(tx, roadmap);
      const changed = await tx.roadmap_tasks.update({ where: { id: task.id }, data: { ...words(form, 'description'), ...days(form, 'start_date', 'due_date'), ...kept(form, 'status', 'priority', 'order'), name: text(form.name) } });
      const settled = await this.roadmaps.climb(tx, roadmap, changed, task.status);
      const people = (await tx.roadmap_task_assignees.findMany({ where: { roadmap_task_id: task.id }, select: { user_id: true } })).map((row) => row.user_id);
      if (form.status === 'completed') later.push(() => this.roadmaps.tell('task', roadmap, settled, people));
      if (settled.due_date && settled.due_date <= this.roadmaps.now() && !['completed', 'cancelled'].includes(settled.status)) later.push(() => this.roadmaps.tell('late', roadmap, settled, people));
      if (form.assignees) {
        await tx.roadmap_task_assignees.deleteMany({ where: { roadmap_task_id: task.id } });
        await this.assign(tx, task.id, form);
      }
    });
    return this.back(roadmap, 'تم تحديث المهمة بنجاح');
  }
  @Post(':id/tasks/:task/assign') @RequirePermission(EDIT)
  async give(@Param('id') id: string, @Param('task') taskId: string, @Res() _res: Response) {
    const roadmap = await this.roadmaps.open(id);
    const task = await this.taskOf(roadmap, taskId);
    const form = await validForm({ user_id: required(exists('users', own())), role: required(oneOf('primary', 'secondary')) });
    const now = this.roadmaps.now();
    await this.records.transaction(async ({ tx }) => {
      await this.roadmaps.lock(tx, roadmap);
      const person = idOf(form.user_id)!;
      if (!(await tx.roadmap_task_assignees.count({ where: { roadmap_task_id: task.id, user_id: person } }))) await tx.roadmap_task_assignees.create({ data: { roadmap_task_id: task.id, user_id: person, role: text(form.role), assigned_by: currentUser().id, assigned_at: now, tenant_id: currentUser().tenantId, created_at: now, updated_at: now } });
    });
    return this.back(roadmap, 'تم تعيين المسؤول بنجاح');
  }
  @Delete(':id/tasks/:task/unassign/:user') @RequirePermission(EDIT)
  async take(@Param('id') id: string, @Param('task') taskId: string, @Param('user') user: string, @Res() _res: Response) {
    const roadmap = await this.roadmaps.open(id);
    const task = await this.taskOf(roadmap, taskId);
    await context().db.roadmap_task_assignees.deleteMany({ where: { roadmap_task_id: task.id, user_id: BigInt(user) } });
    return this.back(roadmap, 'تم إلغاء تعيين المسؤول بنجاح');
  }
  @Delete(':id/tasks/:task') @RequirePermission(DELETE)
  async removeTask(@Param('id') id: string, @Param('task') taskId: string, @Res() _res: Response) {
    const roadmap = await this.roadmaps.open(id);
    const task = await this.taskOf(roadmap, taskId);
    const now = this.roadmaps.now();
    await this.records.transaction(async ({ tx }) => {
      await this.roadmaps.lock(tx, roadmap);
      await tx.roadmap_tasks.update({ where: { id: task.id }, data: { deleted_at: now, updated_at: now } });
      if (task.phase_id) await this.roadmaps.settlePhase(tx, task.phase_id, true);
      await this.roadmaps.settle(tx, roadmap, true);
    });
    return this.back(roadmap, 'تم حذف المهمة بنجاح');
  }
}
