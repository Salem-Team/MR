import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { bank_accounts, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { amount, Check, date, every, nullable, oneOf, plainForm, required, say, sometimes, string, text } from '../../common/fields';
import { round } from '../../common/numbers';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { all } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { asked, contains } from '../inventory/lookups';
import { FinanceLists, Option } from './lists';
import { dayMonthYear, idIn, LARGEST, mustBeAllowed, notBefore, readForm, UNKNOWN, upTo, wholeId } from './paper-form';
import { PapersService } from './papers.service';

const { sql } = Prisma;
const [VIEW, CREATE, EDIT] = ['finance.bank_accounts.view', 'finance.bank_accounts.create', 'finance.bank_accounts.edit'];
const HOME = '/finance/bank-accounts';
const STATUSES: Record<string, string> = { active: 'نشط', inactive: 'غير نشط', closed: 'مغلق' };
const SORTS = [
  'id', 'created_at', 'updated_at', 'account_name', 'bank_name', 'account_number', 'iban', 'swift_code', 'currency', 'balance', 'opening_balance', 'status', 'opening_date', 'closing_date', 'notes', 'created_by', 'account_id', 'kind', 'branch_id',
];
const NEEDED = { account_name: 'اسم الحساب مطلوب', bank_name: 'اسم البنك مطلوب', account_number: 'رقم الحساب مطلوب', currency: 'العملة مطلوبة', opening_date: 'تاريخ الافتتاح مطلوب' };
const threeLetters: Check = (value, label) => (typeof value === 'string' && [...value].length === 3 ? null : `يجب أن يكون طول ${label} 3 حروف.`);

/** Banks and treasuries. */
@Controller('finance/bank-accounts')
@Screen('signed-in')
@RequirePermission(VIEW)
export class BankAccountsController {
  constructor(private readonly web: WebService, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly papers: PapersService) {}
  private get scope() { return this.lists.scope; }
  private find = (id: string) => this.scope.find<bank_accounts>('bank_accounts', id);

  private async shown(row: bank_accounts) {
    const { db } = context();
    const follows = await this.papers.followsBooks(db, row);
    return {
      id: row.id, account_name: row.account_name, bank_name: row.bank_name, account_number: row.account_number, iban: row.iban, swift_code: row.swift_code, currency: row.currency, balance_currency: follows ? 'EGP' : row.currency || 'EGP', balance: follows ? await this.papers.bookBalance(db, row) : Number(row.balance),
      opening_balance: Number(row.opening_balance), status: row.status, opening_date: dayText(row.opening_date), closing_date: row.closing_date && dayText(row.closing_date),
    };
  }
  private made = (row: bank_accounts) => ({ status_label: STATUSES[row.status] ?? UNKNOWN, created_at: row.created_at && dayText(row.created_at), created_at_formatted: dayMonthYear(row.created_at) });
  /** Each currency on its own: a sum of several means nothing. */
  private async balances() {
    const { db } = context();
    const totals = new Map<string, number>();
    for (const row of await db.$queryRaw<bank_accounts[]>`select t.* from bank_accounts t where ${this.scope.rows('bank_accounts', 't')} and t.status = 'active' order by t.id`) {
      const currency = (await this.papers.followsBooks(db, row)) ? 'EGP' : row.currency || 'EGP';
      totals.set(currency, round((totals.get(currency) ?? 0) + Number(row.balance)));
    }
    return [...totals].map(([currency, total]) => ({ currency, total }));
  }

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const [perPage, search, status, currency] = [perPageOf(req, 15), asked('search'), asked('status'), asked('currency')];
    const { rows, total } = await this.lists.page<bank_accounts>('bank_accounts', all(
      this.scope.rows('bank_accounts', 't'), search ? contains(search, 't.account_name', 't.bank_name', 't.account_number', 't.iban') : sql`true`, status ? sql`t.status = ${status}` : sql`true`, currency ? sql`t.currency = ${currency}` : sql`true`,
    ), this.lists.newest(SORTS), perPage);
    const branch = await this.lists.named<Option>('branches', 'id, name', rows.map((row) => row.branch_id));
    const shown = [];
    for (const row of rows) shown.push({ ...(await this.shown(row)), ...this.made(row), kind: row.kind, branch_name: branch(row.branch_id)?.name ?? null });
    return this.web.page('Finance/BankAccounts/Index', {
      bankAccounts: paginate(req, shown, total, perPage), stats: { ...(await this.lists.states('bank_accounts', ...Object.keys(STATUSES))), balances: await this.balances() }, filters: filtersOf(req, ['search', 'status', 'currency']), can: this.lists.can('bank_accounts'),
    });
  }

  private options = async () => ({ accounts: (await this.lists.accounts(sql`t.is_active and t.account_type = 'assets'`)).map(({ id, account_code, account_name }) => ({ id, account_code, account_name })), branches: await this.lists.names('branches') });
  @Get('create') @RequirePermission(VIEW, CREATE)
  async create(@Res() _res: Response) { return this.web.page('Finance/BankAccounts/Create', await this.options()); }
  @Get(':id/edit') @RequirePermission(VIEW, EDIT)
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    return this.web.page('Finance/BankAccounts/Edit', { ...(await this.options()), bankAccount: { ...(await this.shown(row)), kind: row.kind, branch_id: row.branch_id, notes: row.notes, account_id: row.account_id } });
  }
  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    return this.web.page('Finance/BankAccounts/Show', { bankAccount: { ...(await this.shown(row)), ...this.made(row), notes: row.notes } });
  }

  private async form() {
    const body = await plainForm((sent) => ({
      kind: sometimes(oneOf('bank', 'cash')), branch_id: nullable(wholeId(this.scope.among('branches'))), account_name: required(string(255)),
      // A treasury has no bank and no number.
      ...(text(sent.kind) !== 'cash' && { bank_name: required(string(255)), account_number: required(string(255)) }), iban: upTo(255), swift_code: upTo(255), currency: required(every(string(), threeLetters)), balance: nullable(amount(-LARGEST, LARGEST)), opening_balance: nullable(amount(0, LARGEST)),
      status: nullable(oneOf(...Object.keys(STATUSES))), opening_date: required(say('تاريخ الافتتاح يجب أن يكون تاريخاً صالحاً', date)),
      closing_date: nullable(every(say('تاريخ الإغلاق يجب أن يكون تاريخاً صالحاً', date), notBefore(sent.opening_date, 'تاريخ الإغلاق يجب أن يكون بعد أو يساوي تاريخ الافتتاح'))), notes: nullable(string()), account_id: idIn(this.scope, 'chart_of_accounts'),
    }), NEEDED);
    const { status, ...rest } = readForm<bank_accounts>(body, {
      kind: 'text', branch_id: 'id', account_name: 'text', ...(text(body.kind) !== 'cash' && { bank_name: 'text', account_number: 'text' }), iban: 'text', swift_code: 'text', currency: 'text', balance: 'number', opening_balance: 'number', status: 'text', opening_date: 'day', closing_date: 'day', notes: 'text',
      account_id: 'id',
    });
    // An empty balance changes nothing: it is what the bank holds, not something to clear.
    if (body.balance === null) delete rest.balance;
    return { ...rest, ...(status !== null && status !== undefined && { status }) };
  }

  @Post()
  async store(@Res() _res: Response) {
    await this.scope.mayWrite();
    const data = await this.form();
    mustBeAllowed(CREATE);
    const row = await this.records.transaction((work) => this.papers.saveBank(work, null, data));
    return this.web.redirect(`${HOME}/${row.id}`, { success: 'تم إنشاء الحساب البنكي بنجاح' });
  }
  @Put(':id')
  async update(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    const data = await this.form();
    mustBeAllowed(EDIT);
    await this.records.transaction((work) => this.papers.saveBank(work, row, data));
    return this.web.redirect(`${HOME}/${row.id}`, { success: 'تم تحديث الحساب البنكي بنجاح' });
  }
  @Patch(':id')
  patch(@Res() res: Response, @Param('id') id: string) { return this.update(res, id); }

  /** An account with anything on it is closed, not deleted. */
  private async inUse(id: bigint): Promise<string | null> {
    const { db } = context();
    if (await db.payments.count({ where: { bank_account_id: id, deleted_at: null } })) return 'لا يمكن حذف الحساب البنكي لوجود دفعات مرتبطة به. يرجى إلغاء الربط أو اختيار حساب بنكي آخر للدفعات أولاً.';
    if (await db.expenses.count({ where: { bank_account_id: id, deleted_at: null } })) return 'لا يمكن حذف الحساب البنكي لوجود مصروفات مرتبطة به. حفاظاً على سلامة البيانات يرجى عدم الحذف.';
    const [used] = await db.$queryRaw<{ used: boolean }[]>`select exists (select 1 from supplier_payments where bank_account_id = ${id}) or exists (select 1 from liability_payments where bank_account_id = ${id}) or exists (select 1 from cheques where bank_account_id = ${id})
      or exists (select 1 from bank_instruments where bank_account_id = ${id}) or exists (select 1 from bank_instrument_movements where bank_account_id = ${id}) or exists (select 1 from cash_transfers where ${id} in (from_bank_account_id, to_bank_account_id)) as used`;
    return used!.used ? 'لا يمكن حذف حساب أو خزينة عليها حركات. اجعل حالتها «مغلق» بدلاً من الحذف.' : null;
  }
  @Delete(':id') @RequirePermission(VIEW, 'finance.bank_accounts.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    const reason = await this.inUse(row.id);
    if (reason) return this.web.redirect(HOME, { error: reason });
    const now = this.records.now();
    await context().db.bank_accounts.update({ where: { id: row.id }, data: { deleted_at: now, updated_at: now } });
    return this.web.redirect(HOME, { success: 'تم حذف الحساب البنكي بنجاح' });
  }
}
