import { Inject, Injectable, Logger } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import { context, currentUser, web } from '../../common/context';
import { dayText, wallClockNow } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { eachOf, integer, list, maxItems, plainForm, required } from '../../common/fields';
import { ENV, Env } from '../../config/env';
import { TenantPrisma } from '../../prisma/databases';
import { Denied, NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';

export type Tx = Prisma.TransactionClient;
export interface Person { id: bigint; name: string; employee_code: string | null }

/** Stops the request and says why at the top of the form. */
export const refuse = (message: string): never => { throw new ValidationError({ error: [message] }); };

/** What every HR request screen needs: the clock, people's names, and approving several requests at once. */
@Injectable()
export class HrService {
  private readonly log = new Logger('Hr');

  constructor(private readonly prisma: TenantPrisma, private readonly web: WebService, @Inject(ENV) private readonly env: Env) {}

  now = () => wallClockNow(this.env.timezone);
  today = () => new Date(dayText(this.now()));
  /** The caller's own company. For tables that Laravel fills without a company, use it on the person instead. */
  company = () => { const { tenantId } = currentUser(); return tenantId === null ? {} : { tenant_id: tenantId }; };

  transaction = <T>(work: (tx: Tx) => Promise<T>) => context().db.$transaction(work, { timeout: 20_000 });

  /** The people behind these ids. Deleted ones only when asked for. */
  async people(ids: (bigint | null)[], deleted = false): Promise<(id: bigint | null) => Person | null> {
    const rows = await context().db.users.findMany({ where: { id: { in: [...new Set(ids.filter((id) => id !== null))] }, ...this.company(), ...(deleted ? {} : { deleted_at: null }) }, select: { id: true, name: true, employee_code: true } });
    const found = new Map(rows.map((row) => [row.id, row]));
    return (id) => (id === null ? null : found.get(id) ?? null);
  }

  /** People to choose from in a filter. */
  choices = (...statuses: string[]): Promise<Person[]> => this.prisma.db.users.findMany({ where: { status: { in: statuses } }, select: { id: true, name: true, employee_code: true }, orderBy: { id: 'asc' } });

  /** Laravel keeps the dashboard's figures under a version: the next one makes it read them again. */
  async dashboardChanged() {
    const { cache } = web();
    await cache.put('dashboard_cache_version', ((await cache.get('dashboard_cache_version')) ?? 0) + 1, 86_400);
  }

  /**
   * Approves each request on its own, and reports the ones that could not be with their reasons.
   * `group` names what several requests share: it is approved once, and its answer counts for all of them.
   */
  async approveEach<R extends { user_id: bigint | null }>(find: (id: bigint) => Promise<R | null>, approve: (row: R) => Promise<unknown>, { key = 'ids', group }: { key?: string; group?: (row: R) => string | null } = {}) {
    const body = await plainForm((sent) => ({ [key]: required(list, maxItems(200)), ...eachOf(sent, key, { '': () => required(integer) }) }));
    const ids = [...new Set(Object.values(body[key] as object).map((id) => BigInt(id as string)))];
    const answers = new Map<string, string | null>();
    const failures: string[] = [];
    for (const id of ids) {
      const row = id > 0n ? await find(id) : null;
      const shared = row && group ? group(row) : null;
      const error = shared !== null && answers.has(shared) ? answers.get(shared)! : row ? await this.reason(() => approve(row)) : 'الطلب غير موجود';
      if (shared !== null) answers.set(shared, error);
      if (error !== null) failures.push(`#${id} ${row?.user_id ? (await this.people([row.user_id]))(row.user_id)?.name ?? '' : ''}: ${error}`);
    }
    const done = ids.length - failures.length;
    return this.web.back({ [done ? 'success' : 'error']: `تمت الموافقة على ${done}${failures.length ? `، وتعذر ${failures.length} — ${failures.join('، ')}` : ''}` });
  }

  private async reason(approve: () => Promise<unknown>): Promise<string | null> {
    try { await approve(); return null; } catch (error) {
      if (error instanceof ValidationError) return Object.values((error.getResponse() as { errors: Record<string, string[]> }).errors)[0]![0]!;
      if (error instanceof Denied) return 'غير مصرح';
      if (error instanceof Refused) return error.message || 'غير مصرح';
      if (error instanceof NotFound) return 'الطلب غير موجود';
      this.log.error(error instanceof Error ? error.stack : String(error));
      return 'خطأ غير متوقع';
    }
  }
}
