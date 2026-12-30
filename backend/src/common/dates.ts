/**
 * Laravel stores wall-clock time (APP_TIMEZONE) in columns without a zone, and Prisma reads those as UTC.
 * So a Date from the database carries the wall clock in its UTC fields.
 */
export function wallClockNow(timezone: string, now = new Date()): Date {
  const parts = Object.fromEntries(new Intl.DateTimeFormat('en-GB', {
    timeZone: timezone, hourCycle: 'h23', year: 'numeric', month: 'numeric', day: 'numeric', hour: 'numeric', minute: 'numeric', second: 'numeric',
  }).formatToParts(now).map((p) => [p.type, Number(p.value)])) as Record<string, number>;
  return new Date(Date.UTC(parts.year!, parts.month! - 1, parts.day, parts.hour, parts.minute, parts.second));
}

/** Same text as Laravel's system_datetime(): 2026/12/3 12:30 ص */
export function systemDateTime(value: Date): string {
  const hour = value.getUTCHours();
  const two = (n: number) => String(n).padStart(2, '0');
  return `${value.getUTCFullYear()}/${value.getUTCMonth() + 1}/${value.getUTCDate()} ${two(hour % 12 || 12)}:${two(value.getUTCMinutes())} ${hour < 12 ? 'ص' : 'م'}`;
}
