import { randomInt } from 'node:crypto';
import { Injectable } from '@nestjs/common';
import { clients, contract_payment_schedules, contracts, Prisma, projects } from '@prisma/client';
import { context, currentUser } from '../../common/context';
import { announce, countContract, countStatus, dashboardChanged } from '../../common/dashboard';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { parseDay, text } from '../../common/fields';
import { float, round, sum } from '../../common/numbers';
import { setting } from '../../common/settings';
import { TenantPrisma } from '../../prisma/databases';
import { NotFound, Refused } from '../../web/web-errors';
import { boqTotals } from '../clients/boq';
import { idOf } from '../clients/checks';
import { ClientScope } from '../clients/client-scope';
import { JourneyService, mayConfirmFees } from '../clients/journey.service';
import { ClientRecords, Tx, Work } from '../clients/records.service';
import { LedgerService } from '../finance/ledger.service';
import { changesOf, money, PapersService } from '../finance/papers.service';
import { PARTIES } from './labels';
import { Projects } from './projects.service';
import { inTurn } from '../../prisma/queue';

const { sql } = Prisma;
const OPEN = ['draft', 'active'];
/** The bill of quantities is what these are worth, and they have a document of their own. */
export const isDocumented = (type: string | null): type is 'boq' | 'cost_plus' => type === 'boq' || type === 'cost_plus';
const FOREIGN = ['USD', 'EUR', 'GBP', 'SAR', 'AED'];
const refuse = (field: string, message: string): never => { throw new ValidationError({ [field]: [message] }); };
export type Row = Record<string, unknown>;
type Line = ReturnType<Contracts['lines']>[number];

/** Every change to a contract goes through here, so that the rules of App\Models\Contract and what follows from them hold on every path. */
@Injectable()
export class Contracts {
  constructor(
    private readonly prisma: TenantPrisma, private readonly scope: ClientScope, private readonly projects: Projects, private readonly records: ClientRecords, private readonly journeys: JourneyService, private readonly papers: PapersService,
    private readonly ledger: LedgerService,
  ) {}

  async open(id: string): Promise<contracts> {
    const contract = await this.prisma.db.contracts.findFirst({ where: { id: BigInt(id) } });
    if (!contract) throw new NotFound();
    const user = currentUser();
    if (user.isPortalClient && (user.clientId === null || contract.client_id !== user.clientId)) throw new Refused('Unauthorized: You can only view your own contracts.');
    return contract;
  }
  schedules = (contract: contracts, tx: Tx = context().db) => tx.contract_payment_schedules.findMany({ where: { ...this.papers.own(), contract_id: contract.id, deleted_at: null }, orderBy: [{ sort_order: 'asc' }, { id: 'asc' }] });
  seenClients = () => this.scope.base();
  /** The contract's client, for whoever sees that client. */
  async clientOf({ client_id: id }: Pick<contracts, 'client_id'>): Promise<clients | null> {
    return id === null ? null : (await context().db.$queryRaw<clients[]>`select clients.* from clients where clients.id = ${id} and ${await this.scope.base()}`)[0] ?? null;
  }
  /** Who the other side of each contract is. */
  async parties(rows: contracts[]) {
    const [clients, people] = await Promise.all([this.projects.clients(rows.map((row) => row.client_id)), this.projects.users(rows.map((row) => (row.party_type === 'employee' ? row.party_id : null)))]);
    return (row: contracts) => {
      const client = clients.get(row.client_id!) ?? null;
      const { party_type: type } = row;
      const name = type === 'template' ? null : type === 'employee' && row.party_id ? people.get(row.party_id)?.name ?? null : type === 'other' && row.party_name ? row.party_name : client && (client.company || client.name);
      return {
        client: client && { id: client.id, name: client.name, company: client.company }, party_display_name: name, party_context_label: PARTIES[type ?? ''] ?? (row.client_id ? 'عقد مع عميل' : 'عقد'),
      };
    };
  }
  newNumber() {
    const random = Array.from({ length: 6 }, () => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'[randomInt(36)]).join('');
    return `CNT-${dayText(this.records.now()).replaceAll('-', '')}-${random}`;
  }

  /** Stores a new contract, or what changed in one, with everything that follows from it. */
  async save(work: Work, before: contracts | null, given: Partial<contracts>): Promise<contracts> {
    const { tx } = work;
    const next = { ...(before ?? { status: 'draft' }), ...given } as contracts;
    const changed = (...keys: (keyof contracts)[]) => { const changes = changesOf<Partial<contracts>>(before ?? {}, next); return keys.some((key) => key in changes); };
    if (changed('execution_type', 'fee_percent') && next.execution_type !== 'cost_plus') next.fee_percent = null;
    next.value = await this.valueOf(tx, next);
    const started = changed('status');
    // The value of a cost plus contract is not known ahead: it is a fee on what is spent.
    if (next.status === 'active' && started && next.execution_type !== 'cost_plus' && float(next.value) <= 0) {
      const why = ['لا يمكن تفعيل العقد بدون قيمة أكبر من صفر.'];
      throw new ValidationError({ value: why, status: why, error: why });
    }
    const [retyped, told] = [changed('execution_type'), changed('status', 'subject', 'title', 'contract_number', 'client_id', 'value')];
    const now = this.records.now();
    const saved = before === null
      ? await tx.contracts.create({ data: { ...this.papers.stamped(next), boq_document: Prisma.DbNull } })
      : await tx.contracts.update({ where: { id: before.id }, data: { ...changesOf(before, next), updated_at: now } });
    await countContract(work, saved.tenant_id, before, saved, now);

    const { id, client_id: clientId } = saved;
    if (OPEN.includes(saved.status) && started) await this.records.attempt(work, `Contract ${id} was not linked to its deal`, () => this.records.linkDeal(work, saved, 'contract_id', saved.status === 'active' ? 'won' : 'negotiation'));
    if (saved.status === 'active' && saved.execution_type && clientId && (started || retyped)) await this.records.attempt(work, `Client ${clientId} did not move on with contract ${id}`, () => this.journeys.advanceToContract(work, clientId));
    await this.openByItself(work, saved);
    if (told) {
      await announce(work, saved.tenant_id, 'contract', id, clientId, {
        title: `عقد: ${saved.subject || saved.title || (saved.contract_number ?? '')}`, description: `العميل: ${(await this.clientOf(saved))?.name ?? 'غير محدد'}`, status: saved.status, amount: saved.value && float(saved.value),
      }, before === null ? saved.created_at! : now);
      dashboardChanged(work, saved.tenant_id, false);
    }
    return saved;
  }

  /** An open contract without a value takes the total of its client's bill of quantities. */
  async valueOf(tx: Work['tx'], { value, client_id: client, execution_type: type, status }: contracts) {
    if (float(value) > 0 || !client || !isDocumented(type) || !OPEN.includes(status)) return value;
    const boq = await tx.client_boqs.findUnique({ where: { client_id: client }, include: { client_boq_items: true } });
    const total = boq ? boqTotals(boq, boq.client_boq_items).total : 0;
    return total > 0 ? new Prisma.Decimal(total) : value;
  }

  /** A contract with money on it stays. The quote it came from may become a contract again. */
  async remove(work: Work, contract: contracts) {
    const { tx } = work;
    const held = (await tx.invoices.count({ where: { contract_id: contract.id, deleted_at: null } })) || (await tx.contract_payment_schedules.count({ where: { contract_id: contract.id, status: 'paid', deleted_at: null } }));
    if (held) refuse('error', 'لا يمكن حذف العقد لأن عليه فواتير أو تحصيلات أو دفعة مدفوعة.');
    const now = this.records.now();
    await tx.contracts.update({ where: { id: contract.id }, data: { price_quote_id: null, deleted_at: now, updated_at: now } });
    await countContract(work, contract.tenant_id, contract, null, now);
  }

  // The project of a signed contract: App\Services\Work\ProjectFromContractService. It is collected by the contract's payments, so it starts without an invoice.

  mayOpenProject = (contract: contracts) => contract.status === 'active' && Boolean(contract.execution_type?.trim()) && contract.client_id !== null && contract.project_id === null;

  /** Where the settings say so. A failure does not undo the contract. */
  private async openByItself(work: Work, contract: contracts) {
    if (this.mayOpenProject(contract) && (await work.tx.system_settings.findFirst({ orderBy: { id: 'asc' } }))?.auto_create_project_from_contract) await this.records.attempt(work, `Contract ${contract.id} has no project`, () => this.openProject(work, contract));
  }
  async restored(work: Work, contract: contracts, now: Date) {
    const value = await this.valueOf(work.tx, contract);
    if (value !== contract.value) await work.tx.contracts.update({ where: { id: contract.id }, data: { value } });
    await countContract(work, contract.tenant_id, null, { ...contract, value }, now);
    await this.openByItself(work, { ...contract, value });
  }

  async openProject(work: Work, { id }: Pick<contracts, 'id'>): Promise<projects> {
    const { tx } = work;
    await tx.$queryRaw`select id from contracts where id = ${id} for update`;
    const contract = await tx.contracts.findUniqueOrThrow({ where: { id } });
    if (!this.mayOpenProject(contract)) refuse('contract', 'لا يمكن فتح مشروع: العقد يجب أن يكون نشطاً، له نوع تنفيذ وعميل، وغير مربوط بمشروع.');
    const { client_id: clientId, currency } = contract;
    const [client, own] = [await this.clientOf(contract), await tx.clients.findUnique({ where: { id: clientId! }, select: { branch_id: true } })];
    const branch = own?.branch_id ?? null;
    const site = Object.fromEntries(Object.entries({ unit_type: client?.unit_type, unit_area: client?.unit_area, city: client?.unit_location, site_address: client?.visit_location }).filter(([, value]) => value?.trim()));
    const now = this.records.now();
    const { project, only } = await this.addProject(work, {
      ...site, name: [...(contract.title || contract.subject)].slice(0, 255).join(''), client_id: clientId, branch_id: branch, currency: currency || 'EGP', start_date: contract.start_date ?? new Date(dayText(now)), end_date: contract.end_date,
      budget: { fees: 0, honorarium: 0, total: float(contract.value) }, status: 'planning',
    }, client?.name);
    await tx.contracts.update({ where: { id }, data: { project_id: project.id, updated_at: now } });
    await this.prisma.within(tx).invoices.updateMany({ where: { contract_id: id, project_id: null }, data: { project_id: project.id, updated_at: now } });
    // A client has one bill of quantities: with several projects nobody can tell which it is of, so it is frozen by hand.
    const boq = only ? await this.projects.estimateOf(clientId, tx) : null;
    if (boq && boqTotals(boq.boq, boq.items).subtotal > 0) await this.projects.freeze(work, project, boq);
    await this.logProject(work, project);
    return project;
  }
  /** Stores a new project with its cost center and what the dashboard counts of it. `only`: it is the only one of its client. */
  async addProject(work: Work, data: Omit<Prisma.projectsUncheckedCreateInput, 'code' | 'tenant_id'> & { status: string; code?: string | null }, client?: string) {
    const { tx } = work;
    const { id: by, tenantId } = currentUser();
    const now = this.records.now();
    const created = { tenant_id: tenantId, created_at: now, updated_at: now };
    const branch = (data.branch_id as bigint | null | undefined) ?? null;
    const project = await tx.projects.create({ data: { ...data, code: data.code ?? (await this.nextCode(tx, now.getUTCFullYear(), branch)), created_by: by, ...created } });
    const only = await this.centerOf(work, project);
    await countStatus(work, tenantId, 'projects', null, project.status, now);
    await announce(work, tenantId, 'project', project.id, project.client_id, { title: `مشروع جديد: ${project.name}`, description: `العميل: ${client ?? 'غير محدد'}`, status: project.status, amount: null }, now);
    dashboardChanged(work, tenantId, false);
    return { project, only };
  }
  /** The project's cost center carries its name, code and branch. A new one of a client's only project takes what was entered on the client before; says whether it is the only one. */
  async centerOf({ tx }: Work, project: projects): Promise<boolean> {
    const now = this.records.now();
    const data = { code: project.code, name: project.name, branch_id: project.branch_id, updated_at: now };
    if ((await tx.cost_centers.updateMany({ where: { project_id: project.id }, data })).count) return false;
    const center = await tx.cost_centers.create({ data: { ...data, project_id: project.id, tenant_id: project.tenant_id, created_at: now } });
    const only = project.client_id !== null && (await this.prisma.within(tx).projects.count({ where: { client_id: project.client_id } })) === 1;
    if (only) await this.adoptEntries(tx, center.id, project.tenant_id, project.client_id!);
    return only;
  }
  logProject = async (work: Work, project: projects) => { if (project.client_id !== null) await this.records.log(work, project.client_id, { action: 'project_created', description: `تم إنشاء مشروع: ${project.name} (${project.code})`, new: project.name, subject: ['Project', project.id] }); };
  /** One series for all, or for each branch if the settings say so. It counts every company, as codes are unique in the whole database. */
  async nextCode(tx: Tx, year: number, branch: bigint | null): Promise<string> {
    await inTurn(tx, 'project_codes');
    const start = `${text(await setting('projects.project_prefix'))}${year}-`;
    const perBranch = (await tx.system_settings.findFirst({ orderBy: { id: 'asc' } }))?.reset_file_numbering_per_branch ?? false;
    const rows = await tx.$queryRaw<{ rest: string }[]>`select substr(code, ${start.length + 1}::int) as rest from projects where starts_with(code, ${start}) and (${!perBranch} or branch_id is not distinct from ${branch}::bigint) for update`;
    return start + String(Math.max(0, ...rows.filter(({ rest }) => /^\d+$/.test(rest)).map(({ rest }) => Number(rest))) + 1).padStart(4, '0');
  }
  /** What was entered on the client before there was a project had no cost center: it goes to that of the only one, with the entries that reverse it. Amounts and accounts stay. */
  private adoptEntries = (tx: Tx, center: bigint, tenantId: bigint | null, client: bigint) => tx.$executeRaw`
    with own as (select e.id from journal_entries e where e.tenant_id = ${tenantId} and (
      (e.reference_type = 'stock_issue' and e.reference_id in (select id from stock_movements where client_id = ${client})) or (e.reference_type = 'stock_issue_return' and e.reference_id in (select id from client_material_returns where client_id = ${client}))
      or (e.reference_type = 'invoice' and e.reference_id in (select id from invoices where client_id = ${client})) or (e.reference_type = 'payment' and e.reference_id in (select id from payments where client_id = ${client}))
      or (e.reference_type = ${'App\\Models\\Finance\\CreditNote'} and e.reference_id in (select id from credit_notes where client_id = ${client}))))
    update journal_entry_lines set cost_center_id = ${center} where cost_center_id is null
      and journal_entry_id in (select id from own union select id from journal_entries where reference_type = 'journal_entry_reversal' and reference_id in (select id from own))
      and account_id in (select id from chart_of_accounts where account_type in ('revenue', 'expenses') and cost_center_policy is distinct from 'not_accepted')`;

  // The payments of a contract: App\Services\Work\ContractPaymentScheduleService

  /** Puts these rows in the place of the ones there. A paid one stays as it is, and one that becomes paid is invoiced and collected. */
  replaceSchedule = (id: bigint, rows: Row[]) => this.records.transaction(async (work) => {
    const { tx } = work;
    await tx.$queryRaw`select id from contracts where id = ${id} for update`;
    const contract = await tx.contracts.findUniqueOrThrow({ where: { id } });
    if (contract.value === null) return refuse('rows', 'يجب تحديد قيمة العقد قبل حفظ جدول الدفعات.');
    const existing = await this.schedules(contract, tx);
    const paid = existing.filter((row) => row.status === 'paid');
    if (!rows.length && paid.length) refuse('rows', 'لا يمكن تفريغ جدول الدفعات لوجود دفعات مدفوعة.');
    const lines = rows.length ? this.lines(rows, float(contract.value)) : [];
    this.keepPaid(paid, lines);

    const now = this.records.now();
    for (const [index, { id: given, via, ...line }] of lines.entries()) {
      const old = existing.find((row) => row.id === given);
      const data = old?.status === 'paid' ? { sort_order: index } : { ...line, sort_order: index };
      const saved = old
        ? await tx.contract_payment_schedules.update({ where: { id: old.id }, data: { ...changesOf(old, data), updated_at: now } })
        : await tx.contract_payment_schedules.create({ data: { ...line, sort_order: index, contract_id: contract.id, tenant_id: contract.tenant_id, created_at: now, updated_at: now } });
      if (old?.status !== 'paid') await this.collect(work, contract, saved, via);
    }
    const gone = existing.filter((row) => !lines.some((line) => line.id === row.id)).map((row) => row.id);
    await tx.contract_payment_schedules.updateMany({ where: { id: { in: gone } }, data: { deleted_at: now, updated_at: now } });
  });

  private lines(rows: Row[], worth: number) {
    const read = rows.map((row, i) => {
      const wrong = (field: string, message: string) => refuse(`rows.${i}.${field}`, message);
      const [title, milestone] = [text(row.title).trim(), text(row.milestone).trim() || null];
      if (!title) wrong('title', 'عنوان الدفعة مطلوب.');
      let [percentage, amount] = [row.percentage, row.amount].map((value) => (text(value) === '' ? null : float(value))) as [number | null, number | null];
      if (percentage === null && amount === null) wrong('amount', 'يجب إدخال نسبة أو مبلغ لكل دفعة.');
      if (percentage !== null && (percentage < 0 || percentage > 100)) wrong('percentage', 'النسبة يجب أن تكون بين 0 و 100.');
      if (amount !== null && amount < 0) wrong('amount', 'المبلغ لا يمكن أن يكون سالباً.');
      const due = parseDay(row.due_date);
      if (!due && !milestone) wrong('due_date', 'يجب تحديد تاريخ استحقاق أو معلم لكل دفعة.');
      const shared = amount === null;
      if (shared) amount = round(worth * (percentage! / 100));
      else if (percentage === null && worth > 0) percentage = round((amount! / worth) * 100, 4);
      return { shared, id: idOf(row.id), title, percentage, amount: round(amount!), due_date: due, milestone, status: text(row.status) || 'pending', via: row };
    });
    const ids = read.flatMap((row) => row.id ?? []);
    if (new Set(ids).size < ids.length) refuse('rows', 'لا يمكن تكرار الصف نفسه في جدول الدفعات.');

    // Shares are rounded one by one: what that leaves goes on the last of them. Each may be off by half of 0.01% of the value and half a piastre.
    const shares = read.filter((row) => row.shared);
    const left = round(worth - sum(read.map((row) => row.amount)));
    const last = shares.findLast((row) => row.amount + left >= 0);
    if (last && Math.abs(left) >= 0.01 && Math.abs(left) <= shares.length * (worth * 0.00005 + 0.005)) {
      last.amount = round(last.amount + left);
      if (worth > 0) last.percentage = round((last.amount / worth) * 100, 4);
    }
    const total = round(sum(read.map((row) => row.amount)));
    if (Math.abs(total - round(worth)) > 0.01) refuse('rows', `مجموع مبالغ الدفعات (${money(total)}) يجب أن يساوي قيمة العقد (${money(round(worth))}).`);
    return read.map(({ shared: _, ...row }) => row);
  }
  private keepPaid(paid: contract_payment_schedules[], lines: Line[]) {
    for (const row of paid) {
      const line = lines.find(({ id }) => id === row.id);
      if (!line) return refuse('rows', `لا يمكن حذف دفعة بحالة «مدفوع» (${row.title}).`);
      if (line.status !== 'paid') refuse('rows', `لا يمكن تغيير حالة الدفعة المدفوعة «${row.title}».`);
      if (line.amount !== round(float(row.amount))) refuse('rows', `لا يمكن تعديل مبلغ دفعة مدفوعة («${row.title}»).`);
      if (line.title !== row.title.trim()) refuse('rows', `لا يمكن تعديل عنوان دفعة مدفوعة («${row.title}»).`);
    }
  }

  /** An invoice for the payment and its collection, once, in cash unless told how. A contract without a client brings no income. */
  private async collect(work: Work, contract: contracts, row: contract_payment_schedules, via: Row) {
    const { tx } = work;
    const key = `contract-schedule-${row.id}`;
    const amount = float(row.amount);
    if (row.status !== 'paid' || !contract.client_id || amount <= 0 || (await tx.payments.count({ where: { idempotency_key: key } }))) return;
    if (!mayConfirmFees(currentUser())) refuse('rows', 'تسجيل دفعة كمدفوعة يحتاج صلاحية إنشاء الدفعات في الحسابات.');
    const now = this.records.now();
    const today = new Date(dayText(now));
    const period = (await this.ledger.periodOf(tx, today)) ?? refuse('rows', 'لا توجد فترة مالية لتاريخ اليوم، أنشئها من «الفترات المالية» أولاً.');
    const currency = contract.currency || 'EGP';
    if (FOREIGN.includes(currency.toUpperCase())) refuse('rows', `العقد بعملة أجنبية (${currency})؛ سجّل فاتورة الدفعة وتحصيلها من الحسابات لتكتب سعر الصرف.`);
    const { name } = await tx.clients.findUniqueOrThrow({ where: { id: contract.client_id }, select: { name: true } });
    const client = await this.clientOf(contract);
    const [value, zero] = [new Prisma.Decimal(amount), new Prisma.Decimal(0)];
    const paper = { client_id: contract.client_id, client_name: name, currency, description: `دفعة «${row.title}» من العقد ${contract.contract_number ?? ''}`, fiscal_period_id: period.id };
    const invoice = await this.papers.saveInvoice(work, null, {
      ...paper, client_email: client?.email ?? '', client_phone: client?.phone ?? '', client_address: client?.address ?? '', contract_id: contract.id, project_id: contract.project_id, items: [{ description: paper.description, quantity: 1, rate: amount, amount }],
      subtotal: value, tax_rate: zero, tax_amount: zero, total: value, status: 'sent', invoice_date: today, due_date: row.due_date,
    });
    await this.papers.savePayment(work, null, {
      ...paper, tenant_id: contract.tenant_id, invoice_id: invoice.id, invoice_number: invoice.invoice_number, amount: value, status: 'completed', payment_method: text(via.payment_method) || 'cash', bank_account_id: idOf(via.bank_account_id),
      payment_date: today, processed_at: now, idempotency_key: key,
    });
  }

  /** Whether the payments come to the value of the contract. Without any there is nothing to compare. */
  matches(contract: contracts, rows: contract_payment_schedules[]) {
    if (!rows.length) return true;
    return contract.value !== null && Math.abs(round(sum(rows.map((row) => float(row.amount)))) - round(float(contract.value))) <= 0.01;
  }

  /** Our branches and the addresses we publish, to say where the contract is signed. */
  async places() {
    const { db } = context();
    const [branches, sites] = await Promise.all([this.prisma.db.branches.findMany({ where: { is_active: true }, orderBy: { name: 'asc' } }), db.site_contact_infos.findMany({ where: { type: 'branch', is_active: true }, orderBy: [{ sort_order: 'asc' }, { id: 'asc' }] })]);
    const link = (value: string | null) => { const given = (value ?? '').trim(); return /^[a-z][a-z0-9+.-]*:\/\/[^\s/]/i.test(given) && URL.canParse(given) ? given : null; };
    return {
      branches: branches.map(({ id, name, code, address, phone }) => ({ value: id, name, title: code ? `${name} (${code})` : name, address, phone, map_url: null })),
      sites: sites.map((site) => {
        const title = [...new Set([site.label, site.locality].map((part) => (part ?? '').trim()).filter(Boolean))].join(' — ') || 'موقع';
        return { value: site.id, name: title, title, address: site.value, phone: site.telephone, map_url: link(site.value_extra) };
      }),
    };
  }
  /** What a client's own bill of quantities comes to, or null without one. */
  async estimated(clientId: bigint): Promise<Prisma.Decimal | null> {
    const own = await this.projects.estimateOf(clientId);
    return own && new Prisma.Decimal(boqTotals(own.boq, own.items).total);
  }
  /** How the meeting with the client priced the work, if it did. */
  pricedBy = async (client: clients) => text((await this.journeys.load(client)).meeting.cost_type) || null;
  rows = (where: Prisma.Sql, tail: Prisma.Sql) => context().db.$queryRaw<contracts[]>`select contracts.* from contracts where ${where} ${tail}`;
  mine = () => sql`contracts.deleted_at is null and ${this.scope.own('contracts')}${currentUser().isPortalClient ? sql` and contracts.client_id = ${currentUser().clientId ?? -1n}` : Prisma.empty}`;
}
