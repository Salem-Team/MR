import { Controller, Delete, Get, Param, Post, Res } from '@nestjs/common';
import { cash_transfers, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { amount, date, every, inPlainWords, integer, nullable, parseDay, positive, required, text, validForm, wrongFields } from '../../common/fields';
import { round } from '../../common/numbers';
import { clean } from '../../common/validation';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { Exports } from '../../common/exports.service';
import { all } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { onField } from '../inventory/lookups';
import type { Day } from './days';
import { inList } from './finance-scope';
import { LedgerService } from './ledger.service';
import { FinanceLists } from './lists';
import { idIn, LARGEST, notBefore, readForm, upTo } from './paper-form';
import { transferType } from './paper-postings.service';
import { PapersService } from './papers.service';

const { sql } = Prisma;
const MAIN_CASH = 'النقدية الرئيسية';
interface Holder { id: bigint; name: string; kind: string; branch: string | null; opening: number }

/** Where the cash is and how it moved, from the entries, and transfers between treasuries and banks. */
@Controller('finance/treasury')
@Screen('signed-in')
export class TreasuryController {
  constructor(private readonly web: WebService, private readonly exports: Exports, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly papers: PapersService, private readonly ledger: LedgerService) {}
  private get scope() { return this.lists.scope; }

  private async filters(): Promise<{ from: Day; to: Day; account: number | null }> {
    const asked = clean(web().req.query) as Record<string, unknown>;
    const errors = await wrongFields(asked, { from: nullable(date), to: nullable(every(date, notBefore(asked.from, 'تاريخ النهاية قبل تاريخ البداية'))), account: nullable(integer) });
    if (Object.keys(errors).length) throw new ValidationError(inPlainWords(errors));
    const [from, to] = [parseDay(asked.from), parseDay(asked.to)];
    const end = to ? dayText(to) : this.lists.today();
    return { from: from ? dayText(from) : end, to: end, account: text(asked.account) ? Number(text(asked.account)) : null };
  }
  /** The accounts behind treasuries and banks, and the main cash when no treasury is on it. */
  private async holders(branch: bigint | null): Promise<Holder[]> {
    const { db } = context();
    const rows = await db.$queryRaw<{ id: bigint; name: string; kind: string; branch: string | null; bank_opening: Prisma.Decimal; opening: Prisma.Decimal }[]>`
      select a.id, t.account_name as name, t.kind, b.name as branch, t.opening_balance as bank_opening, a.opening_balance as opening from bank_accounts t join chart_of_accounts a on a.id = t.account_id left join branches b on b.id = t.branch_id and ${this.scope.rows('branches', 'b')}
      where ${this.scope.rows('bank_accounts', 't')} and ${this.scope.rows('chart_of_accounts', 'a')} and t.status <> 'closed' and ${branch === null ? sql`true` : sql`t.branch_id = ${branch}`} order by t.kind, t.account_name, t.id`;
    const holders = [...Map.groupBy(rows, (row) => row.id)].map(([id, banks]) => {
      const [first] = banks as [typeof rows[number]];
      // As in a bank's balance: its own opening counts only when the account has none.
      return { id, name: banks.map((bank) => bank.name).join(' + '), kind: first.kind, branch: first.branch, opening: Number(first.opening) || (banks.length === 1 ? Number(first.bank_opening) : 0) };
    });
    const main = branch === null ? await this.ledger.cashAccount(db, currentUser().tenantId) : null;
    return main && !holders.some((holder) => holder.id === main.id) ? [{ id: main.id, name: MAIN_CASH, kind: 'cash', branch: null, opening: Number(main.opening_balance) }, ...holders] : holders;
  }
  private async balances(holders: Holder[], from: Day, to: Day) {
    const rows = await context().db.$queryRaw<{ id: bigint; before: Prisma.Decimal | null; came: Prisma.Decimal | null; went: Prisma.Decimal | null }[]>`
      select l.account_id as id, sum(l.debit_amount - l.credit_amount) filter (where e.entry_date < ${from}::date) as before, sum(l.debit_amount) filter (where e.entry_date >= ${from}::date) as came, sum(l.credit_amount) filter (where e.entry_date >= ${from}::date) as went
      from journal_entry_lines l join journal_entries e on e.id = l.journal_entry_id where ${inList(sql`l.account_id`, holders.map((holder) => holder.id))} and ${this.scope.rows('journal_entries', 'e')} and e.status = 'posted' and e.entry_date <= ${to}::date group by l.account_id`;
    const sums = new Map(rows.map((row) => [row.id, row]));
    return holders.map(({ id, name, kind, branch, opening: start }) => {
      const found = sums.get(id);
      const [opening, came, went] = [round(start + Number(found?.before ?? 0)), round(Number(found?.came ?? 0)), round(Number(found?.went ?? 0))];
      return { account_id: id, name, kind, kind_label: kind === 'cash' ? 'خزينة' : 'بنك', branch, currency: 'EGP', opening, in: came, out: went, closing: round(opening + came - went) };
    });
  }
  private async movements(holders: Holder[], from: Day, to: Day, account: number | null) {
    const names = new Map(holders.filter((holder) => !account || Number(holder.id) === account).map((holder) => [holder.id, holder.name]));
    const rows = await context().db.$queryRaw<{ id: bigint; account_id: bigint; description: string | null; debit_amount: Prisma.Decimal; credit_amount: Prisma.Decimal; entry_id: bigint; entry_number: string; entry_date: Date }[]>`
      select l.id, l.account_id, l.description, l.debit_amount, l.credit_amount, e.id as entry_id, e.entry_number, e.entry_date from journal_entry_lines l join journal_entries e on e.id = l.journal_entry_id
      where ${inList(sql`l.account_id`, [...names.keys()])} and ${this.scope.rows('journal_entries', 'e')} and e.status = 'posted' and e.entry_date between ${from}::date and ${to}::date order by e.entry_date, l.id`;
    return rows.map((row) => ({ id: row.id, date: dayText(row.entry_date), account: names.get(row.account_id), entry_id: row.entry_id, entry_number: row.entry_number, description: row.description, in: Number(row.debit_amount), out: Number(row.credit_amount) }));
  }
  private async transfers(branch: bigint | null, from: Day, to: Day) {
    const { db } = context();
    const rows = await db.$queryRaw<cash_transfers[]>`select t.* from cash_transfers t where ${all(this.scope.rows('cash_transfers', 't'), this.scope.limit('cash_transfers', branch, 't'))} and t.transfer_date between ${from}::date and ${to}::date order by t.transfer_date desc, t.id desc`;
    // The other side may be the treasury of another branch.
    const ids = rows.flatMap((row) => [row.from_bank_account_id, row.to_bank_account_id]).filter((id) => id !== null);
    const banks = new Map((await db.bank_accounts.findMany({ where: { id: { in: ids } }, select: { id: true, account_name: true, kind: true } })).map((bank) => [bank.id, bank]));
    return rows.map((row) => {
      const [source, target] = [banks.get(row.from_bank_account_id!), banks.get(row.to_bank_account_id!)];
      return { id: row.id, date: dayText(row.transfer_date), type: transferType(source?.kind, target?.kind), amount: Number(row.amount), reference: row.reference, notes: row.notes, from: source?.account_name ?? MAIN_CASH, to: target?.account_name ?? MAIN_CASH };
    });
  }

  @Get() @RequirePermission('finance.treasury.view')
  async index(@Res() _res: Response) {
    const { from, to, account } = await this.filters();
    const branch = await this.scope.current();
    const holders = await this.holders(branch);
    return this.web.page('Finance/Treasury/Index', {
      accounts: await this.balances(holders, from, to), movements: await this.movements(holders, from, to, account), transfers: await this.transfers(branch, from, to),
      moneyAccounts: await this.lists.moneyChoices(),
      projects: await this.lists.projectNames(), costCenters: await this.lists.costCenters(), filters: { from, to, account },
    });
  }

  @Get('export') @RequirePermission('finance.treasury.view')
  async export(@Res() _res: Response) {
    const { from, to, account } = await this.filters(); const period = { من: from, إلى: to };
    const holders = await this.holders(await this.scope.current());
    if (web().req.query.report === 'movements') return this.exports.table('حركة الخزائن والبنوك', 'cash_movements', ['التاريخ', 'الحساب', 'رقم القيد', 'البيان', 'وارد', 'منصرف'], (await this.movements(holders, from, to, account)).map((row) => [row.date, row.account, row.entry_number, row.description, row.in, row.out]), period);
    return this.exports.table('أرصدة الخزائن والبنوك', 'cash_balances', ['الحساب', 'النوع', 'الفرع', 'رصيد أول المدة', 'وارد', 'منصرف', 'رصيد آخر المدة'], (await this.balances(holders, from, to)).map((row) => [row.name, row.kind_label, row.branch, row.opening, row.in, row.out, row.closing]), period);
  }

  @Post('transfers') @RequirePermission('finance.treasury.create')
  async transfer(@Res() _res: Response) {
    await this.scope.mayWrite();
    const linked = (await this.ledger.linked(context().db, currentUser().tenantId, null)).map((bank) => String(bank.id));
    const side = nullable((value, label) => (linked.includes(text(value)) ? null : `قيمة ${label} غير مدعومة.`));
    const body = await validForm({
      from_bank_account_id: side, to_bank_account_id: side, amount: required(every(amount(-Infinity, LARGEST), positive)), transfer_date: required(date), reference: upTo(100), project_id: nullable(this.scope.among('projects')), cost_center_id: idIn(this.scope, 'cost_centers'), notes: upTo(1000),
    });
    const data = readForm<cash_transfers>(body, { from_bank_account_id: 'id', to_bank_account_id: 'id', amount: 'number', transfer_date: 'day', reference: 'text', project_id: 'id', cost_center_id: 'id', notes: 'text' });
    await onField('error', () => this.records.transaction((work) => this.papers.addTransfer(work, data)));
    return this.web.back({ success: 'تم تسجيل الحركة' });
  }
  @Delete('transfers/:id') @RequirePermission('finance.treasury.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.scope.find<cash_transfers>('cash_transfers', id);
    await this.scope.mayWrite(row);
    await onField('error', () => this.records.transaction((work) => this.papers.removeTransfer(work, row)));
    return this.web.back({ success: 'تم حذف الحركة وعكس قيدها' });
  }
}
