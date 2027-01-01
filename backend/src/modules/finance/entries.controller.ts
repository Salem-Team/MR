import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { expenses, invoices, journal_entries, journal_entry_lines, Prisma, payments } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { ActivityService } from '../../common/activity.service';
import { context, currentUser, web } from '../../common/context';
import { Exports } from '../../common/exports.service';
import { Cell, dayIn, numberIn, words, wordsOrNull, wrong } from '../../common/imports.service';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { amount, atLeast, date, eachOf, every, integer, list, nullable, oneOf, parseDay, required, say, string, text, validForm } from '../../common/fields';
import { float, round, sum } from '../../common/numbers';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { all, Sql } from '../clients/client-scope';
import { ClientRecords, Tx, Work } from '../clients/records.service';
import { asked, contains } from '../inventory/lookups';
import { paymentMethods, REVERSAL } from './books';
import { ownOrShared } from './chart.service';
import { EntryLine, LedgerService, Rejected } from './ledger.service';
import { PaperPostings } from './paper-postings.service';
import { FinanceSheets } from './finance-sheets.service';
import { askedDay, FinanceLists } from './lists';
import { YEAR_CLOSE } from './year-close.service';

const { sql, raw } = Prisma;
const [DASHBOARD, VIEW, EDIT] = ['finance.dashboard.view', 'finance.journal_entries.view', 'finance.journal_entries.edit'];
const HOME = '/finance/journal-entries';
const LARGEST = 9_999_999_999_999;
const STATUSES: Record<string, string> = { draft: 'مسودة', posted: 'مرحل' };
/** The paper behind an automatic entry, and the states in which it has no entry. */
const PAPERS: Record<string, [table: string, ...idle: string[]]> = {
  expense: ['expenses', 'draft', 'pending', 'rejected', 'cancelled'], expense_payment: ['expenses', 'draft', 'pending', 'rejected', 'cancelled'], 'App\\Models\\CustodyExpense': ['custody_expenses', 'draft', 'pending', 'rejected', 'cancelled'],
  invoice: ['invoices', 'draft', 'cancelled'], payment: ['payments', 'pending', 'processing', 'failed', 'refunded', 'cancelled'], client_file_invoice_payment: ['client_file_invoice_payments', 'cancelled'], salary: ['salaries', 'cancelled'],
  supplier_payment: ['supplier_payments', 'cancelled'], supplier_invoice: ['supplier_invoices', 'cancelled'], liability: ['liabilities', 'cancelled'], liability_payment: ['liability_payments', 'cancelled'], cash_transfer: ['cash_transfers', 'cancelled'],
  cheque: ['cheques', 'cancelled'], bank_instrument: ['bank_instrument_movements', 'cancelled'], progress_claim: ['progress_claims', 'cancelled'], progress_claim_retention: ['progress_claims', 'cancelled'], trip: ['trips', 'cancelled'],
  stock_receipt: ['stock_movements', 'cancelled'], stock_adjustment: ['stock_movements', 'cancelled'], stock_issue: ['stock_movements', 'cancelled'],
};
const refuse = (field: string, message: string): never => { throw new ValidationError({ [field]: [message] }); };
type Written = Omit<EntryLine, 'debit_amount' | 'credit_amount'> & { debit_amount: number; credit_amount: number };
interface Manual { day: Date; description: string; narration: string | null; branch: bigint | null | undefined; lines: Written[] }

const SHEET = ['رقم القيد', 'التاريخ', 'البيان', 'رقم الحساب', 'مدين', 'دائن', 'مركز التكلفة', 'بيان السطر'];

/** Entries written by hand or read from a sheet. Entries made from a paper stay in Laravel. */
@Controller('finance/journal-entries')
@Screen('signed-in')
@RequirePermission(DASHBOARD, VIEW)
export class EntriesController {
  constructor(private readonly web: WebService, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly ledger: LedgerService, private readonly activity: ActivityService, private readonly exports: Exports, private readonly sheets: FinanceSheets, private readonly postings: PaperPostings) {}
  private get scope() { return this.lists.scope; }

  private async count(table: string, where: Sql = sql`true`) { return Number((await context().db.$queryRaw<{ n: bigint }[]>`select count(*) as n from ${raw(table)} t where ${this.scope.rows(table, 't')} and ${where}`)[0]!.n); }
  private unbooked = (type: string) => sql`not exists (select 1 from journal_entries e where e.reference_id = t.id and e.reference_type = ${type} and ${this.scope.rows('journal_entries', 'e')})`;

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const perPage = perPageOf(req, 15);
    const [search, status, from, to] = [asked('search'), asked('status'), askedDay('date_from'), askedDay('date_to')];
    const { rows, total } = await this.lists.page<journal_entries>('journal_entries', all(
      this.scope.rows('journal_entries', 't'), this.scope.limit('journal_entries', await this.scope.current(), 't'), search ? contains(search, 't.entry_number', 't.description', 't.narration') : sql`true`, status ? sql`t.status = ${status}` : sql`true`,
      from ? sql`t.entry_date >= ${from}::date` : sql`true`, to ? sql`t.entry_date <= ${to}::date` : sql`true`,
    ), this.lists.sorted(['entry_number', 'entry_date', 'description', 'total_debit', 'total_credit', 'status', 'entry_type'], sql`t.entry_date desc, t.id desc`), perPage);
    const methods = await paymentMethods(rows.map((row) => row.id));
    const [paid, spent] = [sql`t.status = 'paid' and ${this.unbooked('invoice')}`, sql`t.status in ('approved', 'paid') and ${this.unbooked('expense')}`];
    const [posted] = await context().db.$queryRaw<{ total: Prisma.Decimal | null }[]>`select sum(t.total_debit) as total from journal_entries t where ${this.scope.rows('journal_entries', 't')} and t.status = 'posted'`;
    return this.web.page('Finance/JournalEntries/Index', {
      entries: paginate(req, rows.map((row) => ({
        id: row.id, entry_number: row.entry_number, entry_date: dayText(row.entry_date), description: row.description, status: row.status, entry_type: row.entry_type, total_debit: row.total_debit.toFixed(2), total_credit: row.total_credit.toFixed(2),
        payment_method_label: methods.get(row.id) ?? null,
      })), total, perPage),
      stats: {
        total_entries: await this.count('journal_entries'), draft_entries: await this.count('journal_entries', sql`t.status = 'draft'`), posted_entries: await this.count('journal_entries', sql`t.status = 'posted'`), total_amount: posted!.total?.toFixed(2) ?? 0,
        pending_invoices: await this.count('invoices', sql`t.status in ('sent', 'draft')`), pending_payments: await this.count('payments', sql`t.status = 'pending'`), pending_expenses: await this.count('expenses', sql`t.status = 'pending'`),
        auto_entries_available: (await this.count('invoices', paid)) + (await this.count('payments', sql`t.status = 'completed' and ${this.unbooked('payment')}`)) + (await this.count('expenses', spent)),
      },
      suggestedEntries: await this.suggested(paid, spent), filters: filtersOf(req, ['search', 'status', 'date_from', 'date_to', 'sort', 'direction']), can: this.lists.can('journal_entries'),
    });
  }

  /** Papers that should have an entry and have none. */
  private async suggested(paid: Sql, spent: Sql) {
    const { db } = context();
    const find = (table: string, columns: string, where: Sql) => db.$queryRaw<{ id: bigint; number: string; about: string | null; total: Prisma.Decimal; day: Date | null }[]>`select t.id, ${raw(columns)} from ${raw(table)} t where ${this.scope.rows(table, 't')} and ${where} order by t.id limit 5`;
    const [invoices, expenses] = [await find('invoices', 't.invoice_number as number, t.client_name as about, t.total, coalesce(t.paid_date, t.invoice_date) as day', paid), await find('expenses', 't.expense_number as number, t.description as about, t.amount as total, t.expense_date as day', spent)];
    const sides = (debit: string, credit: string, value: string) => [{ account_name: debit, debit_amount: value, credit_amount: 0 }, { account_name: credit, debit_amount: 0, credit_amount: value }];
    return [
      ...invoices.map((row) => ({ type: 'invoice', source_id: row.id, title: `قيد فاتورة #${row.number}`, description: `تسجيل إيراد من ${row.about ?? ''}`, amount: row.total.toFixed(2), date: row.day, suggested_lines: sides('النقدية', 'إيرادات المبيعات', row.total.toFixed(2)) })),
      ...expenses.map((row) => ({ type: 'expense', source_id: row.id, title: `قيد مصروف #${row.number}`, description: row.about, amount: row.total.toFixed(2), date: row.day && dayText(row.day), suggested_lines: sides('مصروفات عامة', 'النقدية', row.total.toFixed(2)) })),
    ];
  }

  private async choices(chosen: (bigint | null)[] = []) {
    const user = currentUser();
    return {
      accounts: await this.lists.postable(), costCenters: await this.lists.costCenters(chosen), suppliers: await this.lists.names('suppliers'), clients: await this.lists.clients(), analyses: await this.lists.analyses(), branches: await this.scope.picker(),
      canLineActions: user.isSuperAdmin || user.can('finance.journal_entries.line_actions'),
    };
  }

  @Get('create') @RequirePermission(DASHBOARD, VIEW, 'finance.journal_entries.create')
  async create(@Res() _res: Response) { return this.web.page('Finance/JournalEntries/Create', { ...(await this.choices()), entryNumber: await this.ledger.nextNumber(context().db) }); }

  private find = (id: string) => this.scope.find<journal_entries>('journal_entries', id);
  private async lines(entry: journal_entries) {
    const rows = await context().db.$queryRaw<(journal_entry_lines & { account_code: string; account_name: string; center: string | null; analysis: string | null })[]>`
      select l.*, a.account_code, a.account_name, c.name as center, case when p.id is null then n.name else p.name || ' › ' || n.name end as analysis from journal_entry_lines l join chart_of_accounts a on a.id = l.account_id
      left join cost_centers c on c.id = l.cost_center_id and ${this.scope.rows('cost_centers', 'c')} left join account_analyses n on n.id = l.analysis_id and ${this.scope.rows('account_analyses', 'n')} left join account_analyses p on p.id = n.parent_id
      where l.journal_entry_id = ${entry.id} order by l.line_order, l.id`;
    return rows.map((row) => ({
      row, shown: {
        id: row.id, account_id: row.account_id, account: { account_code: row.account_code, account_name: row.account_name }, description: row.description, debit_amount: float(row.debit_amount), credit_amount: float(row.credit_amount), notes: row.notes, line_order: row.line_order,
      },
    }));
  }

  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const entry = await this.find(id);
    const named = await this.lists.people([entry.created_by, entry.posted_by]);
    const person = (who: bigint | null) => { const found = named(who); return found && { name: found.name }; };
    return this.web.page('Finance/JournalEntries/Show', { entry: {
      id: entry.id, entry_number: entry.entry_number, entry_date: dayText(entry.entry_date), description: entry.description, narration: entry.narration, status: entry.status, status_label: STATUSES[entry.status] ?? entry.status,
      payment_method_label: (await paymentMethods([entry.id])).get(entry.id) ?? null, total_debit: float(entry.total_debit), total_credit: float(entry.total_credit), created_at: entry.created_at && dayText(entry.created_at), posted_at: entry.posted_at && dayText(entry.posted_at),
      approved_by: entry.approved_by, can_reverse: entry.status === 'posted' && !(await this.reversalBlocker(context().db, entry)), lines: (await this.lines(entry)).map(({ row, shown }) => ({ ...shown, cost_center_name: row.center, analysis_label: row.analysis })),
      creator: person(entry.created_by), poster: person(entry.posted_by),
    } });
  }

  @Get(':id/edit') @RequirePermission(DASHBOARD, VIEW, EDIT)
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const entry = await this.find(id);
    if (entry.status === 'posted') {
      web().session.flashErrors({ edit: ['لا يمكن تعديل القيود المرحلة'] });
      return this.web.redirect(`${HOME}/${entry.id}`);
    }
    const lines = await this.lines(entry);
    return this.web.page('Finance/JournalEntries/Edit', {
      entry: {
        id: entry.id, entry_number: entry.entry_number, entry_date: dayText(entry.entry_date), description: entry.description, narration: entry.narration, branch_id: entry.branch_id, status: entry.status,
        lines: lines.filter(({ row }) => !row.is_tax_line).map(({ row, shown }) => ({
          ...shown, cost_center_id: row.cost_center_id, supplier_id: row.supplier_id, client_id: row.client_id, analysis_id: row.analysis_id, tax_rate: row.tax_rate && Number(row.tax_rate), tax_amount: row.tax_amount && Number(row.tax_amount),
        })),
      }, ...(await this.choices(lines.map(({ row }) => row.cost_center_id))),
    });
  }

  @Post() @RequirePermission(DASHBOARD, VIEW, 'finance.journal_entries.create')
  async store(@Res() _res: Response) {
    await this.scope.mayWrite();
    await this.add();
    return this.web.redirect(HOME, { success: 'تم إنشاء القيد بنجاح' });
  }
  private async add() {
    const form = await this.form();
    await this.records.transaction(async (work) => {
      const lines = await this.balanced(work, form.lines);
      const period = await this.ledger.assertOpen(work, form.day, 'entry_date');
      const branch = form.branch ?? (await this.ledger.branchOfDraft(work.tx, lines));
      await this.ledger.draft(work, { entry_date: form.day, description: form.description, narration: form.narration, branch_id: branch, entry_type: 'Manual', fiscal_period_id: period.id }, await this.ledger.lined(work.tx, lines, branch));
    });
  }

  @Get('import/template') @RequirePermission(DASHBOARD, 'finance.journal_entries.create')
  template(@Res() _res: Response) {
    const row = (account: string, debit: number | '', credit: number | '') => [1, this.lists.today(), 'قيد افتتاحي', account, debit, credit, '', ''];
    return this.exports.sheets('journal-entries-template', [{ title: 'قيود اليومية', columns: SHEET, rows: [row('1100', 1000, ''), row('3100', '', 1000)] }]);
  }

  /** Rows under one number are one entry, a draft to be looked at and then posted. */
  @Post('import') @RequirePermission(DASHBOARD, 'finance.journal_entries.create')
  async import(@Res() _res: Response) {
    await this.scope.mayWrite();
    return this.sheets.file.run(SHEET.length, async (lines, errors) => {
      const first = new Map<string, number>(); const entries = new Map<number, [number, Cell[]][]>();
      for (const [line, cells] of lines) {
        if (cells[0] === null) { errors.push(`الصف ${line}: رقم القيد مطلوب`); continue; }
        const at = first.get(words(cells[0])) ?? line;
        first.set(words(cells[0]), at);
        entries.set(at, [...(entries.get(at) ?? []), [line, cells]]);
      }
      let count = 0;
      await this.sheets.file.each(entries, errors, async (rows) => {
        const [, head] = rows[0]!; const day = dayIn(head[1]);
        const written = [];
        for (const [line, cells] of rows) {
          if (cells[1] !== null && dayIn(cells[1]) !== day) wrong(`تاريخ الصف ${line} مختلف عن باقي القيد`);
          written.push({ account_id: await this.sheets.accountOf(cells[3]), debit_amount: numberIn(cells[4]), credit_amount: numberIn(cells[5]), cost_center_id: await this.sheets.centerOf(cells[6]), description: wordsOrNull(cells[7]) });
        }
        await this.sheets.row({ entry_date: day, description: wordsOrNull(head[2]), lines: written }, () => this.add());
        count += rows.length;
      });
      return count;
    }, SHEET);
  }

  private isInClosedPeriod = async (entry: journal_entries) => entry.fiscal_period_id !== null && (await this.count('fiscal_periods', sql`t.id = ${entry.fiscal_period_id} and t.status = 'Closed'`)) > 0;

  @Put(':id') @RequirePermission(DASHBOARD, VIEW, EDIT)
  async update(@Res() _res: Response, @Param('id') id: string) {
    const entry = await this.find(id);
    await this.scope.mayWrite(entry);
    if (entry.status === 'posted') refuse('update', 'لا يمكن تعديل القيود المرحلة');
    if (await this.isInClosedPeriod(entry)) refuse('update', 'لا يمكن تعديل قيود في فترة محاسبية مغلقة');
    const form = await this.form();
    await this.records.transaction(async (work) => {
      const { tx } = work;
      const current = await this.hold(tx, entry);
      if (current.status === 'posted') refuse('update', 'لا يمكن تعديل القيود المرحلة');
      const lines = await this.balanced(work, form.lines);
      // A draft leaves no closed period, and enters none.
      if ((await this.ledger.periodOf(tx, current.entry_date))?.status === 'Closed') await this.ledger.assertOpen(work, current.entry_date, 'entry_date');
      const period = await this.ledger.assertOpen(work, form.day, 'entry_date');
      const branch = form.branch === undefined ? current.branch_id : form.branch;
      await this.ledger.rewrite(work, current, { fiscal_period_id: period.id, entry_date: form.day, description: form.description, narration: form.narration, branch_id: branch }, await this.ledger.lined(tx, lines, branch));
    });
    return this.web.redirect(HOME, { success: 'تم تحديث القيد بنجاح' });
  }
  @Patch(':id') @RequirePermission(DASHBOARD, VIEW, EDIT)
  patch(@Res() res: Response, @Param('id') id: string) { return this.update(res, id); }

  /** The entry as it stands once nobody else is changing it. */
  private async hold(tx: Tx, { id }: journal_entries): Promise<journal_entries> {
    await tx.$queryRaw`select id from journal_entries where id = ${id} for update`;
    return tx.journal_entries.findUniqueOrThrow({ where: { id } });
  }

  @Delete(':id') @RequirePermission(DASHBOARD, VIEW, 'finance.journal_entries.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const entry = await this.find(id);
    await this.scope.mayWrite(entry);
    if (await this.isInClosedPeriod(entry)) refuse('delete', entry.status === 'posted' ? 'لا يمكن حذف القيود المرحلة' : 'لا يمكن حذف قيود في فترة محاسبية مغلقة');
    await this.records.transaction(async (work) => {
      const current = await this.hold(work.tx, entry);
      if (current.status === 'posted') refuse('delete', 'لا يمكن حذف القيود المرحلة');
      await work.tx.journal_entries.delete({ where: { id: entry.id } });
      this.ledger.auditEntry(work, entry, 'deleted', this.ledger.shown(current), null, 'تم حذف قيد محاسبي');
    });
    return this.web.redirect(HOME, { success: 'تم حذف القيد بنجاح' });
  }

  /** Brings the entry of a paper in line with it, if it is not already. */
  @Post('from-transaction') @RequirePermission(DASHBOARD, 'finance.journal_entries.create')
  async fromPaper(@Res() _res: Response) {
    const body = await validForm({ type: required(oneOf('invoice', 'payment', 'expense')), source_id: required(integer) });
    const id = text(body.source_id);
    try {
      if (body.type === 'invoice') {
        const row = await this.scope.find<invoices>('invoices', id);
        await this.records.transaction((work) => this.postings.invoice(work, row, false));
      } else if (body.type === 'payment') {
        const row = await this.scope.find<payments>('payments', id);
        await this.records.transaction((work) => this.postings.payment(work, row, false));
      } else {
        const row = await this.scope.find<expenses>('expenses', id);
        await this.records.transaction((work) => this.postings.expense(work, row, false, false));
      }
    } catch (error) {
      if (error instanceof Rejected || error instanceof ValidationError) return this.web.json({ message: error.message }, 422);
      if (error instanceof NotFound) return this.web.json({ message: 'المستند غير موجود' }, 422);
      throw error;
    }
    return this.web.json({ message: 'تم إنشاء وترحيل القيد بنجاح' }, 200);
  }

  @Post(':id/post') @RequirePermission(DASHBOARD, EDIT)
  async post(@Res() _res: Response, @Param('id') id: string) {
    const entry = await this.find(id);
    await this.scope.mayWrite(entry);
    if (entry.status === 'posted') refuse('post', 'القيد مرحل بالفعل');
    if (round(Number(entry.total_debit) - Number(entry.total_credit)) !== 0) refuse('post', 'القيد غير متوازن');
    if (await this.isInClosedPeriod(entry)) refuse('post', 'لا يمكن ترحيل قيود في فترة محاسبية مغلقة');
    try {
      await this.records.transaction((work) => this.ledger.postDraft(work, entry));
    } catch (error) {
      if (error instanceof Rejected) refuse('post', error.message);
      if (error instanceof ValidationError) refuse('post', Object.values((error.getResponse() as { errors: Record<string, string[]> }).errors)[0]![0]!);
      throw error;
    }
    return this.web.back({ success: 'تم ترحيل القيد بنجاح' });
  }

  @Post(':id/approve') @RequirePermission(DASHBOARD, EDIT)
  async approve(@Res() _res: Response, @Param('id') id: string) {
    const entry = await this.find(id);
    await this.scope.mayWrite(entry);
    const now = this.records.now();
    const userId = currentUser().id;
    await this.records.transaction(async (work) => {
      if ((await this.hold(work.tx, entry)).approved_by !== null) refuse('approve', 'القيد موافق عليه بالفعل');
      await work.tx.journal_entries.update({ where: { id: entry.id }, data: { approved_by: userId, approved_at: now, updated_at: now } });
      const type = 'App\\Models\\Finance\\JournalEntry';
      work.after.push(() => this.activity.audit({ type, id: entry.id, action: 'updated', before: { approved_by: null }, after: { approved_by: Number(userId) }, description: 'تمت الموافقة على القيد' }));
      this.ledger.auditEntry(work, entry, 'approved', { approved_by: null }, { approved_by: Number(userId), approved_at: this.records.iso(now) }, 'تمت الموافقة على القيد');
    });
    return this.web.back({ success: 'تم الموافقة على القيد بنجاح' });
  }

  /** Why an entry may not be reversed from here. */
  private async reversalBlocker(tx: Tx, entry: journal_entries): Promise<string | null> {
    if (entry.reference_type === REVERSAL) return 'هذا قيد عكسي ولا يمكن عكسه';
    if (entry.reference_type === YEAR_CLOSE) return 'قيد إقفال سنة: ألغِ إقفال السنة من صفحة الفترات المالية';
    const found = (await tx.$queryRaw<{ status: string }[]>`select r.status from journal_entries r where ${this.scope.rows('journal_entries', 'r')} and r.reference_type = ${REVERSAL} and r.reference_id = ${entry.id}`).map((row) => row.status);
    if (found.includes('posted')) return 'القيد معكوس بالفعل';
    if (found.includes('draft')) return 'يوجد قيد عكسي مسودة لهذا القيد، رحّله أو احذفه أولاً';
    return (await this.sourceStands(tx, entry)) ? 'هذا قيد تلقائي من مستند ما زال قائماً؛ ألغِه من المصدر' : null;
  }
  /** Reversing an automatic entry here would leave its paper standing without one. */
  private async sourceStands(tx: Tx, entry: journal_entries): Promise<boolean> {
    const [table, ...idle] = PAPERS[entry.reference_type ?? ''] ?? [];
    if (!table || entry.reference_id === null) return false;
    const [paper] = await tx.$queryRaw<{ status?: string; deleted_at?: Date | null }[]>`select * from ${raw(table)} where id = ${entry.reference_id}`;
    return paper !== undefined && !paper.deleted_at && !idle.includes(paper.status ?? '');
  }

  @Post(':id/reverse') @RequirePermission(DASHBOARD, EDIT)
  async reverse(@Res() _res: Response, @Param('id') id: string) {
    const entry = await this.find(id);
    await this.scope.mayWrite(entry);
    if (entry.status !== 'posted') refuse('reverse', 'يمكن عكس القيود المرحلة فقط');
    const { reason } = await validForm({ reason: required(string(500)) });
    const made = await this.records.transaction(async (work) => {
      const blocker = await this.reversalBlocker(work.tx, await this.hold(work.tx, entry));
      if (blocker) refuse('reverse', blocker);
      return this.ledger.reverse(work, entry, false, text(reason));
    });
    return this.web.redirect(`${HOME}/${made.id}`, { success: 'تم عكس القيد وترحيل القيد العكسي' });
  }

  private async form(): Promise<Manual> {
    const locked = this.scope.locked();
    const { among, chosen } = this.scope;
    const usable = sql`t.is_active and (not exists (select 1 from chart_of_accounts c where c.parent_account_id = t.id and c.deleted_at is null) or exists (select 1 from journal_entry_lines l where l.account_id = t.id))`;
    const needed: Record<string, string> = {};
    const body = await validForm((sent) => {
      const keys = typeof sent.lines === 'object' ? Object.keys(sent.lines ?? {}) : [];
      for (const key of keys) needed[`lines.${key}.account_id`] = `اختر الحساب في السطر ${Number(key) + 1}`;
      return {
        entry_date: required(date), description: required(string(1000)), narration: nullable(string()), branch_id: nullable(among('branches', locked === null ? undefined : sql`t.id = ${locked}`)), lines: required(every(list, atLeast(2))),
        ...Object.fromEntries(keys.map((key) => [`lines.${key}.account_id`, required(say(`حساب السطر ${Number(key) + 1} غير نشط أو حساب عام تحته حسابات فرعية؛ اختر حساباً فرعياً`, chosen('chart_of_accounts', usable)))])),
        ...eachOf(sent, 'lines', {
          description: () => nullable(string(500)), debit_amount: () => nullable(amount(0, LARGEST)), credit_amount: () => nullable(amount(0, LARGEST)), notes: () => nullable(string(500)), cost_center_id: () => nullable(chosen('cost_centers')),
          supplier_id: () => nullable(among('suppliers')), client_id: () => nullable(among('clients')), analysis_id: () => nullable(integer), tax_rate: () => nullable(amount(0, 100)), tax_amount: () => nullable(amount(0, LARGEST)),
        }),
      };
    }, needed);
    const lines = Object.entries(body.lines as Record<string, Record<string, unknown>>).map(([key, line]): Written => {
      // Rounded before it is added up, as the column keeps two places.
      const [debit, credit] = [round(Number(line.debit_amount ?? 0)), round(Number(line.credit_amount ?? 0))];
      if (debit > 0 && credit > 0) refuse(`lines.${key}`, 'لا يمكن أن يحتوي السطر على مدين ودائن في نفس الوقت');
      if (debit === 0 && credit === 0) refuse(`lines.${key}`, 'يجب أن يحتوي السطر على مبلغ مدين أو دائن');
      const rate = Number(line.tax_rate ?? 0);
      const tax = round(Number(line.tax_amount ?? 0) || ((debit || credit) * rate) / 100);
      return {
        account_id: idOf(line.account_id)!, description: text(line.description), debit_amount: debit, credit_amount: credit, notes: text(line.notes), cost_center_id: idOf(line.cost_center_id), supplier_id: idOf(line.supplier_id), client_id: idOf(line.client_id),
        analysis_id: idOf(line.analysis_id), tax_rate: rate || null, tax_amount: tax || null, is_tax_line: false,
      };
    });
    return { day: parseDay(body.entry_date)!, description: text(body.description), narration: body.narration ? text(body.narration) : null, branch: 'branch_id' in body ? idOf(body.branch_id) : undefined, lines };
  }

  /** Adds a line on the tax account for every line with tax, on the same side: the line itself is net. */
  private async balanced(work: Work, lines: Written[]): Promise<Written[]> {
    const taxes: Written[] = [];
    for (const line of lines) {
      if (!line.tax_amount) continue;
      const isDebit = line.debit_amount > 0;
      const account = await this.taxAccount(work, isDebit);
      taxes.push({
        account_id: account.id, description: `ضريبة - ${line.description}`, debit_amount: isDebit ? Number(line.tax_amount) : 0, credit_amount: isDebit ? 0 : Number(line.tax_amount), notes: '',
        cost_center_id: account.cost_center_policy === 'not_accepted' ? null : line.cost_center_id ?? null, is_tax_line: true,
      });
    }
    const whole = [...lines, ...taxes].map((line, index) => ({ ...line, line_order: index + 1 }));
    if (round(sum(whole.map((line) => line.debit_amount)) - sum(whole.map((line) => line.credit_amount))) !== 0) refuse('lines', 'يجب أن يكون إجمالي المدين مساوياً لإجمالي الدائن');
    return whole;
  }
  /** The tax account named in the chart, else the one invoices use. */
  private taxAccount = async (work: Work, isDebit: boolean) => (await work.tx.chart_of_accounts.findFirst({
    where: { ...ownOrShared(), deleted_at: null, is_active: true, account_type: { in: ['assets', 'liabilities'] }, AND: [{ account_name: { contains: 'ضريب' } }, { account_name: { contains: isDebit ? 'مدخلات' : 'مخرجات' } }] }, orderBy: { account_code: 'asc' },
  })) ?? this.ledger.systemAccount(work, isDebit ? 'vat_input' : 'vat_output');
}
