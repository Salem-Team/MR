import { Inject, Injectable } from '@nestjs/common';
import { UsersService } from '../auth/users.service';
import { context, web } from '../common/context';
import { dayText, wallClockNow } from '../common/dates';
import { Message, NotificationsService } from '../common/notifications.service';
import { setting } from '../common/settings';
import { ENV, Env } from '../config/env';

const [HOUR, DAY] = [3_600_000, 86_400_000];
const ADMINS = ['superadmin', 'admin'];
interface DueTask { id: bigint; name: string; due: string; late: number; assignee: bigint | null; manager: bigint | null; project: string | null; tenant_id: bigint | null }

/**
 * What people are reminded of. Each runs for one company's database at a time, with nobody signed in.
 * Where several companies share a database, each hears of its own: Laravel tells all of them of everything.
 */
@Injectable()
export class Reminders {
  constructor(@Inject(ENV) private readonly env: Env, private readonly notices: NotificationsService, private readonly users: UsersService) {}

  private now = () => wallClockNow(this.env.timezone);
  private today = () => new Date(`${dayText(this.now())}T00:00:00Z`);
  private active = async (ids: (bigint | null)[]) => new Set((await context().db.users.findMany({ where: { id: { in: ids.filter((id) => id !== null) }, status: 'active', deleted_at: null }, select: { id: true } })).map((user) => user.id));

  /** Once per key: a second run on the same day tells nobody again. */
  private async once(key: string, seconds: number, people: bigint[], message: Message) {
    const { cache } = web();
    if (await cache.get(key)) return;
    await this.notices.send(people, message);
    await cache.put(key, true, Math.max(60, Math.floor(seconds)));
  }

  async overdueInvoices() {
    const { db } = context();
    const counts = await db.invoices.groupBy({ by: 'tenant_id', where: { deleted_at: null, due_date: { lt: this.today() }, status: { notIn: ['paid', 'cancelled'] } }, _count: true });
    if (!counts.length) return;
    for (const { id, tenant_id } of await db.users.findMany({ where: { role: { in: ADMINS }, deleted_at: null }, select: { id: true, tenant_id: true }, orderBy: { id: 'asc' } })) {
      const count = counts.filter((row) => tenant_id === null || row.tenant_id === tenant_id).reduce((sum, row) => sum + row._count, 0);
      if (count && (await this.users.find(id))?.user.can('finance.invoices.view')) await this.notices.send([id], { type: 'warning', title: 'فواتير متأخرة السداد', message: `يوجد ${count} فاتورة متأخرة السداد.`, path: '/finance/invoices', label: 'عرض الفواتير' });
    }
  }

  async taskDeadlines() {
    const { db } = context();
    const now = this.now();
    const today = this.today();
    const day = dayText(now);
    const left = (today.getTime() + DAY - now.getTime()) / 1000;
    const finished = (await setting('projects.non_overdue_statuses')) as string[];
    const due = (from: Date | null, to: Date) => db.$queryRaw<DueTask[]>`
      select t.id, t.name, to_char(t.due_date, 'YYYY-MM-DD') as due, ${today}::date - t.due_date::date as late, t.assigned_to as assignee, p.project_manager_id as manager, p.name as project, t.tenant_id
      from tasks t left join projects p on p.id = t.project_id and p.deleted_at is null
      where t.deleted_at is null and t.due_date >= coalesce(${from}::timestamp, '-infinity') and t.due_date <= ${to}::timestamp and t.status <> all(${finished}) order by t.id`;
    const late = (await due(null, new Date(today.getTime() - 1000)));
    const near = (await due(today, new Date(now.getTime() + 48 * HOUR))).filter((task) => task.assignee !== null);
    const working = await this.active([...late, ...near].flatMap((task) => [task.assignee, task.manager]));
    const say = (title: string, message: string, id: bigint): Message => ({ type: 'warning', title, message, path: `/work/tasks/${id}`, label: 'عرض المهمة', priority: 'high' });
    for (const task of late) {
      const since = task.late === 1 ? 'يوم واحد' : task.late === 2 ? 'يومين' : `${task.late} أيام`;
      const message = say('مهمة متأخرة', `المهمة «${task.name}» متأخرة منذ ${since} (الاستحقاق: ${task.due})${task.project === null ? '' : ` — مشروع: ${task.project}`}.`, task.id);
      for (const id of new Set([task.assignee, task.manager])) if (id !== null && working.has(id)) await this.once(`notification:task_reminder:overdue:${task.id}:${id}:${day}`, left, [id], message);
    }
    for (const task of near) if (working.has(task.assignee!)) await this.once(`notification:task_reminder:approaching:${task.id}:${day}`, left, [task.assignee!], say('موعد مهمة قريب', `المهمة «${task.name}» تستحق خلال 48 ساعة (${task.due}).`, task.id));
    if (!late.length) return;
    for (const { id, tenant_id } of await db.users.findMany({ where: { role: { in: ADMINS }, status: 'active', deleted_at: null }, select: { id: true, tenant_id: true }, orderBy: { id: 'asc' } })) {
      const count = late.filter((task) => tenant_id === null || task.tenant_id === tenant_id).length;
      const told = count === 1 ? 'مهمة واحدة متأخرة' : count === 2 ? 'مهمتان متأخرتان' : `${count} مهام متأخرة`;
      if (count) await this.once(`notification:task_reminder:digest:${id}:${day}`, left, [id], { type: 'warning', title: 'ملخص المهام المتأخرة', message: `يوجد حالياً ${told} تتطلب المتابعة والتدخل.`, path: '/work/tasks?overdue=1', label: 'عرض المهام المتأخرة', priority: 'high' });
    }
  }

  async projectRenewals() {
    const { db } = context();
    const projects = await db.projects.findMany({ where: { deleted_at: null, renewal_reminder_date: { lte: this.today() }, renewal_reminded_at: null }, orderBy: { id: 'asc' }, take: 300, select: { id: true, name: true, code: true, renewal_note: true, project_manager_id: true } });
    for (const { id, name, code, renewal_note: note, project_manager_id: manager } of projects) {
      const team = await db.$queryRaw<{ id: bigint }[]>`select u.id from users u where u.deleted_at is null and (u.id = ${manager} or exists (select 1 from project_user t where t.project_id = ${id} and t.user_id = u.id)) order by u.id`;
      await this.notices.send(team.map((user) => user.id), { type: 'warning', title: 'تذكير تجديد المشروع', message: `المشروع «${name}» (${code}) يحتاج مراجعة/تجديد${note ? ` — ${note}` : ''}`, path: `/projects/${id}`, label: 'فتح المشروع', meta: { source: 'project_renewal', project_id: Number(id) }, priority: 'high', icon: 'tabler-calendar-event' });
      await db.projects.update({ where: { id }, data: { renewal_reminded_at: this.now() } });
    }
  }

  /** Papers whose day is today, or so many days ahead. */
  private days() {
    const { renewalDays: ahead } = this.env.schedule;
    return { ahead, today: this.today(), ahead_day: new Date(this.today().getTime() + ahead * DAY) };
  }
  async documentRenewals() {
    const { db } = context();
    const { ahead, today, ahead_day } = this.days();
    const rows = await db.client_documents.findMany({ where: { OR: [{ renew_at: ahead_day, renewal_week_before_notified_at: null }, { renew_at: today, renewal_due_notified_at: null }] }, orderBy: { id: 'asc' } });
    for (const row of rows) {
      const soon = row.renew_at!.getTime() === ahead_day.getTime() && row.renewal_week_before_notified_at === null;
      const client = await db.clients.findFirst({ where: { id: row.client_id, deleted_at: null }, select: { name: true, tenant_id: true } });
      const [named, whose, when] = [row.renewal_title || row.name, client?.name ?? 'عميل', dayText(row.renew_at!)];
      await this.notices.send(await this.notices.holders('clients.view', null, row.tenant_id ?? client?.tenant_id ?? null), {
        type: 'activity', title: soon ? 'اقتراب موعد تجديد مستند' : 'موعد تجديد مستند اليوم',
        message: soon ? `خلال ${ahead} يوم/أيام يحل موعد تجديد المستند «${named}» — العميل: ${whose} — التاريخ: ${when}` : `المستند «${named}» — العميل: ${whose} — تاريخ التجديد: ${when}`,
        path: `/leads/${row.client_id}#documents`, label: 'فتح ملف العميل', meta: { preference_key: 'document_renewal', client_document_id: Number(row.id), client_id: Number(row.client_id) },
      });
      await db.client_documents.update({ where: { id: row.id }, data: { [soon ? 'renewal_week_before_notified_at' : 'renewal_due_notified_at']: this.now(), updated_at: this.now() } });
    }
  }
  async fileRenewals() {
    const { db } = context();
    const { ahead, today, ahead_day } = this.days();
    const rows = await db.client_files.findMany({ where: { deleted_at: null, OR: [{ renewal_date: ahead_day, renewal_week_before_notified_at: null }, { renewal_date: today, renewal_due_notified_at: null }] }, orderBy: { id: 'asc' } });
    for (const row of rows) {
      const soon = row.renewal_date!.getTime() === ahead_day.getTime() && row.renewal_week_before_notified_at === null;
      const client = row.client_id === null ? null : await db.clients.findFirst({ where: { id: row.client_id, deleted_at: null }, select: { name: true } });
      const [number, whose, when] = [row.file_number ?? `#${row.id}`, client?.name ?? row.funder_name ?? 'عميل', dayText(row.renewal_date!)];
      await this.notices.send(await this.notices.holders('finance.client_files.view', null, row.tenant_id), {
        type: 'activity', title: soon ? 'اقتراب موعد تجديد ملف عميل' : 'موعد تجديد ملف عميل اليوم',
        message: soon ? `خلال ${ahead} يوم/أيام: «${row.renewal_title || `تجديد ملف ${number}`}» — العميل: ${whose} — الموعد: ${when}` : `الملف «${number}» — العميل: ${whose} — الموعد: ${when}`,
        path: `/finance/client-files/${row.id}`, label: 'فتح الملف', meta: { preference_key: 'client_file_renewal', client_file_id: Number(row.id), client_id: row.client_id === null ? null : Number(row.client_id) },
      });
      await db.client_files.update({ where: { id: row.id }, data: { [soon ? 'renewal_week_before_notified_at' : 'renewal_due_notified_at']: this.now() } });
    }
  }

  private people = (event: { user_id: bigint | null; attendees: unknown }) => [...new Set([event.user_id, ...(Array.isArray(event.attendees) ? event.attendees : []).map((id) => (/^\d{1,18}$/.test(String(id)) ? BigInt(String(id)) : null))])].filter((id) => id !== null);
  private at = (start: Date) => `/calendar?year=${start.getUTCFullYear()}&month=${start.getUTCMonth() + 1}&view=day&cursor=${dayText(start)}`;
  private minute = (date: Date) => date.toISOString().slice(0, 16).replace('T', ' ');

  async upcomingEvents() {
    const { eventMinutes: minutes, eventWindow } = this.env.schedule;
    const now = this.now();
    const half = Math.ceil(eventWindow / 2);
    const time = (by: number) => new Date(now.getTime() + by * 60_000);
    const events = await context().db.calendar_events.findMany({ where: { deleted_at: null, start_date: { gte: time(minutes - half), lte: time(minutes + half), gt: now } }, orderBy: [{ start_date: 'asc' }, { id: 'asc' }], take: 200 });
    for (const event of events) {
      const people = [...(await this.active(this.people(event)))];
      if (people.length) await this.once(`calendar:reminder:${minutes}m:${event.id}`, Math.max(3600, minutes * 120), people, { type: 'activity', title: 'تذكير: حدث التقويم', message: `«${event.title}» يبدأ خلال حوالي ${minutes} دقيقة (${this.minute(event.start_date)}).`, path: this.at(event.start_date), label: 'فتح التقويم', meta: { source: 'calendar_reminder', calendar_event_id: Number(event.id) } });
    }
  }

  async endedEvents() {
    const { cache } = web();
    const now = this.now();
    const events = await context().db.calendar_events.findMany({ where: { deleted_at: null, end_date: { lt: now, gte: new Date(now.getTime() - 36 * HOUR) } }, orderBy: [{ end_date: 'desc' }, { id: 'asc' }], take: 300 });
    for (const event of events) {
      const working = await this.active(this.people(event));
      for (const id of this.people(event).filter((person) => working.has(person))) {
        const key = `calendar:missed_notify:${event.id}:${id}`;
        if (await cache.get(key)) continue;
        // The more of them go by, the louder.
        const streak = `calendar:missed_notify_streak:${id}`;
        const missed = (await cache.get(streak)) ?? 0;
        await this.once(key, 400 * 86_400, [id], { type: 'activity', title: 'موعد انتهى', message: `انتهى الموعد «${event.title}» (${this.minute(event.end_date)}). راجع التقويم إن احتجت متابعة.`, path: this.at(event.start_date), label: 'التقويم', meta: { source: 'calendar_missed', calendar_event_id: Number(event.id) }, priority: missed >= 6 ? 'critical' : missed >= 3 ? 'high' : 'normal' });
        await cache.put(streak, missed + 1, 7 * 86_400);
      }
    }
  }
}
