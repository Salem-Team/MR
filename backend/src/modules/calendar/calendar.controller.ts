import { Controller, Delete, Get, HttpCode, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { calendar_events, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { RateLimiter } from '../../auth/rate-limiter';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { parseDay, required, string, text, validForm } from '../../common/fields';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused, TooManyRequests } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { ClientScope } from '../clients/client-scope';
import { optionNames } from '../crm/people';
import { asked } from '../inventory/lookups';
import { CalendarService, isInvited, Range } from './calendar.service';
import { EventForms } from './event-forms.service';

const HOME = '/calendar';
const [VIEW, CREATE, EDIT, DELETE] = ['calendar.view', 'calendar.create', 'calendar.edit', 'calendar.delete'] as const;
const DAY = 86_400_000;
const MODULES = [['calendar', 'التقويم', '#7C3AED'], ['hr', 'الموارد البشرية', '#2563EB'], ['projects', 'المشاريع والعقود', '#0D9488'], ['tasks', 'المهام', '#EA580C'], ['finance', 'المالية', '#059669'], ['crm', 'العملاء / CRM', '#7C3AED']].map(([value, label, color]) => ({ value, label, color }));
const whole = (name: string, otherwise: number, min: number, max: number) => { const { [name]: sent } = web().req.query; return Math.max(min, Math.min(max, sent === undefined ? otherwise : parseInt(asked(name), 10) || 0)); };
const endOf = (day: Date) => new Date(day.getTime() + DAY - 1000);

/** The calendar of the staff. Clients are kept out of it by their portal. */
@Controller('calendar')
@Screen('signed-in')
export class CalendarController {
  constructor(private readonly web: WebService, private readonly calendar: CalendarService, private readonly forms: EventForms, private readonly scope: ClientScope, private readonly prisma: TenantPrisma, private readonly limiter: RateLimiter) {}

  @Get() @RequirePermission(VIEW)
  async index(@Res() _res: Response) {
    const [user, now] = [currentUser(), this.calendar.now()];
    const [year, month] = [whole('year', now.getUTCFullYear(), 1970, 2100), whole('month', now.getUTCMonth() + 1, 1, 12)];
    const view = ['day', 'week', 'month', 'year'].includes(asked('view')) ? asked('view') : 'month';
    const first = new Date(Date.UTC(year, month - 1, 1));
    const cursor = parseDay(asked('cursor')) ?? first;
    const range = ((): Range => {
      const week = (from: Date, to: Date) => ({ from: new Date(from.getTime() - from.getUTCDay() * DAY), to: endOf(new Date(to.getTime() + (6 - to.getUTCDay()) * DAY)) });
      if (view === 'day') return { from: cursor, to: endOf(cursor) };
      if (view === 'week') return week(cursor, cursor);
      return view === 'year' ? { from: new Date(Date.UTC(year, 0, 1)), to: endOf(new Date(Date.UTC(year, 11, 31))) } : week(first, new Date(Date.UTC(year, month, 0)));
    })();
    const filters = { year, month, view, cursor: dayText(cursor), range_start: dayText(range.from), range_end: dayText(range.to) };
    // Laravel looks for the client behind a partner's account, and never finds one: only accounts of clients have it.
    if (user.role === 'partner') return this.web.page('Calendar', {
      events: [], users: [], clients: [], filters, isReadOnly: true, canCreate: false, canEdit: false, canDelete: false, message: 'لم يتم العثور على سجل العميل. يرجى التواصل مع الدعم لربط حسابك.', calendarInsights: { suggestions: [], stats: { event_count: 0, conflict_count: 0 } },
    });
    const { db } = context();
    const { events, insights } = await this.calendar.rank([...(await this.calendar.describe(await this.calendar.own(range))), ...(await this.calendar.others(range))], range);
    return this.web.page('Calendar', {
      events, users: await db.$queryRaw<object[]>`select u.id, u.name, u.email, u.role from users u where u.deleted_at is null and ${this.scope.own('u')} and u.status = 'active' and u.role in ('superadmin', 'admin', 'staff', 'employee') order by u.name, u.id`,
      clients: await db.$queryRaw<object[]>`select clients.id, clients.name, clients.email, clients.company, clients.sort_order from clients where ${await this.scope.base()} and clients.status = 'active' order by clients.sort_order, clients.id`, meetingTypes: await optionNames(this.prisma, 'meeting_type'),
      filters, moduleFilterOptions: MODULES, isReadOnly: !user.can(EDIT) && !user.can(CREATE), canCreate: user.can(CREATE), canEdit: user.can(EDIT), canDelete: user.can(DELETE),
      broadcastTenantKey: String(user.tenantId ?? 0), calendarInsights: insights,
    });
  }

  @Get('events') @RequirePermission(VIEW)
  async events(@Res() _res: Response) {
    const [from, to] = [parseDay(asked('start')), parseDay(asked('end'))];
    if (!from || !to) return this.web.json([]);
    const range = { from, to: endOf(to) };
    const own = (await this.calendar.own(range)).map((event) => ({ ...event, start: event.start_date.toISOString().slice(0, 16), end: event.end_date.toISOString().slice(0, 16), source_module: 'calendar' }));
    return this.web.json([...own, ...(await this.calendar.others(range))].map(({ id, title, description, type, start, end, color, all_day, location, source_module }) => ({ id, title, description, type, start, end, color, all_day, location, source_module })).sort((a, b) => (a.start < b.start ? -1 : a.start > b.start ? 1 : 0)));
  }

  @Post('track') @HttpCode(200) @RequirePermission(VIEW)
  async track(@Res() _res: Response) {
    if (this.limiter.hit(`calendar-track:${currentUser().id}`, 120) < 0) throw new TooManyRequests(120);
    const body = await validForm({ event_key: required(string(160)) });
    await this.calendar.open(text(body.event_key));
    return this.web.json({ ok: true });
  }

  private home = ({ start_date: start }: Pick<calendar_events, 'start_date'>, success: string) => this.web.redirect(`${HOME}?year=${start.getUTCFullYear()}&month=${start.getUTCMonth() + 1}`, { success });

  @Post() @RequirePermission(VIEW, CREATE)
  async store(@Res() _res: Response) {
    const event = await this.forms.add();
    return this.home(event, 'تم إنشاء الحدث بنجاح وتم إرسال الإشعارات للمشاركين.');
  }

  private async find(id: string) {
    const event = await context().db.calendar_events.findFirst({ where: { id: BigInt(id), deleted_at: null, ...(currentUser().tenantId !== null && { tenant_id: currentUser().tenantId }) } });
    if (!event) throw new NotFound();
    return event;
  }
  @Put(':id') @RequirePermission(VIEW, EDIT)
  async update(@Param('id') id: string, @Res() _res: Response) {
    const event = await this.find(id);
    const { body, data, color } = await this.forms.read(event);
    if (event.user_id !== currentUser().id && !event.is_public && !isInvited(event)) throw new Refused('ليس لديك صلاحية لتعديل هذا الحدث.');
    const saved = await context().db.calendar_events.update({ where: { id: event.id }, data: { ...data, ...color, ...(body.attendees !== undefined && { attendees: (body.attendees as Prisma.InputJsonValue | null) ?? Prisma.DbNull }) } });
    return this.home(saved, 'تم تحديث الحدث بنجاح.');
  }
  @Patch(':id') @RequirePermission(VIEW, EDIT)
  patch(@Param('id') id: string, @Res() res: Response) { return this.update(id, res); }

  @Delete(':id') @RequirePermission(VIEW, DELETE)
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    const event = await this.find(id);
    if (event.user_id !== currentUser().id && !currentUser().isSuperAdmin) return this.web.back({ error: 'ليس لديك صلاحية لحذف هذا الحدث.' });
    await context().db.calendar_events.update({ where: { id: event.id }, data: { deleted_at: this.calendar.now(), updated_at: this.calendar.now() } });
    return this.web.redirect(HOME, { success: 'تم حذف الحدث بنجاح.' });
  }
}
