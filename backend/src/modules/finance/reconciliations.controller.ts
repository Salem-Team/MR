import { Controller, Delete, Get, Param, Post, Res } from '@nestjs/common';
import { bank_accounts, bank_statement_lines, Prisma, reconciliations } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { NOT_FOUND_MESSAGE, ValidationError } from '../../common/errors';
import { amount, called, Check, date, integer, nullable, oneOf, parseDay, plainForm, required, string, text, validForm } from '../../common/fields';
import { dayIn, Imports, numberIn, words, wrong } from '../../common/imports.service';
import { float, round, sum } from '../../common/numbers';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { all } from '../clients/client-scope';
import { ClientRecords, Tx } from '../clients/records.service';
import { asked, minutes } from '../inventory/lookups';
import { addDays, Day, daysBetween } from './days';
import { askedDay, FinanceLists } from './lists';
import { money, PapersService } from './papers.service';
import { idIn, readForm, upTo } from './paper-form';

const { sql, raw } = Prisma;
const [DASHBOARD, VIEW, CREATE] = ['finance.dashboard.view', 'finance.reconciliations.view', 'finance.reconciliations.create'];
const HOME = '/finance/reconciliations';
const SORTS = ['reconciliation_type', 'reconciliation_date', 'system_balance', 'actual_balance', 'difference', 'status'];
const ENTITIES: Record<string, string> = { Bank: 'App\\Models\\Finance\\BankAccount', Customer: 'App\\Models\\Client', Account: 'App\\Models\\Finance\\ChartOfAccount' };
/** A movement and its line on the statement may be this many days apart. */
const WINDOW_DAYS = 3;
const number = amount(-Infinity, Infinity);
interface Movement { id: bigint; date: Day; entry_number: string; description: string | null; amount: number }

/** The books against what the bank says. */
@Controller('finance/reconciliations')
@Screen('signed-in')
@RequirePermission(DASHBOARD, VIEW)
export class ReconciliationsController {
  constructor(private readonly web: WebService, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly papers: PapersService, private readonly sheets: Imports) {}
  private get scope() { return this.lists.scope; }
  private find = (id: string) => this.scope.find<reconciliations>('reconciliations', id);

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const [perPage, type, status, from, to, sort] = [perPageOf(req, 15), asked('type'), asked('status'), askedDay('date_from'), askedDay('date_to'), asked('sort')];
    const { rows, total } = await this.lists.page<reconciliations>('reconciliations', all(
      this.scope.rows('reconciliations', 't'), type ? sql`t.reconciliation_type = ${type}` : sql`true`, status ? sql`t.status = ${status}` : sql`true`, from ? sql`t.reconciliation_date >= ${from}::date` : sql`true`, to ? sql`t.reconciliation_date <= ${to}::date` : sql`true`,
    ), sql`${SORTS.includes(sort) ? sql`t.${raw(sort)} ${raw(asked('direction') === 'asc' ? 'asc' : 'desc')}, ` : Prisma.empty}t.reconciliation_date desc, t.id desc`, perPage);
    const person = await this.lists.people(rows.map((row) => row.reconciled_by));
    const account = await this.lists.named<object & { id: bigint }>('chart_of_accounts', 'id, account_code, account_name', rows.map((row) => row.account_id));
    const { total: count, Pending, Reconciled, 'Adjustments Needed': wrong } = (await this.lists.states('reconciliations', 'Pending', 'Reconciled', 'Adjustments Needed')) as Record<string, number>;
    return this.web.page('Finance/Reconciliations/Index', {
      reconciliations: paginate(req, rows.map((row) => ({
        ...this.lists.clientScope.plain(row), reconciliation_date: dayText(row.reconciliation_date), system_balance: row.system_balance.toFixed(2), actual_balance: row.actual_balance.toFixed(2), difference: row.difference.toFixed(2), reconciled_by: person(row.reconciled_by), account: account(row.account_id),
      })), total, perPage),
      stats: { total_reconciliations: count, pending: Pending, reconciled: Reconciled, needs_adjustment: wrong }, filters: filtersOf(req, ['type', 'status', 'date_from', 'date_to']),
    });
  }

  @Get('create') @RequirePermission(DASHBOARD, VIEW, CREATE)
  async create(@Res() _res: Response) {
    const { type: sent } = web().req.query;
    const type = typeof sent === 'string' ? asked('type') || null : 'Bank';
    const { db } = context();
    const load: Record<string, () => Promise<object[]>> = {
      Bank: async () => (await db.$queryRaw<{ balance: Prisma.Decimal }[]>`select t.id, t.account_name, t.bank_name, t.balance from bank_accounts t where ${this.scope.rows('bank_accounts', 't')} and t.status = 'active' order by t.id`).map((row) => ({ ...row, balance: row.balance.toFixed(2) })),
      Customer: () => db.$queryRaw`select t.id, t.name, t.email from clients t where ${this.scope.rows('clients', 't')} order by t.id`,
      Account: async () => (await db.$queryRaw<{ current_balance: Prisma.Decimal }[]>`select t.id, t.account_code, t.account_name, t.current_balance from chart_of_accounts t where ${this.scope.rows('chart_of_accounts', 't')} and t.is_active order by t.id`).map((row) => ({ ...row, current_balance: row.current_balance.toFixed(2) })),
    };
    return this.web.page('Finance/Reconciliations/Create', { type, entities: type !== null && type in load ? await load[type]!() : [] });
  }

  /** The balance in the books on a day, for a bank that follows them. */
  private async bookBalance(tx: Tx, type: string, id: bigint | null, day: Day): Promise<number | null> {
    const [bank] = type === 'Bank' && id !== null ? await tx.$queryRaw<bank_accounts[]>`select t.* from bank_accounts t where ${this.scope.rows('bank_accounts', 't')} and t.id = ${id}` : [];
    if (!bank || !(await this.papers.followsBooks(tx, bank))) return null;
    const [after] = await tx.$queryRaw<{ net: Prisma.Decimal | null }[]>`select sum(l.debit_amount - l.credit_amount) as net from journal_entry_lines l join journal_entries e on e.id = l.journal_entry_id where ${this.scope.rows('journal_entries', 'e')} and l.account_id = ${bank.account_id} and e.status = 'posted' and e.entry_date > ${day}::date`;
    return round((await this.papers.bookBalance(tx, bank)) - Number(after!.net ?? 0));
  }
  @Post() @RequirePermission(DASHBOARD, VIEW, CREATE)
  async store(@Res() _res: Response) {
    await this.scope.mayWrite();
    const body = await validForm({
      reconciliation_type: required(oneOf('Bank', 'Customer', 'Vendor', 'Account')), reconciliation_date: required(date), entity_type: nullable(string()), entity_id: nullable(integer), account_id: idIn(this.scope, 'chart_of_accounts'), system_balance: nullable(number), actual_balance: required(number), notes: nullable(string()),
    });
    const given = readForm<reconciliations>(body, { reconciliation_type: 'text', reconciliation_date: 'day', entity_type: 'text', entity_id: 'id', account_id: 'id', notes: 'text' });
    const { reconciliation_type: type, entity_id: entity } = given as reconciliations;
    if (entity && type in ENTITIES) given.entity_type = ENTITIES[type]!;
    await this.records.transaction(async ({ tx }) => {
      const [system, actual] = [(await this.bookBalance(tx, type, entity ?? null, dayText(given.reconciliation_date as Date))) ?? round(float(body.system_balance)), round(float(body.actual_balance))];
      const difference = round(actual - system);
      const { created_by: _nobody, ...row } = this.papers.stamped({ ...given, system_balance: system, actual_balance: actual, difference, status: Math.abs(difference) > 0.01 ? 'Adjustments Needed' : 'Pending' });
      await tx.reconciliations.create({ data: row as Prisma.reconciliationsUncheckedCreateInput });
    });
    return this.web.redirect(HOME, { success: 'تم إنشاء التسوية بنجاح' });
  }

  // The bank's statement, matched with the movements in the books

  /** The bank's account in the chart. */
  private accountOf = async (tx: Tx, { reconciliation_type: type, entity_id: id }: reconciliations) =>
    (type === 'Bank' && id !== null ? (await tx.$queryRaw<{ account_id: bigint | null }[]>`select t.account_id from bank_accounts t where ${this.scope.rows('bank_accounts', 't')} and t.id = ${id}`)[0]?.account_id : null) ?? null;
  private linesOf = (tx: Tx, { id }: reconciliations) => tx.bank_statement_lines.findMany({ where: { reconciliation_id: id }, orderBy: [{ line_date: 'asc' }, { id: 'asc' }] });
  /** Movements no line is matched with, from a little before the first line to the day of the reconciliation. */
  private async free(tx: Tx, row: reconciliations, lines: bank_statement_lines[]): Promise<Movement[]> {
    const account = await this.accountOf(tx, row);
    if (account === null || !lines.length) return [];
    const rows = await tx.$queryRaw<{ id: bigint; day: Date; entry_number: string; description: string | null; amount: Prisma.Decimal }[]>`
      select l.id, e.entry_date as day, e.entry_number, case when coalesce(l.description, '') in ('', '0') then e.description else l.description end as description, l.debit_amount - l.credit_amount as amount
      from journal_entry_lines l join journal_entries e on e.id = l.journal_entry_id where ${this.scope.rows('journal_entries', 'e')} and l.account_id = ${account} and e.status = 'posted' and e.entry_date between ${addDays(dayText(lines[0]!.line_date), -WINDOW_DAYS)}::date and ${dayText(row.reconciliation_date)}::date
        and not exists (select 1 from bank_statement_lines b where b.journal_entry_line_id = l.id) order by e.entry_date, l.id`;
    return rows.map(({ day, amount: value, ...rest }) => ({ id: rest.id, date: dayText(day), entry_number: rest.entry_number, description: rest.description, amount: round(Number(value)) }));
  }
  private unmatched = (lines: bank_statement_lines[]) => round(sum(lines.filter((line) => line.journal_entry_line_id === null).map((line) => Number(line.amount))));

  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    const { db } = context();
    let statement = null;
    if ((await this.accountOf(db, row)) !== null) {
      const lines = await this.linesOf(db, row);
      const movements = await this.free(db, row, lines);
      const [ours, book] = [this.unmatched(lines), round(sum(movements.map((one) => one.amount)))];
      const ids = lines.flatMap((line) => line.journal_entry_line_id ?? []);
      const matched = new Map(ids.length ? (await db.$queryRaw<{ id: bigint; day: Date; entry_number: string; description: string | null }[]>`select l.id, e.entry_date as day, e.entry_number, e.description from journal_entry_lines l join journal_entries e on e.id = l.journal_entry_id where l.id in (${Prisma.join(ids)})`).map((one) => [one.id, one]) : []);
      statement = {
        lines: lines.map((line) => {
          const movement = line.journal_entry_line_id === null ? undefined : matched.get(line.journal_entry_line_id);
          return { id: line.id, line_date: dayText(line.line_date), description: line.description, reference: line.reference, amount: Number(line.amount), matched: movement ? { date: dayText(movement.day), entry_number: movement.entry_number, description: movement.description } : null };
        }), movements, unmatched_statement: ours, unmatched_book: book, difference: round(ours - book),
      };
    }
    const by = (await this.lists.people([row.reconciled_by]))(row.reconciled_by);
    return this.web.page('Finance/Reconciliations/Show', { statement, reconciliation: {
      id: row.id, reconciliation_type: row.reconciliation_type, reconciliation_date: dayText(row.reconciliation_date), system_balance: Number(row.system_balance), actual_balance: Number(row.actual_balance), difference: Number(row.difference), status: row.status, notes: row.notes, reconciled_at: minutes(row.reconciled_at), reconciled_by: by && { name: by.name },
    } });
  }

  private refused(field: string, message: string) { web().session.flashErrors({ [field]: [message] }); return this.web.back(); }
  /** Approves it when the lines and the movements left unmatched explain the difference. */
  @Post(':id/reconcile') @RequirePermission(DASHBOARD, CREATE)
  async reconcile(@Res() _res: Response, @Param('id') id: string) {
    const found = await this.find(id);
    await this.scope.mayWrite(found);
    const refusal = await this.records.transaction(async ({ tx }) => {
      const [row] = await tx.$queryRaw<reconciliations[]>`select * from reconciliations where id = ${found.id} for update`;
      if (row!.status === 'Reconciled') return 'التسوية معتمدة بالفعل';
      const system = (await this.bookBalance(tx, row!.reconciliation_type, row!.entity_id, dayText(row!.reconciliation_date))) ?? Number(row!.system_balance);
      const difference = round(Number(row!.actual_balance) - system);
      const lines = await this.linesOf(tx, row!);
      const explained = lines.length ? this.unmatched(lines) - sum((await this.free(tx, row!, lines)).map((one) => one.amount)) : 0;
      const unexplained = round(difference - explained);
      const agreed = Math.abs(unexplained) <= 0.01;
      const now = this.records.now();
      await tx.reconciliations.update({ where: { id: row!.id }, data: { system_balance: system, difference, updated_at: now, ...(agreed && { status: 'Reconciled', reconciled_by: currentUser().id, reconciled_at: now }) } });
      return agreed ? null : `لا يمكن اعتماد التسوية: فرق غير مفسر ${money(unexplained)}`;
    });
    return refusal === null ? this.web.redirect(HOME, { success: 'تم اعتماد التسوية بنجاح' }) : this.refused('error', refusal);
  }

  /** Changes the lines of a reconciliation that is still open; one at a time, so that a movement is matched once. */
  private async change<T>(id: string, lineId: string | null, work: (tx: Tx, row: reconciliations, line: bank_statement_lines) => Promise<T>, form?: () => Promise<unknown>): Promise<T> {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    const line = lineId === null ? null : await context().db.bank_statement_lines.findUnique({ where: { id: BigInt(lineId) } });
    if (lineId !== null && !line) throw new NotFound();
    if (line && line.reconciliation_id !== row.id) throw new NotFound(NOT_FOUND_MESSAGE);
    const open = async (tx: Tx, status: string) => { if (status === 'Reconciled' || (await this.accountOf(tx, row)) === null) throw new ValidationError({ error: ['التسوية معتمدة أو الحساب البنكي غير مربوط بحساب في دليل الحسابات.'] }); };
    await open(context().db, row.status);
    await form?.();
    return this.records.transaction(async ({ tx }) => {
      const [now] = await tx.$queryRaw<reconciliations[]>`select * from reconciliations where id = ${row.id} for update`;
      await open(tx, now!.status);
      return work(tx, now!, line!);
    });
  }
  private match = (tx: Tx, id: bigint, movement: bigint | null) => tx.bank_statement_lines.updateMany({ where: { id }, data: { journal_entry_line_id: movement, updated_at: this.records.now() } });

  @Post(':id/lines') @RequirePermission(DASHBOARD, CREATE)
  async addLine(@Res() _res: Response, @Param('id') id: string) {
    let given: Partial<Record<keyof bank_statement_lines, unknown>> = {};
    const notZero: Check = (value, label) => (float(value) === 0 ? `القيمة المحددة في ${label} غير مسموح بها.` : null);
    await this.change(id, null, async (tx, row) => {
      const now = this.records.now();
      return tx.bank_statement_lines.create({ data: { ...(given as unknown as Prisma.bank_statement_linesUncheckedCreateInput), amount: round(Number(given.amount)), reconciliation_id: row.id, created_at: now, updated_at: now } });
    }, async () => {
      given = readForm<bank_statement_lines>(await validForm({ line_date: required(date), description: upTo(500), reference: upTo(100), amount: required(number, notZero) }), { line_date: 'day', description: 'text', reference: 'text', amount: 'number' });
    });
    return this.web.back({ success: 'تم إضافة سطر الكشف.' });
  }
  /** The columns: day, words, reference, money in, money out. */
  @Post(':id/lines/import') @RequirePermission(DASHBOARD, CREATE)
  async importLines(@Res() _res: Response, @Param('id') id: string) {
    const open = () => this.change(id, null, (_tx, row) => Promise.resolve(row));
    await open();
    const positive = nullable(amount(0, Infinity));
    return this.sheets.run(5, async (lines, errors) => {
      // Held until the last row is in, so nobody approves it halfway.
      const { id: reconciliation } = await open();
      return this.sheets.each(lines, errors, ([day, description, reference, received, paid]) => this.sheets.asForm({ date: dayIn(day), in: numberIn(received), out: numberIn(paid) }, async () => {
        const row = await plainForm({ date: called('التاريخ', required(date)), in: called('إيداع', positive), out: called('سحب', positive) }, { date: 'التاريخ مطلوب.' });
        const sum = round(Number(row.in ?? 0) - Number(row.out ?? 0));
        if (!sum) wrong('أدخل مبلغ إيداع أو سحب', 'in');
        const now = this.records.now();
        await context().db.bank_statement_lines.create({ data: { reconciliation_id: reconciliation, line_date: parseDay(row.date)!, description: [...words(description)].slice(0, 500).join('') || null, reference: [...words(reference)].slice(0, 100).join('') || null, amount: sum, created_at: now, updated_at: now } });
      }));
    });
  }
  /** The same amount, on the nearest day. */
  @Post(':id/auto-match') @RequirePermission(DASHBOARD, CREATE)
  async autoMatch(@Res() _res: Response, @Param('id') id: string) {
    const matched = await this.change(id, null, async (tx, row) => {
      const lines = await this.linesOf(tx, row);
      const free = new Map((await this.free(tx, row, lines)).map((one) => [one.id, one]));
      let count = 0;
      for (const line of lines.filter((one) => one.journal_entry_line_id === null)) {
        const far = (one: Movement) => Math.abs(daysBetween(dayText(line.line_date), one.date));
        const [best] = [...free.values()].filter((one) => Math.abs(one.amount - Number(line.amount)) < 0.005 && far(one) <= WINDOW_DAYS).sort((a, b) => far(a) - far(b));
        if (!best) continue;
        await this.match(tx, line.id, best.id);
        free.delete(best.id);
        count++;
      }
      return count;
    });
    return this.web.back({ success: `تمت مطابقة ${matched} سطر.` });
  }
  @Post(':id/lines/:line/match') @RequirePermission(DASHBOARD, CREATE)
  async matchLine(@Res() _res: Response, @Param('id') id: string, @Param('line') lineId: string) {
    let movement = '';
    const done = await this.change(id, lineId, async (tx, row, line) => {
      const free = await this.free(tx, row, await this.linesOf(tx, row));
      const chosen = free.find((one) => String(one.id) === movement);
      return chosen ? this.match(tx, line.id, chosen.id) : null;
    }, async () => { movement = text((await validForm({ journal_entry_line_id: required(integer) })).journal_entry_line_id); });
    return done ? this.web.back({ success: 'تمت المطابقة.' }) : this.refused('journal_entry_line_id', 'الحركة غير متاحة للمطابقة.');
  }
  @Post(':id/lines/:line/unmatch') @RequirePermission(DASHBOARD, CREATE)
  async unmatchLine(@Res() _res: Response, @Param('id') id: string, @Param('line') lineId: string) {
    await this.change(id, lineId, (tx, _row, line) => this.match(tx, line.id, null));
    return this.web.back({ success: 'تم فك المطابقة.' });
  }
  @Delete(':id/lines/:line') @RequirePermission(DASHBOARD, CREATE)
  async removeLine(@Res() _res: Response, @Param('id') id: string, @Param('line') lineId: string) {
    await this.change(id, lineId, (tx, _row, line) => tx.bank_statement_lines.deleteMany({ where: { id: line.id } }));
    return this.web.back({ success: 'تم حذف السطر.' });
  }

  /** What the books hold for a bank. Its account is looked for by name, as Laravel does. */
  @Get('bank/:id/statement')
  async bankStatement(@Res() _res: Response, @Param('id') id: string) {
    const bank = await this.scope.find<bank_accounts>('bank_accounts', id);
    const { db } = context();
    const day = askedDay('date') ?? this.lists.today();
    const [account] = await db.$queryRaw<{ id: bigint }[]>`select t.id from chart_of_accounts t where ${this.scope.rows('chart_of_accounts', 't')} and (t.account_code = '' or t.account_name like ${`%${bank.account_name}%`}) order by t.id limit 1`;
    const rows = account ? await db.$queryRaw<{ date: Date; description: string | null; debit: Prisma.Decimal; credit: Prisma.Decimal }[]>`
      select e.entry_date as date, e.description, l.debit_amount as debit, l.credit_amount as credit from journal_entry_lines l join journal_entries e on e.id = l.journal_entry_id where ${this.scope.rows('journal_entries', 'e')} and l.account_id = ${account.id} and e.status = 'posted' and e.entry_date <= ${day}::date order by l.id` : [];
    return this.web.json({ transactions: rows.map((row) => ({ date: this.lists.clientScope.iso(row.date), description: row.description, debit: row.debit.toFixed(2), credit: row.credit.toFixed(2), type: 'journal_entry' })), system_balance: bank.balance.toFixed(2) });
  }
}
