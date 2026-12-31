import { Injectable } from '@nestjs/common';
import { Prisma, fiscal_periods, journal_entries } from '@prisma/client';
import { ActivityService } from '../../common/activity.service';
import { context, currentUser } from '../../common/context';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { round, sum } from '../../common/numbers';
import { all } from '../clients/client-scope';
import type { Tx, Work } from '../clients/records.service';
import { ownOrShared } from './chart.service';
import { addDays, Day } from './days';
import { FinanceScope } from './finance-scope';
import { EntryLine, LedgerService, PERIOD } from './ledger.service';
import { FinanceLists } from './lists';

const { sql } = Prisma;
export const YEAR_CLOSE = 'fiscal_year_close';
const fail = (message: string): never => { throw new ValidationError({ error: [message] }); };
interface Balance { account_id: bigint; branch_id: bigint | null; cost_center_id: bigint | null; net: number }
const isWorth = (value: number) => Math.abs(value) >= 0.01;

/** Closes a fiscal year: its results go to retained earnings, branch by branch, and all its periods close. App\Services\Finance\YearCloseService. */
@Injectable()
export class YearClose {
  constructor(private readonly scope: FinanceScope, private readonly lists: FinanceLists, private readonly ledger: LedgerService, private readonly activity: ActivityService) {}

  private entry = async (tx: Tx, year: number): Promise<journal_entries | null> => (await this.ledger.live(tx, [YEAR_CLOSE, BigInt(year)]))[0] ?? null;

  /** The last day of the newest closed year. */
  async closedThrough(tx: Tx = context().db): Promise<Day | null> {
    const [row] = await tx.$queryRaw<{ day: Date | null }[]>`select max(e.entry_date) as day from journal_entries e where ${this.scope.rows('journal_entries', 'e')} and e.reference_type = ${YEAR_CLOSE} and e.status = 'posted'
      and not exists (select 1 from journal_entries r where r.reference_type = 'journal_entry_reversal' and r.status = 'posted' and r.reference_id = e.id)`;
    return row!.day && dayText(row!.day);
  }
  async drafts(tx: Tx, end: Day, start: Day = '0001-01-01'): Promise<number> {
    const [row] = await tx.$queryRaw<{ n: bigint }[]>`select count(*) as n from journal_entries e where ${this.scope.rows('journal_entries', 'e')} and e.status = 'draft' and e.entry_date between ${start}::date and ${end}::date`;
    return Number(row!.n);
  }

  /** Every year that has periods with its result, the newest first. */
  async years() {
    const { db } = context();
    const [last, books] = [await this.closedThrough(), await this.lists.books(null)];
    const found = await db.$queryRaw<{ year: number; start: Date; end: Date }[]>`select p.fiscal_year as year, min(p.start_date) as start, max(p.end_date) as end from fiscal_periods p where ${this.scope.rows('fiscal_periods', 'p')} group by 1 order by 1 desc`;
    const rows = [];
    for (const { year, ...days } of found) {
      const [start, end] = [dayText(days.start), dayText(days.end)];
      const [result, entry] = [await books.incomeStatement(null, { start, end }, false), await this.entry(db, year)];
      rows.push({
        fiscal_year: year, start_date: start, end_date: end, revenue: round(result.revenue.total), expenses: round(result.expenses.total), net_income: round(result.net_income),
        closing_entry: entry && { id: entry.id, entry_number: entry.entry_number }, can_close: !entry && end <= books.today, can_undo: entry !== null && end === last,
      });
    }
    return rows;
  }

  /** Income and cost accounts. Those that show in the statement of equity stay as they are, as in the balance sheet. */
  private results = sql`a.account_type in ('revenue', 'expenses') and (a.statement_impact is null or a.statement_impact <> 'equity_changes')`;
  private async balances(tx: Tx, until: Day): Promise<Balance[]> {
    const rows = await tx.$queryRaw<(Omit<Balance, 'net'> & { net: Prisma.Decimal })[]>`select l.account_id, l.branch_id, l.cost_center_id, sum(l.debit_amount - l.credit_amount) as net
      from journal_entries e join journal_entry_lines l on l.journal_entry_id = e.id join chart_of_accounts a on a.id = l.account_id
      where ${all(this.scope.rows('journal_entries', 'e'), this.scope.rows('chart_of_accounts', 'a'), this.results)} and e.status = 'posted' and e.entry_date <= ${until}::date group by 1, 2, 3 order by 1, 2 nulls first, 3 nulls first`;
    return rows.map((row) => ({ ...row, net: Number(row.net) }));
  }
  private async openings(tx: Tx): Promise<Balance[]> {
    const rows = await tx.$queryRaw<{ id: bigint; net: Prisma.Decimal }[]>`select a.id, case when a.normal_balance = 'Debit' then a.opening_balance else -a.opening_balance end as net from chart_of_accounts a where ${all(this.scope.rows('chart_of_accounts', 'a'), this.results)} and a.opening_balance <> 0 order by a.id`;
    return rows.map((row) => ({ account_id: row.id, branch_id: null, cost_center_id: null, net: Number(row.net) }));
  }
  /** The company's own account of retained earnings, else the one the system opens. */
  private async retained(work: Work) {
    const named = ['أرباح مرحل', 'أرباح محتجز', 'الأرباح المرحل', 'الأرباح المحتجز'].map((name) => ({ account_name: { contains: name } }));
    return (await work.tx.chart_of_accounts.findFirst({ where: { AND: [ownOrShared(), { OR: named }], account_type: 'equity', is_active: true, system_key: null, deleted_at: null }, orderBy: { account_code: 'asc' } })) ?? this.ledger.systemAccount(work, 'retained_earnings');
  }

  /** Holds the year's periods, so that two people never close it together. */
  private async lock({ tx }: Work, year: number): Promise<fiscal_periods[]> {
    if (this.scope.locked() !== null) fail('إقفال السنة يشمل كل الفروع، وصلاحيتك على فرعك فقط');
    const periods = await tx.$queryRaw<fiscal_periods[]>`select p.* from fiscal_periods p where ${this.scope.rows('fiscal_periods', 'p')} and p.fiscal_year = ${year} order by p.end_date, p.id for update`;
    return periods.length ? periods : fail(`لا توجد فترات للسنة المالية ${year}`);
  }
  private log = ({ after }: Work, period: fiscal_periods, year: number, action: string, description: string) => after.push(() => this.activity.audit({ type: PERIOD, id: period.id, action, after: { fiscal_year: year }, description }));

  async close(work: Work, year: number): Promise<journal_entries> {
    const { tx } = work;
    const periods = await this.lock(work, year);
    const [start, end] = [periods.map((period) => dayText(period.start_date)).sort()[0]!, dayText(periods.at(-1)!.end_date)];
    if ((await this.entry(tx, year)) || start <= ((await this.closedThrough(tx)) ?? '')) fail(`السنة المالية ${year} مقفلة بالفعل`);
    if (end > this.lists.today()) fail(`السنة المالية ${year} لم تنتهِ بعد (آخر يوم ${end})`);
    const drafts = await this.drafts(tx, end);
    if (drafts) fail(`لا يمكن الإقفال: يوجد ${drafts} قيد مسودة حتى نهاية السنة. رحّلها أو احذفها أولاً`);
    // Closing the older year later would close the same balances twice.
    if ((await this.balances(tx, addDays(start, -1))).some((row) => isWorth(row.net))) fail('توجد سنة أقدم إيراداتها ومصروفاتها لم تُقفل بعد. أقفل السنوات بالترتيب');

    const kept = new Map<string, Balance>();
    for (const row of [...(await this.balances(tx, end)), ...(await this.openings(tx))]) {
      const key = `${row.account_id}-${row.branch_id}-${row.cost_center_id}`;
      kept.set(key, { ...row, net: round((kept.get(key)?.net ?? 0) + row.net) });
    }
    const balances = [...kept.values()].filter((row) => isWorth(row.net));
    if (!balances.length) fail(`لا توجد إيرادات أو مصروفات لإقفالها في سنة ${year}`);

    const retained = await this.retained(work);
    const label = `إقفال السنة المالية ${year}`;
    const net = (branch: bigint | null): Balance => ({ account_id: retained.id, branch_id: branch, cost_center_id: null, net: round(sum(balances.filter((row) => row.branch_id === branch).map((row) => row.net))) });
    // A debit balance is closed with a credit, and the net of every branch is carried on that branch.
    const lines: EntryLine[] = [...balances.map((row) => ({ ...row, net: -row.net })), ...[...new Set(balances.map((row) => row.branch_id))].map(net)].filter((row) => isWorth(row.net)).map(({ net: amount, ...row }, index) => ({
      ...row, description: label, debit_amount: Math.max(amount, 0), credit_amount: Math.max(-amount, 0), line_order: index + 1,
    }));
    const entry = await this.ledger.draft(work, {
      tenant_id: currentUser().tenantId, entry_date: new Date(end), description: label, narration: 'قيد إقفال الإيرادات والمصروفات في الأرباح المرحلة', reference_type: YEAR_CLOSE, reference_id: BigInt(year), entry_type: 'Closing', status: 'draft', fiscal_period_id: periods.at(-1)!.id,
      // It closes every branch, each on its own lines, so it belongs to none.
      branch_id: null,
    }, lines);
    await this.ledger.postDraft(work, entry);
    for (const period of periods) if (period.status === 'Open') await this.ledger.closePeriod(work, period);
    this.log(work, periods.at(-1)!, year, 'year_closed', `تم إقفال السنة المالية ${year} بالقيد ${entry.entry_number}`);
    return entry;
  }

  /** Undoes the newest closed year on its own day. Its periods stay closed until they are opened one by one. */
  async undo(work: Work, year: number): Promise<void> {
    const periods = await this.lock(work, year);
    const entry = (await this.entry(work.tx, year)) ?? fail(`السنة المالية ${year} غير مقفلة`);
    if (dayText(entry.entry_date) !== (await this.closedThrough(work.tx))) fail('ألغِ إقفال السنة الأحدث أولاً');
    const reversal = await this.ledger.reverse(work, entry, false, `إلغاء إقفال السنة المالية ${year}`);
    this.log(work, periods.at(-1)!, year, 'year_reopened', `تم إلغاء إقفال السنة المالية ${year} بالقيد ${reversal.entry_number}`);
  }
}
