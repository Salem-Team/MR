import { dayText } from '../../common/dates';

/** Days as text, 2026-12-31: they compare and store as they are, whatever the time zone. */
export type Day = string;
export interface Range { start: Day; end: Day }

const make = (year: number, month: number, day: number): Day => dayText(new Date(Date.UTC(year, month, day)));
const parts = (day: Day) => day.split('-').map(Number) as [number, number, number];
export const addDays = (day: Day, days: number) => { const [y, m, d] = parts(day); return make(y, m - 1, d + days); };
export const monthStart = (day: Day, more = 0) => { const [y, m] = parts(day); return make(y, m - 1 + more, 1); };
export const monthEnd = (day: Day, more = 0) => { const [y, m] = parts(day); return make(y, m + more, 0); };
export const yearStart = (day: Day) => `${day.slice(0, 4)}-01-01`;
export const quarterStart = (day: Day) => { const [y, m] = parts(day); return make(y, m - 1 - ((m - 1) % 3), 1); };
/** The same day some months earlier, or that month's last day when it is shorter. */
export const monthsBack = (day: Day, months: number) => { const [, , d] = parts(day); const last = monthEnd(day, -months); const same = `${last.slice(0, 8)}${String(d).padStart(2, '0')}`; return same < last ? same : last; };
export const daysBetween = (from: Day, to: Day) => Math.round((Date.parse(to) - Date.parse(from)) / 86_400_000);
export const quarterOf = (day: Day) => Math.ceil(Number(day.slice(5, 7)) / 3);
