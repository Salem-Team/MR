import { Injectable } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import { context, currentUser } from '../../common/context';
import { TenantPrisma } from '../../prisma/databases';
import { all, ClientScope } from '../clients/client-scope';

/** The follow-up statuses of clients, grouped in pipelines. */
@Injectable()
export class LeadStatusesService {
  constructor(private readonly prisma: TenantPrisma, private readonly scope: ClientScope) {}

  /** The default pipeline first. A status of another pipeline is labelled with that pipeline's name. */
  async ordered() {
    const { db } = this.prisma;
    const [statuses, pipelines] = await Promise.all([db.lead_statuses.findMany({ orderBy: [{ sort_order: 'asc' }, { id: 'asc' }] }), db.lead_pipelines.findMany()]);
    const rows = statuses.map((status) => {
      const pipeline = pipelines.find((p) => p.id === status.pipeline_id) ?? null;
      const other = pipeline && !pipeline.is_default ? pipeline : null;
      return { ...status, pipeline, label: other ? `${status.name} (${other.name})` : status.name, group: other ? Number(other.id) : 0 };
    });
    return rows.sort((a, b) => a.group - b.group).map(({ group: _, ...status }) => status);
  }

  /** With the number of clients the user sees in each, and their sub-statuses. */
  async withClients() {
    const [statuses, subs, counts] = await Promise.all([
      this.ordered(), this.prisma.db.lead_sub_statuses.findMany({ orderBy: { id: 'asc' }, select: { id: true, lead_status_id: true, name: true } }),
      this.counts(await this.scope.base()),
    ]);
    return statuses.map((status) => ({ ...status, clients_count: counts.get(status.id) ?? 0, sub_statuses: subs.filter((sub) => sub.lead_status_id === status.id) }));
  }

  /** The ones in use, for the pickers. */
  async active() {
    const [statuses, subs] = await Promise.all([this.ordered(), this.prisma.db.lead_sub_statuses.findMany({ orderBy: { id: 'asc' }, select: { id: true, lead_status_id: true, name: true } })]);
    return statuses.filter((status) => status.is_active).map((status) => ({ ...status, sub_statuses: subs.filter((sub) => sub.lead_status_id === status.id) }));
  }

  /** Clients per status; the key is null for clients without one. */
  async counts(where: Prisma.Sql) {
    const rows = await context().db.$queryRaw<{ id: bigint | null; n: bigint }[]>`select lead_status_id id, count(*) n from clients where ${all(where)} group by 1 order by 1 nulls first`;
    return new Map(rows.map((row) => [row.id, Number(row.n)]));
  }

  /** Made on demand for a company added after pipelines were. */
  async defaultPipeline() {
    const { db } = context();
    const where = { tenant_id: currentUser().tenantId, is_default: true };
    const now = this.scope.now();
    return (await db.lead_pipelines.findFirst({ where })) ?? db.lead_pipelines.create({ data: { ...where, name: 'مبيعات', created_at: now, updated_at: now } });
  }
}
