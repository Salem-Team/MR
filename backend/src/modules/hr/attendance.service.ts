import { Injectable } from '@nestjs/common';
import { attendance_logs as Log, attendances as Attendance, Prisma, shifts as Shift, work_sites as WorkSite } from '@prisma/client';
import { currentUser, context, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { round } from '../../common/numbers';
import { setting } from '../../common/settings';
import { HrService, refuse, Tx } from './hr.service';

const DAY = 86_400_000;
/** What a phone's stated accuracy may add to a site's radius. */
const MAX_SLACK = 50;
const inMinutes = (from: Date, to: Date) => Math.trunc((to.getTime() - from.getTime()) / 60_000);
/** The clock of a full time, as a time column keeps it. */
const clockOf = (time: Date) => new Date(time.getTime() % DAY);

export interface Place { lat: number | null; lng: number | null; accuracy: number }
type Times = Pick<Attendance, 'check_in' | 'check_out'>;
type ShiftTimes = Pick<Shift, 'start_time' | 'end_time' | 'duration_minutes'>;

/** Worked minutes, lateness and leaving early, against the shift of that day. `worked` is given when the day has several sessions. */
export function dayFigures({ check_in: from, check_out: to }: Times, shift: ShiftTimes | null, grace: number, worked?: number) {
  const total = worked ?? (from && to && to >= from ? inMinutes(from, to) : 0);
  const late = shift && from && from.getTime() > shift.start_time.getTime() + grace * 60_000 ? from.getTime() - shift.start_time.getTime() : 0;
  // A night shift ends the next day.
  const end = shift && shift.end_time.getTime() + (shift.end_time < shift.start_time ? DAY : 0);
  const early = end && to && to.getTime() < end ? end - to.getTime() : 0;
  return {
    total_hours: total, overtime_minutes: shift ? Math.max(0, total - shift.duration_minutes) : 0,
    is_late: late > 0, late_minutes: Math.round(late / 60_000), is_early_leave: early > 0, early_leave_minutes: Math.round(early / 60_000),
  };
}
export const statusOf = ({ check_in: from, check_out: to }: Times) => (from ? (to ? 'present' : 'incomplete') : 'absent');

/** Metres between a site and a place on the ground. */
export function distance(site: { lat: unknown; lng: unknown }, lat: number, lng: number): number {
  const rad = (degrees: number) => (degrees * Math.PI) / 180;
  const [siteLat, siteLng] = [Number(site.lat), Number(site.lng)];
  const a = Math.sin(rad(lat - siteLat) / 2) ** 2 + Math.cos(rad(siteLat)) * Math.cos(rad(lat)) * Math.sin(rad(lng - siteLng) / 2) ** 2;
  return 6_371_000 * 2 * Math.asin(Math.min(1, Math.sqrt(a)));
}
export const covers = (site: { lat: unknown; lng: unknown; radius: number }, lat: number, lng: number, accuracy: number) => distance(site, lat, lng) <= site.radius + Math.min(Math.max(accuracy, 0), MAX_SLACK);

@Injectable()
export class AttendanceService {
  constructor(private readonly hr: HrService) {}

  /** The shift someone is on that day: the latest assignment that covers it. */
  async shiftOn(tx: Tx, userId: bigint, day: Date): Promise<Shift | null> {
    const found = await tx.employee_shifts.findFirst({
      where: { user_id: userId, is_active: true, effective_from: { lte: day }, OR: [{ effective_to: null }, { effective_to: { gte: day } }], shifts: { deleted_at: null, ...this.hr.company() } },
      orderBy: [{ effective_from: 'desc' }, { id: 'desc' }], include: { shifts: true },
    });
    return found && found.shifts;
  }

  private figures = async (tx: Tx, row: Times & { user_id: bigint; date: Date }, worked?: number) =>
    dayFigures(row, await this.shiftOn(tx, row.user_id, row.date), Math.trunc(Number(await setting('hr.late_grace_minutes'))), worked);

  /** Works the day out again from its two times. */
  async recalculate(tx: Tx, row: Attendance, keepStatus = false): Promise<Attendance> {
    return tx.attendances.update({ where: { id: row.id }, data: { ...(await this.figures(tx, row)), ...(keepStatus ? {} : { status: statusOf(row) }), updated_at: this.hr.now() } });
  }

  /** Days older than the window in the HR settings are closed. */
  canChange = async ({ date }: Pick<Attendance, 'date'>) => (this.hr.now().getTime() - date.getTime()) / DAY <= Number(await setting('hr.attendance_edit_days'));

  /** The site chosen for someone on one day. It takes the place of their own sites that day. */
  private daySite = (tx: Tx, userId: bigint, date: Date) => tx.daily_work_sites.findFirst({ where: { user_id: userId, date, ...this.hr.company() }, include: { work_sites: true } });
  async siteOf(userId: bigint, date: Date): Promise<string | null> {
    const site = (await this.daySite(context().db, userId, date))?.work_sites;
    return site && !site.deleted_at ? site.name : null;
  }

  /** Nothing assigned means anywhere. */
  private async sitesOf(tx: Tx, userId: bigint, date: Date): Promise<WorkSite[]> {
    const chosen = await this.daySite(tx, userId, date);
    if (chosen) return chosen.work_sites.deleted_at ? [] : [chosen.work_sites];
    const [user, extra] = await Promise.all([tx.users.findUniqueOrThrow({ where: { id: userId }, select: { work_site_id: true } }), tx.user_work_site.findMany({ where: { user_id: userId } })]);
    const ids = [user.work_site_id, ...extra.map((row) => row.work_site_id)].filter((id) => id !== null);
    return ids.length ? tx.work_sites.findMany({ where: { id: { in: ids }, deleted_at: null, ...this.hr.company() } }) : [];
  }

  private async mustBeAtWork({ lat, lng, accuracy }: Place) {
    const sites = await this.sitesOf(context().db, currentUser().id, this.hr.today());
    if (!sites.length) return;
    if (lat === null || lng === null) return refuse('لم يتم الحصول على إحداثيات موقعك. اسمح بالموقع ثم أعد المحاولة.');
    if (sites.some((site) => covers(site, lat, lng, accuracy))) return;
    const [near] = sites.map((site) => ({ site, away: distance(site, lat, lng) })).sort((a, b) => a.away - b.away);
    refuse(`أنت خارج نطاق موقع عملك «${near!.site.name}» (على بعد ${Math.round(near!.away).toLocaleString('en-US')} متر، والمسموح ${near!.site.radius} متر).`);
  }

  async checkIn(place: Place, given: { location: string; accuracy: number | null; workFrom: string | null; notes: string | null }) {
    const { id, tenantId } = currentUser();
    if (place.lat === null || place.lng === null) return refuse('لم يتم الحصول على إحداثيات الموقع. سمح بالموقع ثم أعد تسجيل الحضور حتى تظهر على الخريطة.');
    await this.mustBeAtWork(place);
    const [now, date] = [this.hr.now(), this.hr.today()];
    await this.hr.transaction(async (tx) => {
      await this.oneAtATime(tx);
      await tx.attendance_logs.create({ data: {
        user_id: id, tenant_id: tenantId, date, check_in_at: now, check_in_lat: place.lat, check_in_lng: place.lng, check_in_accuracy: given.accuracy,
        work_from: given.workFrom ?? 'office', notes: given.notes, created_at: now, updated_at: now,
      } });
      const row = await this.todayRow(tx);
      await this.fromSessions(tx, { ...row, check_in_ip: web().ip, check_in_location: given.location, work_from: given.workFrom ?? row.work_from, notes: this.joined(row.notes, given.notes) });
    });
    await this.changed();
  }

  /** Closes the session that is open today. Returns its length and all of today's, in seconds. */
  async checkOut(place: Place, given: { location: string; accuracy: number | null; notes: string | null }) {
    const { id } = currentUser();
    const [now, date] = [this.hr.now(), this.hr.today()];
    const open = (tx: Tx) => tx.attendance_logs.findFirst({ where: { user_id: id, date, check_out_at: null }, orderBy: [{ check_in_at: 'desc' }, { id: 'desc' }] });
    const nothing = () => refuse('لا يوجد جلسة حضور مفتوحة لهذا اليوم. سجّل الحضور أولاً.');
    if (!(await open(context().db))) nothing();
    await this.mustBeAtWork(place);
    const seconds = await this.hr.transaction(async (tx) => {
      await this.oneAtATime(tx);
      const session = (await open(tx)) ?? nothing();
      const closed = await tx.attendance_logs.update({ where: { id: session.id }, data: {
        check_out_at: now, check_out_lat: place.lat, check_out_lng: place.lng, check_out_accuracy: given.accuracy, notes: this.joined(session.notes, given.notes), updated_at: now,
      } });
      await this.bookProjectHours(tx, closed, false);
      const row = await this.todayRow(tx);
      await this.fromSessions(tx, { ...row, check_out_ip: web().ip, check_out_location: given.location, notes: this.joined(row.notes, given.notes) });
      const length = (log: Log) => (log.check_out_at ? Math.max(0, (log.check_out_at.getTime() - log.check_in_at.getTime()) / 1000) : 0);
      const all = await tx.attendance_logs.findMany({ where: { user_id: id, date } });
      return { session_seconds: length(closed), total_work_seconds_today: all.reduce((total, log) => total + length(log), 0) };
    });
    await this.changed();
    return seconds;
  }

  /** The second of two taps waits here, then sees what the first one did. */
  private oneAtATime = (tx: Tx) => tx.$queryRaw`select id from users where id = ${currentUser().id} for update`;

  private joined = (old: string | null, added: string | null) => (old && added ? `${old} | ${added}` : added ?? old);

  /** Today's row, brought back if it was deleted: a person has one row a day. */
  private async todayRow(tx: Tx): Promise<Attendance> {
    const { id, tenantId } = currentUser();
    const now = this.hr.now();
    const mine = { deleted_at: null, ...(tenantId === null ? {} : { tenant_id: tenantId }), updated_at: now };
    const old = await tx.attendances.findUnique({ where: { user_id_date: { user_id: id, date: this.hr.today() } } });
    return old ? tx.attendances.update({ where: { id: old.id }, data: mine }) : tx.attendances.create({ data: { ...mine, user_id: id, date: this.hr.today(), status: 'absent', created_at: now } });
  }

  /** The day starts with the first session, ends with the last, and counts only the time inside them. */
  private async fromSessions(tx: Tx, row: Attendance) {
    const logs = await tx.attendance_logs.findMany({ where: { user_id: row.user_id, date: row.date }, orderBy: [{ check_in_at: 'asc' }, { id: 'asc' }] });
    const [first, last] = [logs[0]!, logs.at(-1)!];
    const place = (lat: Prisma.Decimal | null, lng: Prisma.Decimal | null, fallback: string | null) => (lat && lng ? `${lat.toFixed(8)}, ${lng.toFixed(8)}` : fallback);
    const out = last.check_out_at;
    const times = { check_in: clockOf(first.check_in_at), check_out: out && clockOf(out) };
    await tx.attendances.update({ where: { id: row.id }, data: {
      ...times, check_in_ip: row.check_in_ip, check_out_ip: row.check_out_ip, work_from: row.work_from, notes: row.notes,
      check_in_lat: first.check_in_lat, check_in_lng: first.check_in_lng, check_in_location: place(first.check_in_lat, first.check_in_lng, row.check_in_location)?.slice(0, 255) ?? null,
      check_out_lat: out && last.check_out_lat, check_out_lng: out && last.check_out_lng, check_out_location: out && (place(last.check_out_lat, last.check_out_lng, row.check_out_location)?.slice(0, 255) ?? null),
      ...(await this.figures(tx, { ...row, ...times }, logs.reduce((total, log) => total + (log.check_out_at ? inMinutes(log.check_in_at, log.check_out_at) : 0), 0))),
      status: out ? 'present' : 'incomplete', updated_at: this.hr.now(),
    } });
  }

  /** HR wrote when someone left: their session of that day, if it is still open, ends then. */
  async closeSession(tx: Tx, row: Attendance) {
    const log = await tx.attendance_logs.findFirst({ where: { user_id: row.user_id, date: row.date, check_out_at: null }, orderBy: [{ check_in_at: 'desc' }, { id: 'desc' }] });
    const out = row.check_out && new Date(row.date.getTime() + row.check_out.getTime());
    if (!log || !out || out <= log.check_in_at) return;
    await this.bookProjectHours(tx, await tx.attendance_logs.update({ where: { id: log.id }, data: { check_out_at: out, updated_at: this.hr.now() } }), true);
  }

  /** A session at a project's site becomes hours on that project. They wait for approval when the person left from elsewhere, or when that month's salary is paid. */
  private async bookProjectHours(tx: Tx, log: Log, confirmedByHr: boolean) {
    const minutes = log.check_out_at ? inMinutes(log.check_in_at, log.check_out_at) : 0;
    if (minutes < 1 || !log.check_in_lat || !log.check_in_lng) return;
    const [lat, lng] = [Number(log.check_in_lat), Number(log.check_in_lng)];
    const user = await tx.users.findUniqueOrThrow({ where: { id: log.user_id }, select: { tenant_id: true } });
    const own = await this.sitesOf(tx, log.user_id, log.date);
    const sites = own.length ? own : await tx.work_sites.findMany({ where: { tenant_id: user.tenant_id, deleted_at: null } });
    const [site] = sites.filter((s) => covers(s, lat, lng, log.check_in_accuracy ?? 0)).sort((a, b) => distance(a, lat, lng) - distance(b, lat, lng));
    if (!site?.project_id) return;
    const sure = confirmedByHr || Boolean(log.check_out_lat && log.check_out_lng && covers(site, Number(log.check_out_lat), Number(log.check_out_lng), log.check_out_accuracy ?? 0));
    const paid = await tx.salaries.count({ where: { user_id: log.user_id, status: 'paid', year: log.date.getUTCFullYear(), month: log.date.getUTCMonth() + 1 } });
    const [now, approved] = [this.hr.now(), sure && !paid];
    const minute = (time: Date) => new Date(Math.floor((time.getTime() % DAY) / 60_000) * 60_000);
    await tx.timesheets.create({ data: {
      tenant_id: user.tenant_id, user_id: log.user_id, project_id: site.project_id, attendance_log_id: log.id, date: log.date, start_time: minute(log.check_in_at), end_time: minute(log.check_out_at!),
      hours: round(minutes / 60), description: `من الحضور والانصراف في موقع «${site.name}»${sure ? '' : '، والانصراف من خارج الموقع'}`,
      status: approved ? 'approved' : 'pending', approved_at: approved ? now : null, created_at: now, updated_at: now,
    } });
  }

  private async changed() {
    const { id } = currentUser();
    await web().cache.forget(`dashboard_async_live_${id}`, `dashboard_updates_payload_${id}`, `dashboard_stats_attendance_summary_${dayText(this.hr.today())}`);
    await this.hr.dashboardChanged();
  }
}
