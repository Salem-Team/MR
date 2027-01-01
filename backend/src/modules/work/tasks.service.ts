import { Injectable } from '@nestjs/common';
import { Prisma, tasks } from '@prisma/client';
import { context, currentUser, web } from '../../common/context';
import { announce, countFinished, countStatus, dashboardChanged } from '../../common/dashboard';
import { round } from '../../common/numbers';
import { setting } from '../../common/settings';
import { TenantPrisma } from '../../prisma/databases';
import { NotFound, Refused } from '../../web/web-errors';
import { all, any, not, Sql } from '../clients/client-scope';
import { fileSize } from '../clients/documents';
import { ClientRecords, Work } from '../clients/records.service';
import { contains, flagged } from '../inventory/lookups';
import { TASK_STATUSES } from './labels';
import { day, Projects, url } from './projects.service';

const { sql, raw, join } = Prisma;
export const TAG = { id: true, name: true, color: true, icon: true } as const;
const SORTS: Record<string, string> = { code: 'id', project: 'project_id', ...Object.fromEntries(['id', 'name', 'project_id', 'priority', 'status', 'progress', 'due_date', 'start_date', 'created_at', 'updated_at'].map((column) => [column, column])) };
/** What each entry of the log says. With a name it is added after a colon. */
const EVENTS: Record<string, string> = {
  created: 'تم إنشاء المهمة', deleted: 'تم حذف المهمة', restored: 'تم استعادة المهمة', comment_added: 'تم إضافة تعليق', comment_updated: 'تم تعديل تعليق', comment_deleted: 'تم حذف تعليق', dependency_added: 'تم إضافة تبعية لمهمة أخرى', dependency_removed: 'تم إزالة تبعية',
};
const NAMED_EVENTS: Record<string, string> = {
  subtask_added: 'تم إضافة مهمة فرعية', subtask_updated: 'تم تحديث مهمة فرعية', subtask_deleted: 'تم حذف مهمة فرعية', subtask_completed: 'تم إكمال مهمة فرعية', subtask_incomplete: 'تم إلغاء إكمال مهمة فرعية',
  attachment_added: 'تم رفع مرفق', attachment_deleted: 'تم حذف مرفق', tag_attached: 'تم إضافة علامة', tag_detached: 'تم إزالة علامة',
};
/** A filter as it was sent, in the address or, when finishing every task, in the form. */
const sent = (name: string) => { const { req } = web(); const value = (req.body as Record<string, unknown> | undefined)?.[name] ?? req.query[name]; return typeof value === 'string' || typeof value === 'number' ? String(value).trim() : typeof value === 'boolean' ? value : ''; };
const sentText = (name: string) => String(sent(name) || '');
/** An id that is not a number matches nothing. */
const sentId = (name: string) => (/^\d{1,18}$/.test(sentText(name)) ? BigInt(sentText(name)) : 0n);

/** Tasks, who may see and change them, and how they read: App\Models\Task. */
@Injectable()
export class Tasks {
  constructor(private readonly prisma: TenantPrisma, private readonly projects: Projects, private readonly records: ClientRecords) {}

  private mine = () => sql`(tasks.assigned_to = ${currentUser().id} or exists (select 1 from task_subtasks s where s.task_id = tasks.id and s.assigned_to = ${currentUser().id}))`;
  private live = () => all(sql`tasks.deleted_at is null`, this.projects.own('tasks'));
  private project = (where: Sql) => sql`exists (select 1 from projects where projects.id = tasks.project_id and ${this.projects.live()} and (${where}))`;
  /** The list shows people with their own work only what they were given. */
  listed = () => all(this.live(), currentUser().limitedToOwnProjects ? this.mine() : sql`true`);
  /** The board also shows them all work of their projects, and nothing to anyone else but administrators, as in Laravel. */
  onBoard = () => all(this.live(), sql`tasks.status in ('todo', 'in_progress', 'review', 'completed')`, currentUser().isAdmin ? sql`true` : currentUser().limitedToOwnProjects ? any(this.mine(), this.project(this.projects.visible())) : sql`false`);

  /** The filters of the list. `whole` leaves out those that only divide its figures. */
  async filters(whole = false): Promise<Sql> {
    const parts = [this.listed()];
    const search = sentText('search');
    if (search) {
      const prefix = String(await setting('projects.task_prefix')).replace(/-+$/, '').replace(/[.*+?^${}()|[\]\\/-]/g, '\\$&');
      const [, id] = new RegExp(`^#?\\s*${prefix}\\s*-?\\s*\\d{4}\\s*-?\\s*0*(\\d{1,18})\\s*$`, 'iu').exec(search) ?? [];
      parts.push(any(
        contains(search, 'tasks.name'), this.project(any(contains(search, 'projects.name'), await this.projects.client(contains(search, 'clients.name', 'clients.company')))),
        sql`exists (select 1 from users u where u.id = tasks.assigned_to and u.deleted_at is null and ${this.projects.own('u')} and ${contains(search, 'u.name')})`, ...(id ? [sql`tasks.id = ${BigInt(id)}`] : []),
      ));
    }
    if (!whole) for (const column of ['status', 'priority']) if (sentText(column)) parts.push(sql`${raw(`tasks.${column}`)} = ${sentText(column)}`);
    if (sentText('project_id')) parts.push(sql`tasks.project_id = ${sentId('project_id')}`);
    if (sentText('client_id')) parts.push(this.project(sql`projects.client_id = ${sentId('client_id')}`));
    for (const column of ['government_entity', 'city']) if (sentText(column)) parts.push(contains(sentText(column), `tasks.${column}`));
    if (!whole && flagged(sent('overdue'))) parts.push(sql`tasks.due_date < ${this.projects.today()}::date`, not(sql`tasks.status in (${join((await setting('projects.non_overdue_statuses')) as string[])})`));
    return all(...parts);
  }
  order = () => sql`order by ${raw(`tasks.${SORTS[sentText('sort')] ?? 'created_at'} ${sentText('direction').toLowerCase() === 'asc' ? 'asc' : 'desc'}`)}, tasks.id desc`;
  rows = (where: Sql, tail: Sql) => context().db.$queryRaw<tasks[]>`select tasks.* from tasks where ${where} ${tail}`;

  /** Tasks as Laravel sends the whole model. */
  async shown(rows: tasks[]) {
    const [{ of }, projects, people] = await Promise.all([
      this.projects.taskFacts(), this.prisma.db.projects.findMany({ where: { id: { in: rows.map((row) => row.project_id) } }, select: { id: true, name: true, code: true, client_id: true } }), this.projects.users(rows.map((row) => row.assigned_to)),
    ]);
    const clients = await this.projects.clients(projects.map((project) => project.client_id));
    const byId = new Map(projects.map((project) => [project.id, project]));
    return rows.map((row) => {
      const project = byId.get(row.project_id);
      const person = people.get(row.assigned_to!);
      return { ...this.dated(row), ...of(row), project: project ? { ...project, client: clients.get(project.client_id!) ?? null } : null, assigned_user: person ? { id: person.id, name: person.name } : null };
    });
  }
  dated = (row: tasks) => ({ ...row, start_date: day(row.start_date), due_date: day(row.due_date), completed_at: day(row.completed_at) });
  async tags(ids: bigint[]) {
    const own = await this.prisma.db.tags.findMany({ where: { task_tag: { some: { task_id: { in: ids } } } } });
    const links = await context().db.task_tag.findMany({ where: { task_id: { in: ids }, tag_id: { in: own.map((tag) => tag.id) } }, orderBy: { id: 'asc' } });
    return (id: bigint) => links.filter((link) => link.task_id === id).map(({ id: _, ...pivot }) => ({ ...own.find((tag) => tag.id === pivot.tag_id)!, pivot }));
  }

  // One task

  /** Given to the user, whole or in part. */
  private isGiven = async (task: tasks) => task.assigned_to === currentUser().id || (await context().db.task_subtasks.count({ where: { task_id: task.id, assigned_to: currentUser().id } })) > 0;
  private takesPart = async (task: tasks) => (await this.isGiven(task)) || (await this.projects.takesPart(task.project_id));
  /** The task in the address, if this user may do this with it. */
  async open(id: string): Promise<tasks> {
    const task = await this.prisma.db.tasks.findFirst({ where: { id: BigInt(id) } });
    if (!task) throw new NotFound();
    const user = currentUser();
    if (['employee', 'staff', 'partner'].includes(user.role) && user.limitedToOwnProjects && !(await this.takesPart(task))) throw new Refused();
    return task;
  }
  seesChat = async (task: tasks) => currentUser().isAdmin || this.takesPart(task);
  /** Its project with the people it may be given to; none once the project is deleted. */
  async projectOf(id: bigint) {
    const row = await this.prisma.db.projects.findFirst({ where: { id } });
    return row && (await this.projects.load([row]))[0]!;
  }

  /** From its subtasks; without any, from its status. */
  async progress(id: bigint, status: string, tx: Prisma.TransactionClient = context().db): Promise<number> {
    const parts = await tx.task_subtasks.findMany({ where: { task_id: id }, select: { is_completed: true } });
    if (parts.length) return round((parts.filter((part) => part.is_completed).length / parts.length) * 100, 0);
    if (status === 'in_progress' || status === 'review') return Math.trunc(Number(await setting(`projects.progress_${status}`)));
    return status === 'completed' ? 100 : 0;
  }

  async page(task: tasks) {
    const { db } = context();
    const { id } = task;
    const seesChat = await this.seesChat(task);
    const byId = { id: 'asc' } as const;
    const [project, tags, subtasks, comments, attachments, activities, { of }] = await Promise.all([
      this.projectOf(task.project_id), this.tags([id]), db.task_subtasks.findMany({ where: { task_id: id }, orderBy: [{ order_index: 'asc' }, byId], include: { task_subtask_attachments: { orderBy: byId } } }),
      seesChat ? db.task_comments.findMany({ where: { task_id: id }, orderBy: [{ created_at: 'asc' }, byId], include: { task_comment_attachments: { orderBy: byId } } }) : [],
      db.task_attachments.findMany({ where: { task_id: id }, orderBy: byId }), db.task_activities.findMany({ where: { task_id: id }, orderBy: [{ created_at: 'desc' }, { id: 'desc' }], take: 50 }), this.projects.taskFacts(),
    ]);
    if (seesChat) await db.task_comments.updateMany({ where: { task_id: id, user_id: { not: currentUser().id }, read_at: null }, data: { read_at: this.projects.now(), updated_at: this.projects.now() } });
    const people = await this.projects.users([task.assigned_to, ...subtasks.map((row) => row.assigned_to), ...comments.map((row) => row.user_id), ...activities.map((row) => row.user_id)]);
    const person = (who: bigint | null) => { const found = people.get(who!); return found ? { id: found.id, name: found.name } : null; };
    // Whoever wrote it may have been deleted since; Laravel shows an error page then.
    const author = (who: bigint) => person(who) ?? { id: who, name: '' };
    const links = (path: string) => ({ download_url: url(`/api/tasks/${id}/${path}/download`), view_url: url(`/api/tasks/${id}/${path}/view`) });
    const file = <T extends { id: bigint; original_filename: string; mime_type: string; file_size: bigint }>(row: T) => ({ id: row.id, original_filename: row.original_filename, mime_type: row.mime_type, file_size: row.file_size });
    return {
      task: {
        id, code: of(task).code, can_see_task_chat: seesChat, name: task.name, description: task.description, government_entity: task.government_entity, city: task.city,
        project: project && { id: project.id, name: project.name, code: project.code, client: project.client && { id: project.client.id, name: project.client.name, company: project.client.company, branch: project.client.branch } },
        assigned_to: person(task.assigned_to), priority: task.priority, status: task.status, status_label: TASK_STATUSES[task.status] ?? task.status, progress: await this.progress(id, task.status), start_date: task.start_date, due_date: task.due_date, completed_at: task.completed_at,
        tags: tags(id).map(({ id: tag, name, color, icon }) => ({ id: tag, name, color, icon })),
        subtasks: subtasks.map((row) => ({
          id: row.id, title: row.title, government_entity: row.government_entity, city: row.city, is_completed: row.is_completed, assigned_to: person(row.assigned_to),
          attachments: row.task_subtask_attachments.map((one) => ({ ...file(one), formatted_file_size: fileSize(one.file_size, true), view_count: one.view_count, ...links(`subtasks/${row.id}/attachments/${one.id}`) })),
        })),
        comments: comments.map((row) => ({
          id: row.id, content: row.content, type: row.type, user: author(row.user_id), is_edited: row.is_edited, read_at: row.read_at && this.projects.iso(row.read_at),
          location_lat: row.location_lat?.toFixed(8) ?? null, location_lng: row.location_lng?.toFixed(8) ?? null, location_label: row.location_label, created_at: row.created_at && this.projects.iso(row.created_at), created_at_12h: row.created_at && twelveHours(row.created_at),
          attachments: row.task_comment_attachments.map((one) => ({ ...file(one), type: one.type, ...links(`comments/${row.id}/attachments/${one.id}`) })),
        })),
        attachments: attachments.map((row) => ({ ...file(row), filename: row.filename, view_count: row.view_count, is_completed: row.is_completed, ...links(`attachments/${row.id}`) })),
        activities: activities.map((row) => ({ id: row.id, action: row.action, user: author(row.user_id), description: row.description || described(row), created_at: row.created_at })), created_at: task.created_at, updated_at: task.updated_at,
      },
      projectTeamUsers: project ? this.projects.assignable(project) : [],
    };
  }

  // What a change leaves behind

  log = ({ tx }: Work, id: bigint, action: string, name: string | null, description: string | null = null) => tx.task_activities.create({ data: { task_id: id, user_id: currentUser().id, action, new_value: name, description, created_at: this.projects.now() } });
  private clientOf = async (work: Work, projectId: bigint) => (await this.prisma.within(work.tx).projects.findFirst({ where: { id: projectId }, select: { client_id: true } }))?.client_id ?? null;
  async logForClient(work: Work, task: tasks, action: string, description: string, subject: [string, bigint], name: string | null) {
    const client = await this.clientOf(work, task.project_id);
    if (client) await this.records.log(work, client, { action, description, new: name, subject });
  }
  /** The project follows, and the dashboard's news tell of it. */
  private async spread(work: Work, task: tasks, clientId: bigint | null) {
    await announce(work, task.tenant_id, 'task', task.id, clientId, { title: `مهمة: ${task.name}`, description: `تحديث المهمة — الحالة: ${task.status}`, status: task.status, amount: null }, this.projects.now());
    dashboardChanged(work, task.tenant_id, false);
  }

  async added(work: Work, task: tasks) {
    const client = await this.clientOf(work, task.project_id);
    const now = this.projects.now();
    await this.log(work, task.id, 'created', null, 'تم إنشاء المهمة');
    if (client) await this.records.log(work, client, { action: 'task_created', description: `تم إنشاء مهمة: ${task.name}`, new: task.name, subject: ['Task', task.id] });
    await countStatus(work, task.tenant_id, 'tasks', null, task.status, now);
    if (task.status === 'completed') await countFinished(work, task.tenant_id, now, 1, now);
    await this.spread(work, task, client);
    await this.projects.tasksChanged(work, task.project_id);
  }

  /** Stores what differs and logs each field of it. The progress goes along unlogged. */
  async change(work: Work, task: tasks, wanted: Partial<tasks>) {
    const { tx } = work;
    const now = this.projects.now();
    const changed = (Object.entries(wanted) as [string, Stored][]).filter(([key, value]) => stored(value) !== stored(task[key as keyof tasks]));
    const next = { ...task, ...wanted };
    const progress = await this.progress(task.id, next.status, tx);
    if (changed.length || progress !== task.progress) await tx.tasks.update({ where: { id: task.id }, data: { ...Object.fromEntries(changed), progress, updated_at: now } });
    if (changed.length) {
      for (const [field, value] of changed.sort(([a], [b]) => FIELDS.indexOf(a) - FIELDS.indexOf(b))) {
        await tx.task_activities.create({ data: { task_id: task.id, user_id: currentUser().id, action: field === 'status' ? 'status_changed' : 'updated', field_name: field, old_value: stored(task[field as keyof tasks]), new_value: field.endsWith('_date') ? stored(value)?.slice(0, 10) ?? null : stored(value), created_at: now } });
      }
      const client = await this.clientOf(work, next.project_id);
      const before = next.project_id === task.project_id ? client : await this.clientOf(work, task.project_id);
      const tell = (id: bigint, action: string, description: string) => this.records.log(work, id, { action, description, new: next.name, subject: ['Task', task.id] });
      const moved = next.status !== task.status;
      if (before && before !== client) await tell(before, 'task_moved', `تم نقل المهمة: ${next.name}`);
      if (client) await tell(client, moved ? 'task_status_changed' : 'task_updated', moved ? `تم تغيير حالة المهمة: ${next.name} إلى ${TASK_STATUSES[next.status]!}` : `تم تحديث المهمة: ${next.name}`);
      await countStatus(work, task.tenant_id, 'tasks', task.status, next.status, now);
      if (moved && task.status === 'completed') await countFinished(work, task.tenant_id, task.updated_at ?? now, -1, now);
      if (moved && next.status === 'completed') await countFinished(work, task.tenant_id, now, 1, now);
      if (changed.some(([field]) => NEWS.includes(field))) await this.spread(work, next, client);
    }
    await this.projects.tasksChanged(work, next.project_id);
  }

  async remove(work: Work, task: tasks) {
    const { tx } = work;
    const now = this.projects.now();
    await tx.task_dependencies.deleteMany({ where: { OR: [{ task_id: task.id }, { depends_on_task_id: task.id }] } });
    await tx.tasks.update({ where: { id: task.id }, data: { deleted_at: now, updated_at: now } });
    await countStatus(work, task.tenant_id, 'tasks', task.status, null, now);
    if (task.status === 'completed') await countFinished(work, task.tenant_id, task.updated_at ?? now, -1, now);
    await this.log(work, task.id, 'deleted', null, 'تم حذف المهمة');
    await this.logForClient(work, task, 'task_deleted', `تم حذف مهمة: ${task.name}`, ['Task', task.id], task.name);
    await this.projects.tasksChanged(work, task.project_id);
  }

  async restored(work: Work, task: tasks, now: Date) {
    await countStatus(work, task.tenant_id, 'tasks', null, task.status, now);
    if (task.status === 'completed') await countFinished(work, task.tenant_id, now, 1, now);
    await this.log(work, task.id, 'restored', null, 'تم استعادة المهمة');
    await this.logForClient(work, task, 'task_restored', `تم استعادة مهمة: ${task.name}`, ['Task', task.id], task.name);
    await this.projects.tasksChanged(work, task.project_id);
  }

  /** After a subtask changed. Finishing the last one finishes the task; that is neither logged nor counted, as in Laravel. */
  async partsChanged({ tx, after }: Work, task: tasks, toggled: boolean) {
    const now = this.projects.now();
    const finished = toggled && task.status !== 'completed' && !(await tx.task_subtasks.count({ where: { task_id: task.id, is_completed: false } }));
    const progress = await this.progress(task.id, task.status, tx);
    if (finished || progress !== task.progress) await tx.tasks.update({ where: { id: task.id }, data: { progress, ...(finished ? { status: 'completed', completed_at: now } : {}), updated_at: now } });
    await this.projects.tasksChanged({ tx, after }, task.project_id);
  }
}

/** The order of the columns, in which Laravel logs them. */
const FIELDS = ['name', 'description', 'government_entity', 'city', 'project_id', 'assigned_to', 'priority', 'status', 'start_date', 'due_date', 'completed_at'];
const NEWS = ['status', 'name', 'assigned_to', 'priority', 'due_date', 'project_id'];
type Stored = string | number | bigint | Date | null | undefined;
const stored = (value: Stored) => (value === null || value === undefined ? null : value instanceof Date ? value.toISOString().slice(0, 19).replace('T', ' ') : String(value));
const twelveHours = (time: Date) => `${time.getUTCHours() % 12 || 12}:${time.toISOString().slice(14, 16)} ${time.getUTCHours() < 12 ? 'am' : 'pm'}`;
function described({ action, field_name: field, old_value: from, new_value: to }: { action: string; field_name: string | null; old_value: string | null; new_value: string | null }): string {
  const status = (value: string | null) => TASK_STATUSES[value!] ?? value ?? '';
  if (action === 'updated') return `تم تحديث ${field || 'المهمة'}`;
  if (action === 'status_changed') return `تم تغيير الحالة من ${status(from)} إلى ${status(to)}`;
  const named = NAMED_EVENTS[action];
  return named ? named + (to ? `: ${to}` : '') : EVENTS[action] ?? action;
}
