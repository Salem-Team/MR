import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import { Prisma, progress_claims } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { amount, atLeast, Check, date, eachOf, every, formBody, integer, list, maxItems, nullable, oneOf, parseDay, positive, required, say, string, text, validForm } from '../../common/fields';
import { float, round, sum } from '../../common/numbers';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { Exports } from '../../common/exports.service';
import { all } from '../clients/client-scope';
import { ClientRecords, Work } from '../clients/records.service';
import { asked, askedNumber, onField } from '../inventory/lookups';
import { wrong } from './bank-papers.service';
import { ClaimData, ClaimItem, ClaimsService, itemsOf } from './claims.service';
import { inList } from './finance-scope';
import { FinanceLists, Option } from './lists';
import { askedFilters, fromOn, LARGEST, readForm, upTo } from './paper-form';
import { inPounds } from './paper-postings.service';

const { sql } = Prisma;
const DONE = 'finance.progress_claims';
const TITLES: Record<string, string> = { client: 'مستخلصات العملاء', subcontractor: 'مستخلصات المقاولين' };
const STATUSES: Record<string, string> = { draft: 'مسودة', submitted: 'مقدم للاعتماد', approved: 'معتمد', cancelled: 'ملغى' };
const MONEY = ['gross', 'net', 'retention_released', 'advance_deduction', 'other_deductions', 'retention_percent', 'retention_amount', 'tax_percent', 'tax_amount', 'withholding_percent', 'withholding_amount'] as const;
const directionHere = () => (web().req.path.startsWith('/finance/client-') ? 'client' : 'subcontractor');
const numbered = (value: unknown) => (/^\d{1,18}$/.test(text(value)) ? BigInt(text(value)) : 0n);
const between = (min: number, max: number): Check => (value, label) => (float(value) >= min && float(value) <= max ? null : `يجب أن تكون قيمة ${label} بين ${min} و ${max}.`);
const percent = required(every(amount(-Infinity, Infinity), between(0, 100)));

/** Progress claims billed to clients and claimed by subcontractors. */
@Controller('finance')
@Screen('signed-in')
export class ClaimsController {
  constructor(private readonly web: WebService, private readonly exports: Exports, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly claims: ClaimsService) {}
  private get scope() { return this.lists.scope; }
  private whole = (claim: progress_claims) => ({ ...claim, ...Object.fromEntries(MONEY.map((key) => [key, Number(claim[key])])), claim_date: dayText(claim.claim_date), due_date: claim.due_date && dayText(claim.due_date) });
  private subcontractors = () => context().db.$queryRaw<Option[]>`select t.id, t.name from suppliers t where ${this.scope.rows('suppliers', 't')} and t.kind = 'subcontractor' order by t.name, t.id`;

  /** What was paid: what was collected on a client's invoices, or what the subcontractor was paid, oldest debts first. */
  private async rows(claims: progress_claims[], direction: string) {
    const { db } = context();
    const approved = claims.filter((claim) => claim.status === 'approved').map((claim) => claim.id);
    let open = new Map<bigint, number>();
    if (direction === 'client') {
      const bills = await db.$queryRaw<{ id: bigint; total: Prisma.Decimal; exchange_rate: Prisma.Decimal; credited: Prisma.Decimal | null; paid: Prisma.Decimal | null }[]>`select t.progress_claim_id as id, t.total, t.exchange_rate, (select sum(c.amount) from credit_notes c where c.invoice_id = t.id and c.status = 'applied' and ${this.scope.rows('credit_notes', 'c')}) as credited,
        (select sum(p.amount) from payments p where p.invoice_id = t.id and p.status = 'completed' and ${this.scope.rows('payments', 'p')}) as paid from invoices t where ${this.scope.rows('invoices', 't')} and ${inList(sql`t.progress_claim_id`, approved)}`;
      for (const bill of bills) open.set(bill.id, (open.get(bill.id) ?? 0) + inPounds(Number(bill.total) - Number(bill.credited ?? 0) - Number(bill.paid ?? 0), bill));
    } else if (approved.length) open = await this.claims.openOf(db);
    const [project, client, supplier] = [await this.lists.named<Option>('projects', 'id, name', claims.map((row) => row.project_id), true), await this.lists.named<Option>('clients', 'id, name', claims.map((row) => row.client_id), true), await this.lists.named<Option>('suppliers', 'id, name', claims.map((row) => row.supplier_id), true)];
    return claims.map((claim) => {
      const live = claim.status === 'approved';
      const due = live ? round(Number(claim.net) + Number(claim.retention_released)) : 0;
      const remaining = round(Math.min(open.get(claim.id) ?? 0, due));
      return {
        id: claim.id, number: claim.number, party: (claim.direction === 'client' ? client(claim.client_id) : supplier(claim.supplier_id))?.name ?? null, project: project(claim.project_id)?.name ?? null, claim_date: dayText(claim.claim_date), due_date: claim.due_date && dayText(claim.due_date), status: claim.status,
        status_label: STATUSES[claim.status], gross: Number(claim.gross), net: Number(claim.net), retention_left: live ? round(Number(claim.retention_amount) - Number(claim.retention_released)) : 0, paid: round(due - remaining), remaining,
      };
    });
  }

  /** The claims of a direction, and those among them that were asked for. */
  private async narrowed(direction: string) {
    await askedFilters({ status: nullable(oneOf(...Object.keys(STATUSES))), project_id: nullable(integer), party_id: nullable(integer) });
    const own = all(this.scope.rows('progress_claims', 't'), sql`t.direction = ${direction}`);
    const party = Prisma.raw(direction === 'client' ? 'client_id' : 'supplier_id');
    const [status, projectId, partyId] = [asked('status'), numbered(asked('project_id')), numbered(asked('party_id'))];
    return { own, chosen: all(own, status ? sql`t.status = ${status}` : sql`true`, projectId ? sql`t.project_id = ${projectId}` : sql`true`, partyId ? sql`t.${party} = ${partyId}` : sql`true`) };
  }
  @Get(['client-claims/export', 'subcontractor-claims/export']) @RequirePermission(`${DONE}.view`)
  async export(@Res() _res: Response) {
    const direction = directionHere(); const { chosen } = await this.narrowed(direction);
    const claims = await context().db.$queryRaw<progress_claims[]>`select t.* from progress_claims t where ${chosen} order by t.claim_date desc, t.id desc`;
    return this.exports.table(TITLES[direction]!, `progress_claims_${direction}`, ['الرقم', 'الطرف', 'المشروع', 'التاريخ', 'الاستحقاق', 'الحالة', 'إجمالي الأعمال', 'المحتجز', 'الصافي', 'المسدد', 'المتبقي'],
      (await this.rows(claims, direction)).map((row) => [row.number, row.party, row.project, row.claim_date, row.due_date, row.status_label, row.gross, row.retention_left, row.net, row.paid, row.remaining]));
  }
  /** One claim on paper: its lines, then what is added to them and taken off. */
  @Get('progress-claims/:id/print') @RequirePermission(`${DONE}.view`)
  async print(@Res() _res: Response, @Param('id') id: string) {
    const claim = await this.scope.find<progress_claims>('progress_claims', id); const [row] = await this.rows([claim], claim.direction);
    const money = (value: unknown) => float(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const lines = itemsOf(claim).map((item) => {
      const done = round(item.previous_quantity + item.quantity, 4); const whole = float(item.contract_quantity);
      return [item.description, item.unit, item.contract_quantity, item.previous_quantity, item.quantity, done, whole > 0 ? `${round((done / whole) * 100, 1)}%` : '', money(item.unit_price), money(item.amount)];
    });
    const sums: [string, number][] = [
      ['إجمالي الأعمال', Number(claim.gross)], ['ضريبة القيمة المضافة', Number(claim.tax_amount)], ['محتجز ضمان الأعمال', -Number(claim.retention_amount)], ['خصم وإضافة', -Number(claim.withholding_amount)], ['استرداد دفعة مقدمة', -Number(claim.advance_deduction)], ['خصومات أخرى', -Number(claim.other_deductions)], ['الصافي المستحق', Number(claim.net)],
    ];
    return this.exports.table(`مستخلص رقم ${claim.number}`, claim.number, ['البند', 'الوحدة', 'كمية العقد', 'السابق', 'الحالي', 'الإجمالي', 'الإنجاز', 'السعر', 'القيمة'],
      [...lines, ...sums.filter(([, value]) => value).map(([label, value]) => [label, '', '', '', '', '', '', '', money(value)])], { [claim.direction === 'client' ? 'العميل' : 'المقاول']: row!.party, المشروع: row!.project, التاريخ: row!.claim_date, الحالة: row!.status_label }, { as: 'pdf' });
  }

  @Get(['client-claims', 'subcontractor-claims']) @RequirePermission(`${DONE}.view`)
  async index(@Res() _res: Response) {
    const direction = directionHere();
    const { req } = web();
    const { db } = context();
    const { own, chosen } = await this.narrowed(direction);
    const perPage = perPageOf(req);
    const { rows, total: count } = await this.lists.page<progress_claims>('progress_claims', chosen, sql`t.claim_date desc, t.id desc`, perPage);
    const every = await db.$queryRaw<progress_claims[]>`select t.* from progress_claims t where ${own} and t.status in ('submitted', 'approved')`;
    const [submitted, approved] = ['submitted', 'approved'].map((state) => every.filter((claim) => claim.status === state)) as [progress_claims[], progress_claims[]];
    const total = (claims: progress_claims[], key: 'net' | 'retention_amount' | 'retention_released') => round(sum(claims.map((claim) => claim[key])));
    return this.web.page('Finance/ProgressClaims/Index', {
      direction, title: TITLES[direction], claims: paginate(req, await this.rows(rows, direction), count, perPage), statuses: STATUSES, filters: filtersOf(req, ['status', 'project_id', 'party_id']), projects: await this.lists.projectNames(),
      parties: direction === 'client' ? await db.$queryRaw<Option[]>`select clients.id, clients.name from clients where ${all(await this.lists.clientScope.base(), this.scope.limit('clients', this.scope.locked()))} and clients.id in (select t.client_id from progress_claims t where ${own})` : await this.subcontractors(),
      totals: { submitted: total(submitted, 'net'), approved: total(approved, 'net'), remaining: round(sum((await this.rows(approved, direction)).map((row) => row.remaining))), retention: round(total(approved, 'retention_amount') - total(approved, 'retention_released')) },
    });
  }

  @Get(['client-claims/create', 'subcontractor-claims/create']) @RequirePermission(`${DONE}.create`)
  create(@Res() _res: Response) { return this.page(directionHere(), null); }
  @Get('progress-claims/:id/edit') @RequirePermission(`${DONE}.edit`)
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const claim = await this.scope.find<progress_claims>('progress_claims', id);
    if (claim.status !== 'draft') throw new NotFound(NOT_FOUND_MESSAGE);
    return this.page(claim.direction, claim);
  }
  private async page(direction: string, claim: progress_claims | null) {
    const { db } = context();
    const client = direction === 'client';
    const projectId = askedNumber('project_id') ?? claim?.project_id ?? null;
    const supplierId = askedNumber('supplier_id') ?? claim?.supplier_id ?? null;
    const [project] = projectId ? await db.$queryRaw<{ client_id: bigint | null }[]>`select t.client_id from projects t where ${this.scope.rows('projects', 't')} and t.id = ${projectId}` : [];
    // The next claim starts from the lines and terms of the one before, whose quantities become "previous".
    const last = projectId && (client || supplierId) ? await this.claims.latest(db, this.claims.series(direction, projectId, supplierId, claim ? sql`t.id < ${claim.id}` : sql`true`)) : null;
    const projects = await db.$queryRaw<(Option & { client_id: bigint | null })[]>`select t.id, t.name, t.client_id from projects t where ${this.scope.rows('projects', 't')} and ${client ? sql`t.client_id is not null` : sql`true`} order by t.name, t.id`;
    const named = await this.lists.named<Option>('clients', 'id, name', projects.map((row) => row.client_id), true);
    return this.web.page('Finance/ProgressClaims/Form', {
      direction, claim: claim && this.whole(claim), projects: projects.map((row) => ({ ...row, client: named(row.client_id) })), subcontractors: client ? [] : await this.subcontractors(),
      contracts: (await db.$queryRaw<{ id: bigint; title: string | null; contract_number: string | null; project_id: bigint | null; client_id: bigint | null }[]>`select t.id, t.title, t.contract_number, t.project_id, t.client_id from contracts t where ${this.scope.rows('contracts', 't')} order by t.id desc`)
        .map((row) => ({ id: row.id, title: `${row.contract_number ?? ''} - ${row.title ?? ''}`.replace(/^[ -]+|[ -]+$/g, ''), project_id: row.project_id, client_id: row.client_id })),
      previous: last && {
        contract_id: last.contract_id, retention_percent: Number(last.retention_percent), tax_percent: Number(last.tax_percent), withholding_percent: Number(last.withholding_percent), number: last.number,
        items: itemsOf(last).map((item) => ({ ...item, previous_quantity: round(item.previous_quantity + item.quantity, 4), quantity: 0, amount: 0 })),
      },
      advance_available: await this.claims.advance({ tx: db }, direction, client ? project?.client_id ?? null : supplierId),
    });
  }

  private async form(direction: string, claim: progress_claims | null): Promise<ClaimData> {
    const { db } = context();
    const client = direction === 'client';
    const sent = formBody();
    const project = numbered(sent.project_id);
    const clientOf = (await db.$queryRaw<{ client_id: bigint | null }[]>`select t.client_id from projects t where ${this.scope.rows('projects', 't')} and t.id = ${project}`)[0]?.client_id ?? null;
    const quantity = nullable(every(amount(0, 999_999_999)));
    const body = await validForm({
      project_id: required(say('اختر مشروعاً له عميل', this.scope.chosen('projects', client ? sql`t.client_id is not null` : sql`true`))), ...(!client && { supplier_id: required(this.scope.among('suppliers', sql`t.kind = 'subcontractor'`)) }),
      contract_id: nullable(say('العقد لا يخص هذا المشروع أو عميله', this.scope.chosen('contracts', sql`(t.project_id = ${project} or t.client_id = ${clientOf})`))), claim_date: required(date), due_date: nullable(every(date, fromOn(sent, 'due_date', 'claim_date'))), items: required(list, atLeast(1), maxItems(500)),
      ...eachOf(sent, 'items', {
        description: () => required(string(500)), unit: () => upTo(50), contract_quantity: () => quantity, previous_quantity: () => quantity, quantity: () => required(amount(-999_999_999, 999_999_999)), unit_price: () => required(amount(0, 999_999_999)),
      }), retention_percent: percent, tax_percent: percent, withholding_percent: percent, advance_deduction: required(amount(0, LARGEST)), other_deductions: required(amount(0, LARGEST)), deductions_note: upTo(255), notes: upTo(2000),
    }, { items: 'أضف بنداً واحداً على الأقل' });
    const data = readForm<progress_claims>(body, {
      project_id: 'id', ...(!client && { supplier_id: 'id' }), contract_id: 'id', claim_date: 'day', due_date: 'day', retention_percent: 'number', tax_percent: 'number', withholding_percent: 'number', advance_deduction: 'number', other_deductions: 'number', deductions_note: 'text', notes: 'text',
    });
    const last = await this.claims.latest(db, this.claims.series(direction, project, (data.supplier_id as bigint | undefined) ?? 0n, claim ? sql`t.id < ${claim.id}` : sql`true`));
    return { ...data, items: this.carried(Object.values(body.items as object) as Partial<ClaimItem>[], last), ...(client && { client_id: clientOf }) };
  }
  /** The previous quantity comes from the claim before, not from what was typed, and the sum never passes the contract's. Lines are matched by their words and unit. */
  private carried(items: Partial<ClaimItem>[], last: progress_claims | null) {
    const key = (item: Partial<ClaimItem>) => `${(item.description ?? '').trim()}|${(item.unit ?? '').trim()}`;
    const done = Map.groupBy(last ? itemsOf(last) : [], key);
    return items.map((item) => {
      const before = done.get(key(item))?.shift();
      const previous = last ? (before ? round(before.previous_quantity + before.quantity, 4) : 0) : float(item.previous_quantity);
      const [all, contract] = [previous + float(item.quantity), float(item.contract_quantity)];
      if (all < -0.0001 || (contract > 0 && all > contract + 0.0001)) throw wrong('error', `البند «${item.description}»: الإجمالي المنفذ ${round(all, 4)} خارج كمية العقد ${round(contract, 4)}`);
      return { ...item, previous_quantity: previous };
    });
  }

  @Post(['client-claims', 'subcontractor-claims']) @RequirePermission(`${DONE}.create`)
  async store(@Res() _res: Response) {
    const direction = directionHere();
    await this.scope.mayWrite();
    const data = await this.form(direction, null);
    const claim = await this.records.transaction(async (work) => {
      const { tx } = work;
      // Two claims of a project at once: the second waits, then sees the first.
      await tx.$queryRaw`select id from projects where id = ${data.project_id as bigint} for update`;
      // The quantities are carried from the last claim, so it has to be settled first.
      if (await this.claims.isWaiting(tx, direction, data.project_id as bigint, (data.supplier_id as bigint | undefined) ?? 0n)) throw wrong('error', 'في مستخلص سابق لنفس المشروع لم يُعتمد بعد؛ اعتمده أو احذفه أولاً');
      return this.claims.add(work, { ...data, direction });
    });
    return this.web.redirect(`/finance/progress-claims/${claim.id}`, { success: `تم حفظ المستخلص ${claim.number}` });
  }

  /** Finds the claim, and says why when it is not where the change needs it. */
  private async changing(id: string, status?: string, message = '') {
    const claim = await this.scope.find<progress_claims>('progress_claims', id);
    await this.scope.mayWrite(claim);
    if (status && claim.status !== status) throw wrong('error', message);
    return claim;
  }
  private run = (work: (work: Work) => Promise<unknown>) => onField('error', () => this.records.transaction(work));

  @Get('progress-claims/:id') @RequirePermission(`${DONE}.view`)
  async show(@Res() _res: Response, @Param('id') id: string) {
    const claim = await this.scope.find<progress_claims>('progress_claims', id);
    const { db } = context();
    const one = async <T extends { id: bigint }>(table: string, columns: string, key: bigint | null, trashed = false) => (await this.lists.named<T>(table, columns, [key], trashed))(key);
    return this.web.page('Finance/ProgressClaims/Show', {
      claim: {
        ...this.whole(claim), project: await one('projects', 'id, name', claim.project_id, true), client: await one('clients', 'id, name', claim.client_id, true), supplier: await one('suppliers', 'id, name', claim.supplier_id, true), contract: await one('contracts', 'id, title, contract_number', claim.contract_id),
        approver: await one('users', 'id, name', claim.approved_by),
        invoices: (await db.$queryRaw<{ total: Prisma.Decimal }[]>`select t.id, t.progress_claim_id, t.invoice_number, t.total, t.status from invoices t where ${this.scope.rows('invoices', 't')} and t.progress_claim_id = ${claim.id} order by t.id`).map((row) => ({ ...row, total: row.total.toFixed(2) })),
      },
      summary: (await this.rows([claim], claim.direction))[0],
    });
  }
  @Put('progress-claims/:id') @RequirePermission(`${DONE}.edit`)
  async update(@Res() _res: Response, @Param('id') id: string) {
    const claim = await this.changing(id, 'draft', 'لا يُعدَّل إلا مستخلص مسودة');
    const data = await this.form(claim.direction, claim);
    await this.run((work) => this.claims.change(work, claim, data));
    return this.web.redirect(`/finance/progress-claims/${claim.id}`, { success: 'تم تحديث المستخلص' });
  }
  @Post('progress-claims/:id/submit') @RequirePermission(`${DONE}.edit`)
  async submit(@Res() _res: Response, @Param('id') id: string) {
    const claim = await this.changing(id, 'draft', 'المستخلص مقدم بالفعل');
    if (Number(claim.net) < 0) throw wrong('error', 'الخصومات أكبر من قيمة المستخلص');
    await this.run((work) => this.claims.change(work, claim, { status: 'submitted' }));
    return this.web.back({ success: 'تم تقديم المستخلص للاعتماد' });
  }
  @Post('progress-claims/:id/return') @RequirePermission(`${DONE}.approve`)
  async giveBack(@Res() _res: Response, @Param('id') id: string) {
    const claim = await this.changing(id, 'submitted', 'لا يُعاد إلا مستخلص مقدم للاعتماد');
    await this.run((work) => this.claims.change(work, claim, { status: 'draft' }));
    return this.web.back({ success: 'أُعيد المستخلص للتعديل' });
  }
  @Post('progress-claims/:id/approve') @RequirePermission(`${DONE}.approve`)
  async approve(@Res() _res: Response, @Param('id') id: string) {
    const claim = await this.changing(id);
    await this.run((work) => this.claims.approve(work, claim));
    return this.web.back({ success: 'تم اعتماد المستخلص وترحيل قيده' });
  }
  @Post('progress-claims/:id/cancel') @RequirePermission(`${DONE}.approve`)
  async cancel(@Res() _res: Response, @Param('id') id: string) {
    const claim = await this.changing(id);
    await this.run((work) => this.claims.cancel(work, claim));
    return this.web.back({ success: 'تم إلغاء المستخلص وعكس قيوده' });
  }
  @Post('progress-claims/:id/release-retention') @RequirePermission(`${DONE}.approve`)
  async release(@Res() _res: Response, @Param('id') id: string) {
    const claim = await this.changing(id);
    const body = await validForm({ amount: required(every(amount(-Infinity, Infinity), positive)), date: required(date) });
    await this.run((work) => this.claims.release(work, claim, round(float(body.amount)), parseDay(body.date)!));
    return this.web.back({ success: 'تم الإفراج عن المحتجز' });
  }
  @Delete('progress-claims/:id') @RequirePermission(`${DONE}.delete`)
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const claim = await this.changing(id, 'draft', 'لا يُحذف إلا مستخلص مسودة؛ المعتمد يُلغى');
    const now = this.records.now();
    await context().db.progress_claims.updateMany({ where: { id: claim.id, status: 'draft' }, data: { deleted_at: now, updated_at: now } });
    return this.web.redirect(`/finance/${claim.direction}-claims`, { success: 'تم حذف المستخلص' });
  }
}
