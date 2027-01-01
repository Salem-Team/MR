import { Inject, Injectable, Logger } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import { context, currentUser, web } from '../../common/context';
import { dashboardStale } from '../../common/dashboard';
import { dayText, wallClockNow } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { Check, eachOf, every, integer, list, maxItems, parseDay, plainForm, required, Rule, text, wrongFields } from '../../common/fields';
import { ENV, Env } from '../../config/env';
import { NotificationsService } from '../../common/notifications.service';
import { clean } from '../../common/validation';
import { TenantPrisma } from '../../prisma/databases';
import { Denied, NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';

export type Tx = Prisma.TransactionClient;
export interface Person { id: bigint; name: string; employee_code: string | null; email?: string; phone?: string | null }

/** A person with what the two stages of approval need to know: their direct manager, if there still is one. */
export interface Owner extends Person { email: string; phone: string | null; profile_picture: string | null; manager_id: bigint | null; manager: Person | null }
/** A request that the direct manager answers first, then HR. It stays `pending` in between. */
export interface TwoStage { user_id: bigint; status: string; manager_approved_at: Date | null }
export const PENDING = 'pending';
export const WAITS_FOR_MANAGER = 'بانتظار موافقة المدير المباشر';
export const OWN_REQUEST = 'لا يمكنك اعتماد طلبك';
/** Without a manager, or once the manager is deleted, a request goes straight to HR. */
export const awaitsManager = (row: TwoStage, owner: Owner | null) => row.status === PENDING && !row.manager_approved_at && Boolean(owner?.manager);
export const managerMayAct = (row: TwoStage, owner: Owner | null, user = currentUser()) => awaitsManager(row, owner) && !user.isBarredFrom(row.user_id) && (owner!.manager_id === user.id || user.can('hr.requests.approve_as_manager'));
/** The HR permission itself is checked apart. */
export const hrMayAct = (row: TwoStage, owner: Owner | null) => row.status === PENDING && !awaitsManager(row, owner) && !currentUser().isBarredFrom(row.user_id);

/** How a list shows an employee, with what it takes to reach them. */
export const contactOf = ({ id, name, email, phone, employee_code }: Omit<Owner, 'profile_picture' | 'manager_id' | 'manager'>) => ({ id, name, email, phone, employee_code });

/** Stops the request and says why at the top of the form. */
export const refuse = (message: string): never => { throw new ValidationError({ error: [message] }); };
/** The reason given to `refuse`, or null for any other error. */
export const refusalIn = (error: unknown): string | null => (error instanceof ValidationError ? (error.getResponse() as { errors: Record<string, string[]> }).errors.error?.[0] ?? null : null);
/** What the address asks for, checked as a form is. */
export async function askedForm(rules: Record<string, Rule> | ((asked: Record<string, unknown>) => Record<string, Rule>)): Promise<Record<string, unknown>> {
  const query = clean(web().req.query) as Record<string, unknown>;
  const errors = await wrongFields(query, typeof rules === 'function' ? rules(query) : rules);
  if (Object.keys(errors).length) throw new ValidationError(errors);
  return query;
}
/** A whole number between two others. Laravel measures what is not a number by its letters. */
export const inRange = (min: number, max: number): Check => every(integer, (value, label) => {
  const size = /^-?\d+$/.test(text(value)) ? Number(text(value)) : text(value).length;
  return size >= min && size <= max ? null : `يجب أن تكون قيمة ${label} بين ${min} و ${max}.`;
});
/** Today or later. */
export const fromToday = (today: Date, message = (label: string) => `يجب أن يكون ${label} بعد أو يساوي today.`): Check => (value, label) => ((parseDay(value) ?? 0) >= today ? null : message(label));

/** Today or earlier. */
export const upToToday = (today: Date): Check => (value, label) => ((parseDay(value) ?? Infinity) <= today ? null : `يجب أن يكون ${label} قبل أو يساوي today.`);
/** Everyone but clients and partners is an employee to the HR lists. */
export const ROSTER = { role: { notIn: ['client', 'partner'] } };

/** What rejecting several requests at once says it did. */
export const REJECTED = { done: 'تم رفض' };

/** What every HR request screen needs: the clock, people's names, and approving several requests at once. */
@Injectable()
export class HrService {
  private readonly log = new Logger('Hr');

  constructor(private readonly prisma: TenantPrisma, private readonly web: WebService, private readonly notifications: NotificationsService, @Inject(ENV) private readonly env: Env) {}

  now = () => wallClockNow(this.env.timezone);
  today = () => new Date(dayText(this.now()));
  /** The caller's own company. For tables that Laravel fills without a company, use it on the person instead. */
  company = () => { const { tenantId } = currentUser(); return tenantId === null ? {} : { tenant_id: tenantId }; };

  transaction = <T>(work: (tx: Tx) => Promise<T>, timeout = 20_000) => context().db.$transaction(work, { timeout });

  /** The people behind these ids. Deleted ones, and how to reach them, only when asked for. */
  async people(ids: (bigint | null)[], deleted = false, contact = false): Promise<(id: bigint | null) => Person | null> {
    const rows = await context().db.users.findMany({ where: { id: { in: [...new Set(ids.filter((id) => id !== null))] }, ...this.company(), ...(deleted ? {} : { deleted_at: null }) }, select: { id: true, name: true, employee_code: true, ...(contact && { email: true, phone: true }) } });
    const found = new Map<bigint, Person>(rows.map((row) => [row.id, row]));
    return (id) => (id === null ? null : found.get(id) ?? null);
  }

  /** The same people with the names of their title and department. */
  async cards(ids: bigint[]) {
    const names = { select: { id: true, name: true } };
    const rows = await context().db.users.findMany({ where: { id: { in: [...new Set(ids)] }, ...this.company(), deleted_at: null }, select: { id: true, name: true, employee_code: true, department_id: true, designation_id: true } });
    const [units, titles] = await Promise.all([this.prisma.db.departments.findMany({ ...names, where: { id: { in: rows.flatMap((row) => row.department_id ?? []) } } }), this.prisma.db.designations.findMany({ ...names, where: { id: { in: rows.flatMap((row) => row.designation_id ?? []) } } })]);
    const found = new Map(rows.map(({ department_id: unit, designation_id: title, ...row }) => [row.id, { ...row, department: units.find((one) => one.id === unit) ?? null, designation: titles.find((one) => one.id === title) ?? null }]));
    return (id: bigint) => found.get(id) ?? null;
  }

  /** The same people with their managers. */
  async owners(ids: bigint[], deleted = false): Promise<(id: bigint) => Owner | null> {
    const rows = await context().db.users.findMany({ where: { id: { in: [...new Set(ids)] }, ...this.company(), ...(deleted ? {} : { deleted_at: null }) }, select: { id: true, name: true, employee_code: true, email: true, phone: true, profile_picture: true, manager_id: true } });
    const manager = await this.people(rows.map((row) => row.manager_id));
    const found = new Map(rows.map((row) => [row.id, { ...row, manager: manager(row.manager_id) }]));
    return (id) => found.get(id) ?? null;
  }
  owner = async (id: bigint) => (await this.owners([id]))(id);

  /** Whoever answers next hears about it: the direct manager on their turn, then everyone who may approve. */
  async tellNext(row: TwoStage, permission: string, title: string, message: (name: string) => string, path: string, literal = false) {
    const owner = await this.owner(row.user_id);
    const notice = { type: 'warning' as const, title, message: message(owner?.name ?? ''), path, label: 'عرض', literal };
    await (awaitsManager(row, owner) ? this.notifications.send([owner!.manager!.id], notice) : this.notifications.sendToHolders(permission, notice, row.user_id));
  }

  /** Does the work and shows its message. A refusal is shown as a notice, not on the form. */
  async told(work: () => Promise<string>) {
    let success: string;
    try { success = await work(); } catch (error) {
      const refusal = refusalIn(error);
      if (refusal === null) throw error;
      return this.web.back({ error: refusal });
    }
    return this.web.back({ success });
  }

  /** Roles that HR screens treat as managers of everyone. */
  managesPeople = () => { const user = currentUser(); return user.isAdmin || user.hasRole('manager', 'branch_manager', 'staff', 'hr_manager'); };

  /** Takes a row for this transaction, so that two answers to one request come one after the other. */
  hold = (tx: Tx, table: string, id: bigint) => tx.$queryRaw`select id from ${Prisma.raw(table)} where id = ${id} for update`;

  /** People to choose from in a filter. */
  choices = (...statuses: string[]): Promise<Person[]> => this.prisma.db.users.findMany({ where: { status: { in: statuses } }, select: { id: true, name: true, employee_code: true }, orderBy: { id: 'asc' } });

  /** Laravel keeps the dashboard's figures under a version: the next one makes it read them again. */
  async dashboardChanged() {
    const { cache } = web();
    await cache.put('dashboard_cache_version', ((await cache.get('dashboard_cache_version')) ?? 0) + 1, 86_400);
    dashboardStale();
  }

  /**
   * Answers each request on its own, and reports the ones that could not be with their reasons.
   * `group` names what several requests share: it is answered once, and its answer counts for all of them.
   */
  async answerEach<R extends { user_id: bigint | null }>(find: (id: bigint) => Promise<R | null>, answer: (row: R) => Promise<unknown>, { key = 'ids', group, done: label = 'تمت الموافقة على' }: { key?: string; group?: (row: R) => string | null; done?: string } = {}) {
    const body = await plainForm((sent) => ({ [key]: required(list, maxItems(200)), ...eachOf(sent, key, { '': () => required(integer) }) }));
    const ids = [...new Set(Object.values(body[key] as object).map((id) => BigInt(id as string)))];
    const answers = new Map<string, string | null>();
    const failures: string[] = [];
    for (const id of ids) {
      const row = id > 0n ? await find(id) : null;
      const shared = row && group ? group(row) : null;
      const error = shared !== null && answers.has(shared) ? answers.get(shared)! : row ? await this.reason(() => answer(row)) : 'الطلب غير موجود';
      if (shared !== null) answers.set(shared, error);
      if (error !== null) failures.push(`#${id} ${row?.user_id ? (await this.people([row.user_id]))(row.user_id)?.name ?? '' : ''}: ${error}`);
    }
    const done = ids.length - failures.length;
    return this.web.back({ [done ? 'success' : 'error']: `${label} ${done}${failures.length ? `، وتعذر ${failures.length} — ${failures.join('، ')}` : ''}` });
  }

  private async reason(answer: () => Promise<unknown>): Promise<string | null> {
    try { await answer(); return null; } catch (error) {
      if (error instanceof ValidationError) return Object.values((error.getResponse() as { errors: Record<string, string[]> }).errors)[0]![0]!;
      if (error instanceof Denied) return 'غير مصرح';
      if (error instanceof Refused) return error.message || 'غير مصرح';
      if (error instanceof NotFound) return 'الطلب غير موجود';
      this.log.error(error instanceof Error ? error.stack : String(error));
      return 'خطأ غير متوقع';
    }
  }
}
