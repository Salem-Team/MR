import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import { cheques, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { amount, Check, date, every, nullable, oneOf, parseDay, positive, required, say, string, text, validForm } from '../../common/fields';
import { round } from '../../common/numbers';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { Exports } from '../../common/exports.service';
import { idOf } from '../clients/checks';
import { all, Sql } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { asked, Lookups, onField } from '../inventory/lookups';
import { BankPapers, CHEQUE_STATES, DIRECTIONS, NEXT, wrong } from './bank-papers.service';
import { LedgerService } from './ledger.service';
import { FinanceLists, Option } from './lists';
import { askedFilters, fromOn, idIn, LARGEST, readForm, upTo } from './paper-form';
import { changesOf, PapersService } from './papers.service';

const { sql } = Prisma;
const DONE = 'finance.cheques';
const PENDING = ['in_hand', 'issued', 'deposited'];
const FIRST = ['in_hand', 'deposited', 'issued'];

/** Cheques received and written, from the drawer to the bank. */
@Controller('finance/cheques')
@Screen('signed-in')
export class ChequesController {
  constructor(
    private readonly web: WebService, private readonly exports: Exports, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly papers: PapersService, private readonly bank: BankPapers, private readonly ledger: LedgerService, private readonly lookups: Lookups,
  ) {}
  private get scope() { return this.lists.scope; }

  private async shown(rows: cheques[]) {
    const [client, supplier, bank] = [
      await this.lists.named<Option>('clients', 'id, name', rows.map((row) => row.client_id), true), await this.lists.named<Option>('suppliers', 'id, name', rows.map((row) => row.supplier_id), true),
      await this.lists.named<{ id: bigint; account_name: string }>('bank_accounts', 'id, account_name', rows.map((row) => row.bank_account_id), true),
    ];
    return rows.map((row) => ({
      id: row.id, direction: row.direction, number: row.number, bank_name: row.bank_name, bank_account_id: row.bank_account_id, amount: Number(row.amount), status: row.status, client_id: row.client_id, invoice_id: row.invoice_id, supplier_id: row.supplier_id, party_name: row.party_name, account_id: row.account_id,
      project_id: row.project_id, cost_center_id: row.cost_center_id, notes: row.notes, party: client(row.client_id)?.name ?? supplier(row.supplier_id)?.name ?? row.party_name, direction_label: DIRECTIONS[row.direction], status_label: CHEQUE_STATES[row.status],
      bank: [row.bank_name, bank(row.bank_account_id)?.account_name].filter(Boolean).join(' / '), issue_date: dayText(row.issue_date), due_date: dayText(row.due_date), settled_at: row.settled_at && dayText(row.settled_at),
    }));
  }
  /** The page links beside the board name its direction, and no state. */
  private boardAddress(direction: string) {
    const { req } = web();
    const { status: _status, ...query } = req.query;
    return Object.create(req, { query: { value: { ...query, direction } } }) as typeof req;
  }
  /** The columns of the board for one direction, each with its sum and the cheques due soonest. */
  private async board(where: Sql, direction: string) {
    const { db } = context();
    const states = direction === 'incoming' ? ['in_hand', 'deposited', 'collected', 'bounced', 'cancelled'] : ['issued', 'cleared', 'bounced', 'cancelled'];
    const totals = new Map((await db.$queryRaw<{ status: string; n: bigint; total: Prisma.Decimal }[]>`select t.status, count(*) as n, sum(t.amount) as total from cheques t where ${where} group by t.status`).map((row) => [row.status, row]));
    return Promise.all(states.map(async (status) => ({
      status, label: CHEQUE_STATES[status], count: Number(totals.get(status)?.n ?? 0), total: round(Number(totals.get(status)?.total ?? 0)),
      cheques: await this.shown(await db.$queryRaw<cheques[]>`select t.* from cheques t where ${where} and t.status = ${status} order by t.due_date ${Prisma.raw(FIRST.includes(status) ? 'asc' : 'desc')}, t.id limit 30`),
    })));
  }

  @Get() @RequirePermission(`${DONE}.view`)
  async index(@Res() _res: Response) {
    const { req } = web();
    const asBoard = asked('view') === 'board';
    await askedFilters({ direction: nullable(oneOf(...Object.keys(DIRECTIONS))), status: nullable(oneOf(...Object.keys(CHEQUE_STATES))), due_to: nullable(date) });
    const filters = filtersOf(req, ['direction', 'status', 'due_to', 'view']);
    // The board shows one direction in all its states, and so does the list beside it.
    const direction = asBoard ? (asked('direction') === 'outgoing' ? 'outgoing' : 'incoming') : asked('direction');
    if (asBoard) { filters.direction = direction; delete filters.status; }
    const until = parseDay(asked('due_to'));
    const where = (...more: Sql[]) => all(this.scope.rows('cheques', 't'), direction ? sql`t.direction = ${direction}` : sql`true`, until ? sql`t.due_date <= ${dayText(until)}::date` : sql`true`, ...more);
    const perPage = perPageOf(req);
    const { rows, total } = await this.lists.page<cheques>('cheques', where(!asBoard && asked('status') ? sql`t.status = ${asked('status')}` : sql`true`), sql`t.due_date desc, t.id desc`, perPage);
    const { db } = context();
    const [open] = await db.$queryRaw<{ incoming: Prisma.Decimal | null; outgoing: Prisma.Decimal | null }[]>`select sum(t.amount) filter (where t.direction = 'incoming' and t.status in ('in_hand', 'deposited')) as incoming, sum(t.amount) filter (where t.direction = 'outgoing' and t.status = 'issued') as outgoing from cheques t where ${this.scope.rows('cheques', 't')}`;
    return this.web.page('Finance/Cheques/Index', {
      board: asBoard ? await this.board(where(), direction) : null, cheques: paginate(asBoard ? this.boardAddress(direction) : req, await this.shown(rows), total, perPage), directions: DIRECTIONS, statuses: CHEQUE_STATES, next: NEXT, filters, totals: { incoming: Number(open?.incoming ?? 0), outgoing: Number(open?.outgoing ?? 0) },
      clients: await this.lists.clients(), suppliers: await this.lists.names('suppliers'), accounts: await this.lists.accountNames(sql`t.is_active`), banks: await this.lists.bankChoices(), projects: await this.lists.projectNames(), costCenters: await this.lists.costCenters(),
      invoices: (await db.$queryRaw<{ id: bigint; invoice_number: string; client_id: bigint | null; total: Prisma.Decimal }[]>`select t.id, t.invoice_number, t.client_id, t.total from invoices t where ${this.scope.rows('invoices', 't')} and t.status in ('sent', 'partially_paid', 'overdue') order by t.id desc`).map((row) => ({ ...row, total: row.total.toFixed(2) })),
    });
  }

  @Get('export') @RequirePermission(`${DONE}.view`)
  async export(@Res() _res: Response) {
    await askedFilters({ direction: nullable(oneOf(...Object.keys(DIRECTIONS))), status: nullable(oneOf(...Object.keys(CHEQUE_STATES))), due_to: nullable(date) });
    const until = parseDay(asked('due_to')); const is = (column: string) => (asked(column) ? sql`${Prisma.raw(`t.${column}`)} = ${asked(column)}` : sql`true`);
    const rows = await context().db.$queryRaw<cheques[]>`select t.* from cheques t where ${all(this.scope.rows('cheques', 't'), is('direction'), is('status'), until ? sql`t.due_date <= ${dayText(until)}::date` : sql`true`)} order by t.due_date desc, t.id desc`;
    return this.exports.table('الشيكات', 'cheques', ['النوع', 'رقم الشيك', 'الطرف', 'البنك', 'المبلغ', 'التحرير', 'الاستحقاق', 'الحالة', 'تاريخ التحصيل/الصرف'],
      (await this.shown(rows)).map((row) => [row.direction_label, row.number, row.party, row.bank, row.amount, row.issue_date, row.due_date, row.status_label, row.settled_at]));
  }

  private banks = async (): Promise<Check> => { const ids = (await this.ledger.linked(context().db, currentUser().tenantId, 'bank')).map((bank) => String(bank.id)); return (value, label) => (ids.includes(text(value)) ? null : `قيمة ${label} غير مدعومة.`); };
  private async form(row: cheques | null): Promise<Partial<Record<keyof cheques, unknown>>> {
    const banks = await this.banks();
    const mine: Check = async (value, label) => (/^\d{1,18}$/.test(text(value)) && (await this.lookups.clientExists(value)) ? null : `قيمة ${label} غير مدعومة.`);
    let [incoming, known] = [false, false];
    const body = await validForm((sent) => {
      incoming = (row?.direction ?? sent.direction) === 'incoming';
      known = ![undefined, null, ''].includes(sent[incoming ? 'client_id' : 'supplier_id'] as never);
      const client = /^\d{1,18}$/.test(text(sent.client_id)) ? BigInt(text(sent.client_id)) : 0n;
      return {
        direction: required(oneOf(...(row ? [row.direction] : Object.keys(DIRECTIONS)))), number: required(string(50)), bank_name: (incoming ? required : nullable)(string(255)), bank_account_id: (incoming ? nullable : required)(banks), amount: required(every(amount(-Infinity, LARGEST), positive)), issue_date: required(date),
        due_date: required(every(date, fromOn(sent, 'due_date', 'issue_date'))), ...(incoming ? { client_id: nullable(mine), invoice_id: nullable(say('الفاتورة لا تخص هذا العميل', this.scope.chosen('invoices', sql`t.client_id = ${client}`))) } : { supplier_id: nullable(this.scope.among('suppliers')) }),
        party_name: (known ? nullable : required)(string(255)), account_id: (known ? nullable : required)(this.scope.among('chart_of_accounts', sql`t.is_active`)), project_id: nullable(this.scope.among('projects')), cost_center_id: idIn(this.scope, 'cost_centers'), notes: upTo(1000),
      };
    }, { party_name: 'اختر الطرف أو اكتب اسمه', account_id: 'اختر الحساب المقابل لطرف غير مسجل' });
    const data = readForm<cheques>(body, {
      direction: 'text', number: 'text', bank_name: 'text', bank_account_id: 'id', amount: 'number', issue_date: 'day', due_date: 'day', ...(incoming ? { client_id: 'id', invoice_id: 'id' } : { supplier_id: 'id' }), party_name: 'text', account_id: 'id', project_id: 'id', cost_center_id: 'id', notes: 'text',
    });
    return known ? { ...data, party_name: null, account_id: null } : data;
  }

  @Post() @RequirePermission(`${DONE}.create`)
  async store(@Res() _res: Response) {
    await this.scope.mayWrite();
    const data = await this.form(null);
    await context().db.cheques.create({ data: this.papers.stamped({ ...data, status: data.direction === 'incoming' ? 'in_hand' : 'issued' }) as Prisma.chequesUncheckedCreateInput });
    return this.web.back({ success: 'تم تسجيل الشيك' });
  }
  private async pending(id: string, message: string) {
    const row = await this.scope.find<cheques>('cheques', id);
    await this.scope.mayWrite(row);
    if (!PENDING.includes(row.status)) throw wrong('error', message);
    return row;
  }
  @Put(':id') @RequirePermission(`${DONE}.edit`)
  async update(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.pending(id, 'لا يُعدَّل شيك تم تحصيله أو صرفه أو ارتد');
    const changes = changesOf(row, this.papers.rounded(await this.form(row)));
    // Only while it is still where it was: it may have been collected meanwhile.
    if (Object.keys(changes).length) await context().db.cheques.updateMany({ where: { id: row.id, status: row.status }, data: { ...changes, updated_at: this.records.now() } });
    return this.web.back({ success: 'تم تحديث الشيك' });
  }
  @Post(':id/move') @RequirePermission(`${DONE}.edit`)
  async move(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.scope.find<cheques>('cheques', id);
    await this.scope.mayWrite(row);
    const body = await validForm({ status: required(oneOf(...Object.keys(CHEQUE_STATES))), date: nullable(date), bank_account_id: nullable(await this.banks()) });
    await onField('error', () => this.records.transaction((work) => this.bank.moveCheque(work, row, text(body.status), parseDay(body.date), idOf(body.bank_account_id))));
    return this.web.back({ success: `حالة الشيك الآن: ${CHEQUE_STATES[text(body.status)]}` });
  }
  @Delete(':id') @RequirePermission(`${DONE}.delete`)
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.pending(id, 'لا يُحذف شيك تم تحصيله أو صرفه أو ارتد');
    const now = this.records.now();
    await context().db.cheques.updateMany({ where: { id: row.id, status: row.status }, data: { deleted_at: now, updated_at: now } });
    return this.web.back({ success: 'تم حذف الشيك' });
  }
}
