import { Controller, Delete, Get, HttpCode, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { contracts, Prisma } from '@prisma/client';
import { isEmail } from 'class-validator';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { PDF_FAILED } from '../../common/exports.service';
import { amount, date, eachOf, every, integer, list, nullable, oneOf, present, required, Rule, string, text, validForm } from '../../common/fields';
import { float, round, sum } from '../../common/numbers';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { servedAs, Upload } from '../../common/uploads';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { all, ClientScope, Sql } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { FinanceLists } from '../finance/lists';
import { asked, askedNumber, contains } from '../inventory/lookups';
import { CONTRACT_UPLOAD, ContractForms } from './contract-form.service';
import { ContractPapers, PARTIES, PLACES } from './contract-paper.service';
import { Contracts, isDocumented, Row } from './contracts.service';
import { CONTRACT_STATUSES } from './labels';
import { SCHEDULE_STATUSES } from './project-file.service';
import { cameFrom, MANAGEMENT_PAGE } from './projects.controller';
import { day, mapOrList, Projects, url } from './projects.service';

const { sql, join } = Prisma;
const [VIEW, CREATE, EDIT] = ['work.contracts.view', 'work.contracts.create', 'work.contracts.edit'];
const HOME = '/work/contracts';
const OFFER_STATUSES = ['draft', 'sent', 'accepted', 'rejected', 'expired'];
/** Old contracts without a type stand with those of the bill of quantities. */
const ofKind = (kind: string) => (kind === 'cost_plus' ? sql`contracts.execution_type = 'cost_plus'` : sql`contracts.execution_type is distinct from 'cost_plus'`);
const counts = (statuses: string[]) => join([sql`count(*) as total`, ...statuses.map((status) => sql`count(*) filter (where status = ${status}) as ${Prisma.raw(status)}`)]);
const listCan = (area: string) => Object.fromEntries(['create', 'edit', 'delete'].map((action) => [action, currentUser().can(`${area}.${action}`)]));
type Party = { id: bigint; name: string; company?: string | null };

/** The contracts, the page of each, and the changes made on it. */
@Controller('work/contracts')
@Screen('signed-in')
@RequirePermission(VIEW)
export class ContractsController {
  constructor(
    private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly scope: ClientScope, private readonly contracts: Contracts, private readonly projects: Projects, private readonly records: ClientRecords,
    private readonly forms: ContractForms, private readonly papers: ContractPapers, private readonly lists: FinanceLists,
  ) {}

  /** Who the other side of each contract is. */
  private async parties(rows: contracts[]) {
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

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const { db } = context();
    const isClient = currentUser().isPortalClient;
    const canView3d = !isClient && currentUser().can('finance.price_quotes.view');
    if (canView3d && asked('kind') === '3d') return this.offers();
    const [search, status, perPage, mine] = [asked('search'), asked('status'), perPageOf(req, 15), this.contracts.mine()];
    const inStatus = status ? sql`contracts.status = ${status}` : sql`true`;
    let kind = asked('kind');
    // Without a tab chosen, the one that has contracts of this status opens.
    if (!['cost_plus', 'boq'].includes(kind)) {
      const [has] = await db.$queryRaw<{ plus: bigint; every: bigint }[]>`select count(*) filter (where ${ofKind('cost_plus')}) as plus, count(*) as every from contracts where ${mine} and ${inStatus}`;
      kind = has!.plus || !has!.every ? 'cost_plus' : 'boq';
    }
    const where = all(mine, ofKind(kind), inStatus, search ? sql`${contains(search, 'contracts.contract_number', 'contracts.subject')} or ${await this.client(contains(search, 'clients.name', 'clients.company'))}` : sql`true`);
    const [rows, [count], [stats]] = await Promise.all([
      this.contracts.rows(where, sql`order by contracts.id limit ${perPage} offset ${(pageOf(req) - 1) * perPage}`), db.$queryRaw<{ n: bigint }[]>`select count(*) as n from contracts where ${where}`,
      db.$queryRaw<Record<string, bigint>[]>`select ${counts(Object.keys(CONTRACT_STATUSES))} from contracts where ${mine} and ${ofKind(kind)}`,
    ]);
    const partiesOf = await this.parties(rows);
    return this.web.page('Work/Contracts/Index', {
      contracts: paginate(req, rows.map((row) => {
        const { boq_document: _, ...shown } = row;
        return { ...shown, value: row.value && row.value.toFixed(2), fee_percent: row.fee_percent && row.fee_percent.toFixed(2), start_date: day(row.start_date), end_date: day(row.end_date), ...partiesOf(row) };
      }), Number(count!.n), perPage),
      stats, filters: filtersOf(req, ['search', 'status']), can: { ...listCan('work.contracts'), boq_document: !isClient }, kind, canView3d,
      ...((req.get('x-inertia-partial-data') ?? '').split(',').includes('boqClients') && { boqClients: async () => db.$queryRaw<object[]>`select id, name from clients where ${await this.scope.base()} order by sort_order, id` }),
    });
  }
  private client = async (where: Sql) => sql`exists (select 1 from clients where clients.id = contracts.client_id and ${await this.scope.base()} and (${where}))`;

  /** The contracts of 3D designs are the quotes that carry an offer. */
  private async offers() {
    const { req } = web();
    const { db } = context();
    const [search, status, perPage] = [asked('search'), asked('status'), perPageOf(req, 15)];
    const own = sql`price_quotes.deleted_at is null and ${this.scope.own('price_quotes')} and price_quotes.offer is not null`;
    const where = all(own, search ? contains(search, 'price_quotes.quote_number', 'price_quotes.client_name') : sql`true`, status ? sql`price_quotes.status = ${status}` : sql`true`);
    const [ids, [count], [stats]] = await Promise.all([
      db.$queryRaw<{ id: bigint }[]>`select id from price_quotes where ${where} order by id desc limit ${perPage} offset ${(pageOf(req) - 1) * perPage}`, db.$queryRaw<{ n: bigint }[]>`select count(*) as n from price_quotes where ${where}`,
      db.$queryRaw<Record<string, bigint>[]>`select ${counts(OFFER_STATUSES)} from price_quotes where ${own}`,
    ]);
    const quotes = await db.price_quotes.findMany({ where: { id: { in: ids.map(({ id }) => id) } }, orderBy: { id: 'desc' } });
    return this.web.page('Work/Contracts/Index', {
      contracts: paginate(req, quotes.map((quote) => ({
        id: quote.id, contract_number: quote.quote_number, subject: text((quote.offer as Row).project) || quote.description || 'عقد تصميم 3D', party_display_name: quote.client_name, type: '3d', value: float(quote.total), currency: quote.currency, status: quote.status,
        start_date: day(quote.quote_date), end_date: day(quote.expiry_date),
      })), Number(count!.n), perPage),
      stats, filters: filtersOf(req, ['search', 'status']), can: listCan('finance.price_quotes'), kind: '3d', canView3d: true,
    });
  }

  /** The clients, people and places a contract may name. */
  private async choices() {
    return {
      clients: await context().db.$queryRaw<(Party & { sort_order: number })[]>`select id, name, company, sort_order from clients where ${await this.scope.base()} order by sort_order, id`,
      users: await this.prisma.db.users.findMany({ where: { status: 'active' }, orderBy: { name: 'asc' }, select: { id: true, name: true, email: true } }), location_options: await this.contracts.places().then(({ branches, sites }) => { const shown = ({ name: _, ...place }: (typeof branches)[number] | (typeof sites)[number]) => place; return { branches: branches.map(shown), sites: sites.map(shown) }; }),
    };
  }
  @Get('create') @RequirePermission(VIEW, CREATE)
  async create(@Res() _res: Response) {
    const [id, type, choices] = [askedNumber('client_id'), asked('execution_type'), await this.choices()];
    const client = choices.clients.find((one) => one.id === id);
    const priced = await context().db.$queryRaw<{ client_id: bigint; type: string }[]>`select a.client_id, a.meta->>'cost_type' as type from client_assignments a where ${this.scope.own('a')} and a.meta->>'cost_type' <> '' order by a.id`;
    return this.web.page('Work/Contracts/Create', {
      ...choices, preselected_client_id: id, preselected_execution_type: isDocumented(type) ? type : null, client_cost_types: mapOrList(priced.map((row) => [String(row.client_id), row.type])),
      default_contract_subject: client ? `عقد خدمات — ${client.company ? `${client.name} — ${client.company}`.trim() : client.name}` : null,
    });
  }

  private async attachments(contract: contracts) {
    // Laravel writes these rows without a company, so they are found by their contract alone.
    const rows = await context().db.contract_attachments.findMany({ where: { contract_id: contract.id }, orderBy: { id: 'asc' } });
    const link = (id: bigint, action: string) => url(`${HOME}/${contract.id}/attachments/${id}/${action}`);
    return rows.map(({ id, original_filename, file_size, mime_type }) => ({ id, original_filename, file_size, mime_type, view_url: link(id, 'view'), download_url: link(id, 'download') }));
  }

  @Get(':id')
  async show(@Param('id') id: string, @Res() _res: Response) {
    const contract = await this.contracts.open(id);
    const { db } = this.prisma;
    const user = currentUser();
    const staff = !user.isPortalClient;
    const value = float(contract.value);
    const linked = contract.price_quote_id ? await db.price_quotes.findFirst({ where: { id: contract.price_quote_id } }) : null;
    // The quote it came from, else the client's newest one that is not for a 3D design.
    const quote = !contract.client_id || contract.price_quote_id ? linked : await db.price_quotes.findFirst({ where: { client_id: contract.client_id, offer: { equals: Prisma.DbNull } }, orderBy: { id: 'desc' } });
    const [schedules, attachments, partiesOf] = await Promise.all([this.contracts.schedules(contract), this.attachments(contract), this.parties([contract])]);
    const project = contract.project_id && user.can('work.projects.view') ? await db.projects.findFirst({ where: { id: contract.project_id }, select: { id: true, code: true } }) : null;
    return this.web.page('Work/Contracts/Show', {
      quote_mismatch: staff && contract.client_id && quote && value > 0 && Math.abs(value - float(quote.total)) > 0.01 ? { quote_number: quote.quote_number, total: float(quote.total), value } : null,
      contract: {
        ...this.shown(contract), ...partiesOf(contract), location_source_label: PLACES[contract.location_type ?? ''] ?? null, party_name: contract.party_name, party_type: contract.party_type, status_label: CONTRACT_STATUSES[contract.status] ?? contract.status,
        fee_percent: contract.fee_percent && float(contract.fee_percent), project, created_at: contract.created_at, updated_at: contract.updated_at, price_quote: linked && { id: linked.id, quote_number: linked.quote_number },
        payment_schedules: schedules.map(({ id: row, title, percentage, amount: sumOf, due_date, milestone, status, sort_order }) => ({
          id: row, title, percentage: percentage && float(percentage), amount: sumOf && float(sumOf), due_date: day(due_date), milestone, status, status_label: SCHEDULE_STATUSES[status] ?? status, sort_order,
        })),
        payment_schedule_total: round(sum(schedules.map((row) => float(row.amount)))), payment_schedule_matches_value: this.contracts.matches(contract, schedules), attachments,
      },
      can: { edit: user.can(EDIT), activate: staff && contract.status === 'draft' && user.can(EDIT), boq_document: staff && isDocumented(contract.execution_type), open_project: staff && user.can('work.projects.create') && this.contracts.mayOpenProject(contract) },
    });
  }
  private shown = ({ id, contract_number, subject, title, location_link, location_type, type, value, currency, start_date, end_date, status, execution_type, description, terms }: contracts) => ({
    id, contract_number, subject, title, location_link, location_type, type, value: value && value.toFixed(2), currency, start_date: day(start_date), end_date: day(end_date), status, execution_type, description, terms,
  });

  @Get(':id/edit') @RequirePermission(VIEW, EDIT)
  async edit(@Param('id') id: string, @Res() _res: Response) {
    const contract = await this.contracts.open(id);
    const type = contract.party_type ?? (contract.client_id ? 'client' : 'template');
    return this.web.page('Work/Contracts/Edit', {
      contract: {
        ...this.shown(contract), location_id: contract.location_id, client_id: contract.client_id, party_type: type, party_id: type === 'client' ? contract.party_id || contract.client_id : contract.party_id, party_name: contract.party_name ?? '',
        fee_percent: contract.fee_percent && contract.fee_percent.toFixed(2), attachments: (await this.attachments(contract)).map(({ file_size: _, ...file }) => file),
      },
      ...(await this.choices()),
    });
  }

  @Get(':id/activities')
  async activities(@Param('id') id: string, @Res() _res: Response) {
    const { id: key, contract_number, subject } = await this.contracts.open(id);
    const { db } = context();
    const rows = await db.client_activities.findMany({ where: { subject_type: 'Contract', subject_id: key }, orderBy: [{ created_at: 'desc' }, { id: 'desc' }] });
    const people = await db.users.findMany({ where: { id: { in: rows.flatMap((row) => row.user_id ?? []) }, deleted_at: null }, select: { id: true, name: true } });
    return this.web.json({
      contract: { id: key, contract_number, subject },
      activities: rows.map((row) => ({
        id: row.id, type: null, action: row.action, description: row.description, user_name: people.find((person) => person.id === row.user_id)?.name ?? 'النظام', old_value: row.old_value, new_value: row.new_value, created_at: row.created_at,
      })),
    });
  }

  @Get(':id/print')
  async print(@Param('id') id: string, @Res() _res: Response) {
    const contract = await this.contracts.open(id);
    const bytes = await this.papers.pdf(contract);
    return bytes ? this.web.download(await this.papers.named(`contract_${contract.contract_number ?? ''}_${dayText(this.records.now())}`), 'application/pdf', bytes) : this.web.back({ error: PDF_FAILED });
  }
  @Post(':id/send-email') @RequirePermission(VIEW, EDIT) @HttpCode(302)
  async mail(@Param('id') id: string, @Res() _res: Response) {
    const contract = await this.contracts.open(id);
    const form = await validForm({ email: nullable((value, label) => (isEmail(value, { require_tld: false }) ? null : `صيغة ${label} غير صحيحة.`)), message: nullable(string(2000)) });
    const to = text(form.email) || (await this.contracts.clientOf(contract))?.email;
    if (!to) return this.web.back({ error: 'لا يوجد بريد مستلم. أدخل بريداً صالحاً أو اربط عقداً بعميل له بريد.' });
    const bytes = await this.papers.pdf(contract);
    if (!bytes) return this.web.back({ error: PDF_FAILED });
    await this.papers.send(contract, to, text(form.message), bytes);
    if (contract.client_id) await this.records.transaction((work) => this.records.log(work, contract.client_id!, { action: 'contract_emailed', description: `تم إرسال نسخة من العقد: ${contract.contract_number ?? ''}`, new: contract.contract_number ?? undefined, subject: ['Contract', contract.id] }));
    return this.web.back({ success: 'تم إرسال النسخة بنجاح' });
  }

  // Changes

  @Post() @RequirePermission(VIEW, CREATE) @HttpCode(302)
  async store(@Res() _res: Response) {
    const { id, execution_type } = await this.forms.create();
    return this.web.redirect(isDocumented(execution_type) ? `${HOME}/${id}/boq-document` : HOME, { success: 'تم إنشاء العقد بنجاح' });
  }
  private async change(id: string) {
    const contract = await this.contracts.open(id);
    await this.forms.update(contract);
    return this.web.redirect(`${HOME}/${contract.id}`, { success: 'تم تحديث العقد بنجاح' });
  }
  @Put(':id') @RequirePermission(VIEW, EDIT)
  update(@Param('id') id: string, @Res() _res: Response) { return this.change(id); }
  @Patch(':id') @RequirePermission(VIEW, EDIT)
  patch(@Param('id') id: string, @Res() _res: Response) { return this.change(id); }

  @Post(':id/attachments') @RequirePermission(VIEW, EDIT) @HttpCode(302)
  async attach(@Param('id') id: string, @Res() _res: Response) {
    const contract = await this.contracts.open(id);
    const form = await validForm({ file: required(...CONTRACT_UPLOAD) });
    await this.records.transaction((work) => this.forms.keep(work, contract.id, [form.file as Upload]));
    return this.web.back({ success: 'تم رفع المرفق بنجاح' });
  }
  @Delete(':id/attachments/:attachment') @RequirePermission(VIEW, EDIT)
  async detach(@Param('id') id: string, @Param('attachment') attachment: string, @Res() _res: Response) {
    await this.forms.remove(await this.forms.find(await this.contracts.open(id), attachment));
    return this.web.back({ success: 'تم حذف المرفق بنجاح' });
  }
  private async send(id: string, attachment: string, inline: boolean) {
    const row = await this.forms.find(await this.contracts.open(id), attachment);
    const bytes = await this.forms.bytes(row);
    return this.web.download(row.original_filename, servedAs(bytes), bytes, { inline });
  }
  @Get(':id/attachments/:attachment/download')
  download(@Param('id') id: string, @Param('attachment') attachment: string, @Res() _res: Response) { return this.send(id, attachment, false); }
  @Get(':id/attachments/:attachment/view')
  view(@Param('id') id: string, @Param('attachment') attachment: string, @Res() _res: Response) { return this.send(id, attachment, true); }

  @Post(':id/activate') @RequirePermission(VIEW, EDIT) @HttpCode(302)
  async activate(@Param('id') id: string, @Res() _res: Response) {
    const { id: key } = await this.contracts.open(id);
    const contract = await this.records.transaction(async (work) => {
      // Two at once: the second waits, then finds it active.
      await work.tx.$queryRaw`select id from contracts where id = ${key} for update`;
      const draft = await work.tx.contracts.findUniqueOrThrow({ where: { id: key } });
      if (draft.status !== 'draft') throw new ValidationError({ status: ['لا يمكن تفعيل عقد ليس مسودة.'] });
      const saved = await this.contracts.save(work, draft, { status: 'active' });
      await this.forms.logUpdated(work, saved);
      return saved;
    });
    await this.forms.activated(contract);
    return this.web.redirect(`${HOME}/${key}`, { success: 'تم تفعيل العقد' });
  }

  @Post(':id/open-project') @RequirePermission('work.projects.create', VIEW) @HttpCode(302)
  async openProject(@Param('id') id: string, @Res() _res: Response) {
    const contract = await this.contracts.open(id);
    const project = await this.records.transaction((work) => this.contracts.openProject(work, contract));
    return this.web.redirect(`/projects/${project.id}`, { success: 'تم فتح المشروع بنجاح' });
  }

  @Put(':id/payment-schedule') @RequirePermission(VIEW, EDIT)
  async schedule(@Param('id') id: string, @Res() _res: Response) {
    const contract = await this.contracts.open(id);
    const any = amount(-Infinity, Infinity);
    const row: Record<string, Rule> = {
      id: nullable(integer), title: nullable(string(255)), percentage: nullable(any), amount: nullable(any), due_date: nullable(date), milestone: nullable(string(255)), status: nullable(every(string(), oneOf(...Object.keys(SCHEDULE_STATUSES)))),
    };
    const { rows } = await validForm(async (body) => ({
      rows: present(list), ...eachOf(body, 'rows', Object.fromEntries(Object.entries(row).map(([field, rule]) => [field, () => rule]))), ...(await this.collecting(body.rows)),
    }));
    // A row that says nothing is not one.
    const known = [...Object.keys(row), 'payment_method', 'bank_account_id'];
    const sent = Object.values(rows as object).filter((one): one is Row => one !== null && typeof one === 'object' && known.some((field) => field in one));
    await this.contracts.replaceSchedule(contract.id, sent);
    return this.web.redirect(`${HOME}/${contract.id}`, { success: 'تم حفظ جدول الدفعات بنجاح' });
  }
  /** How a payment that is now paid came in. */
  private async collecting(rows: unknown): Promise<Record<string, Rule>> {
    const rules: Record<string, Rule> = {};
    for (const [key, row] of Object.entries((rows ?? {}) as Record<string, Row | null>)) {
      if (row === null || typeof row !== 'object' || row.status !== 'paid') continue;
      Object.assign(rules, await this.lists.receiptRules(row.payment_method, `rows.${key}.`));
    }
    return rules;
  }

  @Delete(':id') @RequirePermission(VIEW, 'work.contracts.delete')
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    const contract = await this.contracts.open(id);
    await this.records.transaction((work) => this.contracts.remove(work, contract));
    const flash = { success: 'تم حذف العقد بنجاح' };
    return cameFrom(MANAGEMENT_PAGE) ? this.web.back(flash) : this.web.redirect(HOME, flash);
  }
}
