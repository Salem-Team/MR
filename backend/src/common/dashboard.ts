import { Prisma } from '@prisma/client';
import type { Work } from '../modules/clients/records.service';
import { Broadcasts } from './broadcasts';
import { currentUser, web } from './context';
import { dayText } from './dates';
import { float } from './numbers';

// The figures and news of the dashboard, which Laravel still draws. It keeps them counted, so every change here has to count too.
const { raw } = Prisma;

/** A line in the dashboard's news. Snapshots taken before it are dropped; Laravel makes new ones when the page is opened. */
export async function announce({ tx }: Work, tenantId: bigint | null, type: string, id: bigint, clientId: bigint | null, payload: Prisma.InputJsonObject, at: Date) {
  if (!tenantId) return;
  await tx.dashboard_event_feed.create({ data: { tenant_id: tenantId, type, entity_id: id, client_id: clientId, payload, created_at: at } });
  await tx.dashboard_snapshots.deleteMany({ where: { tenant_id: tenantId } });
}
/** Dashboards that are open read their figures again. Nobody waits for it. */
export const dashboardStale = () => void Broadcasts.live?.send(`dashboard.tenant.${currentUser().tenantId ?? 0}`, 'dashboard.stale', { version: Date.now() });
/** Laravel keeps figures and news under a version: the next one makes it read them again. */
export function dashboardChanged(work: Work, newsOf: bigint | null, figures = true) {
  const next = async (key: string, seconds: number) => { const { cache } = web(); await cache.put(key, ((await cache.get(key)) ?? 0) + 1, seconds); };
  work.after.push(async () => {
    if (figures) { await next('dashboard_cache_version', 86_400); dashboardStale(); }
    if (newsOf) await next(`dashboard_feed_ver:${newsOf}`, 315_360_000);
  });
}

const STATUSES = { projects: ['planning', 'in_progress', 'on_hold', 'completed', 'cancelled'], tasks: ['todo', 'in_progress', 'review', 'completed', 'cancelled'], contracts: ['draft', 'active', 'completed', 'cancelled', 'expired'] };
const row = ({ tx }: Work, tenantId: bigint, now: Date) => tx.tenant_work_counters.createMany({ data: { tenant_id: tenantId, created_at: now, updated_at: now }, skipDuplicates: true });
/** Moves one project, task or contract from a status to another in the company's counters; null is not there. A counter never goes below zero. */
export async function countStatus(work: Work, tenantId: bigint | null, table: keyof typeof STATUSES, from: string | null, to: string | null, now: Date) {
  if (!tenantId || from === to) return;
  const column = (status: string) => `${table}_${STATUSES[table].includes(status) ? status : STATUSES[table][0]}`;
  const steps = [...(from === null ? [] : [[column(from), -1] as const]), ...(to === null ? [] : [[column(to), 1] as const]), ...(from === null ? [[`${table}_total`, 1] as const] : to === null ? [[`${table}_total`, -1] as const] : [])];
  await row(work, tenantId, now);
  await work.tx.$executeRaw`update tenant_work_counters set ${Prisma.join(steps.map(([name, by]) => raw(`${name} = greatest(0, ${name} + ${by})`)))}, updated_at = ${now.toISOString().slice(0, 19)}::timestamp where tenant_id = ${tenantId}`;
}
type Counted = { status: string; value: Prisma.Decimal | null } | null;
/** The same for a contract, with what the running ones are worth together. */
export async function countContract(work: Work, tenantId: bigint | null, from: Counted, to: Counted, now: Date) {
  if (!tenantId) return;
  await countStatus(work, tenantId, 'contracts', from?.status ?? null, to?.status ?? null, now);
  const worth = (contract: Counted) => (contract?.status === 'active' ? float(contract.value) : 0);
  const by = worth(to) - worth(from);
  if (Math.abs(by) < 0.00001) return;
  await row(work, tenantId, now);
  await work.tx.$executeRaw`update tenant_work_counters set contracts_active_value_sum = greatest(0, contracts_active_value_sum + ${by}::numeric) where tenant_id = ${tenantId}`;
}
/** Tasks finished on a day. */
export async function countFinished({ tx }: Work, tenantId: bigint | null, day: Date, by: 1 | -1, now: Date) {
  if (!tenantId) return;
  const where = { tenant_id: tenantId, stat_date: new Date(dayText(day)) };
  await tx.dashboard_daily_metrics.upsert({ where: { tenant_id_stat_date: where }, create: { ...where, tasks_completed_count: by, created_at: now, updated_at: now }, update: { tasks_completed_count: { increment: by }, updated_at: now } });
}
