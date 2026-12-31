import { Injectable } from '@nestjs/common';
import { Prisma, stock_movements } from '@prisma/client';
import { context, currentUser } from '../../common/context';
import { dayText } from '../../common/dates';
import { float, round, sum } from '../../common/numbers';
import { TenantPrisma } from '../../prisma/databases';
import { all, any, ClientScope, not, Sql } from '../clients/client-scope';
import { NOT_CLOSING, ORIGINAL } from '../finance/books';
import { inList } from '../finance/finance-scope';
import { groupBy } from '../finance/money-reports';
import { DAMAGE, RETURN, REVERSED } from '../inventory/stock.service';
import { hidesBudget, Loaded, seesActual, seesContracts } from './projects.service';

const { sql } = Prisma;
type Money = Prisma.Decimal;
const SOURCES: Record<string, string> = {
  expenses: 'المصروفات', materials: 'الخامات', supplier_invoices: 'فواتير الموردين', claims: 'مستخلصات مقاولي الباطن', salaries: 'المرتبات', trips: 'الرحلات', petty_cash: 'النثريات', custody: 'العهد', manual: 'قيود يدوية وأخرى',
};
const SOURCE_OF: Record<string, string> = {
  stock_issue: 'materials', stock_issue_return: 'materials', stock_adjustment: 'materials', supplier_invoice: 'supplier_invoices', progress_claim: 'claims', salary: 'salaries', trip: 'trips', petty_cash: 'petty_cash',
  'App\\Models\\Custody': 'custody', 'App\\Models\\CustodyExpense': 'custody',
};
const PAPER = sql`coalesce(o.reference_type, e.reference_type, '')`;
const EXPENSE_PROJECT = sql`coalesce(x.project_id, (select c.project_id from cost_centers c where c.id = x.cost_center_id))`;
const SHOWN_LINES = 200;
export interface Movement extends stock_movements { item: string | null; unit: string | null; price: Money | null }

/** What projects really cost, from expenses and from the ledger of their cost centers, and the materials issued to them. The same figures as the profit report over all time. */
@Injectable()
export class ProjectCosts {
  constructor(private readonly prisma: TenantPrisma, private readonly scope: ClientScope) {}

  private expenses = (ids: bigint[]) => sql`from expenses x where ${this.scope.own('x')} and x.deleted_at is null and x.status in ('approved', 'paid') and ${inList(EXPENSE_PROJECT, ids)}`;
  /** Entries of expenses are left out: they are counted from the expenses themselves. */
  private ledger = (ids: bigint[]) => sql`from journal_entries e join journal_entry_lines l on l.journal_entry_id = e.id join chart_of_accounts a on a.id = l.account_id join cost_centers c on c.id = l.cost_center_id ${ORIGINAL}
    where ${this.scope.own('e')} and e.status = 'posted' and ${NOT_CLOSING} and a.account_type = 'expenses' and ${inList(sql`c.project_id`, ids)} and ${PAPER} <> 'expense'`;

  private async totals(ids: bigint[]): Promise<Map<bigint, number>> {
    const { db } = context();
    const [direct, posted] = await Promise.all([
      db.$queryRaw<{ id: bigint; total: Money }[]>`select t.id, sum(t.amount) as total from (select ${EXPENSE_PROJECT} as id, x.amount * x.exchange_rate as amount ${this.expenses(ids)}) t group by t.id`,
      db.$queryRaw<{ id: bigint; total: Money }[]>`select c.project_id as id, sum(l.debit_amount - l.credit_amount) as total ${this.ledger(ids)} group by c.project_id`,
    ]);
    return new Map([...groupBy([...direct, ...posted], (row) => row.id)].map(([id, rows]) => [id, round(sum(rows.map((row) => row.total)))]));
  }

  /** What a project was charged, by where it came from. */
  async breakdown(id: bigint) {
    const { db } = context();
    const direct = await db.$queryRaw<{ date: Date; description: string | null; amount: Money }[]>`select x.expense_date as date, x.description, x.amount * x.exchange_rate as amount ${this.expenses([id])} order by x.id`;
    const posted = await db.$queryRaw<{ date: Date; description: string | null; entry: string | null; paper: string; amount: Money }[]>`
      select e.entry_date as date, l.description, e.description as entry, ${PAPER} as paper, l.debit_amount - l.credit_amount as amount ${this.ledger([id])} order by l.id`;
    const lines = [
      ...direct.map((row) => ({ date: dayText(row.date), source: 'expenses', description: row.description, amount: float(row.amount) })),
      ...posted.map((row) => ({ date: dayText(row.date), source: SOURCE_OF[row.paper] ?? 'manual', description: row.description || row.entry, amount: float(row.amount) })),
    ];
    return {
      sources: Object.entries(SOURCES).map(([key, label]) => ({ key, label, amount: round(sum(lines.filter((line) => line.source === key).map((line) => line.amount))) })),
      lines: lines.sort((a, b) => (a.date > b.date ? -1 : a.date < b.date ? 1 : 0)).slice(0, SHOWN_LINES).map((line) => ({ ...line, source: SOURCES[line.source] })), lines_count: lines.length,
    };
  }

  /** What each claim of a subcontractor cost the project in the ledger. */
  async ofClaims(id: bigint): Promise<Map<bigint, number>> {
    const rows = await context().db.$queryRaw<{ id: bigint; total: Money }[]>`select coalesce(o.reference_id, e.reference_id) as id, sum(l.debit_amount - l.credit_amount) as total ${this.ledger([id])} and ${PAPER} = 'progress_claim' group by 1`;
    return new Map(rows.map((row) => [row.id, round(float(row.total))]));
  }

  /**
   * Planned and real cost of each project, only for people who see amounts. The contract is what was signed, else the budget; the plan is the newest frozen estimate.
   * A key that is left out is kept from the user, null is not known yet.
   */
  async rows(projects: Loaded[]) {
    const ids = projects.map((project) => project.id);
    const estimated = currentUser().canBoq();
    const [contracts, actuals, frozen] = await Promise.all([
      seesContracts() ? this.prisma.db.contracts.groupBy({ by: ['project_id'], where: { project_id: { in: ids }, status: { in: ['active', 'completed'] } }, _sum: { value: true } }) : [],
      seesActual() ? this.totals(ids) : null,
      estimated ? this.prisma.db.project_boqs.findMany({ where: { project_id: { in: ids } }, orderBy: { id: 'desc' }, distinct: ['project_id'], select: { project_id: true, estimated_cost: true, total: true } }) : [],
    ]);
    return projects.map((project) => {
      const { id, code, name, currency } = project;
      const hidden = hidesBudget(project);
      const signed = contracts.find((row) => row.project_id === id)?._sum.value ?? null;
      const contract = hidden ? null : float(signed ?? (project.budget as { total?: unknown } | null)?.total) || null;
      const actual = actuals && (actuals.get(id) ?? 0);
      const row = { id, code, name, currency, contract, actual };
      if (!estimated || hidden) return row;
      const snapshot = frozen.find((one) => one.project_id === id);
      const [boq, estimate] = [snapshot ? float(snapshot.total) : null, snapshot?.estimated_cost ? float(snapshot.estimated_cost) : null];
      return {
        ...row, boq, boq_remaining: boq !== null && actual !== null ? round(boq - actual) : null, estimate, remaining: estimate !== null && actual !== null ? estimate - actual : null,
        spend_pct: estimate && actual !== null ? round((actual / estimate) * 100, 0) : null,
      };
    });
  }

  // Materials, as conditions on `stock_movements`

  /** Issued to these projects, and what came back from them. */
  issuedTo = (ids: bigint[]) => all(inList(sql`stock_movements.project_id`, ids), any(sql`stock_movements.type = 'out'`, sql`stock_movements.reference_type = ${RETURN}`));
  /** Received in these stores, without returns and undone movements. */
  incomingTo = (ids: bigint[]) => all(
    inList(sql`stock_movements.warehouse_id`, ids), any(sql`stock_movements.type = 'in'`, sql`stock_movements.type = 'transfer' and stock_movements.quantity > 0`),
    any(sql`stock_movements.reference_type is null`, sql`stock_movements.reference_type not in (${RETURN}, ${REVERSED})`),
  );
  private standing = () => all(this.scope.own('stock_movements'), not(sql`exists (select 1 from stock_movements r where r.reference_type = ${REVERSED} and r.reference_id = stock_movements.id and ${this.scope.own('r')})`));
  movements = (where: Sql, tail: Sql = Prisma.empty) => context().db.$queryRaw<Movement[]>`select stock_movements.*, i.name as item, i.unit, i.purchase_price as price from stock_movements left join inventory_items i on i.id = stock_movements.item_id and i.deleted_at is null
    where ${this.standing()} and ${where} order by stock_movements.movement_date desc, stock_movements.id desc ${tail}`;
  countMovements = async (where: Sql) => Number((await context().db.$queryRaw<{ n: bigint }[]>`select count(*) n from stock_movements where ${this.standing()} and ${where}`)[0]!.n);
  shown = ({ id, item, unit, quantity, type, reference_type: from, movement_date: date }: Movement) => ({
    id, item, unit, quantity: Math.abs(quantity), date: dayText(date),
    kind: from === RETURN ? (quantity > 0 ? 'مرتجع' : 'تعديل مرتجع') : from === DAMAGE ? 'تالف' : type === 'in' ? 'وارد' : type === 'transfer' ? 'تحويل وارد' : 'صرف',
  });

  /** What movements cost when they were booked. One that never was is left out. */
  private async booked(movements: Movement[]): Promise<Map<bigint, number>> {
    const [returns, issues] = [movements.filter((row) => row.reference_type === RETURN), movements.filter((row) => row.reference_type !== RETURN)];
    const { db } = this.prisma;
    const entries = await db.journal_entries.findMany({
      where: { status: 'posted', OR: [{ reference_type: { in: ['stock_issue', 'stock_adjustment'] }, reference_id: { in: issues.map((row) => row.id) } }, { reference_type: 'stock_issue_return', reference_id: { in: returns.flatMap((row) => row.reference_id ?? []) } }] },
      select: { id: true, reference_type: true, reference_id: true, total_debit: true },
    });
    const undone = new Set((await db.journal_entries.findMany({ where: { reference_type: 'journal_entry_reversal', status: 'posted', reference_id: { in: entries.map((entry) => entry.id) } }, select: { reference_id: true } })).map((entry) => entry.reference_id));
    const costs = (back: boolean) => new Map([...groupBy(entries.filter((entry) => (entry.reference_type === 'stock_issue_return') === back), (entry) => entry.reference_id!)]
      .map(([id, rows]) => [id, round(sum(rows.filter((row) => !undone.has(row.id)).map((row) => row.total_debit)))]));
    const [out, back] = [costs(false), costs(true)];
    // Changing a return undoes its entry: what stands is of the last receipt, and those before it come to nothing.
    for (const [id, rows] of groupBy(returns, (row) => row.reference_id!)) {
      const cost = back.get(id);
      if (cost === undefined) continue;
      const last = rows.filter((row) => row.quantity > 0).reduce((latest, row) => (row.id > latest ? row.id : latest), 0n);
      for (const row of rows) out.set(row.id, row.id === last ? -cost : 0);
    }
    return out;
  }

  /** Materials issued to a project and received in its stores, with their cost for people who see it. */
  async materials(id: bigint) {
    const stores = await context().db.warehouses.findMany({ where: { project_id: id, ...(currentUser().tenantId === null ? {} : { tenant_id: currentUser().tenantId }) }, select: { id: true } });
    const incoming = (await this.movements(this.incomingTo(stores.map((store) => store.id)))).map(this.shown);
    const issued = await this.movements(this.issuedTo([id]));
    if (!seesActual()) return { incoming, materials: issued.map(this.shown) };
    const booked = await this.booked(issued);
    // An item without an entry counts at its price today.
    const rows = issued.map((row) => {
      const price = float(row.price);
      const cost = booked.get(row.id) ?? (price > 0 ? (row.quantity > 0 ? -1 : 1) * round(Math.abs(row.quantity) * price) : null);
      return { ...this.shown(row), unit_cost: cost === null ? null : round(Math.abs(cost) / Math.max(1, Math.abs(row.quantity))), cost };
    });
    return { incoming, materials: rows, materialsCost: { total: round(sum(rows.map((row) => row.cost))), unpriced: rows.filter((row) => row.cost === null).length } };
  }

  /** The subcontractors of a project. A payment that names no project is shown apart and shared out to none. */
  async subcontractors(project: Loaded) {
    const { db } = context();
    const user = currentUser();
    const claims = await this.prisma.db.progress_claims.findMany({ where: { direction: 'subcontractor', project_id: project.id }, orderBy: [{ claim_date: 'desc' }, { id: 'desc' }] });
    const paidFor = sql`coalesce(p.project_id, (select cc.project_id from cost_centers cc where cc.id = p.cost_center_id))`;
    const paid = (where: Sql) => db.$queryRaw<{ id: bigint; total: Money }[]>`select p.supplier_id as id, sum(p.amount) as total from supplier_payments p where ${this.scope.own('p')} and ${where} group by p.supplier_id`;
    const settled = await paid(sql`${paidFor} = ${project.id} and p.supplier_id in (select s.id from suppliers s where s.kind = 'subcontractor' and ${this.scope.own('s')})`);
    const ids = [...new Set([...claims.flatMap((claim) => claim.supplier_id ?? []), ...settled.map((row) => row.id)])];
    const loose = await paid(sql`${paidFor} is null and ${inList(sql`p.supplier_id`, ids)}`);
    const costs = user.can('finance.expenses.view') ? await this.ofClaims(project.id) : null;
    const suppliers = await db.$queryRaw<{ id: bigint; name: string }[]>`select s.id, s.name from suppliers s where ${this.scope.own('s')} and ${inList(sql`s.id`, ids)} order by s.name`;
    const of = (rows: { id: bigint; total: Money }[], id: bigint) => round(float(rows.find((row) => row.id === id)?.total));
    const rows = suppliers.map(({ id, name }) => {
      const own = claims.filter((claim) => claim.supplier_id === id);
      const approved = own.filter((claim) => claim.status === 'approved');
      const due = round(sum(approved.map((claim) => float(claim.net) + float(claim.advance_deduction) + float(claim.retention_released))));
      return {
        id, name, gross: round(sum(approved.map((claim) => claim.gross))), due, paid: of(settled, id), remaining: round(due - of(settled, id)), retention: round(sum(approved.map((claim) => float(claim.retention_amount) - float(claim.retention_released)))),
        pending: round(sum(own.filter((claim) => ['draft', 'submitted'].includes(claim.status)).map((claim) => claim.gross))), unlinked_paid: of(loose, id), ...(costs ? { cost: round(sum(own.map((claim) => costs.get(claim.id) ?? 0))) } : {}),
        claims: own.map((claim) => ({ id: claim.id, number: claim.number, date: dayText(claim.claim_date), status: claim.status, status_label: CLAIM_STATUSES[claim.status], gross: float(claim.gross), net: float(claim.net) })),
      };
    });
    const totals = (['gross', 'due', 'paid', 'remaining', 'retention', 'pending', 'unlinked_paid', ...(costs ? ['cost' as const] : [])] as const).map((key) => [key, round(sum(rows.map((row) => row[key])))]);
    return { currency: project.currency, canCreate: user.can('finance.progress_claims.create'), rows, totals: Object.fromEntries(totals) as Record<string, number> };
  }
}
const CLAIM_STATUSES: Record<string, string> = { draft: 'مسودة', submitted: 'مقدم للاعتماد', approved: 'معتمد', cancelled: 'ملغى' };
