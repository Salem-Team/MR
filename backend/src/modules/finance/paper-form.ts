import { Prisma } from '@prisma/client';
import { isEmail } from 'class-validator';
import { currentUser, web } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { amount, Check, every, inPlainWords, integer, nullable, parseDay, positive, Rule, required, say, string, text, wrongFields } from '../../common/fields';
import { clean, labelOf } from '../../common/validation';
import { Denied } from '../../web/web-errors';
import { idOf } from '../clients/checks';
import type { FinanceScope } from './finance-scope';

/** What the money columns hold. */
export const LARGEST = 9_999_999_999_999;
export const CURRENCIES = ['EGP', 'SAR', 'USD', 'EUR', 'GBP'];
export const EXCHANGE_RATE = 'اكتب سعر الصرف: كم جنيهاً للوحدة الواحدة من العملة';
export const PAY_METHODS = ['cash', 'bank_transfer', 'instapay', 'credit_card', 'cheque', 'online'];
export const METHOD_LABELS: Record<string, string> = { cash: 'نقدي', bank_transfer: 'تحويل بنكي', instapay: 'إنستاباي', credit_card: 'بطاقة ائتمانية', cheque: 'شيك', online: 'دفع إلكتروني', custody: 'على العهدة', other: 'أخرى' };
export const UNKNOWN = 'غير محدد';
const NOT_FOREIGN = 'EGP';

export const email: Check = (value, label) => (isEmail(value, { require_tld: false }) ? null : `يرجى إدخال بريد إلكتروني صحيح في ${label}.`);
export const upTo = (max: number) => nullable(every(string(max)));
/** Not before another day of the form. One that was not sent limits nothing, and of two that are no days neither is before the other. */
export const notBefore = (start: unknown, message: string): Check => (value) => {
  const [day, first] = [parseDay(value)?.getTime() ?? 0, parseDay(start)?.getTime() ?? null];
  return (first === null ? !text(start) || !day : day >= first) ? null : message;
};
/** The same in Laravel's own words. */
export const fromOn = (body: Record<string, unknown>, field: string, start: string) => notBefore(body[start], `يجب أن يكون ${labelOf(field)} بعد أو يساوي ${labelOf(start)}.`);
/** How many monthly instalments. */
export const instalments = every(integer, (value, label) => (!/^-?\d{1,18}$/.test(text(value)) || (Number(text(value)) >= 1 && Number(text(value)) <= 120) ? null : `يجب أن تكون قيمة ${label} بين 1 و 120.`));
/** Checks what the address filters by. A wrong filter sends the visitor back. */
export async function askedFilters(rules: Record<string, Rule>) {
  const errors = await wrongFields(clean(web().req.query) as Record<string, unknown>, rules);
  if (Object.keys(errors).length) throw new ValidationError(inPlainWords(errors));
}
const numeric = amount(-Infinity, Infinity);
export const paid = required(every(say('المبلغ يجب أن يكون رقماً', numeric), say('المبلغ يجب أن يكون أكبر من صفر', positive), (value, label) => (numeric(value, label) ? null : amount(-Infinity, LARGEST)(value, label))));
/** Pounds need no rate, and one that is sent with them is left out. */
export const exchangeRate = (body: Record<string, unknown>): Record<string, Rule> => (text(body.currency) === NOT_FOREIGN ? {} : { exchange_rate: required(every(numeric, positive, amount(-Infinity, 99_999))) });
export const idIn = (scope: FinanceScope, table: string, where?: Prisma.Sql) => nullable(scope.chosen(table, where));
/** Laravel looks for the row only when the number is one. */
export const wholeId = (check: Check): Check => async (value, label) => (await integer(value, label)) ?? check(value, label);

type Kind = 'id' | 'text' | 'day' | 'number' | 'flag';
const READ: Record<Kind, (value: unknown) => unknown> = {
  id: idOf, text: (value) => (value === null ? null : text(value)), day: (value) => (value === null ? null : parseDay(value)), number: (value) => new Prisma.Decimal(text(value) || 0), flag: (value) => [true, 1, '1'].includes(value as never),
};
/** The checked fields as the table keeps them. A field that was not sent is left out. */
export function readForm<T extends object>(body: Record<string, unknown>, kinds: Record<string, Kind>): Partial<Record<keyof T, unknown>> {
  const { currency } = body;
  return Object.fromEntries(Object.entries(kinds).filter(([key]) => body[key] !== undefined && !(key === 'exchange_rate' && currency === NOT_FOREIGN)).map(([key, kind]) => [key, READ[kind](body[key])])) as Partial<Record<keyof T, unknown>>;
}
/** Laravel looks at this right after the form, so a wrong form is told first. */
export function mustBeAllowed(permission: string) { if (!currentUser().can(permission)) throw new Denied(); }
export const dayMonthYear = (day: Date | null) => day && day.toISOString().slice(0, 10).split('-').reverse().join('/');
