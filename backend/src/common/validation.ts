import { applyDecorators, Injectable, PipeTransform, Type } from '@nestjs/common';
import { plainToInstance } from 'class-transformer';
import { isEmail, registerDecorator, validate, ValidateIf, ValidationArguments } from 'class-validator';
import { context } from './context';
import { ValidationError } from './errors';
import labels from './labels.json';

/** From lang/ar/validation.php. A field without a label shows its key with spaces. */
const LABELS: Record<string, string> = labels;

/** Laravel reports these in this order, and stops at the first one that fails for a field. */
const ORDER = ['required', 'string', 'integer', 'boolean', 'email', 'min', 'max', 'unique', 'exists'] as const;
type RuleName = (typeof ORDER)[number];

/** items.0.qty has the label of items.*.qty. */
export const entryLabel = (field: string) => LABELS[field.replace(/\.\d+/g, '.*')] ?? field;
export const labelOf = (field: string) => LABELS[field] ?? field.replace(/(.)(?=[A-Z])/g, '$1_').toLowerCase().replaceAll('_', ' ');

function rule(name: RuleName, check: (value: unknown, args: ValidationArguments) => boolean | Promise<boolean>, message: string) {
  return (target: object, property: string | symbol) => registerDecorator({
    name, target: target.constructor, propertyName: String(property),
    validator: { validate: check, defaultMessage: (args) => message.replace(':attribute', labelOf(args?.property ?? '')) },
  });
}

const text = (value: unknown) => (typeof value === 'string' ? value : typeof value === 'number' ? String(value) : '');

/** Checked only when the field was sent. */
export const Sometimes = () => ValidateIf((_, value) => value !== undefined);
export const Nullable = () => ValidateIf((_, value) => value !== undefined && value !== null);
export const Required = () => rule('required', (v) => v !== undefined && v !== null && v !== '', ':attribute مطلوب.');
export const Text = (max?: number) => applyDecorators(
  rule('string', (v) => typeof v === 'string', ':attribute يجب أن يكون نصاً.'),
  ...(max ? [rule('max', (v) => [...text(v)].length <= max, `يجب ألا يتجاوز طول :attribute ${max} حرفاً.`)] : []),
);
export const Email = () => rule('email', (v) => isEmail(v, { require_tld: false }), 'صيغة :attribute غير صحيحة.');
export const Bool = () => rule('boolean', (v) => [true, false, 0, 1, '0', '1'].includes(v as never), 'قيمة :attribute غير صحيحة.');
export const Int = (min: number, max: number) => applyDecorators(
  rule('integer', (v) => /^-?\d+$/.test(text(v)), ':attribute يجب أن يكون رقمًا صحيحًا.'),
  rule('min', (v) => !(Number(text(v)) < min), `يجب ألا تقل قيمة :attribute عن ${min}.`),
  rule('max', (v) => !(Number(text(v)) > max), `يجب ألا تتجاوز قيمة :attribute ${max}.`),
);

type Table = 'branches' | 'users' | 'roles' | 'permissions';
const count = async (table: Table, where: Record<string, unknown>) => (context().db[table] as unknown as { count(a: object): Promise<number> }).count({ where });

/** Counts deleted rows and other tenants too: the database's unique index does. Skips the record in the URL. */
export const Unique = (table: Table) => rule('unique', async (value, args) => {
  const id = context().routeId;
  return (await count(table, { [args.property]: text(value), ...(id === undefined ? {} : { id: { not: id } }) })) === 0;
}, 'قيمة :attribute مستخدمة من قبل.');

/** The row must belong to the caller's own tenant. */
export const Exists = (table: Table) => rule('exists', async (value) => {
  if (!/^\d{1,18}$/.test(text(value))) return false;
  const tenant = context().user?.tenantId;
  return (await count(table, { id: BigInt(text(value)), ...(tenant == null ? {} : { tenant_id: tenant }) })) > 0;
}, 'القيمة المختارة في :attribute غير موجودة.');

/** A row id sent by the browser, or null when it cannot be one. */
export const rowId = (value: unknown) => ((typeof value === 'string' || typeof value === 'number') && /^\d{1,18}$/.test(String(value)) ? BigInt(value) : null);

/** For roles and permissions, which belong to the whole database. Errors are named like Laravel's: permissions.0 */
export async function missingIds(table: 'roles' | 'permissions', field: string, ids: unknown[], suffix = ''): Promise<Record<string, string[]>> {
  const valid = ids.map(rowId);
  const { db } = context();
  const where = { where: { id: { in: valid.filter((id) => id !== null) } }, select: { id: true } };
  const found = new Set((table === 'roles' ? await db.roles.findMany(where) : await db.permissions.findMany(where)).map((row) => row.id));
  return Object.fromEntries(valid.flatMap((id, i) => {
    const name = `${field}.${i}${suffix}`;
    if (suffix && (ids[i] ?? '') === '') return [[name, [`${name} مطلوب.`]]];
    return id !== null && found.has(id) ? [] : [[name, [`القيمة المختارة في ${name} غير موجودة.`]]];
  }));
}

/** Laravel trims every string and turns empty ones into null before validating. */
export function clean(value: unknown): unknown {
  if (typeof value === 'string') return value.trim() === '' ? null : value.trim();
  if (Array.isArray(value)) return value.map(clean);
  // A file sent with the form stays as it is.
  if (value !== null && typeof value === 'object' && [Object.prototype, null].includes(Object.getPrototypeOf(value) as null)) return Object.fromEntries(Object.entries(value).map(([k, v]) => [k, clean(v)]));
  return value;
}

/** Validates against the DTO, answers with Laravel's messages, and drops every field the DTO does not declare. */
@Injectable()
export class LaravelValidationPipe implements PipeTransform {
  async transform(value: unknown, { type, metatype }: { type: string; metatype?: Type<unknown> }) {
    if (!metatype || !['body', 'query'].includes(type)) return value;
    const dto = plainToInstance(metatype, clean(value ?? {})) as object;
    const failed = await validate(dto, { whitelist: true });
    if (failed.length) {
      throw new ValidationError(Object.fromEntries(failed.map((f) => {
        const first = ORDER.find((name) => f.constraints?.[name]);
        return [f.property, [first ? f.constraints![first]! : `${f.property} غير صحيح.`]];
      })));
    }
    return dto;
  }
}
