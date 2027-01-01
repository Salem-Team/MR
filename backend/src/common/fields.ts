import { context, web } from './context';
import { ValidationError } from './errors';
import { clean, entryLabel, labelOf } from './validation';

/** Returns what is wrong with a value, or null. The message is Laravel's, with the field's label in it. */
export type Check = (value: unknown, label: string) => string | string[] | null | Promise<string | string[] | null>;
type Presence = 'required' | 'filled' | 'nullable' | 'sometimes' | 'present';
export interface Rule { presence: Presence; checks: Check[] }

/** required: must be sent. filled: may be left out, but not empty. nullable: may be empty. sometimes: checked whenever it is sent. present: must be sent, but may be empty. */
const rule = (presence: Presence) => (...checks: Check[]): Rule => ({ presence, checks });
export const required = rule('required');
export const filled = rule('filled');
export const nullable = rule('nullable');
export const sometimes = rule('sometimes');
export const present = rule('present');
/** The same check with the form's own words. */
export const say = (message: string, check: Check): Check => async (value, label) => ((await check(value, label)) ? message : null);

/** The same rule under the form's own name for the field. */
export const called = (label: string, { presence, checks }: Rule): Rule => ({ presence, checks: checks.map((check): Check => (value) => check(value, label)) });

/** Laravel names every check that fails, where `wrongFields` stops at the first. */
export const every = (...checks: Check[]): Check => async (value, label) => { const found = (await Promise.all(checks.map(async (check) => check(value, label)))).flatMap((message) => message ?? []); return found.length ? found : null; };
/** The second check only when the first passes. */
export const both = (one: Check, other: Check): Check => async (value, label) => (await one(value, label)) ?? other(value, label);

export const text = (value: unknown) => (typeof value === 'string' || typeof value === 'number' ? String(value) : '');
const number = (value: unknown) => (/^[+-]?(\d+(\.\d*)?|\.\d+)$/.test(text(value)) ? Number(text(value)) : null);

/** A day as the date pickers send it, with or without a time after it. */
export function parseDay(value: unknown): Date | null {
  const [, year, month, day] = /^(\d{4})[-/](\d{1,2})[-/](\d{1,2})(?:[ T]\d{1,2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?)?$/.exec(text(value)) ?? [];
  if (!year) return null;
  const date = new Date(Date.UTC(Number(year), Number(month) - 1, Number(day)));
  return date.getUTCMonth() === Number(month) - 1 && date.getUTCDate() === Number(day) ? date : null;
}

/** The clock time as written, whatever zone follows it: Laravel stores it that way too. */
export function parseTime(value: unknown): Date | null {
  const day = parseDay(value);
  const [, hour = '0', minute = '0', second = '0'] = /[ T](\d{1,2}):(\d{2})(?::(\d{2}))?/.exec(text(value)) ?? [];
  return day && new Date(day.getTime() + ((Number(hour) * 60 + Number(minute)) * 60 + Number(second)) * 1000);
}

export const string = (max?: number, min?: number): Check => (value, label) => {
  if (typeof value !== 'string') return `${label} يجب أن يكون نصاً.`;
  const { length } = [...value];
  if (min && length < min) return `يجب ألا يقل طول ${label} عن ${min} حروف.`;
  return max && length > max ? `يجب ألا يتجاوز طول ${label} ${max} حرفاً.` : null;
};
export const oneOf = (...allowed: string[]): Check => (value, label) => (allowed.includes(text(value)) ? null : `قيمة ${label} غير مدعومة.`);
export const flag: Check = (value, label) => ([true, false, 0, 1, '0', '1'].includes(value as never) ? null : `قيمة ${label} غير صحيحة.`);
export const matches = (pattern: RegExp): Check => (value, label) => (pattern.test(text(value)) ? null : `صيغة ${label} غير صحيحة.`);
/** Entries under names or numbers, and not a file. */
const isList = (value: unknown): value is object => value !== null && typeof value === 'object' && (Array.isArray(value) || [Object.prototype, null].includes(Object.getPrototypeOf(value) as object | null));
export const list: Check = (value, label) => (isList(value) ? null : `تنسيق ${label} غير صحيح.`);
export const integer: Check = (value, label) => (/^-?\d{1,18}$/.test(text(value)) ? null : `${label} يجب أن يكون رقمًا صحيحًا.`);
export const between = (min: number, max: number): Check => (value, label) => {
  if (Number(text(value)) < min) return `يجب ألا تقل قيمة ${label} عن ${min}.`;
  return Number(text(value)) > max ? `يجب ألا تتجاوز قيمة ${label} ${max}.` : null;
};
export const maxItems = (max: number): Check => (value, label) => (Object.keys(value as object).length > max ? `يجب ألا يحتوي ${label} على أكثر من ${max} عناصر.` : null);
export const atLeast = (min: number): Check => (value, label) => (Object.keys(value as object).length < min ? `يجب أن يحتوي ${label} على ${min} عناصر على الأقل.` : null);
export const after = (start: unknown): Check => (value, label) => ((parseDay(value) ?? 0) > (parseDay(start) ?? 0) ? null : `يجب أن يكون ${label} بعد التاريخ المرجعي.`);
/** No value twice in the list the field belongs to. */
export const distinct = (all: unknown[]): Check => (value, label) => (all.filter((other) => text(other) === text(value)).length > 1 ? `قيم مكررة في ${label}.` : null);
/** An amount that fits the money columns. */
export const amount = (min = 0, max = 99_999_999.99): Check => (value, label) => (number(value) === null ? `${label} يجب أن يكون رقمًا.` : between(min, max)(value, label));
export const positive: Check = (value, label) => ((number(value) ?? 0) > 0 ? null : `يجب أن تكون قيمة ${label} أكبر من 0.`);
export const date: Check = (value, label) => (parseDay(value) ? null : `قيمة ${label} ليست تاريخًا صحيحًا.`);
/** 08:30, and 08:30:15 where the form takes seconds. */
export const clockTime = (seconds = false): Check => (value, label) => ((seconds ? /^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/ : /^([01]\d|2[0-3]):[0-5]\d$/).test(text(value)) ? null : `صيغة ${label} غير صحيحة.`);
/** Later in the day than another time of the form. One that was not sent limits nothing. */
export const laterThan = (start: unknown): Check => (value, label) => (!text(start) || text(value).padEnd(8, ':00') > text(start).padEnd(8, ':00') ? null : `يجب أن يكون ${label} بعد التاريخ المرجعي.`);
/** A checked time as its column keeps it. */
export const timeOfDay = (value: unknown) => (text(value) ? new Date(`1970-01-01T${text(value).padEnd(8, ':00')}Z`) : null);
export const dayBefore = (today: Date): Check => (value, label) => {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(text(value)) || !parseDay(value)) return `صيغة ${label} غير صحيحة.`;
  return parseDay(value)! < new Date(today.toISOString().slice(0, 10)) ? null : `يجب أن يكون ${label} قبل التاريخ المرجعي.`;
};

type Table = 'salaries' | 'site_services' | 'job_openings' | 'departments' | 'designations' | 'branches' | 'shifts' | 'payroll_schema' | 'work_sites' | 'cost_centers' | 'medical_insurance_plans' | 'roles' | 'permissions' | 'users' | 'clients' | 'crm_teams' | 'crm_options' | 'lead_pipelines' | 'price_quotes' | 'contracts' | 'warehouses' | 'suppliers' | 'projects' | 'bank_accounts' | 'inventory_items' | 'attendances' | 'leave_types' | 'award_types' | 'tags' | 'tasks' | 'roadmap_phases' | 'roadmap_tasks';
/** `where` limits the rows that may be chosen, usually to the caller's own company. */
export const exists = (table: Table, where: object, column: 'id' | 'slug' = 'id'): Check => async (value, label) => {
  const message = `القيمة المختارة في ${label} غير موجودة.`;
  if (column === 'id' && !/^\d{1,18}$/.test(text(value))) return message;
  const model = context().db[table] as unknown as { count(args: object): Promise<number> };
  return (await model.count({ where: { AND: [{ [column]: column === 'id' ? BigInt(text(value)) : text(value) }, where] } })) ? null : message;
};

/** The form as Laravel reads it: trimmed, with empty texts as null. */
export const formBody = () => clean(web().req.body ?? {}) as Record<string, unknown>;

const valueAt = (body: Record<string, unknown>, field: string) => field.split('.').reduce<unknown>((at, key) => (at !== null && typeof at === 'object' ? (at as Record<string, unknown>)[key] : undefined), body);

/** The same rules for each entry of a list, one field of the entries after the other, as Laravel orders them. '' stands for the entry itself. */
export function eachOf(body: Record<string, unknown>, field: string, rules: Record<string, (all: unknown[]) => Rule>): Record<string, Rule> {
  const given = valueAt(body, field);
  const entries = isList(given) ? Object.keys(given) : [];
  return Object.fromEntries(Object.entries(rules).flatMap(([name, build]) => {
    const paths = entries.map((key) => `${field}.${key}${name && `.${name}`}`);
    const made = build(paths.map((path) => valueAt(body, path)));
    return paths.map((path) => [path, made]);
  }));
}

/** Checks a body field by field, one message each. Returns the wrong ones, in the order of the rules. `needed` holds the form's own words for a missing field, `named` how fields are called: an entry of a list by its place in it. */
export async function wrongFields(body: Record<string, unknown>, rules: Record<string, Rule>, needed: Record<string, string> = {}, named: (field: string) => string = (field) => (/\.\d+(\.|$)/.test(field) ? entryLabel(field) : labelOf(field))): Promise<Record<string, string[]>> {
  const errors: Record<string, string[]> = {};
  for (const [field, { presence, checks }] of Object.entries(rules)) {
    const value = valueAt(body, field);
    const label = named(field);
    const empty = value === undefined || value === null || (Array.isArray(value) && !value.length);
    if (empty && (presence === 'required' || (presence === 'filled' && value !== undefined))) errors[field] = [needed[field] ?? needed[field.replace(/\.\d+/g, '.*')] ?? `${label} مطلوب.`];
    if (presence === 'present' && value === undefined) errors[field] = [`يرجى إرسال ${label}.`];
    if (field in errors || value === undefined || (value === null && presence === 'nullable')) continue;
    for (const check of checks) {
      const message = await check(value, label);
      if (message) { errors[field] = [message].flat(); break; }
    }
  }
  return errors;
}

/** Laravel has two wordings: `validateForm` uses the short one above, a plain `validate` this one. */
const PLAIN: [RegExp, string][] = [
  [/^يرجى إرفاق ملف صالح في (.*)\.$/, '$1 يجب أن يكون ملفاً.'],
  [/^القيمة المختارة في (.*) غير موجودة\.$/, 'القيمة المحددة في $1 غير موجودة.'], [/^قيم مكررة في (.*)\.$/, 'قيمة $1 مكررة.'], [/^قيمة (.*) غير مدعومة\.$/, 'القيمة المحددة في $1 غير مسموح بها.'],
  [/^(.*) يجب أن يكون رقمًا\.$/, 'يجب أن تكون قيمة $1 رقماً.'], [/^(.*) يجب أن يكون رقمًا صحيحًا\.$/, 'يجب أن تكون قيمة $1 رقماً صحيحاً.'], [/^قيمة (.*) ليست تاريخًا صحيحًا\.$/, 'قيمة $1 ليست تاريخاً صحيحاً.'],
];
const plainly = (message: string) => { const [from, to] = PLAIN.find(([pattern]) => pattern.test(message)) ?? []; return from ? message.replace(from, to!) : message; };

export const inPlainWords = (errors: Record<string, string[]>) => Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages.map(plainly)]));

type Rules = Record<string, Rule> | ((body: Record<string, unknown>) => Record<string, Rule> | Promise<Record<string, Rule>>);
/** Reads the form, or stops with the wrong fields. */
export async function validForm(rules: Rules, needed?: Record<string, string>, wording: (message: string) => string = String) {
  const body = formBody();
  const errors = await wrongFields(body, typeof rules === 'function' ? await rules(body) : rules, needed);
  if (Object.keys(errors).length) throw new ValidationError(Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages.map(wording)])));
  return body;
}
/** The same for a screen that calls Laravel's plain `validate`. */
export const plainForm = (rules: Rules, needed?: Record<string, string>) => validForm(rules, needed, plainly);
