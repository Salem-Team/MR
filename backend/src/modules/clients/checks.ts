import { context, currentUser } from '../../common/context';
import { amount, Check, every, matches, parseDay, exists, nullable, positive, required, Rule, sometimes, integer, list, text } from '../../common/fields';
import { float } from '../../common/numbers';
import { TenantPrisma } from '../../prisma/databases';
import { optionNames } from '../crm/people';

const same = (value: unknown, id: bigint | null | undefined) => id !== null && id !== undefined && text(value) === String(id);

/** An enabled follow-up status, or the one the client already has. */
export const activeStatus = (prisma: TenantPrisma, current: bigint | null = null): Check => async (value) =>
  (same(value, current) || (await prisma.db.lead_statuses.count({ where: { id: BigInt(text(value)), is_active: true } })) ? null : 'مرحلة المتابعة غير موجودة أو غير مفعلة');
export const subStatusOf = (statusId: bigint | null): Check => async (value) =>
  (statusId !== null && (await context().db.lead_sub_statuses.count({ where: { id: BigInt(text(value)), lead_status_id: statusId } })) ? null : 'الحالة الفرعية لا تتبع المرحلة المختارة');
/** An enabled option of a list, or the value the client already has. */
export const option = (prisma: TenantPrisma, type: string, current: string | null = null): Check => async (value) =>
  (value === current || (await optionNames(prisma, type)).includes(value as string) ? null : 'القيمة المختارة غير موجودة في القائمة أو غير مفعلة');

export const colleague: Check = (value, label) => (value === null ? null : exists('users', { tenant_id: currentUser().tenantId })(value, label));
/** Who is in charge of a client, and who helps. */
export const assigneeRules = (helpers: string[]): Record<string, Rule> => ({
  assigned_to: nullable(colleague), helper_ids: sometimes(list), ...Object.fromEntries(helpers.map((key) => [`helper_ids.${key}`, sometimes(integer, colleague)])),
});
export const keysOf = (value: unknown) => (value !== null && typeof value === 'object' ? Object.keys(value) : []);
export const idOf = (value: unknown) => (value === null || value === undefined || value === '' ? null : typeof value === 'bigint' ? value : BigInt(text(value)));
export const idsOf = (value: unknown) => (value === undefined || value === null ? null : Object.values(value).map((id) => BigInt(text(id))));

const minute = matches(/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/);
/** Checked the way a date picker sends it: a real day and a real time. */
export const realTime: Check = (value, label) => minute(value, label) ?? (parseDay(value) && /(0\d|1\d|2[0-3]):[0-5]\d$/.test(text(value)) ? null : `صيغة ${label} غير صحيحة.`);

/** An amount someone took from the client, to the piastre. */
export const PIASTRES = /^[-+]?\d*(\.\d{0,2})?$/;
export const paid = required(every(amount(-Infinity, Infinity), (value, label) => (!PIASTRES.test(text(value)) ? `يجب أن يحتوي ${label} على 0-2 خانات عشرية.` : null), positive, (value, label) => (float(value) > 99_999_999 ? amount(-Infinity, 99_999_999)(value, label) : null)));
