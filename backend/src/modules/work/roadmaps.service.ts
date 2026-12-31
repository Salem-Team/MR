import { Injectable } from '@nestjs/common';
import { Prisma, roadmap_phases, roadmap_tasks, roadmaps } from '@prisma/client';
import { context, currentUser } from '../../common/context';
import { dayText } from '../../common/dates';
import { round } from '../../common/numbers';
import { NotificationsService } from '../../common/notifications.service';
import { TenantPrisma } from '../../prisma/databases';
import { NotFound, Refused } from '../../web/web-errors';
import { all, ClientScope, Sql } from '../clients/client-scope';
import type { Tx } from '../clients/records.service';
import { day } from './projects.service';

const { sql } = Prisma;
/** How far a task without parts is, by its status alone. */
const DONE: Record<string, number> = { completed: 100, review: 75, in_progress: 50 };
/** Finished once everything under it is, and started with the first of it. */
const grown = (status: string, progress: number, waiting: string, started: string) => (progress >= 100 ? 'completed' : progress > 0 && status === waiting ? started : status);
const average = (value: number | null, otherwise: number) => (value === null ? otherwise : round(value, 0));
const EVENTS = {
  phase: { event: 'roadmap_phase_completed', kind: 'RoadmapPhaseCompletedNotification', type: 'success', title: 'تم إكمال المرحلة', icon: 'tabler-flag', priority: 'normal' },
  task: { event: 'roadmap_task_completed', kind: 'RoadmapTaskCompletedNotification', type: 'success', title: 'تم إكمال المهمة', icon: 'tabler-check', priority: 'normal' },
  late: { event: 'roadmap_deadline_missed', kind: 'RoadmapDeadlineMissedNotification', type: 'warning', title: 'تأخر موعد المهمة', icon: 'tabler-alert-triangle', priority: 'high' },
} as const;

/** Roadmaps, who sees them, and how progress climbs from a task to its phase and the roadmap: App\Models\Roadmap and what belongs to it. */
@Injectable()
export class Roadmaps {
  constructor(private readonly prisma: TenantPrisma, private readonly scope: ClientScope, private readonly notifications: NotificationsService) {}

  now = () => this.scope.now();
  /** Laravel writes no company on a roadmap, and shows it to every company. Here such a row belongs to the company of its project, or else of who made it. */
  live = (): Sql => {
    const { tenantId } = currentUser();
    return all(sql`roadmaps.deleted_at is null`, tenantId === null ? sql`true` : sql`coalesce(roadmaps.tenant_id, (select p.tenant_id from projects p where p.id = roadmaps.project_id), (select u.tenant_id from users u where u.id = roadmaps.created_by)) = ${tenantId}`);
  };
  /** People limited to their own work see the roadmaps with a task of theirs. */
  visible = () => all(this.live(), currentUser().limitedToOwnProjects
    ? sql`exists (select 1 from roadmap_tasks t join roadmap_task_assignees a on a.roadmap_task_id = t.id where t.roadmap_id = roadmaps.id and t.deleted_at is null and a.user_id = ${currentUser().id})` : sql`true`);
  rows = (where: Sql, tail: Sql = Prisma.empty) => context().db.$queryRaw<roadmaps[]>`select roadmaps.* from roadmaps where ${where} ${tail}`;

  async open(id: string): Promise<roadmaps> {
    const [roadmap] = await this.rows(all(this.live(), sql`roadmaps.id = ${BigInt(id)}`));
    if (!roadmap) throw new NotFound();
    return roadmap;
  }
  async see(id: string): Promise<roadmaps> {
    const roadmap = await this.open(id);
    if (!(await this.rows(all(this.visible(), sql`roadmaps.id = ${roadmap.id}`))).length) throw new Refused();
    return roadmap;
  }

  // Progress. Every change holds the roadmap's row, so that two at once cannot leave an average of the other's old numbers.

  lock = (tx: Tx, { id }: roadmaps) => tx.$queryRaw`select 1 from roadmaps where id = ${id} for update`;
  /** The average of its phases, or of its loose tasks while it has none. */
  private async overall(tx: Tx, { id, progress }: roadmaps) {
    const [found] = await tx.$queryRaw<{ value: number | null }[]>`select coalesce((select avg(progress) from roadmap_phases where roadmap_id = ${id}),
      (select avg(progress) from roadmap_tasks where roadmap_id = ${id} and phase_id is null and parent_task_id is null and deleted_at is null))::float8 as value`;
    return average(found!.value, progress);
  }
  private parts = async (tx: Tx, where: Prisma.roadmap_tasksWhereInput) => (await tx.roadmap_tasks.aggregate({ where: { ...where, deleted_at: null }, _avg: { progress: true } }))._avg.progress;

  /** `keepStatus`: when something is deleted only the number moves. */
  async settle(tx: Tx, { id }: roadmaps, keepStatus = false): Promise<roadmaps> {
    const roadmap = await tx.roadmaps.findUniqueOrThrow({ where: { id } });
    const progress = await this.overall(tx, roadmap);
    const status = keepStatus ? roadmap.status : grown(roadmap.status, progress, 'draft', 'active');
    return progress === roadmap.progress && status === roadmap.status ? roadmap : tx.roadmaps.update({ where: { id }, data: { progress, status, updated_at: this.now() } });
  }
  /** Laravel moves the status here only together with the number. */
  async refresh(roadmap: roadmaps): Promise<roadmaps> {
    if ((await this.overall(context().db, roadmap)) === roadmap.progress) return roadmap;
    return context().db.$transaction(async (tx) => { await this.lock(tx, roadmap); return this.settle(tx, roadmap); });
  }
  async settlePhase(tx: Tx, id: bigint, keepStatus = false): Promise<roadmap_phases> {
    const phase = await tx.roadmap_phases.findUniqueOrThrow({ where: { id } });
    const progress = average(await this.parts(tx, { phase_id: id, parent_task_id: null }), phase.progress);
    return tx.roadmap_phases.update({ where: { id }, data: { progress, status: keepStatus ? phase.status : grown(phase.status, progress, 'pending', 'in_progress'), updated_at: this.now() } });
  }
  /** `before`: its status before someone chose this one. As in Laravel, a choice to take it back from there stands, while the answer still counts it as reached. */
  private async settleTask(tx: Tx, { id, status }: roadmap_tasks, before?: string): Promise<roadmap_tasks> {
    const progress = average(await this.parts(tx, { parent_task_id: id }), DONE[status] ?? 0);
    const reached = grown(status, progress, 'todo', 'in_progress');
    return { ...(await tx.roadmap_tasks.update({ where: { id }, data: { progress, status: reached === before ? status : reached, updated_at: this.now() } })), status: reached };
  }
  /** After a task was added or changed: itself, the task it is part of, its phase and the roadmap. */
  async climb(tx: Tx, roadmap: roadmaps, task: roadmap_tasks, before?: string): Promise<roadmap_tasks> {
    const settled = await this.settleTask(tx, task, before);
    const parent = task.parent_task_id && (await tx.roadmap_tasks.findFirst({ where: { id: task.parent_task_id, deleted_at: null } }));
    if (parent) await this.settleTask(tx, parent);
    if (task.phase_id) await this.settlePhase(tx, task.phase_id);
    await this.settle(tx, roadmap);
    return settled;
  }

  // The page

  async page(roadmap: roadmaps) {
    const { db } = context();
    const [phases, tasks, milestones, assignees] = await Promise.all([
      db.roadmap_phases.findMany({ where: { roadmap_id: roadmap.id }, orderBy: [{ order: 'asc' }, { id: 'asc' }] }), db.roadmap_tasks.findMany({ where: { roadmap_id: roadmap.id, deleted_at: null }, orderBy: [{ order: 'asc' }, { id: 'asc' }] }),
      db.roadmap_milestones.findMany({ where: { roadmap_id: roadmap.id }, orderBy: [{ order: 'asc' }, { id: 'asc' }] }),
      db.$queryRaw<{ task: bigint; id: bigint; name: string; email: string; role: string }[]>`select a.roadmap_task_id as task, u.id, u.name, u.email, a.role from roadmap_task_assignees a join roadmap_tasks t on t.id = a.roadmap_task_id
        join users u on u.id = a.user_id and u.deleted_at is null and ${this.scope.own('u')} where t.roadmap_id = ${roadmap.id} order by a.id`,
    ]);
    const shown = (task: roadmap_tasks): object => ({
      id: task.id, name: task.name, description: task.description, phase_id: task.phase_id, progress: task.progress, status: task.status, status_label: TASK_LABELS[task.status] ?? task.status, priority: task.priority,
      priority_label: PRIORITIES[task.priority] ?? task.priority, start_date: day(task.start_date), due_date: day(task.due_date), order: task.order, parent_task_id: task.parent_task_id,
      assignees: assignees.filter((one) => one.task === task.id).map(({ task: _, ...person }) => person), subtasks: tasks.filter((one) => one.parent_task_id === task.id).map(shown),
    });
    const under = (phaseId: bigint | null) => tasks.filter((task) => task.phase_id === phaseId && task.parent_task_id === null).map(shown);
    const step = ({ id, name, description, target_date, progress, status }: Pick<roadmap_phases, 'id' | 'name' | 'description' | 'target_date' | 'progress' | 'status'>) => ({ id, name, description, target_date: day(target_date), progress, status, status_label: STEP_LABELS[status] ?? status });
    return { milestones: milestones.map(step), phases: phases.map((phase) => ({ ...step(phase), order: phase.order, tasks: under(phase.id) })), tasks: under(null) };
  }

  // News

  /** To whoever made the roadmap and `people`, unless they turned this kind off. Whoever acted is told too, as in Laravel. */
  async tell(news: keyof typeof EVENTS, roadmap: roadmaps, about: roadmap_phases | roadmap_tasks, people: bigint[] = []) {
    const { event, kind, ...look } = EVENTS[news];
    const found = await this.prisma.db.users.findMany({ where: { id: { in: [...people, ...(roadmap.created_by ? [roadmap.created_by] : [])] } }, select: { id: true, notification_preferences: true } });
    const willing = found.filter(({ notification_preferences: given }) => {
      const { mute, mute_in_app: older } = (given ?? {}) as Record<string, unknown>;
      const muted = mute ?? older;
      return !Array.isArray(muted) || !(muted.includes(event) || muted.includes('roadmap'));
    });
    const due = 'due_date' in about && about.due_date ? dayText(about.due_date) : null;
    await this.notifications.send(willing.map(({ id }) => id), {
      ...look, kind, message: about.name + (news === 'late' && due ? ` (كان الموعد: ${due})` : ''), path: `/work/roadmap/${roadmap.id}`, label: 'عرض الخارطة الزمنية',
      meta: { roadmap_id: Number(roadmap.id), [news === 'phase' ? 'phase_id' : 'task_id']: Number(about.id), ...(news === 'late' ? { due_date: due } : { roadmap_name: roadmap.name }) },
    });
  }
}
export const STATUS_LABELS: Record<string, string> = { draft: 'مسودة', active: 'نشط', completed: 'مكتمل', cancelled: 'ملغي' };
export const TYPE_LABELS: Record<string, string> = { company: 'شركة', project: 'مشروع' };
const STEP_LABELS: Record<string, string> = { pending: 'قيد الانتظار', in_progress: 'قيد التنفيذ', completed: 'مكتمل', cancelled: 'ملغي' };
const TASK_LABELS: Record<string, string> = { todo: 'قيد الانتظار', in_progress: 'قيد التنفيذ', review: 'قيد المراجعة', completed: 'مكتمل', cancelled: 'ملغي' };
const PRIORITIES: Record<string, string> = { low: 'منخفض', medium: 'متوسط', high: 'عالي', urgent: 'عاجل' };
