import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { Prisma, tasks } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { NOT_FOUND_MESSAGE, ValidationError } from '../../common/errors';
import { date, eachOf, every, exists, formBody, list, nullable, oneOf, parseDay, required, string, text, validForm } from '../../common/fields';
import { float } from '../../common/numbers';
import { Message, NotificationsService } from '../../common/notifications.service';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { PublicFiles } from '../../common/public-files';
import { storedAs, Upload } from '../../common/uploads';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, RedirectTo, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { all } from '../clients/client-scope';
import { ClientRecords, Work } from '../clients/records.service';
import { fromOn } from '../finance/paper-form';
import { asked, askedNumber, flagged } from '../inventory/lookups';
import { TASK_STATUSES } from './labels';
import { cameFrom, MANAGEMENT_PAGE } from './projects.controller';
import { Projects } from './projects.service';
import { TAG, Tasks } from './tasks.service';

const { sql, raw } = Prisma;
const VIEW = 'work.tasks.view';
const [CREATE, EDIT, DELETE] = ['work.tasks.create', 'work.tasks.edit', 'work.tasks.delete'] as const;
const FILTERS = ['search', 'status', 'priority', 'project_id', 'client_id', 'government_entity', 'city', 'overdue', 'sort', 'direction'];
const NOT_ON_PROJECT = 'المسند إليه يجب أن يكون من مدير المشروع أو أحد أعضاء الفريق المضافين على المشروع.';
const given = (title: string, message: string, id: bigint): Message => ({ type: 'activity', title, message, path: `/work/tasks/${id}`, label: 'عرض المهمة' });

export const taskForm = () => validForm((body) => ({
  name: required(string(255)), description: nullable(string()), government_entity: nullable(string(255)), city: nullable(string(255)), project_id: required(exists('projects', {})), assigned_to: nullable(exists('users', {})),
  priority: required(oneOf('low', 'medium', 'high', 'urgent')), status: required(oneOf(...Object.keys(TASK_STATUSES))), start_date: nullable(date), due_date: nullable(date, ...(text(body.start_date) ? [fromOn(body, 'due_date', 'start_date')] : [])),
  tags: nullable(list), ...eachOf(body, 'tags', { '': () => required(exists('tags', { tenant_id: currentUser().tenantId ?? undefined })) }),
}));
/** What the form carried; the rest of the task stays as it is. */
export const sentTask = (form: Record<string, unknown>) => {
  const words = ['description', 'government_entity', 'city'].filter((name) => form[name] !== undefined).map((name) => [name, form[name] as string | null]);
  return {
    name: text(form.name), priority: text(form.priority), status: text(form.status), ...(Object.fromEntries(words) as Partial<Pick<tasks, 'description' | 'government_entity' | 'city'>>), ...(form.assigned_to === undefined ? {} : { assigned_to: idOf(form.assigned_to) }),
    ...(form.start_date === undefined ? {} : { start_date: parseDay(form.start_date) }), ...(form.due_date === undefined ? {} : { due_date: parseDay(form.due_date) }),
  };
};

/** Tasks: the list, the board, the form and the page of each. Export stays in Laravel. */
@Controller('work/tasks')
@Screen('signed-in')
@RequirePermission(VIEW)
export class TasksController {
  constructor(
    private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly projects: Projects, private readonly tasks: Tasks, private readonly records: ClientRecords, private readonly notifications: NotificationsService,
  ) {}

  private projectNames = (where = this.projects.visible()) => context().db.$queryRaw<{ id: bigint; name: string; code: string; client_id: bigint | null }[]>`select projects.id, projects.name, projects.code, projects.client_id from projects where ${where} order by projects.id`;
  private pick = async (include: bigint | null) => (await this.projects.pickClients(include)).map(({ id, name, company, client_number }) => ({ id, name, company, client_number }));
  private values = async (column: 'government_entity' | 'city') => (await context().db.$queryRaw<{ value: string }[]>`select distinct ${raw(`tasks.${column}`)} as value from tasks where ${this.tasks.listed()} and ${raw(`tasks.${column}`)} <> '' order by value limit 400`).map((row) => row.value);

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const { db } = context();
    const user = currentUser();
    const perPage = perPageOf(req, 15);
    const where = await this.tasks.filters();
    const [rows, [counts], [stats], clients] = await Promise.all([
      this.tasks.rows(where, sql`${this.tasks.order()} limit ${perPage} offset ${(pageOf(req) - 1) * perPage}`),
      db.$queryRaw<{ total: bigint; open: bigint }[]>`select count(*) total, count(*) filter (where status not in ('completed', 'cancelled')) as open from tasks where ${where}`,
      db.$queryRaw<Record<string, bigint>[]>`select count(*) total, ${Prisma.join(['todo', 'in_progress', 'review', 'completed'].map((status) => sql`count(*) filter (where status = ${status}) as ${raw(status)}`))},
        count(*) filter (where due_date < ${this.projects.today()}::date and status not in ('completed', 'cancelled')) as overdue from tasks where ${await this.tasks.filters(true)}`,
      this.pick(askedNumber('client_id')),
    ]);
    const tags = await this.tasks.tags(rows.map((row) => row.id));
    return this.web.page('Work/Tasks/Index', {
      tasks: paginate(req, (await this.tasks.shown(rows)).map((row) => ({ ...row, tags: tags(row.id) })), Number(counts!.total), perPage), stats, completableCount: counts!.open, projects: await this.projectNames(), clients,
      governmentEntityFilterOptions: await this.values('government_entity'), cityFilterOptions: await this.values('city'), filters: filtersOf(req, FILTERS), can: { create: user.can(CREATE), edit: user.can(EDIT), delete: user.can(DELETE) },
    });
  }

  @Get('kanban')
  async kanban(@Res() _res: Response) {
    const projectId = asked('project_id');
    const where = all(this.tasks.onBoard(), projectId ? sql`tasks.project_id = ${askedNumber('project_id') ?? 0n}` : sql`true`);
    const rows = await this.tasks.shown(await this.tasks.rows(where, sql`order by tasks.updated_at desc, tasks.id desc`));
    return this.web.page('Work/Tasks/Kanban', {
      tasksByStatus: Object.fromEntries(['todo', 'in_progress', 'review', 'completed'].map((status) => [status, rows.filter((row) => row.status === status)])),
      projects: (await this.projectNames()).map(({ id, name, code }) => ({ id, name, code })), filterProjectId: projectId || null,
    });
  }

  private tags = () => this.prisma.db.tags.findMany({ orderBy: { id: 'asc' }, select: TAG });

  @Get('create') @RequirePermission(VIEW, CREATE)
  async create(@Res() _res: Response) {
    const [clientId, projectId] = [askedNumber('client_id'), askedNumber('project_id')];
    const projects = await this.projects.withAssignable(this.projects.visible());
    const client = (await this.projects.clients([clientId])).get(clientId!);
    if (clientId && !projects.some((project) => project.client_id === clientId)) {
      if (!client) throw new NotFound(NOT_FOUND_MESSAGE);
      throw new RedirectTo(`/leads/${clientId}`, { error: currentUser().limitedToOwnProjects
        ? 'لا توجد لديك مشاريع مرتبطة بهذا العميل ضمن نطاق عملك. اطلب من المسؤول إضافتك لفريق المشروع.' : 'أنشئ مشروعاً للعميل أولاً من تبويب «المشاريع» قبل إضافة مهام.' });
    }
    const withProjects = new Set(projects.map((project) => project.client_id));
    return this.web.page('Work/Tasks/Create', {
      projects, clients: (await this.pick(clientId)).filter(({ id }) => id === clientId || withProjects.has(id)), tags: await this.tags(), preselected_client_id: clientId,
      preselected_project_id: projects.some((project) => project.id === projectId) ? projectId : null, default_task_name: client ? `مهمة — ${client.company ? `${client.name} (${client.company})`.trim() : client.name}` : null,
    });
  }

  @Get(':id')
  async show(@Param('id') id: string, @Res() _res: Response) { return this.web.page('Work/Tasks/Show', await this.tasks.page(await this.tasks.open(id))); }

  @Get(':id/edit') @RequirePermission(VIEW, EDIT)
  async edit(@Param('id') id: string, @Res() _res: Response) {
    const task = await this.tasks.open(id);
    const { of } = await this.projects.taskFacts();
    const tags = (await this.tasks.tags([task.id]))(task.id);
    // Its own project is always among them, so that the form stays valid.
    const projects = await this.projects.withAssignable(all(this.projects.live(), sql`(${this.projects.visible()} or projects.id = ${task.project_id})`));
    return this.web.page('Work/Tasks/Edit', { task: { ...this.tasks.dated(task), ...of(task), tags }, projects: projects.map(({ client_id: _, ...project }) => project), tags: await this.tags(), tag_ids: tags.map((tag) => tag.id) });
  }

  // Changes

  /** Only what the form carried is changed. The project has to be the company's own, and the task goes to its manager or team. */
  private async read(form: Record<string, unknown>) {
    const project = await this.tasks.projectOf(BigInt(text(form.project_id)));
    if (!project) throw new NotFound(NOT_FOUND_MESSAGE);
    const assignee = idOf(form.assigned_to);
    if (assignee && !this.projects.assignable(project).some((person) => person.id === assignee)) throw new ValidationError({ assigned_to: [NOT_ON_PROJECT] });
    return { ...sentTask(form), project_id: project.id };
  }
  private tagIds = (form: Record<string, unknown>) => [...new Set(Object.values(form.tags ?? {}).map((id) => BigInt(text(id))))];
  private async setTags({ tx }: Work, id: bigint, ids: bigint[]) {
    const now = this.projects.now();
    await tx.task_tag.deleteMany({ where: { task_id: id, tag_id: { notIn: ids } } });
    await tx.task_tag.createMany({ data: ids.map((tag) => ({ task_id: id, tag_id: tag, created_at: now, updated_at: now })), skipDuplicates: true });
  }
  private async tellAssignee({ id, name, assigned_to: person }: Pick<tasks, 'id' | 'name' | 'assigned_to'>) {
    if (person && person !== currentUser().id) await this.notifications.send([person], given('تم تعيينك لمهمة', name, id));
  }

  @Post() @RequirePermission(VIEW, CREATE)
  async store(@Res() _res: Response) {
    const form = await taskForm();
    const data = await this.read(form);
    const now = this.projects.now();
    const task = await this.records.transaction(async (work) => {
      const created = await work.tx.tasks.create({ data: {
        ...data, progress: await this.tasks.progress(0n, data.status), completed_at: data.status === 'completed' ? now : null, created_by: currentUser().id, tenant_id: currentUser().tenantId, created_at: now, updated_at: now,
      } });
      await this.setTags(work, created.id, this.tagIds(form));
      await this.tasks.added(work, created);
      return created;
    });
    // Whoever added it is told too, as in Laravel.
    await this.notifications.sendToHolders(VIEW, given('مهمة جديدة', task.name, task.id), null);
    await this.tellAssignee(task);
    const flash = { success: 'تم إنشاء المهمة بنجاح' };
    return flagged(formBody().stay) ? this.web.back(flash) : this.web.redirect(`/work/tasks/${task.id}`, flash);
  }

  @Put(':id') @RequirePermission(VIEW, EDIT) async update(@Param('id') id: string, @Res() _res: Response) { return this.change(id); }
  @Patch(':id') @RequirePermission(VIEW, EDIT) async patch(@Param('id') id: string, @Res() _res: Response) { return this.change(id); }
  private async change(id: string) {
    const found = await this.prisma.db.tasks.count({ where: { id: BigInt(id) } });
    if (!found) throw new NotFound();
    const form = await taskForm();
    const task = await this.tasks.open(id);
    const data = await this.read(form);
    const now = this.projects.now();
    await this.records.transaction(async (work) => {
      await this.tasks.change(work, task, { ...data, completed_at: data.status === 'completed' ? task.completed_at ?? now : null });
      await this.setTags(work, task.id, this.tagIds(form));
    });
    if (data.assigned_to && data.assigned_to !== task.assigned_to) await this.tellAssignee({ id: task.id, name: data.name, assigned_to: data.assigned_to });
    return this.web.redirect(`/work/tasks/${id}`, { success: 'تم تحديث المهمة بنجاح' });
  }

  /** Finishes every task the filters show. */
  @Post('complete-all') @RequirePermission(EDIT)
  async completeAll(@Res() _res: Response) {
    const now = this.projects.now();
    const where = all(await this.tasks.filters(), sql`tasks.status not in ('completed', 'cancelled')`);
    const count = await context().db.$executeRaw`update tasks set status = 'completed', completed_at = ${this.projects.today()}::date, progress = 100, updated_at = ${now}::timestamp where ${where}`;
    return this.web.back({ success: `تم إكمال ${count} مهمة بنجاح` });
  }

  @Delete(':id') @RequirePermission(VIEW, DELETE)
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    const task = await this.tasks.open(id);
    const project = await this.prisma.db.projects.findFirst({ where: { id: task.project_id }, select: { project_manager_id: true } });
    const people = await this.projects.users([task.assigned_to, project?.project_manager_id ?? null]);
    await this.records.transaction((work) => this.tasks.remove(work, task));
    const tell = async (person: bigint | null | undefined, words: string) => { if (person && people.has(person) && person !== currentUser().id) await this.notifications.send([person], { type: 'warning', title: 'تم حذف مهمة', message: `تم حذف المهمة: ${task.name}${words}`, path: '/work/tasks', label: 'عرض المهام' }); };
    await tell(task.assigned_to, '');
    if (project?.project_manager_id !== task.assigned_to) await tell(project?.project_manager_id, ' من مشروعك');
    const flash = { success: 'تم حذف المهمة بنجاح' };
    return cameFrom(MANAGEMENT_PAGE) || cameFrom(/\/projects\/\d+(\?|$)/) ? this.web.back(flash) : this.web.redirect('/work/tasks', flash);
  }
}

/** What the page of a task does without leaving it; its files and the rest are in TaskPartsController. */
@Controller('api/tasks/:id')
@Screen('signed-in')
export class TaskActionsController {
  constructor(
    private readonly web: WebService, private readonly projects: Projects, private readonly tasks: Tasks, private readonly records: ClientRecords, private readonly notifications: NotificationsService, private readonly files: PublicFiles,
  ) {}

  @Post('subtasks') @RequirePermission(CREATE)
  async addSubtask(@Param('id') id: string, @Res() _res: Response) {
    const task = await this.tasks.open(id);
    const project = await this.tasks.projectOf(task.project_id);
    const people = project ? this.projects.assignable(project).map((person) => String(person.id)) : [];
    const form = await validForm({ title: required(string(255)), assigned_to: nullable(every(exists('users', {}), oneOf(...people))), government_entity: nullable(string(255)), city: nullable(string(255)) });
    const [title, assignee, now] = [text(form.title), idOf(form.assigned_to), this.projects.now()];
    await this.records.transaction(async (work) => {
      const last = await work.tx.task_subtasks.aggregate({ where: { task_id: task.id }, _max: { order_index: true } });
      const added = await work.tx.task_subtasks.create({ data: {
        task_id: task.id, title, assigned_to: assignee, government_entity: text(form.government_entity) || null, city: text(form.city) || null, order_index: (last._max.order_index ?? 0) + 1, created_by: currentUser().id, created_at: now, updated_at: now,
      } });
      await this.tasks.partsChanged(work, task, false);
      await this.tasks.log(work, task.id, 'subtask_added', title);
      await this.tasks.logForClient(work, task, 'task_subtask_added', `تم إضافة مهمة فرعية: ${title} للمهمة: ${task.name}`, ['TaskSubtask', added.id], title);
    });
    if (assignee && assignee !== currentUser().id) await this.notifications.send([assignee], given('تم تعيينك لمهمة فرعية', `${task.name} — ${title}`, task.id));
    return this.web.back({ success: 'تم إضافة المهمة الفرعية بنجاح' });
  }

  @Post('subtasks/:subtask/toggle') @RequirePermission(EDIT)
  async toggleSubtask(@Param('id') id: string, @Param('subtask') subtask: string, @Res() _res: Response) {
    const task = await this.tasks.open(id);
    const row = await context().db.task_subtasks.findUnique({ where: { id: BigInt(subtask) } });
    if (row?.task_id !== task.id) throw new NotFound(row ? NOT_FOUND_MESSAGE : '');
    const done = !row.is_completed;
    await this.records.transaction(async (work) => {
      await work.tx.task_subtasks.update({ where: { id: row.id }, data: { is_completed: done, updated_at: this.projects.now() } });
      await this.tasks.partsChanged(work, task, true);
      await this.tasks.log(work, task.id, done ? 'subtask_completed' : 'subtask_incomplete', row.title);
      await this.tasks.logForClient(work, task, done ? 'task_subtask_completed' : 'task_subtask_incomplete', `${done ? 'تم إنجاز مهمة فرعية' : 'تم إعادة فتح مهمة فرعية'}: ${row.title} للمهمة: ${task.name}`, ['TaskSubtask', row.id], row.title);
    });
    return this.web.back({});
  }

  @Post('toggle-completion') @RequirePermission(EDIT)
  async toggle(@Param('id') id: string, @Res() _res: Response) {
    const task = await this.tasks.open(id);
    const status = task.status === 'completed' ? 'in_progress' : 'completed';
    await this.records.transaction((work) => this.tasks.change(work, task, { status, completed_at: status === 'completed' ? this.projects.now() : null }));
    return this.web.back({ success: 'تم تحديث حالة المهمة بنجاح' });
  }

  @Post('attachments/:attachment/toggle-completion') @RequirePermission(EDIT)
  async toggleAttachment(@Param('id') id: string, @Param('attachment') attachment: string, @Res() _res: Response) {
    const task = await this.tasks.open(id);
    const row = await context().db.task_attachments.findUnique({ where: { id: BigInt(attachment) } });
    if (row?.task_id !== task.id) throw new NotFound(row ? NOT_FOUND_MESSAGE : '');
    await context().db.task_attachments.update({ where: { id: row.id }, data: { is_completed: !row.is_completed, updated_at: this.projects.now() } });
    return this.web.back({});
  }

  @Post('comments') @RequirePermission(VIEW)
  async comment(@Param('id') id: string, @Res() _res: Response) {
    const task = await this.tasks.open(id);
    if (!(await this.tasks.seesChat(task))) throw new Refused('غير مصرح لك بعرض أو المشاركة في شات هذه المهمة. الشات متاح لمن كُلّف بالمهمة أو بمهمة فرعية والأدمن فقط.');
    const { req } = web();
    const wantsJson = req.xhr || (req.get('accept') ?? '').includes('json');
    const body = formBody();
    const content = typeof body.content === 'string' ? body.content : '';
    const isPlace = [body.location_lat, body.location_lng].every((value) => text(value) !== '' && Number.isFinite(Number(value)));
    if (isPlace && (Math.abs(float(body.location_lat)) > 90 || Math.abs(float(body.location_lng)) > 180)) throw new ValidationError({ content: ['الموقع غير صحيح.'] });
    const files = [...(body.files instanceof Upload ? [body.files] : Object.values((body.files ?? {}) as Record<string, unknown>)).map((one) => ['file', one] as const), ...['voice', 'image', 'video'].map((kind) => [kind, body[kind]] as const)].filter((pair): pair is [string, Upload] => pair[1] instanceof Upload);
    if (!content && !isPlace && !files.length) {
      const message = 'أضف نصاً أو مرفقاً أو موقعاً.';
      return wantsJson ? this.web.json({ message }, 422) : this.web.backWithErrors({ content: [message] });
    }
    const now = this.projects.now();
    await this.records.transaction(async (work) => {
      const added = await work.tx.task_comments.create({ data: {
        task_id: task.id, user_id: currentUser().id, content, type: text(body.type).slice(0, 20) || 'text', ...(isPlace ? { location_lat: float(body.location_lat), location_lng: float(body.location_lng), location_label: text(body.location_label).slice(0, 500) || null } : {}), created_at: now, updated_at: now,
      } });
      const folder = `task-comment-attachments/${task.id}/${added.id}`;
      for (const [kind, sent] of files) {
        const filename = storedAs(sent);
        work.undo!.push(() => this.files.remove(`${folder}/${filename}`));
        await work.tx.task_comment_attachments.create({ data: { task_comment_id: added.id, file_path: await this.files.keep(sent, folder, filename), original_filename: sent.name, mime_type: sent.mime, file_size: BigInt(sent.size), type: kind, created_at: now, updated_at: now } });
      }
      await this.tasks.log(work, task.id, 'comment_added', null, 'تم إضافة تعليق');
      await this.tasks.logForClient(work, task, 'task_comment_added', `تم إضافة تعليق على المهمة: ${task.name}`, ['TaskComment', added.id], null);
    });
    return wantsJson ? this.web.json({ ok: true, message: 'تم إرسال التعليق بنجاح.' }) : this.web.back({ success: 'تم إرسال التعليق بنجاح' });
  }
}
