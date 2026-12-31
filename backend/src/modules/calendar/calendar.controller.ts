import { Controller, Delete, Get, HttpCode, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { calendar_events, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { RateLimiter } from '../../auth/rate-limiter';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { Check, every, exists, flag, list, nullable, oneOf, parseDay, parseTime, required, say, sometimes, string, text, validForm } from '../../common/fields';
import { truthy } from '../../common/numbers';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused, TooManyRequests } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { option } from '../clients/checks';
import { ClientScope } from '../clients/client-scope';
import { optionNames } from '../crm/people';
import { asked } from '../inventory/lookups';
import { CalendarService, isInvited, Range } from './calendar.service';

const HOME = '/calendar';
const [VIEW, CREATE, EDIT, DELETE] = ['calendar.view', 'calendar.create', 'calendar.edit', 'calendar.delete'] as const;
const DAY = 86_400_000;
const MODULES = [['calendar', 'التقويم', '#7C3AED'], ['hr', 'الموارد البشرية', '#2563EB'], ['projects', 'المشاريع والعقود', '#0D9488'], ['tasks', 'المهام', '#EA580C'], ['finance', 'المالية', '#059669'], ['crm', 'العملاء / CRM', '#7C3AED']].map(([value, label, color]) => ({ value, label, color }));
const NEEDED = { title: 'عنوان الحدث مطلوب.', type: 'نوع الحدث مطلوب.', start_date: 'تاريخ البداية مطلوب.', end_date: 'تاريخ النهاية مطلوب.' };
const written = (message: string): Check => (value) => (typeof value === 'string' ? null : message);
const whole = (name: string, otherwise: number, min: number, max: number) => { const { [name]: sent } = web().req.query; return Math.max(min, Math.min(max, sent === undefined ? otherwise : parseInt(asked(name), 10) || 0)); };
const endOf = (day: Date) => new Date(day.getTime() + DAY - 1000);

/** The calendar of the staff. Partners and clients see another one, which stays in Laravel with the client portal. */
@Controller('calendar')
@Screen('signed-in')
export class CalendarController {
  constructor(private readonly web: WebService, private readonly calendar: CalendarService, private readonly scope: ClientScope, private readonly prisma: TenantPrisma, private readonly limiter: RateLimiter) {}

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
    const { db } = context();
    const { events, insights } = await this.calendar.rank([...(await this.calendar.describe(await this.calendar.own(range))), ...(await this.calendar.others(range))], range);
    return this.web.page('Calendar', {
      events, users: await db.$queryRaw<object[]>`select u.id, u.name, u.email, u.role from users u where u.deleted_at is null and ${this.scope.own('u')} and u.status = 'active' and u.role in ('superadmin', 'admin', 'staff', 'employee') order by u.name, u.id`,
      clients: await db.$queryRaw<object[]>`select clients.id, clients.name, clients.email, clients.company, clients.sort_order from clients where ${await this.scope.base()} and clients.status = 'active' order by clients.sort_order, clients.id`, meetingTypes: await optionNames(this.prisma, 'meeting_type'),
      filters: { year, month, view, cursor: dayText(cursor), range_start: dayText(range.from), range_end: dayText(range.to) }, moduleFilterOptions: MODULES, isReadOnly: !user.can(EDIT) && !user.can(CREATE), canCreate: user.can(CREATE), canEdit: user.can(EDIT), canDelete: user.can(DELETE),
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

  /** `event`: the one being changed. Only a new one may invite clients. */
  private async form(event: calendar_events | null) {
    const sent = web().req.body as Record<string, unknown>;
    if ('type' in sent && sent.type !== 'meeting') sent.meeting_type = null;
    const later = (message: string): Check => (value) => { const [end, start] = [parseTime(value), parseTime(sent.start_date)]; return end && !(start && end <= start) ? null : message; };
    const day = (message: string): Check => (value) => (parseTime(value) ? null : message);
    const colleague = say('أحد المشاركين المحددين غير موجود.', exists('users', { deleted_at: null, tenant_id: currentUser().tenantId }));
    const guest: Check = (value) => (/^[+-]?\d+(\.\d+)?$/.test(text(value)) || (typeof value === 'string' && value.startsWith('client_')) ? null : 'المشارك المحدد غير صالح.');
    const both = (one: Check, other: Check): Check => async (value, label) => (await one(value, label)) ?? other(value, label);
    const truth = (message: string) => sometimes(say(message, flag));
    const body = await validForm({
      title: required(both(written('عنوان الحدث يجب أن يكون نصاً.'), say('عنوان الحدث لا يمكن أن يتجاوز 255 حرفاً.', string(255)))), description: nullable(written('وصف الحدث يجب أن يكون نصاً.')), type: required(both(string(), say('نوع الحدث المحدد غير صالح.', oneOf('meeting', 'project', 'task', 'reminder', 'holiday', 'other')))),
      start_date: required(day('تاريخ البداية يجب أن يكون تاريخاً صالحاً.')), meeting_type: nullable(every(string(), option(this.prisma, 'meeting_type', event?.meeting_type ?? null))), end_date: required(every(day('تاريخ النهاية يجب أن يكون تاريخاً صالحاً.'), later('تاريخ النهاية يجب أن يكون بعد تاريخ البداية.'))), color: nullable(both(string(), say('لون الحدث غير صالح.', string(7)))),
      all_day: truth('حقل اليوم الكامل يجب أن يكون true أو false.'), location: nullable(both(written('الموقع يجب أن يكون نصاً.'), say('الموقع لا يمكن أن يتجاوز 255 حرفاً.', string(255)))), attendees: nullable(say('المشاركون يجب أن يكونوا مصفوفة.', list)),
      ...Object.fromEntries((Array.isArray(sent.attendees) ? sent.attendees : []).map((_, i) => [`attendees.${i}`, (event ? sometimes : nullable)(event ? colleague : guest)])), notes: nullable(written('الملاحظات يجب أن تكون نصاً.')), is_recurring: truth('حقل التكرار يجب أن يكون true أو false.'),
      recurrence_pattern: nullable(both(string(), say('نمط التكرار المحدد غير صالح.', oneOf('daily', 'weekly', 'monthly', 'yearly')))), recurrence_end_date: nullable(every(day('تاريخ انتهاء التكرار يجب أن يكون تاريخاً صالحاً.'), later('تاريخ انتهاء التكرار يجب أن يكون بعد تاريخ البداية.'))), is_public: truth('حقل الحدث العام يجب أن يكون true أو false.'),
    }, NEEDED);
    const given = <T>(name: string, read: (value: unknown) => T) => (body[name] === undefined ? {} : { [name]: body[name] === null ? null : read(body[name]) });
    const data = {
      title: text(body.title), type: text(body.type), start_date: parseTime(body.start_date)!, end_date: parseTime(body.end_date)!, ...given('description', text), ...given('meeting_type', text), ...given('all_day', truthy), ...given('location', text), ...given('notes', text), ...given('is_recurring', truthy), ...given('recurrence_pattern', text),
      ...given('recurrence_end_date', parseDay), ...given('is_public', truthy), updated_at: this.calendar.now(),
    };
    return { body, data, color: body.color === undefined ? {} : { color: text(body.color) || undefined } };
  }
  private home = ({ start_date: start }: Pick<calendar_events, 'start_date'>, success: string) => this.web.redirect(`${HOME}?year=${start.getUTCFullYear()}&month=${start.getUTCMonth() + 1}`, { success });

  @Post() @RequirePermission(VIEW, CREATE)
  async store(@Res() _res: Response) {
    const { id, tenantId } = currentUser();
    const { body, data, color } = await this.form(null);
    const guests = (Array.isArray(body.attendees) ? body.attendees : []).filter((value) => /^\d{1,15}$/.test(text(value))).map((value) => Number(text(value)));
    const known = new Set((await context().db.users.findMany({ where: { id: { in: guests.map(BigInt) }, deleted_at: null, tenant_id: tenantId }, select: { id: true } })).map((person) => Number(person.id)));
    const event = await context().db.calendar_events.create({ data: { ...data, ...color, tenant_id: tenantId, user_id: id, attendees: guests.filter((guest) => known.has(guest)), created_at: data.updated_at } });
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
    const { body, data, color } = await this.form(event);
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
