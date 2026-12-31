import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import { bank_instrument_movements, bank_instruments, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { amount, Check, date, eachOf, every, flag, formBody, list, maxItems, nullable, oneOf, parseDay, positive, required, sometimes, string, text, validForm } from '../../common/fields';
import { filtersOf } from '../../common/paginate';
import { labelOf } from '../../common/validation';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { Exports } from '../../common/exports.service';
import { idOf } from '../clients/checks';
import { ClientRecords, Work } from '../clients/records.service';
import { asked, flagged, onField } from '../inventory/lookups';
import { BankPapers, FINAL, KINDS, monthsLater, positionOf, wrong } from './bank-papers.service';
import { inList } from './finance-scope';
import { LedgerService } from './ledger.service';
import { FinanceLists, Option } from './lists';
import { askedFilters, fromOn, instalments, LARGEST, notBefore, readForm, upTo } from './paper-form';
import { changesOf, PapersService } from './papers.service';

const { sql } = Prisma;
const DONE = 'finance.bank_instruments';
const KIND_OF: Record<string, string> = { facilities: 'facility', guarantees: 'guarantee', 'letters-of-credit': 'lc' };
const pathOf = (kind: string) => `/finance/${Object.entries(KIND_OF).find(([, one]) => one === kind)![0]}`;
const rateOf = every(amount(-Infinity, 99_999), positive);

/** Facilities, letters of guarantee and letters of credit, with what moved on them. */
@Controller('finance')
@Screen('signed-in')
export class BankInstrumentsController {
  constructor(private readonly web: WebService, private readonly exports: Exports, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly papers: PapersService, private readonly bank: BankPapers, private readonly ledger: LedgerService) {}
  private get scope() { return this.lists.scope; }

  private shown(row: bank_instruments, movements: bank_instrument_movements[]) {
    const { types, statuses } = KINDS[row.kind]!;
    return {
      id: row.id, kind: row.kind, type: row.type, number: row.number, bank_name: row.bank_name, bank_contact: row.bank_contact, bank_account_id: row.bank_account_id, beneficiary: row.beneficiary, supplier_id: row.supplier_id, project_id: row.project_id, amount: Number(row.amount), currency: row.currency,
      exchange_rate: Number(row.exchange_rate), status: row.status, documents: row.documents, notes: row.notes, ...positionOf(row, movements), type_label: types[row.type], status_label: statuses[row.status], start_date: dayText(row.start_date), end_date: dayText(row.end_date), due_date: row.due_date && dayText(row.due_date),
      expired: !FINAL.includes(row.status) && dayText(row.end_date) < this.lists.today(),
    };
  }
  private movements = (ids: bigint[]) => context().db.$queryRaw<bank_instrument_movements[]>`select t.* from bank_instrument_movements t where ${this.scope.rows('bank_instrument_movements', 't')} and ${inList(sql`t.bank_instrument_id`, ids)} order by t.due_date, t.id`;
  private choices = async () => ({ banks: await this.lists.bankChoices(), suppliers: await this.lists.names('suppliers'), projects: await this.lists.projectNames() });

  /** Every paper of a kind, those among them that were asked for, and all that moved on them. */
  private async papersOf(kind: string) {
    const config = KINDS[kind]!;
    await askedFilters({ type: nullable(oneOf(...Object.keys(config.types))), status: nullable(oneOf(...Object.keys(config.statuses))), validity: nullable(oneOf('valid', 'expired')) });
    const today = this.lists.today();
    const every = await context().db.$queryRaw<bank_instruments[]>`select t.* from bank_instruments t where ${this.scope.rows('bank_instruments', 't')} and t.kind = ${kind} order by t.end_date, t.id`;
    const [type, status, validity] = [asked('type'), asked('status'), asked('validity')];
    const movements = await this.movements(every.map((row) => row.id));
    const of = Map.groupBy(movements, (row) => row.bank_instrument_id);
    const rows = every.filter((row) => (!type || row.type === type) && (!status || row.status === status) && (!validity || (dayText(row.end_date) < today) === (validity === 'expired'))).map((row) => this.shown(row, of.get(row.id) ?? []));
    return { every, rows, movements };
  }

  @Get(['facilities', 'guarantees', 'letters-of-credit']) @RequirePermission(`${DONE}.view`)
  async index(@Res() _res: Response) {
    const kind = KIND_OF[web().req.path.split('/')[2]!]!;
    const [config, today] = [KINDS[kind]!, this.lists.today()];
    const { every, rows, movements } = await this.papersOf(kind);
    const papers = new Map(every.map((row) => [row.id, row]));
    return this.web.page('Finance/BankInstruments/Index', {
      kind, path: pathOf(kind), config, filters: filtersOf(web().req, ['type', 'status', 'validity']), ...(await this.choices()),
      rows,
      // Every instalment and fee planned and not paid yet, the late ones first.
      installments: movements.filter((row) => row.posted_on === null).map((row) => {
        const paper = papers.get(row.bank_instrument_id)!;
        return { id: row.id, instrument_id: paper.id, number: paper.number, bank_name: paper.bank_name, type_label: config.movements[row.type], amount: Number(row.amount), currency: paper.currency, due_date: dayText(row.due_date), late: dayText(row.due_date) < today };
      }),
    });
  }

  @Get(['facilities/export', 'guarantees/export', 'letters-of-credit/export']) @RequirePermission(`${DONE}.view`)
  async export(@Res() _res: Response) {
    const kind = KIND_OF[web().req.path.split('/')[2]!]!; const [facility, letter] = [kind === 'facility', kind === 'lc'];
    const { rows } = await this.papersOf(kind);
    const [supplier, project] = [await this.lists.named<Option>('suppliers', 'id, name', rows.map((row) => row.supplier_id), true), await this.lists.named<Option>('projects', 'id, name', rows.map((row) => row.project_id), true)];
    const columns = ['الرقم', 'النوع', 'البنك', ...(facility ? [] : ['المستفيد']), 'القيمة', 'العملة', ...(kind === 'guarantee' ? ['المُسيَّل'] : ['المستخدم', 'المتاح']), ...(facility ? [] : ['الغطاء المحجوز']), 'العمولات والمصروفات', 'البداية', 'الانتهاء', 'الحالة', ...(letter ? ['المورد', 'المشروع', 'تاريخ الاستحقاق'] : [])];
    return this.exports.table(KINDS[kind]!.title, kind, columns, rows.map((row) => [
      row.number, row.type_label, row.bank_name, ...(facility ? [] : [row.beneficiary]), row.amount, row.currency, ...(kind === 'guarantee' ? [row.used] : [row.used, row.available]), ...(facility ? [] : [row.cover]), row.fees, row.start_date, row.end_date, row.status_label,
      ...(letter ? [supplier(row.supplier_id)?.name, project(row.project_id)?.name, row.due_date] : []),
    ]));
  }

  private linked = async (): Promise<Check> => { const ids = (await this.ledger.linked(context().db, currentUser().tenantId, 'bank')).map((bank) => String(bank.id)); return (value, label) => (ids.includes(text(value)) ? null : `قيمة ${label} غير مدعومة.`); };
  private async form(kind: string, row: bank_instruments | null) {
    const config = KINDS[kind]!;
    const sent = formBody();
    const free: Check = async (value) => ((await context().db.bank_instruments.count({ where: { ...this.papers.own(), kind, bank_name: text(sent.bank_name), number: text(value), deleted_at: null, id: { not: row?.id ?? 0n } } })) ? 'هذا الرقم مسجل من قبل لنفس البنك' : null);
    const needs = (is: boolean) => (is ? required : nullable);
    const body = await validForm({
      type: required(oneOf(...Object.keys(config.types))), number: required(every(string(100), free)), bank_name: required(string(255)), bank_contact: upTo(255), bank_account_id: nullable(await this.linked()), beneficiary: needs(kind === 'guarantee')(string(255)), supplier_id: needs(kind === 'lc')(this.scope.among('suppliers')),
      project_id: nullable(this.scope.among('projects')), amount: required(every(amount(-Infinity, LARGEST), positive)), currency: required(oneOf('EGP', 'USD', 'EUR', 'GBP')), exchange_rate: required(rateOf), start_date: required(date), end_date: required(every(date, fromOn(sent, 'end_date', 'start_date'))), due_date: nullable(date),
      status: required(oneOf(...Object.keys(config.statuses))), documents: nullable(list, maxItems(50)), ...eachOf(sent, 'documents', { name: () => required(string(255)), received: () => required(flag) }), notes: upTo(2000),
    }, { supplier_id: 'اختر المورد المستفيد من الاعتماد' });
    const data = readForm<bank_instruments>(body, {
      type: 'text', number: 'text', bank_name: 'text', bank_contact: 'text', bank_account_id: 'id', beneficiary: 'text', supplier_id: 'id', project_id: 'id', amount: 'number', currency: 'text', start_date: 'day', end_date: 'day', due_date: 'day', status: 'text', notes: 'text',
    });
    data.exchange_rate = new Prisma.Decimal(body.currency === 'EGP' ? 1 : text(body.exchange_rate));
    if (kind === 'lc' && !data.beneficiary) data.beneficiary = (await context().db.suppliers.findUniqueOrThrow({ where: { id: data.supplier_id as bigint } })).name;
    if (body.documents === undefined) return data;
    const kept = Object.values((body.documents ?? {}) as Record<string, { name: string; received: unknown }>).map(({ name, received }) => ({ name, received }));
    return { ...data, documents: body.documents === null ? Prisma.DbNull : kept } as unknown as typeof data;
  }
  @Post(['facilities', 'guarantees', 'letters-of-credit']) @RequirePermission(`${DONE}.create`)
  async store(@Res() _res: Response) {
    const kind = KIND_OF[web().req.path.split('/')[2]!]!;
    await this.scope.mayWrite();
    const row = await context().db.bank_instruments.create({ data: this.papers.stamped({ ...(await this.form(kind, null)), kind }) as Prisma.bank_instrumentsUncheckedCreateInput });
    return this.web.redirect(`/finance/bank-instruments/${row.id}`, { success: 'تمت الإضافة بنجاح' });
  }
  private async changing<T extends object>(table: string, id: string): Promise<T> {
    const row = await this.scope.find<T>(table, id);
    await this.scope.mayWrite(row);
    return row;
  }
  private assertCovers(paper: bank_instruments, value: number, movements: bank_instrument_movements[]) {
    const position = positionOf(paper, movements);
    if (value < Math.max(position.used, position.cover)) throw wrong('amount', 'القيمة أقل من المستخدم أو الغطاء المحجوز');
    return position;
  }
  @Put('bank-instruments/:id') @RequirePermission(`${DONE}.edit`)
  async update(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.changing<bank_instruments>('bank_instruments', id);
    const data = await this.form(row.kind, row);
    await this.records.transaction(async (work) => {
      await this.bank.lock(work, row.id);
      const { used, cover } = this.assertCovers(row, Number(data.amount), await this.bank.movementsOf(work, row.id));
      const status = data.status as string;
      if (FINAL.includes(status) && (cover > 0 || (row.kind === 'facility' && used > 0))) throw wrong('status', cover > 0 ? 'حرّر الغطاء المحجوز أولاً' : 'سدّد المستخدم من التسهيل أولاً');
      if (row.kind === 'guarantee' && status === 'called' && used <= 0) throw wrong('status', 'سجّل حركة «تسييل لصالح المستفيد» أو «مصادرة الغطاء» أولاً حتى يُرحَّل المبلغ المدفوع');
      const changes = changesOf(row, data);
      if (Object.keys(changes).length) await work.tx.bank_instruments.update({ where: { id: row.id }, data: { ...changes, updated_at: this.records.now() } });
    });
    return this.web.back({ success: 'تم التحديث بنجاح' });
  }

  private losses = sql`${this.lists.taking} and t.account_type = 'expenses'`;
  @Get('bank-instruments/:id') @RequirePermission(`${DONE}.view`)
  async show(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.scope.find<bank_instruments>('bank_instruments', id);
    const movements = await this.movements([row.id]);
    const config = KINDS[row.kind]!;
    const today = this.lists.today();
    return this.web.page('Finance/BankInstruments/Show', {
      instrument: {
        ...this.shown(row, movements), supplier: (await this.lists.named<Option>('suppliers', 'id, name', [row.supplier_id], true))(row.supplier_id)?.name ?? null, project: (await this.lists.named<Option>('projects', 'id, name', [row.project_id], true))(row.project_id)?.name ?? null,
      }, path: pathOf(row.kind), config, ...(await this.choices()), expenseAccounts: (await this.lists.accounts(this.losses)).map((account) => ({ value: account.id, title: `${account.account_code} - ${account.account_name}` })),
      movements: movements.map((one) => ({
        id: one.id, type: one.type, amount: Number(one.amount), exchange_rate: Number(one.exchange_rate), notes: one.notes, type_label: config.movements[one.type], due_date: dayText(one.due_date), posted_on: one.posted_on && dayText(one.posted_on), late: !one.posted_on && dayText(one.due_date) < today,
      })),
    });
  }
  @Delete('bank-instruments/:id') @RequirePermission(`${DONE}.delete`)
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.changing<bank_instruments>('bank_instruments', id);
    await this.records.transaction(async (work) => {
      await this.bank.lock(work, row.id);
      if (await work.tx.bank_instrument_movements.count({ where: { bank_instrument_id: row.id, posted_on: { not: null } } })) throw wrong('error', 'لا يمكن حذف مستند عليه حركات؛ غيّر حالته بدلاً من الحذف');
      const now = this.records.now();
      await work.tx.bank_instruments.update({ where: { id: row.id }, data: { deleted_at: now, updated_at: now } });
    });
    return this.web.redirect(pathOf(row.kind), { success: 'تم الحذف' });
  }

  /** A movement that was made, monthly instalments planned to be paid later, or an amendment kept as a note. */
  @Post('bank-instruments/:id/movements') @RequirePermission(`${DONE}.edit`)
  async addMovement(@Res() _res: Response, @Param('id') id: string) {
    const paper = await this.changing<bank_instruments>('bank_instruments', id);
    if (FINAL.includes(paper.status)) throw wrong('error', 'المستند منتهٍ؛ أعد حالته أولاً لتسجيل حركة');
    const { type } = formBody();
    const [amendment, forfeit] = [type === 'amendment', type === 'forfeit'];
    const start = dayText(paper.start_date);
    const body = await validForm({
      type: required(oneOf(...Object.keys(KINDS[paper.kind]!.movements))), amount: required(every(amount(-Infinity, LARGEST), positive)), exchange_rate: nullable(rateOf), due_date: required(date), end_date: (amendment ? required : nullable)(every(date, notBefore(start, `يجب أن يكون ${labelOf('end_date')} بعد أو يساوي ${start}.`))),
      bank_account_id: nullable(await this.linked()), account_id: (forfeit ? required : nullable)(this.scope.among('chart_of_accounts', this.losses)), installments: nullable(instalments), scheduled: sometimes(flag), notes: upTo(300),
    }, { account_id: `${labelOf('account_id')} مطلوب في هذه الحالة.` });
    const due = parseDay(body.due_date)!;
    const notes = (body.notes ?? null) as string | null;
    const base = {
      bank_instrument_id: paper.id, tenant_id: paper.tenant_id, type, amount: new Prisma.Decimal(text(body.amount)), bank_account_id: idOf(body.bank_account_id), account_id: forfeit ? idOf(body.account_id) : null, exchange_rate: new Prisma.Decimal(paper.currency === 'EGP' ? 1 : text(body.exchange_rate) || paper.exchange_rate), due_date: due, notes,
    };
    if (flagged(body.scheduled) && !amendment && !['repayment', 'fee'].includes(text(type))) throw wrong('scheduled', 'الجدولة للأقساط والعمولات فقط');
    await onField('error', () => this.records.transaction((work) => (amendment ? this.amend(work, paper, base, parseDay(body.end_date)!) : flagged(body.scheduled) ? this.plan(work, base, Number(text(body.installments)) || 1) : this.bank.postMovement(work, null, base, due))));
    return this.web.back({ success: 'تم تسجيل الحركة' });
  }
  private async amend(work: Work, { id }: bank_instruments, base: { amount: Prisma.Decimal; due_date: Date; notes: string | null }, end: Date) {
    const paper = await this.bank.lock(work, id);
    this.assertCovers(paper, Number(base.amount), await this.bank.movementsOf(work, id));
    const log = `القيمة من ${Number(paper.amount)} إلى ${text(formBody().amount)}، والانتهاء من ${dayText(paper.end_date)} إلى ${dayText(end)}`;
    await this.bank.addMovement(work, { ...base, posted_on: base.due_date, notes: `${log} - ${base.notes ?? ''}`.replace(/^[ -]+|[ -]+$/g, '') });
    await work.tx.bank_instruments.update({ where: { id }, data: { amount: base.amount, end_date: end, updated_at: this.records.now() } });
  }
  private async plan(work: Work, base: { due_date: Date }, count: number) { for (let index = 0; index < count; index++) await this.bank.addMovement(work, { ...base, due_date: monthsLater(base.due_date, index) }); }

  @Post('bank-instrument-movements/:id/post') @RequirePermission(`${DONE}.edit`)
  async post(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.changing<bank_instrument_movements>('bank_instrument_movements', id);
    const body = await validForm({ date: required(date), bank_account_id: nullable(await this.linked()) });
    await onField('error', () => this.records.transaction((work) => this.bank.postMovement(work, row, body.bank_account_id ? { bank_account_id: idOf(body.bank_account_id) } : {}, parseDay(body.date)!)));
    return this.web.back({ success: 'تم السداد وترحيل القيد' });
  }
  @Delete('bank-instrument-movements/:id') @RequirePermission(`${DONE}.delete`)
  async removeMovement(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.changing<bank_instrument_movements>('bank_instrument_movements', id);
    if (row.type === 'amendment') throw wrong('error', 'سجل التعديلات لا يُحذف؛ سجّل تعديلاً جديداً بالقيم الصحيحة');
    await onField('error', () => this.records.transaction((work) => this.bank.removeMovement(work, row)));
    return this.web.back({ success: 'تم حذف الحركة' });
  }
}
