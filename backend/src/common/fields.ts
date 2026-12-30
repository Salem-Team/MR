import { context } from './context';
import { labelOf } from './validation';

/** Returns what is wrong with a value, or null. The message is Laravel's, with the field's label in it. */
type Check = (value: unknown, label: string) => string | null | Promise<string | null>;
type Presence = 'required' | 'filled' | 'nullable' | 'sometimes';
export interface Rule { presence: Presence; checks: Check[] }

/** required: must be sent. filled: may be left out, but not empty. nullable: may be empty. sometimes: checked whenever it is sent. */
const rule = (presence: Presence) => (...checks: Check[]): Rule => ({ presence, checks });
export const required = rule('required');
export const filled = rule('filled');
export const nullable = rule('nullable');
export const sometimes = rule('sometimes');

const text = (value: unknown) => (typeof value === 'string' || typeof value === 'number' ? String(value) : '');
const number = (value: unknown) => (/^[+-]?(\d+(\.\d*)?|\.\d+)$/.test(text(value)) ? Number(text(value)) : null);

/** A day as the date pickers send it, with or without a time after it. */
export function parseDay(value: unknown): Date | null {
  const [, year, month, day] = /^(\d{4})[-/](\d{1,2})[-/](\d{1,2})(?:[ T]\d{1,2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?)?$/.exec(text(value)) ?? [];
  if (!year) return null;
  const date = new Date(Date.UTC(Number(year), Number(month) - 1, Number(day)));
  return date.getUTCMonth() === Number(month) - 1 && date.getUTCDate() === Number(day) ? date : null;
}

export const string = (max?: number, min?: number): Check => (value, label) => {
  if (typeof value !== 'string') return `${label} يجب أن يكون نصاً.`;
  const { length } = [...value];
  if (min && length < min) return `يجب ألا يقل طول ${label} عن ${min} حروف.`;
  return max && length > max ? `يجب ألا يتجاوز طول ${label} ${max} حرفاً.` : null;
};
export const oneOf = (...allowed: string[]): Check => (value, label) => (allowed.includes(text(value)) ? null : `قيمة ${label} غير مدعومة.`);
export const flag: Check = (value, label) => ([true, false, 0, 1, '0', '1'].includes(value as never) ? null : `قيمة ${label} غير صحيحة.`);
export const list: Check = (value, label) => (value !== null && typeof value === 'object' ? null : `تنسيق ${label} غير صحيح.`);
export const integer: Check = (value, label) => (/^-?\d{1,18}$/.test(text(value)) ? null : `${label} يجب أن يكون رقمًا صحيحًا.`);
export const between = (min: number, max: number): Check => (value, label) => {
  if (Number(text(value)) < min) return `يجب ألا تقل قيمة ${label} عن ${min}.`;
  return Number(text(value)) > max ? `يجب ألا تتجاوز قيمة ${label} ${max}.` : null;
};
/** An amount that fits the money columns. */
export const amount = (min = 0, max = 99_999_999.99): Check => (value, label) => (number(value) === null ? `${label} يجب أن يكون رقمًا.` : between(min, max)(value, label));
export const positive: Check = (value, label) => ((number(value) ?? 0) > 0 ? null : `يجب أن تكون قيمة ${label} أكبر من 0.`);
export const date: Check = (value, label) => (parseDay(value) ? null : `قيمة ${label} ليست تاريخًا صحيحًا.`);
export const dayBefore = (today: Date): Check => (value, label) => {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(text(value)) || !parseDay(value)) return `صيغة ${label} غير صحيحة.`;
  return parseDay(value)! < new Date(today.toISOString().slice(0, 10)) ? null : `يجب أن يكون ${label} قبل التاريخ المرجعي.`;
};

type Table = 'departments' | 'designations' | 'branches' | 'shifts' | 'payroll_schema' | 'work_sites' | 'cost_centers' | 'medical_insurance_plans' | 'roles' | 'permissions';
/** `where` limits the rows that may be chosen, usually to the caller's own company. */
export const exists = (table: Table, where: object, column: 'id' | 'slug' = 'id'): Check => async (value, label) => {
  const message = `القيمة المختارة في ${label} غير موجودة.`;
  if (column === 'id' && !/^\d{1,18}$/.test(text(value))) return message;
  const model = context().db[table] as unknown as { count(args: object): Promise<number> };
  return (await model.count({ where: { AND: [{ [column]: column === 'id' ? BigInt(text(value)) : text(value) }, where] } })) ? null : message;
};

/** Checks a body field by field, one message each. Returns the wrong ones, in the order of the rules. */
export async function wrongFields(body: Record<string, unknown>, rules: Record<string, Rule>): Promise<Record<string, string[]>> {
  const errors: Record<string, string[]> = {};
  for (const [field, { presence, checks }] of Object.entries(rules)) {
    const value = body[field];
    const label = labelOf(field);
    const empty = value === undefined || value === null || (Array.isArray(value) && !value.length);
    if (empty && (presence === 'required' || (presence === 'filled' && value !== undefined))) errors[field] = [`${label} مطلوب.`];
    if (field in errors || value === undefined || (value === null && presence === 'nullable')) continue;
    for (const check of checks) {
      const message = await check(value, label);
      if (message) { errors[field] = [message]; break; }
    }
  }
  return errors;
}
