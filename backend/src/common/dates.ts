/**
 * Laravel stores wall-clock time (APP_TIMEZONE) in columns without a zone, and Prisma reads those as UTC.
 * So a Date from the database carries the wall clock in its UTC fields.
 */
export function wallClockNow(timezone: string, now = new Date()): Date {
  const seconds = Math.floor(now.getTime() / 1000) * 1000;
  // A zone only changes its hours on a quarter of an hour, so every time within one is moved by the same amount. Working it out costs too much to do for each row of a list.
  const quarter = Math.floor(seconds / QUARTER) * QUARTER;
  const key = `${timezone} ${quarter}`;
  let moved = zoneShifts.get(key);
  if (moved === undefined) {
    if (zoneShifts.size > 50_000) zoneShifts.clear();
    zoneShifts.set(key, (moved = readClock(timezone, new Date(quarter)) - quarter));
  }
  return new Date(seconds + moved);
}
const QUARTER = 900_000;
const zoneShifts = new Map<string, number>();
const clocks = new Map<string, Intl.DateTimeFormat>();
function readClock(timezone: string, at: Date): number {
  let clock = clocks.get(timezone);
  if (!clock) clocks.set(timezone, (clock = new Intl.DateTimeFormat('en-GB', { timeZone: timezone, hourCycle: 'h23', year: 'numeric', month: 'numeric', day: 'numeric', hour: 'numeric', minute: 'numeric', second: 'numeric' })));
  const parts = Object.fromEntries(clock.formatToParts(at).map((p) => [p.type, Number(p.value)])) as Record<string, number>;
  return Date.UTC(parts.year!, parts.month! - 1, parts.day, parts.hour, parts.minute, parts.second);
}

/** 2026-12-30, from a date column or a wall-clock time. */
export const dayText = (value: Date) => value.toISOString().slice(0, 10);
/** 2026-12-31 14:05:09 */
export const secondText = (value: Date) => value.toISOString().slice(0, 19).replace('T', ' ');

/** Same text as Laravel's system_datetime(): 2026/12/3 12:30 ص */
export function systemDateTime(value: Date): string {
  const hour = value.getUTCHours();
  const two = (n: number) => String(n).padStart(2, '0');
  return `${value.getUTCFullYear()}/${value.getUTCMonth() + 1}/${value.getUTCDate()} ${two(hour % 12 || 12)}:${two(value.getUTCMinutes())} ${hour < 12 ? 'ص' : 'م'}`;
}

/** Offset of the zone at a wall-clock time, in minutes. */
function offsetAt(timezone: string, wall: Date): number {
  const guess = wall.getTime() - (wallClockNow(timezone, wall).getTime() - wall.getTime());
  return Math.round((wallClockNow(timezone, new Date(guess)).getTime() - guess) / 60_000);
}

/** Like Carbon's toIso8601String() for a database value: 2026-12-30T10:15:00+02:00 */
export function iso8601(timezone: string, wall: Date): string {
  const offset = offsetAt(timezone, wall);
  const two = (n: number) => String(Math.trunc(Math.abs(n))).padStart(2, '0');
  return `${wall.toISOString().slice(0, 19)}${offset < 0 ? '-' : '+'}${two(offset / 60)}:${two(offset % 60)}`;
}

/** Database rows as JSON values: ids become numbers and times are in UTC, as Laravel's models send them: 2026-12-30T08:15:00.000000Z */
export const plainRows = (timezone: string, data: unknown) => JSON.parse(JSON.stringify(data ?? null, function (this: Record<string, unknown>, key, value: unknown) {
  const raw = this[key];
  return typeof raw === 'bigint' ? Number(raw) : raw instanceof Date ? new Date(raw.getTime() - offsetAt(timezone, raw) * 60_000).toISOString().replace('Z', '000Z') : value;
})) as unknown;

/** Every JSON answer shows times in the system format. Screens keep plain dates as they are, for date inputs. */
export function formatDates(timezone: string, data: unknown, keepDates: boolean): unknown {
  if (Array.isArray(data)) return data.map((item) => formatDates(timezone, item, keepDates));
  if (data !== null && typeof data === 'object') return Object.fromEntries(Object.entries(data).map(([k, v]) => [k, formatDates(timezone, v, keepDates)]));
  if (typeof data !== 'string') return data;
  if (/^\d{4}-\d{2}-\d{2}T/.test(data) || /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/.test(data)) {
    const zoned = /(Z|[+-]\d{2}:\d{2})$/.test(data);
    const moment = new Date(zoned ? data : `${data.replace(' ', 'T')}Z`);
    return Number.isNaN(moment.getTime()) ? data : systemDateTime(zoned ? wallClockNow(timezone, moment) : moment);
  }
  const day = keepDates ? null : /^(\d{4})-(\d{2})-(\d{2})$/.exec(data);
  return day ? `${day[1]}/${Number(day[2])}/${Number(day[3])}` : data;
}

const UNITS: [name: string[], seconds: number][] = [
  [['سنة', 'سنتين', 'سنوات'], 31_536_000], [['شهر', 'شهرين', 'أشهر'], 2_592_000], [['أسبوع', 'أسبوعين', 'أسابيع'], 604_800],
  [['يوم', 'يومين', 'أيام'], 86_400], [['ساعة', 'ساعتين', 'ساعات'], 3600], [['دقيقة', 'دقيقتين', 'دقائق'], 60], [['ثانية', 'ثانيتين', 'ثواني'], 1],
];

/** Whole months between two times; a month counts once its day and hour are reached. */
function monthsBetween(from: Date, to: Date): number {
  const months = (to.getUTCFullYear() - from.getUTCFullYear()) * 12 + to.getUTCMonth() - from.getUTCMonth();
  const reached = new Date(from);
  reached.setUTCMonth(from.getUTCMonth() + months);
  return reached > to ? months - 1 : months;
}

/** Like Carbon's diffForHumans() in Arabic: منذ 3 أيام. Both times are wall clock. */
export function timeAgo(from: Date, now: Date): string {
  const [past, early, late] = from <= now ? [true, from, now] : [false, now, from];
  const months = monthsBetween(early, late);
  const seconds = Math.floor((late.getTime() - early.getTime()) / 1000);
  let index = 6;
  let count = seconds;
  if (months >= 12) [index, count] = [0, Math.floor(months / 12)];
  else if (months >= 1) [index, count] = [1, months];
  else {
    const found = UNITS.findIndex(([, size], i) => i >= 2 && seconds >= size);
    if (found > 0) [index, count] = [found, Math.floor(seconds / UNITS[found]![1])];
  }
  const [one, two, few] = UNITS[index]![0] as [string, string, string];
  const text = count === 1 ? one : count === 2 ? two : `${count} ${count >= 3 && count <= 10 ? few : one}`;
  return past ? `منذ ${text}` : `${text} من الآن`;
}
