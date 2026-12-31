import { Injectable } from '@nestjs/common';
import { calendar_events, Prisma } from '@prisma/client';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { all, any, ClientScope, Sql } from '../clients/client-scope';
import { FinanceScope } from '../finance/finance-scope';
import { money } from '../finance/papers.service';
import { StockService } from '../inventory/stock.service';
import { Projects } from '../work/projects.service';
import { Roadmaps } from '../work/roadmaps.service';

const { sql } = Prisma;
export interface Range { from: Date; to: Date }
type Person = { id: bigint; name: string };
interface Shown {
  id: bigint | string; title: string; description: string | null; type: string; type_label: string; start: string; end: string; color: string; all_day: boolean; location: string | null; user: Person | null; source_module: string; event_kind: string; [more: string]: unknown;
}
type Scored = Shown & { event_key: string; smart_score: number; smart_tier: string; smart_labels: string[]; has_time_conflict: boolean };

const HOUR = 3_600_000;
const MOST = 350;
const [HR, FINANCE, TASKS, PROJECTS, CONTRACTS, CRM] = ['#2563EB', '#059669', '#EA580C', '#0D9488', '#0891B2', '#7C3AED'];
const LATE = '#DC2626';
const TYPES: Record<string, string> = { meeting: 'اجتماع', project: 'مشروع', task: 'مهمة', reminder: 'تذكير', holiday: 'عطلة', other: 'أخرى' };
const LEAVES: Record<string, string> = { pending: 'قيد الانتظار', approved: 'موافق عليه', rejected: 'مرفوض', cancelled: 'ملغي' };
/** How far each reason moves an event up the list: config/calendar.php. */
const WEIGHTS = { base: 50, missed: 45, today: 38, hours: 48, soon: 22, opened: 6, openedMost: 28, meeting: 25, overdue: 40, critical: 115, high: 90, normal: 65 };
const MISSED = ['task_due', 'roadmap_task_due', 'project_deadline', 'invoice_due', 'contract_end', 'client_follow_up'];
const OPENED_FOR = 60 * 60 * 24 * 90;

const at = (day: Date, hour: number) => new Date(day.getTime() + hour * HOUR);
const stamp = (time: Date) => time.toISOString().slice(0, 16);
const moment = (time: string) => new Date(`${time}:00Z`);
const inOrder = (a: Shown, b: Shown) => (a.start < b.start ? -1 : a.start > b.start ? 1 : 0);
const twelveHours = (time: Date) => { const hour = time.getUTCHours(); return `${String(hour % 12 || 12).padStart(2, '0')}:${String(time.getUTCMinutes()).padStart(2, '0')} ${hour < 12 ? 'AM' : 'PM'}`; };
export const invited = ({ attendees }: Pick<calendar_events, 'attendees'>) => (Array.isArray(attendees) ? attendees : []) as (number | string)[];
export const isInvited = (event: Pick<calendar_events, 'attendees'>) => invited(event).includes(Number(currentUser().id));

/** The calendar: its own events, and the days of other parts of the system that the user may see. App\Services\Calendar. */
@Injectable()
export class CalendarService {
  constructor(private readonly scope: ClientScope, private readonly rows: FinanceScope, private readonly stock: StockService, private readonly projects: Projects, private readonly roadmaps: Roadmaps) {}
  now = () => this.scope.now();
  private tense = (start: Date, end: Date) => { const now = this.now(); return { is_past: end < now, is_upcoming: start > now, is_today: dayText(start) === dayText(now) }; };

  /** Events someone wrote, that touch these days. */
  async own({ from, to }: Range): Promise<calendar_events[]> {
    const user = currentUser();
    const mine = sql`t.user_id = ${user.id} or t.attendees::jsonb @> to_jsonb(${user.id}::bigint)`;
    return context().db.$queryRaw<calendar_events[]>`select t.* from calendar_events t where ${this.rows.rows('calendar_events', 't')} and t.start_date <= ${to} and t.end_date >= ${from} and ${user.isSuperAdmin ? sql`true` : user.limitedToOwnProjects ? sql`(${mine})` : sql`(t.is_public or ${mine})`} order by t.start_date, t.id`;
  }
  async describe(events: calendar_events[]): Promise<Shown[]> {
    const user = currentUser();
    const ids = [...new Set(events.flatMap((event) => [...invited(event).filter((id) => /^\d{1,18}$/.test(String(id))).map((id) => BigInt(String(id))), ...(event.user_id === null ? [] : [event.user_id])]))];
    const people = new Map((ids.length ? await context().db.$queryRaw<Person[]>`select t.id, t.name from users t where ${this.rows.rows('users', 't')} and t.id in (${Prisma.join(ids)})` : []).map((person) => [String(person.id), person]));
    return events.map((event) => {
      const [renewal, owner] = [event.client_document_id !== null, event.user_id === user.id];
      const names = invited(event).flatMap((id) => people.get(String(id))?.name ?? []);
      return {
        id: event.id, title: event.title, description: event.description, type: event.type, meeting_type: event.meeting_type, type_label: renewal ? 'تجديد مستند' : TYPES[event.type] ?? event.type, start: stamp(event.start_date), end: stamp(event.end_date), color: event.type === 'meeting' ? CRM : event.color || '#997B1B',
        all_day: event.all_day, location: event.location, user: people.get(String(event.user_id)) ?? null, attendees: event.attendees, attendee_names: names, attendees_count: names.length, notes: event.notes, is_recurring: event.is_recurring, is_public: event.is_public, ...this.tense(event.start_date, event.end_date),
        editable: !renewal && user.can('calendar.edit') && (owner || event.is_public || isInvited(event)), deletable: !renewal && user.can('calendar.delete') && (owner || user.isSuperAdmin), source_module: 'calendar', event_kind: event.type, action_url: null,
      };
    });
  }

  /** Days of other parts: each only for whoever may open it there. */
  async others({ from, to }: Range): Promise<Shown[]> {
    const [user, { db }, { origin }] = [currentUser(), context(), web()];
    const limited = user.limitedToOwnProjects;
    const [first, last] = [sql`${dayText(from)}::date`, sql`${dayText(to)}::date`];
    const on = (column: Sql) => sql`${column} between ${first} and ${last}`;
    const touching = (start: Sql, end: Sql) => sql`(${any(on(start), on(end), sql`(${start} <= ${first} and ${end} >= ${last})`)})`;
    const mine = sql`t.user_id = ${user.id}`;
    const everyProject = !limited && user.can('work.projects.view') || user.isSuperAdmin;
    const theirs = this.stock.accessibleProjects();
    const ofTheirs = (column: Sql) => (everyProject ? sql`true` : sql`${column} in (select projects.id from projects where ${theirs})`);
    /** Papers of clients and invoices are narrowed only for those limited to their own projects. */
    const ofTheirClients = (column: Sql) => (limited ? sql`${column} in (select projects.client_id from projects where ${theirs})` : sql`true`);
    const visible = await this.scope.base();
    const clientName = (id: Sql) => sql`(select clients.name from clients where clients.id = ${id} and ${visible})`;
    const roadmap = (narrow: Sql) => sql`exists (select 1 from roadmaps where roadmaps.id = t.roadmap_id and ${this.roadmaps.live()} and ${ofTheirs(sql`roadmaps.project_id`)} and ${narrow})`;
    const roadmapProject = sql`(select p.name from projects p join roadmaps r on r.project_id = p.id where r.id = t.roadmap_id and p.deleted_at is null) as project`;
    const live = (table: string) => this.rows.rows(table, 't');

    const found: Shown[] = [];
    const add = (id: string, title: string, description: string | null, [type, type_label]: [string, string], [start, end]: [Date, Date], color: string, [module, kind]: [string, string], path: string | null, more: { all_day?: boolean; notes?: string | null; user?: Person | null } = {}) => found.push({
      id, title, description, type, type_label, start: stamp(start), end: stamp(end), color, all_day: false, location: '', user: null, attendees: [], attendee_names: [], attendees_count: 0, notes: null, is_recurring: false, is_public: false, ...this.tense(start, end), editable: false, deletable: false, source_module: module, event_kind: kind, action_url: path && origin + path, ...more,
    });
    const one = (day: Date, hour: number): [Date, Date] => [at(day, hour), at(day, hour + 1)];

    const whoseLeaves = user.isSuperAdmin || user.can('hr.leaves.view_all') ? sql`true` : user.can('hr.leaves.view') ? mine : all(mine, sql`t.status in ('pending', 'approved')`);
    for (const row of await db.$queryRaw<{ id: bigint; name: string | null; kind: string | null; reason: string | null; status: string; start_date: Date; end_date: Date }[]>`
      select t.id, t.reason, t.status, t.start_date, t.end_date, (select u.name from users u where u.id = t.user_id and u.deleted_at is null) as name, (select l.name from leave_types l where l.id = t.leave_type_id) as kind from leaves t where ${live('leaves')} and ${touching(sql`t.start_date`, sql`t.end_date`)} and ${whoseLeaves} order by t.id limit 200`) {
      const status = LEAVES[row.status] ?? row.status;
      add(`leave_${row.id}`, `إجازة: ${row.name ?? ''} — ${row.kind ?? 'إجازة'}`, `${row.reason ?? ''} — ${status}`, ['leave', 'إجازة'], [at(row.start_date, 8), at(row.end_date, 17)], HR, ['hr', 'leave'], `/hr/leaves/${row.id}`, { all_day: true, notes: status });
    }
    if (user.can('hr.attendance.view')) {
      for (const row of await db.$queryRaw<{ id: bigint; user_id: bigint; name: string | null; date: Date; status: string; check_in: Date | null; check_out: Date | null }[]>`
        select t.id, t.user_id, t.date, t.status, t.check_in, t.check_out, (select u.name from users u where u.id = t.user_id and u.deleted_at is null) as name from attendances t where ${live('attendances')} and ${on(sql`t.date`)} and ${user.isSuperAdmin || user.can('hr.attendance.view_all') ? sql`true` : mine} order by t.id limit 200`) {
        const timed = (time: Date | null, hour: number) => (time ? new Date(row.date.getTime() + (time.getTime() % (24 * HOUR))) : at(row.date, hour));
        const start = timed(row.check_in, 9);
        const end = timed(row.check_out, 10);
        add(`attendance_${row.id}`, `حضور: ${row.name ?? 'موظف'} — ${row.status}`, `سجل حضور يوم ${dayText(row.date)}`, ['attendance', 'حضور'], [start, end > start ? end : at(start, 1)], HR, ['hr', 'attendance'], `/hr/attendance/${row.id}`, { user: row.name === null ? null : { id: row.user_id, name: row.name } });
      }
    }
    if (user.can('hr.shifts.view')) {
      for (const row of await db.$queryRaw<{ id: bigint; name: string | null; shift: string; start_time: Date; end_time: Date; effective_from: Date; effective_to: Date | null }[]>`
        select t.id, coalesce(s.name_ar, s.name) as shift, s.start_time, s.end_time, t.effective_from, t.effective_to, (select u.name from users u where u.id = t.user_id and u.deleted_at is null) as name from employee_shifts t join shifts s on s.id = t.shift_id and s.deleted_at is null and ${this.scope.own('s')}
        where t.is_active and (${any(on(sql`t.effective_from`), on(sql`t.effective_to`), sql`(t.effective_from <= ${first} and (t.effective_to is null or t.effective_to >= ${last}))`)}) and ${user.isSuperAdmin || user.can('hr.employees.view') ? sql`true` : mine} order by t.id limit 80`) {
        const start = row.effective_from > from ? row.effective_from : new Date(dayText(from));
        const end = row.effective_to && row.effective_to < to ? row.effective_to : new Date(dayText(to));
        add(`emp_shift_${row.id}`, `وردية: ${row.shift}`, `${row.name ?? ''} — ${twelveHours(row.start_time)} - ${twelveHours(row.end_time)}`, ['shift', 'وردية'], [at(start, 8), at(end, 17)], HR, ['hr', 'shift'], null, { all_day: true });
      }
    }
    for (const row of await db.$queryRaw<{ id: bigint; name: string; client: string | null; start_date: Date | null; end_date: Date | null }[]>`select projects.id, projects.name, projects.start_date, projects.end_date, ${clientName(sql`projects.client_id`)} as client from projects where ${theirs} and ${touching(sql`projects.start_date`, sql`projects.end_date`)} order by projects.id limit 120`) {
      const [client, path] = [row.client && `العميل: ${row.client}`, `/projects/${row.id}`];
      if (row.start_date) add(`project_start_${row.id}`, `بداية المشروع: ${row.name}`, client, ['project', 'بداية مشروع'], one(row.start_date, 9), PROJECTS, ['projects', 'project_start'], path);
      if (row.end_date) add(`project_end_${row.id}`, `موعد انتهاء المشروع: ${row.name}`, client, ['project_deadline', 'انتهاء مشروع'], one(row.end_date, 16), PROJECTS, ['projects', 'project_deadline'], path);
    }
    if (user.can('work.tasks.view')) {
      const given = limited ? sql`(t.assigned_to = ${user.id} or exists (select 1 from task_subtasks s where s.task_id = t.id and s.assigned_to = ${user.id}))` : sql`true`;
      for (const row of await db.$queryRaw<{ id: bigint; name: string; project: string | null; assigned_to: bigint | null; person: string | null; day: Date }[]>`
        select t.id, t.name, t.assigned_to, coalesce(t.due_date, t.start_date)::date as day, (select u.name from users u where u.id = t.assigned_to and u.deleted_at is null) as person, (select projects.name from projects where projects.id = t.project_id and ${this.projects.live()}) as project
        from tasks t where ${live('tasks')} and (${any(on(sql`t.due_date`), on(sql`t.start_date`))}) and t.status not in ('completed', 'cancelled') and ${given} and ${ofTheirs(sql`t.project_id`)} order by t.id limit 200`)
        add(`task_${row.id}`, `مهمة: ${row.name}`, row.project && `مشروع: ${row.project}`, ['task', 'مهمة'], one(row.day, 10), TASKS, ['tasks', 'task_due'], `/work/tasks/${row.id}`, { user: row.person === null ? null : { id: row.assigned_to!, name: row.person } });
    }
    if (user.can('work.projects.view')) {
      const theirMaps = limited ? sql`exists (select 1 from roadmap_tasks x join roadmap_task_assignees a on a.roadmap_task_id = x.id where x.roadmap_id = t.roadmap_id and x.deleted_at is null and a.user_id = ${user.id})` : sql`true`;
      for (const row of await db.$queryRaw<{ id: bigint; roadmap_id: bigint; name: string; project: string | null; day: Date }[]>`select t.id, t.roadmap_id, t.name, t.target_date as day, ${roadmapProject} from roadmap_milestones t where ${on(sql`t.target_date`)} and ${roadmap(sql`true`)} and ${theirMaps} order by t.id limit 120`)
        add(`milestone_${row.id}`, `معلم خارطة: ${row.name}`, row.project, ['milestone', 'معلم'], one(row.day, 11), PROJECTS, ['projects', 'roadmap_milestone'], `/work/roadmap/${row.roadmap_id}`);
      const theirTasks = limited ? sql`(t.created_by = ${user.id} or exists (select 1 from roadmap_task_assignees a where a.roadmap_task_id = t.id and a.user_id = ${user.id}))` : sql`true`;
      for (const row of await db.$queryRaw<{ id: bigint; roadmap_id: bigint; name: string; project: string | null; day: Date }[]>`select t.id, t.roadmap_id, t.name, t.due_date as day, ${roadmapProject} from roadmap_tasks t where t.deleted_at is null and ${on(sql`t.due_date`)} and t.status not in ('completed', 'cancelled') and ${roadmap(sql`true`)} and ${theirTasks} order by t.id limit 150`)
        add(`rtask_${row.id}`, `مهمة خارطة: ${row.name}`, row.project, ['task', 'مهمة خارطة'], one(row.day, 14), TASKS, ['tasks', 'roadmap_task_due'], `/work/roadmap/${row.roadmap_id}`);
    }
    if (user.can('work.contracts.view')) {
      for (const row of await db.$queryRaw<{ id: bigint; subject: string | null; client: string | null; start_date: Date | null; end_date: Date | null }[]>`select t.id, t.subject, t.start_date, t.end_date, ${clientName(sql`t.client_id`)} as client from contracts t where ${live('contracts')} and ${touching(sql`t.start_date`, sql`t.end_date`)} and ${ofTheirClients(sql`t.client_id`)} order by t.id limit 100`) {
        const [name, path] = [row.subject ?? `#${row.id}`, `/work/contracts/${row.id}`];
        if (row.start_date) add(`contract_start_${row.id}`, `بداية عقد: ${name}`, row.client, ['contract', 'عقد'], one(row.start_date, 9), CONTRACTS, ['projects', 'contract_start'], path);
        if (row.end_date) add(`contract_end_${row.id}`, `انتهاء عقد: ${name}`, row.client, ['contract_end', 'انتهاء عقد'], one(row.end_date, 15), CONTRACTS, ['projects', 'contract_end'], path);
      }
    }
    if (user.can('finance.invoices.view')) {
      for (const row of await db.$queryRaw<{ id: bigint; invoice_number: string; total: unknown; currency: string; status: string; day: Date }[]>`select t.id, t.invoice_number, t.total, t.currency, t.status, t.due_date as day from invoices t where ${live('invoices')} and ${on(sql`t.due_date`)} and t.status in ('sent', 'overdue', 'partially_paid') and ${limited ? ofTheirs(sql`t.project_id`) : sql`true`} order by t.id limit 120`)
        add(`fin_invoice_${row.id}`, `استحقاق فاتورة: ${row.invoice_number}`, `${money(Number(row.total))} ${row.currency}`, ['payment_due', 'استحقاق مالي'], one(row.day, 12), row.status === 'sent' && row.day < this.now() ? LATE : FINANCE, ['finance', 'invoice_due'], `/finance/invoices/${row.id}`);
    }
    if (user.can('finance.payments.view')) {
      for (const row of await db.$queryRaw<{ id: bigint; payment_number: string; amount: unknown; currency: string; day: Date }[]>`select t.id, t.payment_number, t.amount, t.currency, t.payment_date as day from payments t where ${live('payments')} and t.status = 'completed' and ${on(sql`t.payment_date`)} order by t.id limit 120`)
        add(`fin_payment_${row.id}`, `دفعة: ${row.payment_number}`, `${money(Number(row.amount))} ${row.currency}`, ['payment', 'دفعة'], one(row.day, 13), FINANCE, ['finance', 'payment'], `/finance/payments/${row.id}`);
    }
    if (user.can('finance.price_quotes.view')) {
      for (const row of await db.$queryRaw<{ id: bigint; quote_number: string | null; client_name: string; day: Date }[]>`select t.id, t.quote_number, t.client_name, t.expiry_date as day from price_quotes t where ${live('price_quotes')} and ${on(sql`t.expiry_date`)} and t.status in ('draft', 'sent', 'accepted', 'rejected') and ${ofTheirClients(sql`t.client_id`)} order by t.id limit 80`)
        add(`fin_price_quote_${row.id}`, `انتهاء عرض سعر: ${row.quote_number ?? ''}`, row.client_name, ['reminder', 'عرض سعر'], one(row.day, 10), FINANCE, ['finance', 'price_quote_expiry'], `/finance/price-quotes/${row.id}`);
    }
    if (user.canOpenClients) {
      for (const row of await db.$queryRaw<{ id: bigint; name: string; company: string | null; phone: string | null; at: Date }[]>`select clients.id, clients.name, clients.company, clients.phone, clients.follow_up_at as at from clients where ${visible} and clients.follow_up_at between ${from} and ${to} and ${ofTheirClients(sql`clients.id`)} order by clients.follow_up_at, clients.id limit 150`)
        add(`crm_followup_${row.id}`, `متابعة عميل: ${row.name}${row.company ? ` — ${row.company}` : ''}`, row.phone && `هاتف: ${row.phone}`, ['meeting', 'متابعة CRM'], [row.at, at(row.at, 1)], CRM, ['crm', 'client_follow_up'], `/leads/${row.id}`);
    }
    for (const row of await db.$queryRaw<{ id: bigint; name: string; renewal_note: string | null; day: Date }[]>`select projects.id, projects.name, projects.renewal_note, projects.renewal_reminder_date as day from projects where ${theirs} and ${on(sql`projects.renewal_reminder_date`)} order by projects.id limit 200`)
      add(`project_renewal_${row.id}`, `تذكير تجديد المشروع: ${row.name}`, row.renewal_note || 'مراجعة أو تجديد المشروع', ['project_renewal', 'تجديد مشروع'], one(row.day, 8), '#D97706', ['projects', 'project_renewal'], `/projects/${row.id}`);
    return found.sort(inOrder).slice(0, MOST);
  }

  // What comes first

  private get openedKey() { const { tenantId, id } = currentUser(); return `calendar:behavior:${tenantId ?? 0}:${id}`; }
  private opened = async () => { const kept = await web().cache.load(this.openedKey); return kept !== null && typeof kept === 'object' && !Array.isArray(kept) ? kept as Record<string, number> : {}; };
  /** What someone opens often comes earlier. */
  async open(key: string) {
    const safe = key.replace(/[^a-zA-Z0-9_|.\-:]/g, '').slice(0, 160);
    if (!safe) return;
    const counts = await this.opened();
    counts[safe] = (Number(counts[safe]) || 0) + 1;
    const most = Object.entries(counts);
    await web().cache.put(this.openedKey, most.length > 250 ? Object.fromEntries(most.sort(([, a], [, b]) => a - b).slice(-200)) : counts, OPENED_FOR);
  }

  async rank(events: Shown[], range: Range) {
    const [opened, now] = [await this.opened(), this.now()];
    const scored = events.map((event): Scored => {
      const [start, end, key] = [moment(event.start), moment(event.end), `${event.source_module}|${event.id}`];
      const [past, today, { source_module: module, event_kind: kind }] = [end < now, dayText(start) === dayText(now), event];
      const reasons: [boolean, number, string][] = [
        [past && MISSED.includes(kind), WEIGHTS.missed, 'متأخر'], [today && ['tasks', 'finance', 'projects', 'crm'].includes(module), WEIGHTS.today, 'اليوم'], [today && module === 'calendar' && event.type === 'meeting', WEIGHTS.meeting, 'اجتماع'],
        [today && kind === 'client_follow_up', Math.round(WEIGHTS.meeting * 0.85), 'متابعة عميل'], [(kind === 'invoice_due' || event.type === 'payment_due') && event.color === LATE, WEIGHTS.overdue, 'مالية عاجلة'], [start >= now && start <= at(now, WEIGHTS.hours) && !past, WEIGHTS.soon, 'قريباً'],
      ];
      const met = reasons.filter(([holds]) => holds);
      const score = met.reduce((total, [, more]) => total + more, WEIGHTS.base) + Math.min(WEIGHTS.openedMost, (Number(opened[key]) || 0) * WEIGHTS.opened);
      return { ...event, event_key: key, smart_score: score, smart_tier: score >= WEIGHTS.critical ? 'critical' : score >= WEIGHTS.high ? 'high' : score >= WEIGHTS.normal ? 'normal' : 'low', smart_labels: met.map(([, , label]) => label), has_time_conflict: false };
    });
    for (const day of Map.groupBy(scored.filter((event) => !event.all_day), (event) => event.start.slice(0, 10)).values()) {
      day.sort(inOrder);
      for (const [i, event] of day.entries()) {
        for (const other of day.slice(i + 1)) {
          if (other.start >= event.end) break;
          for (const one of [event, other]) { one.has_time_conflict = true; one.smart_score += 15; if (!one.smart_labels.includes('تعارض وقت')) one.smart_labels.push('تعارض وقت'); }
        }
      }
    }
    scored.sort((a, b) => b.smart_score - a.smart_score || inOrder(a, b));
    const conflicts = scored.filter((event) => event.has_time_conflict).length;
    return { events: scored, insights: { suggestions: await this.advice(scored.length, conflicts, range), stats: { event_count: scored.length, conflict_count: conflicts } } };
  }
  private async advice(events: number, conflicts: number, { from }: Range) {
    const [user, { db }, { origin }] = [currentUser(), context(), web()];
    const found: { type: string; title: string; message: string; action_url: string | null; action_label: string }[] = [];
    const add = (type: string, title: string, message: string, path: string | null, action_label: string) => found.push({ type, title, message, action_url: path && origin + path, action_label });
    if (!events) add('empty_range', 'تقويمك خالٍ في هذه الفترة', 'أضف موعداً أو راجع المهام لجدولة عملك.', user.can('calendar.create') ? `/calendar?view=month&year=${from.getUTCFullYear()}&month=${from.getUTCMonth() + 1}` : null, 'فتح التقويم');
    if (user.can('work.tasks.view')) {
      const given = user.limitedToOwnProjects ? sql`(t.assigned_to = ${user.id} or exists (select 1 from task_subtasks s where s.task_id = t.id and s.assigned_to = ${user.id}))` : sql`true`;
      const [open] = await db.$queryRaw<{ n: bigint }[]>`select count(*) as n from tasks t where ${this.rows.rows('tasks', 't')} and t.status not in ('completed', 'cancelled') and ${given}`;
      if (open!.n) add('open_tasks', 'مهام مفتوحة', `لديك ${open!.n} مهمة غير مكتملة — جدول وقتاً للمتابعة من التقويم.`, '/work/tasks', 'عرض المهام');
    }
    if (user.canOpenClients) {
      const [stale] = await db.$queryRaw<{ n: bigint }[]>`select count(*) as n from clients where ${await this.scope.base()} and clients.status in ('active', 'prospect') and not exists (select 1 from client_activities a where a.client_id = clients.id and a.created_at >= ${at(this.now(), -30 * 24)})`;
      if (stale!.n) add('crm_followup', 'متابعة عملاء', `${stale!.n} عميل بدون نشاط مسجل خلال ٣٠ يوماً — خطط لمكالمة أو زيارة.`, '/leads', 'العملاء');
    }
    if (conflicts >= 2) add('overlap', 'تعارض في المواعيد', 'يوجد مواعيد متزامنة في نفس اليوم — راجع اليوم أو الأسبوع.', `/calendar?view=day&cursor=${dayText(this.now())}`, 'عرض اليوم');
    return found;
  }
}
