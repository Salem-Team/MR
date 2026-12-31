import { Injectable } from '@nestjs/common';
import { Prisma, projects } from '@prisma/client';
import { context, currentUser } from '../../common/context';
import { dayText } from '../../common/dates';
import { float, round, sum } from '../../common/numbers';
import { all, any, ClientScope, Sql } from '../clients/client-scope';
import { LeadStatusesService } from '../crm/lead-statuses.service';
import { Day, daysBetween, addDays, monthEnd, monthStart } from '../finance/days';
import { FinanceScope } from '../finance/finance-scope';
import { egp } from '../finance/money-reports';
import { METHOD_LABELS, UNKNOWN } from '../finance/paper-form';
import { FREE, lowStockLimit, StockService } from '../inventory/stock.service';

const { sql, join } = Prisma;
const ROWS = 6;
const OPEN = sql`i.status in ('sent', 'partially_paid', 'overdue')`;
const PROJECT_STATUSES: Record<string, string> = { planning: 'قيد التخطيط', in_progress: 'قيد التنفيذ', on_hold: 'متوقف', completed: 'مكتمل', cancelled: 'ملغي' };
const TASK_STATUSES: Record<string, string> = { todo: 'قيد الانتظار', in_progress: 'قيد التنفيذ', review: 'قيد المراجعة', completed: 'مكتمل', cancelled: 'ملغي' };
const CLOSED = ['completed', 'cancelled'];
type Money = Prisma.Decimal | null;
type Json = Record<string, unknown> | null;
const read = <T>(query: Sql) => context().db.$queryRaw<T[]>(query);
const count = async (from: Sql) => Number((await read<{ n: bigint }>(sql`select count(*) as n ${from}`))[0]!.n);
const day = (value: Date | null) => value && dayText(value);
/** The first of its rows for each id, the rows being in order. */
const firstOf = <T, K>(rows: T[], id: (row: T) => K) => { const found = new Map<K, T>(); for (const row of rows) if (!found.has(id(row))) found.set(id(row), row); return found; };

/** The cards, charts and lists of the first page: App\Services\Dashboard\DashboardBoardsService. With a day, they are as they stood at its end. */
@Injectable()
export class Boards {
  constructor(private readonly scope: ClientScope, private readonly statuses: LeadStatusesService, private readonly finances: FinanceScope, private readonly stocks: StockService) {}

  private live = (alias: string) => all(this.scope.own(alias), sql`${Prisma.raw(alias)}.deleted_at is null`);
  /** On the team of project `p`, its manager, or who added it. Admins are on every one. */
  private mine() {
    const { id, isAdmin } = currentUser();
    return isAdmin ? sql`true` : all(any(sql`p.project_manager_id = ${id}`, sql`p.created_by = ${id}`, sql`exists (select 1 from project_user pu join users u on u.id = pu.user_id and u.deleted_at is null where pu.project_id = p.id and pu.user_id = ${id})`));
  }
  /** Tasks `t` given to the user or of those projects. */
  tasksOf = (own = currentUser().isAdmin) => sql`from tasks t where ${this.live('t')} and ${own ? sql`true` : all(any(sql`t.assigned_to = ${currentUser().id}`, sql`exists (select 1 from projects p where p.id = t.project_id and ${this.live('p')} and ${this.mine()})`))}`;
  private projectsOf = () => sql`from projects p left join clients c on c.id = p.client_id and ${this.live('c')} left join users m on m.id = p.project_manager_id and m.deleted_at is null where ${this.live('p')} and ${this.mine()}`;
  private endOf = (date: Day) => sql`${addDays(date, 1)}::date`;

  async build(date: Day | null) {
    const user = currentUser();
    const can = (slug: string) => user.can(slug);
    return {
      clients: can('clients.view') ? await this.clients(date) : null, projects: can('work.projects.view') ? await (date ? this.projectsAt(date) : this.projects()) : null,
      tasks: can('work.tasks.view') ? await this.tasks(date) : null, finance: this.seesFinance() ? await this.finance(date) : null, stock: can('warehouses.main.view') ? await (date ? this.stockAt(date) : this.stock()) : null,
      ...(date && { contracts: await this.contracts(date) }),
    };
  }
  seesFinance = () => !currentUser().isMoneyBlind && (currentUser().can('finance.invoices.view') || currentUser().can('finance.dashboard.view'));
  seesContracts = () => !currentUser().isMoneyBlind && currentUser().can('work.contracts.view');

  private async clients(date: Day | null) {
    const from = sql`from clients where ${await this.scope.base()} and ${this.scope.listed()} and ${date ? sql`clients.created_at < ${this.endOf(date)}` : sql`true`}`;
    const rows = await read<{ id: bigint; stage: bigint | null; follow_up_at: Date | null }>(sql`select clients.id, clients.lead_status_id as stage, clients.follow_up_at ${from}`);
    if (date) await this.stagesAt(rows, date);
    const stages = await this.statuses.ordered();
    const held = Map.groupBy(rows, (row) => row.stage);
    const pipeline: { name: string; color: string | null; count: number }[] = stages.filter((stage) => stage.is_active || held.has(stage.id)).map((stage) => ({ name: stage.label, color: stage.color, count: held.get(stage.id)?.length ?? 0 }));
    const none = rows.length - sum(pipeline.map((stage) => stage.count));
    if (none > 0) pipeline.push({ name: 'بدون حالة', color: null, count: none });
    return {
      total: rows.length, new_month: await count(sql`${from} and clients.created_at >= ${monthStart(date ?? this.today())}::date`),
      late_follow_ups: date ? await this.lateAt(rows, stages.filter((stage) => ['done', 'lost'].includes(stage.key ?? '')).map((stage) => stage.id), date) : await count(sql`${from} and ${this.scope.segment('overdue')}`), pipeline,
    };
  }
  /** The stage at the end of a day is what the first change after it replaced. */
  private async stagesAt(rows: { id: bigint; stage: bigint | null }[], date: Day) {
    const next = firstOf(await read<{ model_id: bigint; old_values: Json }>(sql`select model_id, old_values from audit_logs where model_type = 'App\\Models\\Client' and action = 'lead_status_changed' and created_at >= ${this.endOf(date)} order by id`), (log) => log.model_id);
    for (const row of rows) {
      const log = next.get(row.id);
      if (log) { const old = log.old_values?.lead_status_id; row.stage = old === null || old === undefined ? null : BigInt(old as number); }
    }
  }
  /** The time that stood on that day is the last one written by then, or today's when none was written since. */
  private async lateAt(rows: { id: bigint; stage: bigint | null; follow_up_at: Date | null }[], closed: bigint[], date: Day) {
    const end = new Date(`${date}T23:59:59.999Z`);
    const logs = Map.groupBy(await read<{ client_id: bigint; description: string | null; created_at: Date }>(sql`select client_id, description, created_at from client_activities where action = 'follow_up_changed' order by id`), (log) => log.client_id);
    return rows.filter((row) => {
      const [before, after] = [(logs.get(row.id) ?? []).filter((log) => log.created_at <= end), (logs.get(row.id) ?? []).filter((log) => log.created_at > end)];
      const written = /\d{4}-\d{2}-\d{2} \d{2}:\d{2}/.exec(before.at(-1)?.description ?? '')?.[0];
      const due = after.length ? (written ? new Date(`${written.replace(' ', 'T')}:00Z`) : null) : row.follow_up_at;
      return due !== null && due < end && !(row.stage !== null && closed.includes(row.stage));
    }).length;
  }

  private byStatus = (statuses: Map<string, number>) => Object.entries(PROJECT_STATUSES).map(([key, label]) => ({ key, label, count: statuses.get(key) ?? 0 })).filter((row) => row.count > 0);
  private async projects() {
    const from = this.projectsOf(); const today = this.today();
    const counts = new Map((await read<{ status: string; n: bigint }>(sql`select p.status, count(*) as n ${from} group by p.status`)).map((row) => [row.status, Number(row.n)]));
    const rows = await read<projects & { client: string | null; manager: string | null }>(sql`select p.id, p.name, p.progress, p.end_date, c.name as client, m.name as manager ${from} and p.status = 'in_progress' order by p.end_date nulls last, p.id limit ${ROWS}`);
    return {
      total: sum([...counts.values()]), active: counts.get('in_progress') ?? 0, late: await count(sql`${from} and p.status not in (${join(CLOSED)}) and p.end_date < ${today}::date`), by_status: this.byStatus(counts),
      rows: rows.map((p) => ({ id: p.id, name: p.name, client: p.client, manager: p.manager, progress: p.progress, end_date: day(p.end_date), late: p.end_date !== null && dayText(p.end_date) < today })),
    };
  }
  /** The state by the log of its changes. What changed before the log began is not known, so it is guessed from the days of the project and counted in `estimated`. */
  private async projectsAt(date: Day) {
    const end = new Date(`${date}T23:59:59.999Z`);
    // One that was entered late has stood since it started.
    const rows = await read<projects & { client: string | null; manager: string | null }>(sql`select p.*, c.name as client, m.name as manager ${this.projectsOf()} and (p.created_at < ${this.endOf(date)} or p.start_date <= ${date}::date) order by p.id`);
    const ids = rows.map((p) => p.id);
    const logs = ids.length ? await read<{ model_id: bigint; old_values: Json; created_at: Date }>(sql`select model_id, old_values, created_at from audit_logs where model_type = 'App\\Models\\Project' and action = 'status_changed' and model_id in (${join(ids)}) order by id`) : [];
    const tracked = logs[0] !== undefined && logs[0].created_at <= end;
    const next = firstOf(logs.filter((log) => log.created_at > end), (log) => log.model_id);
    let estimated = 0;
    const then = rows.map((p) => {
      let status = (next.get(p.id)?.old_values?.status as string | undefined) ?? p.status;
      if (!tracked && p.updated_at && p.updated_at > end) {
        estimated++;
        if (['in_progress', 'completed'].includes(status) && p.start_date && p.start_date > end) status = 'planning';
        else if (status === 'completed' && p.end_date && p.end_date > end) status = 'in_progress';
      }
      return { ...p, status, late: !CLOSED.includes(status) && p.end_date !== null && dayText(p.end_date) < date };
    });
    const counts = new Map([...Map.groupBy(then, (p) => p.status)].map(([status, group]) => [status, group.length]));
    const shown = then.filter((p) => p.status === 'in_progress').sort((a, b) => ((day(a.end_date) ?? '9999') < (day(b.end_date) ?? '9999') ? -1 : (day(a.end_date) ?? '9999') > (day(b.end_date) ?? '9999') ? 1 : 0)).slice(0, ROWS);
    const tasks = Map.groupBy(shown.length ? await read<{ project_id: bigint; status: string; progress: number; completed_at: Date | null; updated_at: Date | null }>(sql`
      select t.project_id, t.status, t.progress, t.completed_at, t.updated_at from tasks t where ${this.live('t')} and t.project_id in (${join(shown.map((p) => p.id))}) and t.status <> 'cancelled' and t.created_at < ${this.endOf(date)}`) : [], (task) => task.project_id);
    /** The mean of its tasks. One changed since, and not done by then, counts as nothing. */
    const progress = (p: projects) => {
      const own = tasks.get(p.id);
      if (!own) return p.updated_at && p.updated_at <= end ? p.progress : null;
      return round(sum(own.map((task) => (task.status === 'completed' ? (task.completed_at && task.completed_at > end ? 0 : 100) : task.updated_at && task.updated_at > end ? 0 : task.progress))) / own.length, 0);
    };
    return {
      total: rows.length, active: counts.get('in_progress') ?? 0, late: then.filter((p) => p.late).length, estimated, by_status: this.byStatus(counts),
      rows: shown.map((p) => ({ id: p.id, name: p.name, client: p.client, manager: p.manager, progress: progress(p), end_date: day(p.end_date), late: p.late })),
    };
  }

  private async tasks(date: Day | null) {
    const at = date ?? this.today();
    const open = sql`${this.tasksOf()} and ${date ? sql`t.created_at < ${this.endOf(date)} and (t.status not in (${join(CLOSED)}) or (t.status = 'completed' and t.completed_at > ${date}::date))` : sql`t.status not in (${join(CLOSED)})`}`;
    const rows = await read<{ id: bigint; name: string; status: string; due_date: Date; project: string | null; assignee: string | null }>(sql`
      select t.id, t.name, t.status, t.due_date, (select p.name from projects p where p.id = t.project_id and ${this.live('p')}) as project, (select u.name from users u where u.id = t.assigned_to and u.deleted_at is null) as assignee
      ${open} and t.due_date is not null order by t.due_date, t.id limit ${ROWS}`);
    return {
      open: await count(open), overdue: await count(sql`${open} and t.due_date < ${at}::date`), due_week: await count(sql`${open} and t.due_date between ${at}::date and ${addDays(at, 7)}::date`),
      rows: rows.map((task) => ({
        id: task.id, name: task.name, project: task.project, assignee: task.assignee, due_date: dayText(task.due_date), overdue_days: Math.max(0, daysBetween(dayText(task.due_date), at)), status: date ? null : TASK_STATUSES[task.status] ?? task.status,
      })),
    };
  }

  /** Contracts that count now by their state; on an earlier day, by their own days. */
  async contracts(date: Day | null) {
    if (!this.seesContracts()) return null;
    const mine = currentUser().isAdmin ? sql`true` : sql`exists (select 1 from clients join projects p on p.client_id = clients.id and ${this.live('p')} and ${this.mine()} where clients.id = k.client_id and ${await this.scope.base()})`;
    const [row] = await read<{ n: bigint; total: Money }>(sql`select count(*) as n, sum(k.value) as total from contracts k where ${this.live('k')} and ${mine} and ${date
      ? sql`k.status in ('active', 'completed', 'expired') and k.start_date <= ${date}::date and (k.end_date is null or k.end_date >= ${date}::date)` : sql`k.status = 'active'`}`);
    return { active_contracts: row!.n, total_revenue: float(row!.total) };
  }

  private async finance(date: Day | null) {
    const at = date ?? this.today(); const branch = this.finances.locked();
    const rows = (table: string, alias: string) => all(this.live(alias), this.finances.limit(table, branch, alias));
    const by = (column: string) => (date ? sql`and ${Prisma.raw(column)} <= ${date}::date` : Prisma.empty);
    const client = (alias: string) => sql`coalesce((select c.name from clients c where c.id = ${Prisma.raw(alias)}.client_id and ${this.live('c')}), ${Prisma.raw(alias)}.client_name) as client`;
    // One paid since then was still open on that day.
    const open = date ? sql`i.invoice_date <= ${date}::date and (${OPEN} or (i.status = 'paid' and (i.paid_date > ${date}::date or exists (select 1 from payments p where p.invoice_id = i.id and p.status = 'completed' and p.payment_date > ${date}::date and ${this.live('p')}))))` : OPEN;
    const invoices = (await read<{ id: bigint; number: string | null; client: string | null; total: Money; exchange_rate: Money; due_date: Date | null; paid: Money; credited: Money }>(sql`
      select i.id, i.invoice_number as number, i.total, i.exchange_rate, i.due_date, ${client('i')}, (select sum(p.amount) from payments p where p.invoice_id = i.id and p.status = 'completed' and ${this.live('p')} ${by('p.payment_date')}) as paid,
        (select sum(n.amount) from credit_notes n where n.invoice_id = i.id and n.status = 'applied' and ${this.live('n')} ${by('n.issue_date')}) as credited from invoices i where ${rows('invoices', 'i')} and ${open} order by i.due_date nulls last, i.id`))
      .map((i) => ({ id: i.id, number: i.number, client: i.client, remaining: egp(Math.max(0, float(i.total) - float(i.credited) - float(i.paid)), i.exchange_rate), due_date: day(i.due_date), late: i.due_date !== null && dayText(i.due_date) < at }))
      .filter((i) => i.remaining > 0);
    const late = invoices.filter((i) => i.late);
    const months = [5, 4, 3, 2, 1, 0].map((back) => monthStart(at, -back));
    const span = (column: string) => sql`${Prisma.raw(column)} between ${months[0]}::date and ${date ?? monthEnd(at)}::date`;
    const totals = async (query: Sql) => new Map((await read<{ month: string; total: Money }>(query)).map((row) => [row.month, float(row.total)]));
    const billed = await totals(sql`select to_char(i.invoice_date, 'YYYY-MM-01') as month, sum(i.total * i.exchange_rate) as total from invoices i where ${rows('invoices', 'i')} and (${OPEN} or i.status = 'paid') and ${span('i.invoice_date')} group by 1`);
    const collected = await totals(sql`select to_char(p.payment_date, 'YYYY-MM-01') as month, sum(p.amount * p.exchange_rate) as total from payments p where ${rows('payments', 'p')} and p.status = 'completed' and ${span('p.payment_date')} group by 1`);
    const payments = await read<{ id: bigint; client: string | null; amount: Money; exchange_rate: Money; payment_method: string; payment_date: Date | null }>(sql`
      select p.id, p.amount, p.exchange_rate, p.payment_method::text, p.payment_date, ${client('p')} from payments p where ${rows('payments', 'p')} and p.status = 'completed' ${by('p.payment_date')} order by p.payment_date desc, p.id desc limit ${ROWS}`);
    return {
      due_total: round(sum(invoices.map((i) => i.remaining))), due_count: invoices.length, late_total: round(sum(late.map((i) => i.remaining))), late_count: late.length,
      trend: months.map((month) => ({ month, invoiced: billed.get(month) ?? 0, collected: collected.get(month) ?? 0 })), rows: invoices.slice(0, ROWS),
      payments: payments.map((p) => ({ id: p.id, client: p.client, amount: egp(p.amount, p.exchange_rate), method: METHOD_LABELS[p.payment_method] ?? UNKNOWN, date: day(p.payment_date) })),
    };
  }

  private warehouse = sql`(select w.name from warehouses w where w.id = inventory_items.warehouse_id and w.deleted_at is null) as warehouse`;
  private async stock() {
    const limit = await lowStockLimit(); const from = sql`from inventory_items where ${this.stocks.itemsSql()}`; const low = sql`${from} and ${FREE} <= ${limit}::int`;
    return {
      items: await count(from), low: limit === null ? 0 : await count(low), low_enabled: limit !== null,
      rows: limit === null ? [] : await read(sql`select id, name, ${this.warehouse}, ${FREE} as free, unit ${low} order by ${FREE}, id limit ${ROWS}`),
    };
  }
  /** What was there on that day is the quantity before the first movement after it. What was kept aside has no date, so today's is used. */
  private async stockAt(date: Day) {
    const limit = await lowStockLimit(); const moved = sql`from stock_movements s where ${this.scope.own('s')} and s.movement_date`;
    const items = await read<{ id: bigint; name: string; warehouse: string | null; free: number; unit: string | null }>(sql`
      select id, name, ${this.warehouse}, (coalesce(n.previous_quantity, quantity) - coalesce(reserved_quantity, 0))::int as free, unit from inventory_items
      left join (select distinct on (s.item_id) s.item_id, s.previous_quantity ${moved} >= ${this.endOf(date)} order by s.item_id, s.movement_date, s.id) n on n.item_id = inventory_items.id
      where ${this.stocks.itemsSql()} and (inventory_items.created_at < ${this.endOf(date)} or inventory_items.id in (select s.item_id ${moved} < ${this.endOf(date)})) order by inventory_items.id`);
    const low = limit === null ? [] : items.filter((item) => item.free <= limit).sort((a, b) => a.free - b.free);
    return { items: items.length, low: low.length, low_enabled: limit !== null, rows: low.slice(0, ROWS) };
  }

  today = (): Day => dayText(this.scope.now());
}
