import { Controller, Get, Inject, Res } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText, iso8601 } from '../../common/dates';
import { round } from '../../common/numbers';
import { ENV, Env } from '../../config/env';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { all, at, ClientScope, Sql } from '../clients/client-scope';
import { DocumentRules, fileUrl } from '../clients/documents';
import { DEAL_STAGES } from './deals.controller';
import { LeadStatusesService } from './lead-statuses.service';
import { NAMED, optionNames } from './people';

const { sql, join } = Prisma;
const DAY = 86_400_000;
const OPEN = ['qualification', 'proposal', 'negotiation'];
const int = (value: unknown) => { const id = typeof value === 'string' ? /^\s*\d{1,18}/.exec(value)?.[0] : null; return id && BigInt(id) > 0n ? BigInt(id) : null; };
const pick = (value: unknown, allowed: string[]) => (typeof value === 'string' && allowed.includes(value) ? value : null);
type Count = { id: bigint | null; n: bigint };
const byId = (rows: Count[]) => new Map(rows.map((row) => [row.id, Number(row.n)]));

@Controller('crm/dashboard')
@Screen('signed-in')
@RequirePermission('crm.deals.view')
export class CrmDashboardController {
  constructor(
    private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly scope: ClientScope, private readonly statuses: LeadStatusesService, private readonly documents: DocumentRules, @Inject(ENV) private readonly env: Env,
  ) {}

  @Get()
  async index(@Res() _res: Response) {
    const { query } = web().req;
    const user = currentUser();
    const blind = user.isMoneyBlind;
    const sources = await optionNames(this.prisma, 'lead_source');
    const [branchId, statusId] = [int(query.branch_id), int(query.lead_status_id)];
    const grain = pick(query.grain, ['day', 'week']) ?? 'month';
    const [source, created] = [pick(query.source, sources), pick(query.created, ['today', 'week', 'month', 'last_month'])];

    const narrow = async (period: string | null) => all(
      await this.scope.base(), this.scope.listed(), ...(statusId ? [sql`clients.lead_status_id = ${statusId}`] : []), await this.scope.panel({ source: source ?? '', created: period ?? '' }),
    );
    const inBranch = (where: Sql) => (branchId ? all(where, sql`clients.branch_id = ${branchId}`) : where);
    // The chart has a time axis of its own, so the period does not narrow it.
    const [everyBranch, anyTime] = [await narrow(created), inBranch(await narrow(null))];
    const clients = inBranch(everyBranch);
    const { db } = context();
    const now = this.scope.now();
    const today = new Date(dayText(now));
    const month = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth(), 1));
    const theirs = sql`deals.deleted_at is null and ${this.scope.own('deals')} and deals.client_id in (select clients.id from clients where ${clients})`;

    const [byStage, [totals], closing, [counted], ordered, perStatus, bySource, top, done, late, clientsPerBranch, dealsPerBranch, branches] = await Promise.all([
      db.$queryRaw<{ stage: string; n: bigint; total: number }[]>`select stage, count(*) n, coalesce(sum(value), 0)::float8 total from deals where ${theirs} group by stage`,
      db.$queryRaw<{ month: number; overdue: bigint }[]>`
        select coalesce(sum(value) filter (where stage = 'won' and updated_at >= ${at(month)}), 0)::float8 "month", count(*) filter (where stage in (${join(OPEN)}) and expected_close_date < ${at(today)}::date) overdue from deals where ${theirs}`,
      db.$queryRaw<{ id: bigint; stage: string; title: string; value: number | null; currency: string; date: Date; client: string | null; owner: string | null }[]>`
        select id, stage, title, value::float8 "value", currency, expected_close_date "date", (select c.name from clients c where c.id = deals.client_id) client, (select u.name from users u where u.id = deals.owner_id and u.deleted_at is null and ${this.scope.own('u')}) "owner"
        from deals where ${theirs} and stage in (${join(OPEN)}) and expected_close_date between ${at(today)}::date and ${at(new Date(today.getTime() + 30 * DAY))}::date order by expected_close_date limit 8`,
      db.$queryRaw<{ total: bigint; fresh: bigint; free: bigint; due: bigint }[]>`
        select count(*) total, count(*) filter (where created_at >= ${at(month)}) fresh, count(*) filter (where assigned_to is null) free, count(*) filter (where ${this.scope.segment('overdue')}) due from clients where ${clients}`,
      this.statuses.ordered(),
      this.statuses.counts(clients),
      db.$queryRaw<{ name: string | null; n: bigint }[]>`select source "name", count(*) n from clients where ${clients} group by source order by n desc`,
      db.$queryRaw<Count[]>`select assigned_to id, count(*) n from clients where ${clients} and assigned_to is not null group by 1`,
      db.$queryRaw<Count[]>`select assigned_to id, count(*) n from clients where ${clients} and assigned_to is not null and lead_status_id in (select l.id from lead_statuses l where l.key = 'done' and ${this.scope.own('l')}) group by 1`,
      db.$queryRaw<Count[]>`select assigned_to id, count(*) n from clients where ${clients} and assigned_to is not null and ${this.scope.segment('overdue')} group by 1`,
      db.$queryRaw<Count[]>`select branch_id id, count(*) n from clients where ${everyBranch} group by 1`,
      db.$queryRaw<(Count & { won: number })[]>`
        select clients.branch_id id, count(*) n, coalesce(sum(case when deals.stage = 'won' then deals.value else 0 end), 0)::float8 won from deals join clients on clients.id = deals.client_id
        where deals.deleted_at is null and ${this.scope.own('deals')} and ${everyBranch} group by 1`,
      this.prisma.db.branches.findMany({ orderBy: { name: 'asc' }, select: { ...NAMED, is_active: true } }),
    ]);

    const money = (value: number) => (blind ? null : value);
    const stages = Object.entries(DEAL_STAGES).map(([key, label]) => { const row = byStage.find((r) => r.stage === key); return { key, label, count: Number(row?.n ?? 0), value: row?.total ?? 0 }; });
    const of = (key: string) => stages.find((stage) => stage.key === key)!;
    const open = stages.filter((stage) => OPEN.includes(stage.key));
    const [won, lost] = [of('won').count, of('lost').count];
    const total = Number(counted!.total);
    const byLeadStatus: object[] = ordered.filter((s) => s.is_active || perStatus.has(s.id)).map((s) => ({ id: s.id, key: s.key, name: s.label, color: s.color, cnt: perStatus.get(s.id) ?? 0 }));
    const without = total - ordered.reduce((n, s) => n + (perStatus.get(s.id) ?? 0), 0);
    if (without > 0) byLeadStatus.push({ id: null, key: null, name: 'بدون حالة', color: null, cnt: without });

    const sourceCounts = new Map<string, number>();
    for (const row of bySource) { const name = row.name || 'غير محدد'; sourceCounts.set(name, (sourceCounts.get(name) ?? 0) + Number(row.n)); }
    const leaders = top.sort((a, b) => Number(b.n - a.n)).slice(0, 8);
    const names = new Map((await this.prisma.db.users.findMany({ where: { id: { in: leaders.map((row) => row.id!) } }, select: NAMED })).map((u) => [u.id, u.name]));
    const [doneBy, lateBy, perBranch] = [byId(done), byId(late), byId(clientsPerBranch)];
    const wonAt = new Map(dealsPerBranch.map((row) => [row.id, row]));

    return this.web.page('Crm/Dashboard', {
      deals: {
        open_count: open.reduce((n, s) => n + s.count, 0), open_value: money(open.reduce((n, s) => n + s.value, 0)), won_value: money(of('won').value), won_month_value: money(totals!.month),
        win_rate: won + lost > 0 ? round((won / (won + lost)) * 100, 1) : null, overdue: Number(totals!.overdue),
      },
      clients: { total, new_month: Number(counted!.fresh), no_assignee: Number(counted!.free), follow_up_due: Number(counted!.due) },
      stages: stages.map((stage) => ({ ...stage, value: money(stage.value) })),
      byLeadStatus, bySource: [...sourceCounts].map(([name, cnt]) => ({ name, cnt })),
      team: leaders.map(({ id, n }) => ({ id, name: names.get(id!) ?? '—', clients: Number(n), done: doneBy.get(id) ?? 0, overdue: lateBy.get(id) ?? 0 })),
      branches: branches.filter((b) => !branchId || b.id === branchId).map((b) => ({ id: b.id, name: b.name, active: b.is_active, clients: perBranch.get(b.id) ?? 0, deals: Number(wonAt.get(b.id)?.n ?? 0), won_value: money(wonAt.get(b.id)?.won ?? 0) })).sort((a, b) => b.clients - a.clients),
      trend: await this.trend(anyTime, grain, now),
      closingSoon: closing.map(({ date, value, ...deal }) => ({ ...deal, value: money(value ?? 0), stage_label: DEAL_STAGES[deal.stage] ?? deal.stage, date: dayText(date) })),
      latestDocuments: await this.latestDocuments(clients),
      contracts: await this.contracts(clients, blind),
      filters: { branch_id: branchId, created, source, lead_status_id: statusId, grain },
      sourceOptions: sources, statusOptions: ordered.filter((s) => s.is_active).map((s) => ({ id: s.id, name: s.label })), branchOptions: branches.map(({ id, name }) => ({ id, name })),
    });
  }

  /** New clients and deals over 30 days, 12 weeks from Saturday, or 12 months. */
  private async trend(clients: Sql, grain: string, now: Date) {
    const today = new Date(dayText(now));
    const saturday = (day: Date) => new Date(day.getTime() - ((day.getUTCDay() + 1) % 7) * DAY);
    const start = (day: Date) => (grain === 'day' ? day : grain === 'week' ? saturday(day) : new Date(Date.UTC(day.getUTCFullYear(), day.getUTCMonth(), 1)));
    const back = (i: number) => (grain === 'month' ? new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth() - i, 1)) : start(new Date(today.getTime() - i * (grain === 'day' ? 1 : 7) * DAY)));
    const count = grain === 'day' ? 30 : 12;
    const labels = Array.from({ length: count }, (_, i) => dayText(back(count - 1 - i)));
    const since = new Date(labels[0]!);
    const { db } = context();
    type Row = { made: Date };
    const [made, dealt] = await Promise.all([
      db.$queryRaw<Row[]>`select created_at made from clients where ${clients} and clients.created_at >= ${at(since)}`,
      db.$queryRaw<Row[]>`select created_at made from deals where deleted_at is null and ${this.scope.own('deals')} and created_at >= ${at(since)} and client_id in (select clients.id from clients where ${clients})`,
    ]);
    const spread = (rows: Row[]) => labels.map((label) => rows.filter(({ made: time }) => dayText(start(new Date(dayText(time)))) === label).length);
    return { labels, clients: spread(made), deals: spread(dealt) };
  }

  /** The newest files of the clients shown. Needs the clients screen, not only the deals. */
  private async latestDocuments(clients: Sql) {
    if (!currentUser().canOpenClients) return [];
    const hidden = this.documents.hiddenTypes(false);
    const rows = await context().db.$queryRaw<{ id: bigint; name: string; file_type: string | null; file_path: string; client_id: bigint; client: string | null; uploader: string | null; created_at: Date | null }[]>`
      select d.id, d.name, d.file_type, d.file_path, d.client_id, (select c.name from clients c where c.id = d.client_id) client, (select u.name from users u where u.id = d.uploaded_by and u.deleted_at is null and ${this.scope.own('u')}) uploader, d.created_at
      from client_documents d where d.client_id in (select clients.id from clients where ${clients}) ${hidden.length ? sql`and (d.file_type is null or d.file_type not in (${join(hidden)}))` : Prisma.empty} order by d.created_at desc nulls first, d.id desc limit 10`;
    return rows.map(({ created_at: time, file_path: path, ...row }) => ({ ...row, url: fileUrl(path), date: time && dayText(time) }));
  }

  /** 3D offers, BOQ and Cost Plus contracts. null for anyone who may not see contracts. */
  private async contracts(clients: Sql, blind: boolean) {
    const user = currentUser();
    if (user.role === 'client' || !user.can('work.contracts.view')) return null;
    type Row = { id: bigint; number: string | null; client: string | null; value: number | null; status: string; time: Date | null };
    const { db } = context();
    const read = async (kind: string, table: string, where: Sql) => {
      const [from, amount, number, name] = [table, ...(kind === '3d' ? ['total', 'quote_number', 't.client_name'] : ['value', 'contract_number', 'null'])].map((text) => Prisma.raw(text)) as [Sql, Sql, Sql, Sql];
      const which = sql`t.deleted_at is null and ${this.scope.own('t')} and ${where} and t.client_id in (select clients.id from clients where ${clients})`;
      const [[sum], rows] = await Promise.all([
        db.$queryRaw<{ n: bigint; total: number }[]>`select count(*) n, coalesce(sum(t.${amount}), 0)::float8 total from ${from} t where ${which}`,
        db.$queryRaw<Row[]>`select t.id, t.${number} "number", coalesce((select c.name from clients c where c.id = t.client_id), ${name}) client, t.${amount}::float8 "value", t.status, t.created_at "time" from ${from} t where ${which} order by t.created_at desc nulls first, t.id desc limit 8`,
      ]);
      return {
        kind: { key: kind, count: Number(sum!.n), value: blind ? null : sum!.total },
        rows: rows.map(({ time, number: code, value, id, client, status }) => ({ id, kind, number: kind === '3d' ? code : code || `#${id}`, client, value: blind ? null : value ?? 0, status, date: time && dayText(time), at: time ? Date.parse(iso8601(this.env.timezone, time)) / 1000 : 0 })),
      };
    };
    const sets = await Promise.all([
      ...(user.can('finance.price_quotes.view') ? [read('3d', 'price_quotes', sql`t.offer is not null`)] : []),
      read('boq', 'contracts', sql`t.execution_type is distinct from 'cost_plus'`), read('cost_plus', 'contracts', sql`t.execution_type = 'cost_plus'`),
    ]);
    return { kinds: sets.map((set) => set.kind), latest: sets.flatMap((set) => set.rows).sort((a, b) => b.at - a.at).slice(0, 8) };
  }
}
