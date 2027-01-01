import { Controller, Delete, Get, Inject, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { attendances as Attendance, attendance_requests as Correction, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText, iso8601 } from '../../common/dates';
import { amount, between, clockTime, date, eachOf, every, exists, integer, laterThan, list, maxItems, nullable, oneOf, parseDay, required, Rule, string, text, timeOfDay, validForm } from '../../common/fields';
import { sum } from '../../common/numbers';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { labelOf } from '../../common/validation';
import { ENV, Env } from '../../config/env';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { mustBeAllowed, wholeId } from '../finance/paper-form';
import { asked, askedId, flagged } from '../inventory/lookups';
import { AttendanceService, Place } from './attendance.service';
import { timeText } from './employees.service';
import { url } from '../clients/client-form.service';
import { askedForm, HrService, PENDING, Person, refuse, REJECTED, Tx } from './hr.service';
import { shiftRow } from './shifts.controller';

const FILTERS = ['user_id', 'department_id', 'date_from', 'date_to', 'status', 'is_late'] as const;
const WORK_FROM = ['office', 'remote', 'hybrid', 'field', 'home'];
const STATUSES = ['present', 'absent', 'late', 'on_leave', 'half_day', 'sick_leave', 'casual_leave'];
const isTaken = (error: unknown) => error instanceof Prisma.PrismaClientKnownRequestError && error.code === 'P2002';
/** Not after today. */
const untilToday = (today: Date) => (value: unknown, label: string) => ((parseDay(value) ?? 0) <= today ? null : `قيمة ${label} ليست تاريخًا صحيحًا.`);
/** The days an address filters by. What is not a day filters nothing. */
const days = () => { const [from, to] = [parseDay(asked('date_from')), parseDay(asked('date_to'))]; return from || to ? { date: { ...(from && { gte: from }), ...(to && { lte: to }) } } : {}; };
/** Whoever may check in, or write anyone's attendance. */
function mayPunch() { if (!currentUser().can('hr.attendance.checkin') && !currentUser().can('hr.attendance.create')) throw new Refused('ليس لديك صلاحية تسجيل الحضور أو الانصراف.'); }
/** Checked in and never out. */
const OPEN_DAY = { status: 'incomplete', check_in: { not: null }, check_out: null };
/** The day does not come before the other one of the address. */
const notBefore = (start: unknown) => (value: unknown, label: string) => ((parseDay(value) ?? 0) >= (parseDay(start) ?? 0) ? null : `يجب أن يكون ${label} بعد أو يساوي ${labelOf('date_from')}.`);
const hoursText = (total: number) => `${String(Math.trunc(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`;
const place = (text: string | null) => /^(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)$/.exec(text ?? '');

@Controller('hr/attendance')
@Screen('signed-in')
@RequirePermission('hr.attendance.view')
export class AttendanceController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService, private readonly attendance: AttendanceService, @Inject(ENV) private readonly env: Env) {}

  private seesAll = () => currentUser().isSuperAdmin || currentUser().can('hr.attendance.view_all');

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const user = currentUser();
    const all = this.seesAll();
    const perPage = perPageOf(req, 50);
    const [chosen, department] = [askedId('user_id'), askedId('department_id')];
    const where: Prisma.attendancesWhereInput = {
      AND: [all ? {} : { user_id: user.id }, all && chosen !== null ? { user_id: chosen } : {}], ...days(),
      ...(department === null ? {} : { users: { department_id: department, deleted_at: null } }),
      ...(asked('status') ? { status: asked('status') } : {}), ...(asked('is_late') ? { is_late: flagged(asked('is_late')) } : {}),
    };
    const { attendances } = this.prisma.db;
    const [total, rows, logs, users] = await Promise.all([
      attendances.count({ where }),
      attendances.findMany({ where, orderBy: [{ date: 'desc' }, { check_in: 'desc' }, { id: 'desc' }], skip: (pageOf(req) - 1) * perPage, take: perPage }),
      context().db.attendance_logs.findMany({ where: { user_id: user.id, date: this.hr.today() }, orderBy: [{ check_in_at: 'asc' }, { id: 'asc' }] }),
      all ? this.hr.choices('active', 'on_leave') : [],
    ]);
    const person = await this.hr.people(rows.map((row) => row.user_id));
    const time = (at: Date | null) => at && iso8601(this.env.timezone, at);
    const place = (degrees: Prisma.Decimal | null) => (degrees && Number(degrees)) || null;
    return this.web.page('HR/Attendance/Index', {
      attendances: paginate(req, rows.map((row) => this.row(row, person)), total, perPage), users, filters: filtersOf(req, [...FILTERS]), canManageAll: all, selfAttendanceOnly: !all, todayWorkSite: await this.attendance.siteOf(user.id, this.hr.today()),
      todayStatus: { can_check_in: true, can_check_out: logs.some((log) => !log.check_out_at) },
      todayLogs: logs.map((log) => ({
        id: log.id, check_in_at: time(log.check_in_at), check_out_at: time(log.check_out_at),
        check_in_lat: place(log.check_in_lat), check_in_lng: place(log.check_in_lng), check_out_lat: place(log.check_out_lat), check_out_lng: place(log.check_out_lng),
      })),
    });
  }

  private row({ id, user_id: userId, date: on, total_hours: total, overtime_minutes: overtime, status, is_late: late, late_minutes: lateBy, is_early_leave: early, early_leave_minutes: earlyBy, work_from: from, notes, created_at: at, ...row }: Attendance, person: (id: bigint) => Person | null) {
    return {
      id, user_id: userId, user: person(userId), date: on, check_in: timeText(row.check_in), check_out: timeText(row.check_out), check_in_ip: row.check_in_ip, check_out_ip: row.check_out_ip,
      check_in_location: row.check_in_location, check_out_location: row.check_out_location, total_hours: total, overtime_minutes: overtime, status, is_late: late, late_minutes: lateBy,
      is_early_leave: early, early_leave_minutes: earlyBy, work_from: from, notes, locations: row.locations, created_at: at,
    };
  }

  // ---- The employee's own check in and out ----

  private async punchForm(needed: string, more: Record<string, Rule> = {}) {
    const degrees = (limit: number) => nullable((value, label) => (amount(-Infinity, Infinity)(value, label) ?? (between(-limit, limit)(value, label) ? `يجب أن تكون قيمة ${label} بين -${limit} و ${limit}.` : null)));
    const body = await validForm({ ...more, notes: nullable(string(500)), location: required(string(500)), lat: degrees(90), lng: degrees(180), accuracy: nullable(amount(0, 100_000)) }, { location: needed });
    const number = (value: unknown) => (text(value) ? Number(text(value)) : null);
    const [location, accuracy] = [text(body.location), number(body.accuracy)];
    const [lat, lng] = [number(body.lat), number(body.lng)];
    const [, writtenLat, writtenLng] = (lat === null && lng === null && place(location)) || [];
    const at: Place = writtenLat ? { lat: Number(writtenLat), lng: Number(writtenLng), accuracy: accuracy ?? 0 } : { lat, lng, accuracy: accuracy ?? 0 };
    return { at, given: { location, accuracy: accuracy === null ? null : Math.round(accuracy), workFrom: text(body.work_from) || null, notes: text(body.notes) || null } };
  }

  @Post('check-in') @RequirePermission(OWN_RULE)
  async checkIn(@Res() _res: Response) {
    mayPunch();
    const { at, given } = await this.punchForm('السماح بالموقع مطلوب لتسجيل الحضور.', { work_from: nullable(oneOf('office', 'home', 'field')) });
    await this.attendance.checkIn(at, given);
    return this.web.back({ success: 'تم تسجيل الحضور بنجاح.' });
  }

  @Post('check-out') @RequirePermission(OWN_RULE)
  async checkOut(@Res() _res: Response) {
    mayPunch();
    const { at, given } = await this.punchForm('السماح بالموقع مطلوب لتسجيل الانصراف.');
    return this.web.back({ success: 'تم تسجيل الانصراف بنجاح.', attendance_checkout_celebration: await this.attendance.checkOut(at, given) });
  }

  // ---- The live map ----

  @Get('live-map')
  liveMap(@Res() _res: Response) {
    return this.web.page('HR/Attendance/LiveMap', { mapboxToken: this.env.web!.mapboxToken, liveMapScope: this.seesAll() ? 'all' : 'self' });
  }

  /** Everyone who is at work now, by their last check in. Whoever may not see all of them gets only themselves. */
  @Get('live-map-data')
  async liveMapData(@Res() _res: Response) {
    const all = this.seesAll();
    const logs = await context().db.attendance_logs.findMany({
      where: { date: this.hr.today(), check_out_at: null, check_in_lat: { not: null }, check_in_lng: { not: null }, ...(all ? { users: this.hr.company() } : { user_id: currentUser().id }) }, orderBy: [{ check_in_at: 'desc' }, { id: 'desc' }],
    });
    const last = logs.filter((log, i) => logs.findIndex((other) => other.user_id === log.user_id) === i);
    const person = await this.hr.people(last.map((log) => log.user_id));
    return this.web.json({ users: last.map((log) => ({
      id: log.user_id, name: person(log.user_id)?.name ?? '—', lat: Number(log.check_in_lat), lng: Number(log.check_in_lng), check_in_at: iso8601(this.env.timezone, log.check_in_at), accuracy: log.check_in_accuracy, work_from: log.work_from,
    })), no_permission: false, scope: all ? 'all' : 'self' });
  }

  // ---- Figures for whoever asks without a screen ----

  private whole = ({ deleted_at: _, tenant_id: __, ...row }: Attendance) => ({ ...row, check_in: timeText(row.check_in), check_out: timeText(row.check_out) });
  private async withPeople(rows: Attendance[]) {
    const card = await this.hr.cards(rows.map((row) => row.user_id));
    return rows.map((row) => ({ ...this.whole(row), user: card(row.user_id) }));
  }
  private ofDepartment = (): Prisma.attendancesWhereInput => { const id = askedId('department_id'); return id === null ? {} : { users: { department_id: id, deleted_at: null } }; };

  /** Laravel never finds the attendance of a day here, because it looks for it under another form of the date. */
  @Get('calendar')
  async calendar(@Res() _res: Response) {
    const asks = await askedForm({ user_id: nullable(exists('users', this.hr.company())), year: nullable(every(integer, between(2020, 2030))), month: nullable(every(integer, between(1, 12))) });
    const today = this.hr.today();
    const [year, month] = [Number(text(asks.year)) || today.getUTCFullYear(), Number(text(asks.month)) || today.getUTCMonth() + 1];
    const rows = await this.prisma.db.attendances.findMany({ where: { user_id: (this.seesAll() && askedId('user_id')) || currentUser().id, date: { gte: new Date(Date.UTC(year, month - 1, 1)), lt: new Date(Date.UTC(year, month, 1)) } }, orderBy: { date: 'asc' } });
    const count = (is: (row: Attendance) => boolean) => rows.filter(is).length;
    const total = new Date(Date.UTC(year, month, 0)).getUTCDate();
    return this.web.json({
      calendar: Array.from({ length: total }, (_, i) => {
        const day = new Date(Date.UTC(year, month - 1, i + 1));
        const row = rows.find((one) => one.date.getTime() === day.getTime());
        return { date: dayText(day), day_name: day.toLocaleDateString('en-US', { weekday: 'long', timeZone: 'UTC' }), attendance: row ? this.whole(row) : null, is_weekend: [0, 6].includes(day.getUTCDay()), is_today: day.getTime() === today.getTime() };
      }),
      summary: {
        total_days: total, present_days: count((row) => row.status === 'present'), absent_days: count((row) => row.status === 'absent'), late_days: count((row) => row.is_late),
        total_hours: sum(rows.map((row) => row.total_hours)), overtime_minutes: sum(rows.map((row) => row.overtime_minutes)),
      },
    });
  }

  @Get('statistics')
  async statistics(@Res() _res: Response) {
    await askedForm((query) => ({ user_id: nullable(exists('users', this.hr.company())), department_id: nullable(exists('departments', this.hr.company())), date_from: nullable(date), date_to: nullable(date, notBefore(query.date_from)) }));
    const person = askedId('user_id');
    const where: Prisma.attendancesWhereInput = { ...days(), ...(this.seesAll() ? { ...(person === null ? {} : { user_id: person }), ...this.ofDepartment() } : { user_id: currentUser().id }) };
    const { attendances } = this.prisma.db;
    const count = (more: Prisma.attendancesWhereInput) => attendances.count({ where: { ...where, ...more } });
    const [all, present, absent, late, early, overtime] = await Promise.all([
      attendances.aggregate({ where, _count: true, _sum: { total_hours: true, overtime_minutes: true }, _avg: { total_hours: true } }),
      count({ status: 'present' }), count({ status: 'absent' }), count({ is_late: true }), count({ is_early_leave: true }), count({ overtime_minutes: { gt: 0 } }),
    ]);
    const [hours, extra] = [all._sum.total_hours ?? 0, all._sum.overtime_minutes ?? 0];
    return this.web.json({
      total_records: all._count, present_count: present, absent_count: absent, late_count: late, early_leave_count: early, overtime_records: overtime, total_hours: hours, total_overtime_minutes: extra,
      average_hours_per_day: all._avg.total_hours, total_hours_formatted: hoursText(hours), total_overtime_formatted: hoursText(extra),
    });
  }

  @Get('incomplete') @RequirePermission('hr.attendance.view', 'hr.attendance.view_all')
  async incomplete(@Res() _res: Response) {
    return this.web.json({ incomplete_attendances: await this.withPeople(await this.prisma.db.attendances.findMany({ where: { ...OPEN_DAY, ...this.ofDepartment() }, orderBy: [{ date: 'desc' }, { id: 'asc' }] })) });
  }

  @Get('today/status')
  async todayStatus(@Res() _res: Response) {
    const [mine, { db }] = [{ user_id: currentUser().id, date: this.hr.today() }, context()];
    const [row, logs, shift] = await Promise.all([
      this.prisma.db.attendances.findFirst({ where: mine }), db.attendance_logs.findMany({ where: mine, orderBy: [{ check_in_at: 'asc' }, { id: 'asc' }], select: { id: true, check_in_at: true, check_out_at: true, check_in_lat: true, check_in_lng: true } }),
      this.attendance.shiftOn(db, mine.user_id, mine.date),
    ]);
    return this.web.json({
      attendance: row && this.whole(row), shift: shift && shiftRow(shift), can_check_in: true, can_check_out: logs.some((log) => !log.check_out_at),
      today_logs: logs.map((log) => ({ ...log, check_in_lat: log.check_in_lat?.toFixed(8) ?? null, check_in_lng: log.check_in_lng?.toFixed(8) ?? null })),
    });
  }

  @Get('today/summary')
  async todaySummary(@Res() _res: Response) {
    const all = this.seesAll();
    const where: Prisma.attendancesWhereInput = { date: this.hr.today(), ...(all ? this.ofDepartment() : { user_id: currentUser().id }) };
    const { attendances, users } = this.prisma.db;
    const count = (more: Prisma.attendancesWhereInput) => attendances.count({ where: { ...where, ...more } });
    const came = { check_in: { not: null } };
    const [people, present, late, open, arrived, last] = await Promise.all([
      all ? users.count({ where: { status: 'active' } }) : 1, count({ status: 'present' }), count({ is_late: true }), count(OPEN_DAY), count(came),
      // The latest of everyone, whatever department was asked for, as in Laravel.
      attendances.findMany({ where: { date: this.hr.today(), ...came, ...(all ? {} : { user_id: currentUser().id }) }, orderBy: [{ check_in: 'desc' }, { id: 'asc' }], take: all ? 10 : 5 }),
    ]);
    return this.web.json({
      summary: { total_employees: people, present_count: present, absent_count: people - arrived, late_count: late, incomplete_count: open, on_leave_count: 0 },
      recent_check_ins: await this.withPeople(last), date: dayText(this.hr.today()), scope: all ? 'all' : 'self',
    });
  }

  /** Ends several days that nobody checked out of, all at the same time of day. */
  @Post('bulk-complete') @RequirePermission('hr.attendance.edit')
  async completeMany(@Res() _res: Response) {
    const body = await validForm((sent) => ({ attendance_ids: required(list), check_out_time: required(clockTime()), ...eachOf(sent, 'attendance_ids', { '': () => required(exists('attendances', { ...this.hr.company(), deleted_at: null })) }) }));
    const ids = Object.values(body.attendance_ids as object).map((id) => BigInt(text(id)));
    const done = await this.hr.transaction(async (tx) => {
      await tx.$queryRaw`select id from attendances where id in (${Prisma.join(ids)}) order by id for update`;
      const rows = await this.prisma.within(tx).attendances.findMany({ where: { id: { in: ids }, ...OPEN_DAY }, orderBy: { id: 'asc' } });
      for (const row of rows) await this.attendance.closeSession(tx, await this.attendance.recalculate(tx, await tx.attendances.update({ where: { id: row.id }, data: { check_out: timeOfDay(body.check_out_time) } })));
      return rows.length;
    }, 60_000);
    if (!done) return this.web.json({ error: 'No incomplete attendance records found' }, 422);
    await this.hr.dashboardChanged();
    return this.web.json({ message: 'Attendance records completed successfully', updated_count: done });
  }

  // ---- Correction requests ----

  @Get('correction-requests') @RequirePermission('hr.attendance.edit')
  async corrections(@Res() _res: Response) {
    const { req } = web();
    const user = currentUser();
    await askedForm((query) => ({ status: nullable(oneOf(PENDING, 'approved', 'rejected')), user_id: nullable(exists('users', this.hr.company())), date_from: nullable(date), date_to: nullable(date, notBefore(query.date_from)) }));
    const all = this.seesAll();
    const chosen = askedId('user_id');
    // Laravel keeps no company on these requests, so the person's own is asked.
    const where: Prisma.attendance_requestsWhereInput = {
      users_attendance_requests_user_idTousers: this.hr.company(), ...days(), ...(asked('status') ? { status: asked('status') } : {}),
      AND: [chosen !== null && this.hr.managesPeople() ? { user_id: chosen } : {}, all ? {} : { user_id: user.id }],
    };
    const { attendance_requests: requests } = context().db;
    const [total, rows, employees] = await Promise.all([requests.count({ where }), requests.findMany({ where, orderBy: [{ created_at: 'desc' }, { id: 'desc' }], skip: (pageOf(req) - 1) * 20, take: 20 }), all ? this.hr.choices('active', 'on_leave') : []]);
    const person = await this.hr.people(rows.map((row) => row.user_id));
    return this.web.page('HR/Attendance/CorrectionRequests', {
      requests: paginate(req, rows.map((row) => ({
        id: row.id, user_id: row.user_id, user: person(row.user_id), attendance_id: row.attendance_id, date: row.date, requested_check_in: timeText(row.requested_check_in), requested_check_out: timeText(row.requested_check_out),
        reason: row.reason, request_type: row.request_type, status: row.status, rejection_reason: row.rejection_reason, created_at: row.created_at,
      })), total, 20),
      filters: filtersOf(req, ['status', 'user_id', 'date_from', 'date_to']), employees, canManageAll: all,
    });
  }

  @Get('correction-requests/create') @RequirePermission(OWN_RULE)
  async createCorrection(@Res() _res: Response) {
    mayPunch();
    mustBeAllowed('hr.attendance.view');
    const from = new Date(this.hr.today().getTime() - 30 * 86_400_000);
    const rows = await this.prisma.db.attendances.findMany({ where: { user_id: currentUser().id, date: { gte: from } }, orderBy: { date: 'desc' }, take: 10 });
    return this.web.page('HR/Attendance/CreateCorrectionRequest', { recentAttendances: rows.map((row) => ({ id: row.id, date: row.date, check_in: timeText(row.check_in), check_out: timeText(row.check_out) })) });
  }

  @Post('correction-request') @RequirePermission(OWN_RULE)
  async storeCorrection(@Res() _res: Response) {
    mayPunch();
    const { id: userId, tenantId } = currentUser();
    const body = await validForm((sent) => ({
      // Laravel takes anyone's day here. A person may ask only about their own.
      attendance_id: nullable(exists('attendances', { user_id: userId, deleted_at: null })), date: required(date, untilToday(this.hr.today())),
      requested_check_in: nullable(clockTime()), requested_check_out: nullable(clockTime(), laterThan(sent.requested_check_in)), reason: required(string(500)), request_type: required(oneOf('correction', 'missing_entry')),
    }));
    const on = parseDay(body.date)!;
    const type = text(body.request_type);
    if (await context().db.attendance_requests.count({ where: { user_id: userId, date: on, status: PENDING } })) refuse('يوجد طلب تصحيح قيد الانتظار لهذا التاريخ بالفعل.');
    let attendanceId = idOf(body.attendance_id);
    if (type === 'correction' && attendanceId === null) attendanceId = (await this.prisma.db.attendances.findFirst({ where: { user_id: userId, date: on } }))?.id ?? refuse('لا يوجد سجل حضور لهذا التاريخ للتصحيح.');
    const now = this.hr.now();
    await context().db.attendance_requests.create({ data: {
      user_id: userId, tenant_id: tenantId, attendance_id: attendanceId, date: on, requested_check_in: timeOfDay(body.requested_check_in), requested_check_out: timeOfDay(body.requested_check_out),
      reason: text(body.reason), request_type: type, status: PENDING, created_at: now, updated_at: now,
    } });
    return this.web.back({ success: 'تم إرسال طلب التصحيح بنجاح.' });
  }

  private correction = (id: bigint, tx: Tx = context().db) => tx.attendance_requests.findFirst({ where: { id, users_attendance_requests_user_idTousers: this.hr.company() } });
  private async openCorrection(tx: Tx, id: bigint): Promise<Correction> {
    await tx.$queryRaw`select id from attendance_requests where id = ${id} for update`;
    const request = await this.correction(id, tx);
    if (!request) throw new NotFound();
    return request.status === PENDING ? request : refuse('تم التعامل مع الطلب بالفعل.');
  }

  private async approve(id: bigint) {
    const now = this.hr.now();
    const failed = 'فشل في الموافقة على طلب التصحيح.';
    try {
      await this.hr.transaction(async (tx) => {
        const request = await this.openCorrection(tx, id);
        const { requested_check_in: from, requested_check_out: to } = request;
        let attendanceId = request.attendance_id;
        if (request.request_type === 'correction') {
          const row = attendanceId === null ? null : await tx.attendances.findFirst({ where: { id: attendanceId, deleted_at: null, ...this.hr.company() } });
          if (row && (from || to)) {
            const saved = await this.attendance.recalculate(tx, await tx.attendances.update({ where: { id: row.id }, data: { ...(from && { check_in: from }), ...(to && { check_out: to }) } }));
            if (to) await this.attendance.closeSession(tx, saved);
          }
        } else {
          const { row } = await this.write(tx, request.user_id, request.date, { check_in: from, check_out: to, status: 'present', work_from: 'office', notes: 'Created from approved correction request' });
          attendanceId = (await this.attendance.recalculate(tx, row)).id;
        }
        await tx.attendance_requests.update({ where: { id }, data: { status: 'approved', approved_by: currentUser().id, approved_at: now, attendance_id: attendanceId, updated_at: now } });
      });
    } catch (error) { if (isTaken(error)) refuse(failed); throw error; }
    await this.hr.dashboardChanged();
  }

  @Post('correction-requests/bulk-approve') @RequirePermission('hr.attendance.edit')
  approveCorrections(@Res() _res: Response) {
    return this.hr.answerEach((id) => this.correction(id), (row) => this.approve(row.id));
  }

  @Post('correction-requests/bulk-reject') @RequirePermission('hr.attendance.edit')
  rejectCorrections(@Res() _res: Response) {
    return this.hr.answerEach((id) => this.correction(id), (row) => this.reject(row.id), REJECTED);
  }

  @Post('correction-requests/:id/approve') @RequirePermission('hr.attendance.edit')
  async approveCorrection(@Res() _res: Response, @Param('id') id: string) {
    await this.approve(BigInt(id));
    return this.web.back({ success: 'تمت الموافقة على طلب التصحيح.' });
  }

  @Post('correction-requests/:id/reject') @RequirePermission('hr.attendance.edit')
  async rejectCorrection(@Res() _res: Response, @Param('id') id: string) {
    await this.reject(BigInt(id));
    return this.web.back({ success: 'تم رفض طلب التصحيح.' });
  }
  private async reject(id: bigint) {
    if (!(await this.correction(id))) throw new NotFound();
    const { rejection_reason: reason } = await validForm({ rejection_reason: required(string(500)) });
    const now = this.hr.now();
    await this.hr.transaction(async (tx) => {
      await this.openCorrection(tx, id);
      await tx.attendance_requests.update({ where: { id }, data: { status: 'rejected', approved_by: currentUser().id, approved_at: now, rejection_reason: text(reason), updated_at: now } });
    });
  }

  // ---- Rows written by HR ----

  @Get('create')
  async create(@Res() _res: Response) {
    const all = this.seesAll();
    const { id } = currentUser();
    const users = all ? (await this.hr.choices('active', 'on_leave')).sort((a, b) => (a.name < b.name ? -1 : 1)) : [(await this.hr.people([id]))(id)];
    return this.web.page('HR/Attendance/Create', { users, canSelectUser: all, workSites: await this.sites() });
  }

  private sites = () => this.prisma.db.work_sites.findMany({ select: { id: true, name: true }, orderBy: { name: 'asc' } });

  private rules = (body: Record<string, unknown>): Record<string, Rule> => ({
    locations: nullable(list, maxItems(10)),
    ...eachOf(body, 'locations', { label: () => required(string(255)), work_site_id: () => nullable(wholeId(exists('work_sites', { ...this.hr.company(), deleted_at: null }))), map_url: () => nullable((value, label) => url(`صيغة ${label} ليست رابطًا صحيحًا.`)(value, label), string(2000)) }),
    check_in: nullable(clockTime(true)), check_out: nullable(clockTime(true), laterThan(body.check_in)), work_from: nullable(oneOf(...WORK_FROM)), notes: nullable(string(500)), status: nullable(oneOf(...STATUSES)),
  });
  private locations = (sent: unknown): Prisma.InputJsonArray => Object.values((sent ?? {}) as Record<string, { label: unknown; work_site_id?: unknown; map_url?: unknown }>)
    .map(({ label, work_site_id: site, map_url: map }) => ({ label: text(label), ...(site === undefined ? {} : { work_site_id: site === null ? null : (site as string | number) }), ...(map === undefined ? {} : { map_url: text(map) || null }) }));

  /** One row a day for each person: the day's row is changed when there is one. */
  private async write(tx: Tx, userId: bigint, on: Date, values: Omit<Prisma.attendancesUncheckedCreateInput, 'user_id' | 'date'>) {
    const now = this.hr.now();
    const old = await tx.attendances.findFirst({ where: { user_id: userId, date: on, deleted_at: null, ...this.hr.company() } });
    const row = old ? await tx.attendances.update({ where: { id: old.id }, data: { ...values, updated_at: now } })
      : await tx.attendances.create({ data: { ...values, ...this.hr.company(), user_id: userId, date: on, created_at: now, updated_at: now } });
    return { row, isNew: !old };
  }

  @Post()
  async store(@Res() _res: Response) {
    mustBeAllowed('hr.attendance.create');
    const body = await validForm((sent) => {
      const { locations, ...rest } = this.rules(sent);
      return { locations: locations!, user_id: required(exists('users', this.hr.company())), date: required(date, untilToday(this.hr.today())), ...rest };
    });
    const values = {
      check_in: timeOfDay(body.check_in), check_out: timeOfDay(body.check_out), work_from: text(body.work_from) || 'office', notes: text(body.notes) || null, status: text(body.status) || 'present',
      ...(body.locations === undefined ? {} : { locations: this.locations(body.locations) }),
    };
    let isNew = false;
    try {
      await this.hr.transaction(async (tx) => {
        const written = await this.write(tx, idOf(body.user_id)!, parseDay(body.date)!, values);
        ({ isNew } = written);
        if (values.check_in || values.check_out) await this.attendance.recalculate(tx, written.row);
      });
    } catch (error) { if (isTaken(error)) refuse('فشل في إنشاء سجل الحضور.'); throw error; }
    await this.hr.dashboardChanged();
    return this.web.redirect('/hr/attendance', { success: isNew ? 'تم إضافة سجل الحضور بنجاح.' : 'تم تحديث سجل الحضور بنجاح.' });
  }

  private async find(id: string): Promise<Attendance> {
    const row = await this.prisma.db.attendances.findFirst({ where: { id: BigInt(id) } });
    if (!row) throw new NotFound();
    return row;
  }

  private async open(id: string) {
    const row = await this.find(id);
    if (!this.seesAll() && row.user_id !== currentUser().id) throw new Refused();
    return { attendance: this.row(row, await this.hr.people([row.user_id])), canModify: await this.attendance.canChange(row), canManage: this.seesAll() };
  }

  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    return this.web.page('HR/Attendance/Show', await this.open(id));
  }

  @Get(':id/edit')
  async edit(@Res() _res: Response, @Param('id') id: string) {
    return this.web.page('HR/Attendance/Edit', { ...(await this.open(id)), workSites: await this.sites() });
  }

  @Put(':id')
  update(@Res() _res: Response, @Param('id') id: string) { return this.save(id); }

  @Patch(':id')
  patch(@Res() _res: Response, @Param('id') id: string) { return this.save(id); }

  private async save(id: string) {
    const row = await this.find(id);
    mustBeAllowed('hr.attendance.edit');
    const body = await validForm(this.rules.bind(this));
    if (!(await this.attendance.canChange(row))) refuse('لا يمكن تعديل سجل حضور قديم.');
    const [from, to] = [timeOfDay(body.check_in), timeOfDay(body.check_out)];
    await this.hr.transaction(async (tx) => {
      const saved = await tx.attendances.update({ where: { id: row.id }, data: {
        ...(text(body.work_from) ? { work_from: text(body.work_from) } : {}), ...(body.notes === undefined ? {} : { notes: text(body.notes) || null }), ...(text(body.status) ? { status: text(body.status) } : {}),
        ...(body.locations === undefined ? {} : { locations: this.locations(body.locations) }), ...(from && { check_in: from }), ...(to && { check_out: to }),
      } });
      // What HR chose as the day's status stays.
      await this.attendance.recalculate(tx, saved, true);
      if (to) await this.attendance.closeSession(tx, saved);
    });
    await this.hr.dashboardChanged();
    return this.web.back({ success: 'تم تحديث سجل الحضور بنجاح.' });
  }

  @Delete(':id')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    mustBeAllowed('hr.attendance.edit');
    if (!(await this.attendance.canChange(row))) return this.web.back({ error: 'لا يمكن حذف سجل حضور قديم.' });
    const now = this.hr.now();
    await this.prisma.db.attendances.update({ where: { id: row.id }, data: { deleted_at: now, updated_at: now } });
    await this.hr.dashboardChanged();
    return this.web.back({ success: 'تم حذف سجل الحضور بنجاح.' });
  }
}
