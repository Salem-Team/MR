import { Controller, Get, HttpCode, Param, Post, Put, Res } from '@nestjs/common';
import { contracts } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser } from '../../common/context';
import { dayText } from '../../common/dates';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { called, amount, Check, date, eachOf, every, list, maxItems, nullable, oneOf, plainForm, required, Rule, string, text } from '../../common/fields';
import { float, round } from '../../common/numbers';
import { setting } from '../../common/settings';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { ClientScope } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { saveSetting, settingsChanged } from '../crm/forms';
import { Contracts, isDocumented, Row } from './contracts.service';
import templates from './contract-templates.json';

const VIEW = 'work.contracts.view';
const [EDIT, TEMPLATE] = ['work.contracts.edit', 'settings.system.edit'];
/** The setting that holds the company's own text, and the words of each kind of contract. */
const KINDS = {
  boq: { setting: 'boq_document.template', title: 'عقد المقايسة', subject: 'عقد مقاولات وتنفيذ' }, cost_plus: { setting: 'cost_plus_document.template', title: 'عقد Cost Plus', subject: 'عقد مقاولة اشراف هندسي' },
};
/** What the company says of itself and its terms is kept for the next contracts. The client, the unit and the amounts belong to one contract. */
const SHARED = [
  'company_name', 'company_register', 'company_tax_card', 'company_address', 'company_rep_name', 'company_rep_nationality', 'company_rep_religion', 'company_rep_national_id', 'company_rep_title', 'company_rep_phone', 'pct1', 'pct2', 'duration', 'company_penalty',
  'client_penalty', 'snag_days', 'warranty_years', 'notice_days', 'finishing_pct', 'furniture_pct', 'design3d_cost', 'duration_months', 'work_days', 'work_from', 'work_to', 'delivery_months', 'delay_penalty',
];
const FIELDS = [
  ...SHARED, 'client_name', 'client_nationality', 'client_id_number', 'client_address', 'client_phone', 'client_email', 'unit_number', 'floor', 'unit_address', 'date', 'total', 'amount_words', 'stage_item', 'unit_type', 'unit_composition', 'fee_pct', 'installments', 'advance',
];
type Fields = Record<string, string>;
interface Doc { [key: string]: unknown; kind?: string; fields: Fields }
type Documented = contracts & { execution_type: keyof typeof KINDS };

const numeric = amount(-Infinity, Infinity);
const share: Check = async (value, label) => (await numeric(value, label)) ?? (float(value) < 0 || float(value) > 100 ? `يجب أن تكون قيمة ${label} بين 0 و 100.` : null);
/** A short text or a number. */
const brief: Check = (value, label) => string(500)(typeof value === 'number' ? String(value) : value, label);

/** A section that says nothing would take the place of a written one: Laravel fails on it, so nothing is lost there either. */
const eachWritten: Check = (value, label) => (Object.values(value as object).every((section) => section !== null && typeof section === 'object' && ('heading' in section || 'body' in section)) ? null : `تنسيق ${label} غير صحيح.`);

/** The text of a contract as it is written and filled in. Its printed form, preview and copy among the client's files stay in Laravel, which draws them. */
@Controller('work')
@Screen('signed-in')
@RequirePermission(VIEW)
export class ContractDocumentsController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly scope: ClientScope, private readonly contracts: Contracts, private readonly records: ClientRecords) {}

  private async open(id: string): Promise<Documented> {
    const contract = await this.contracts.open(id);
    if (!isDocumented(contract.execution_type)) throw new NotFound(NOT_FOUND_MESSAGE);
    return contract as Documented;
  }

  /** From the client's journey straight to the text of their contract. The first time, a draft is made. */
  @Post('boq-contract/:client') @HttpCode(302)
  async start(@Param('client') id: string, @Res() _res: Response) {
    const user = currentUser();
    const client = await this.scope.open(id);
    if (user.isMoneyBlind) throw new Refused();
    const { type } = await plainForm({ type: nullable(oneOf(...Object.keys(KINDS))) });
    const kind = (text(type) || ((await this.contracts.pricedBy(client)) === 'cost_plus' ? 'cost_plus' : 'boq')) as keyof typeof KINDS;
    const found = await this.prisma.db.contracts.findFirst({ where: { client_id: client.id, execution_type: kind }, orderBy: { id: 'desc' }, select: { id: true } });
    if (!found && !user.can('work.contracts.create')) throw new Refused();
    const { id: contract } = found ?? (await this.records.transaction(async (work) => {
      const made = await this.contracts.save(work, null, {
        contract_number: this.contracts.newNumber(), subject: `${KINDS[kind].subject} — ${client.name}`, client_id: client.id, party_type: 'client', party_id: client.id, execution_type: kind,
        value: kind === 'boq' ? await this.contracts.estimated(client.id) : null, type: 'other', currency: 'EGP', status: 'draft',
      });
      await this.records.log(work, client.id, { action: 'contract_created', description: `تم إنشاء عقد: ${made.contract_number!}`, subject: ['Contract', made.id] });
      return made;
    }));
    return this.web.redirect(`/work/contracts/${contract}/boq-document`);
  }

  @Get('contracts/:id/boq-document')
  async show(@Param('id') id: string, @Res() _res: Response) {
    const contract = await this.open(id);
    const auto = await this.known(contract);
    const user = currentUser();
    return this.web.page('Work/Contracts/BoqDocument', {
      contract: { id: contract.id, contract_number: contract.contract_number, client_id: contract.client_id, client_name: (await this.contracts.clientOf(contract))?.name ?? null },
      title: KINDS[contract.execution_type].title, document: await this.document(contract, auto), auto, canEdit: user.can(EDIT), canSaveTemplate: user.can(TEMPLATE),
    });
  }

  /** What the client, the estimate and the contract already say. */
  private async known(contract: contracts): Promise<Fields> {
    const client = await this.contracts.clientOf(contract);
    // In whole pounds, so that it reads as it is spelled out.
    const total = round(float((client && (await this.contracts.estimated(client.id)))?.toNumber() || contract.value), 0);
    const fee = contract.fee_percent === null ? '' : String(float(contract.fee_percent));
    return {
      client_name: client?.name ?? '', client_phone: client?.phone ?? '', client_email: client?.email ?? '', client_address: client?.address ?? '', unit_address: client?.unit_location || client?.visit_location || '', total: total > 0 ? String(total) : '',
      date: dayText(contract.start_date ?? this.records.now()), unit_type: client?.unit_type ?? '', fee_pct: fee, finishing_pct: fee,
    };
  }
  /** As saved on the contract, else the company's text filled in. One saved for another kind of contract is not this one's. */
  private async document(contract: Documented, auto: Fields): Promise<Doc> {
    const { execution_type: kind } = contract;
    const saved = contract.boq_document as Doc | null;
    const blank = Object.fromEntries(FIELDS.map((field) => [field, '']));
    if (saved && (saved.kind ?? 'boq') === kind) return { ...saved, fields: { ...blank, ...saved.fields } };
    const standard: Doc = templates[kind];
    const company = context().company && { company_name: context().company!.name, company_address: '' };
    const own = ((await setting(KINDS[kind].setting)) ?? {}) as Partial<Doc>;
    return { ...standard, ...own, fields: { ...blank, ...standard.fields, ...company, ...own.fields, ...Object.fromEntries(Object.entries(auto).filter(([, value]) => value !== '')) } };
  }

  private async form(): Promise<Doc> {
    const body = await plainForm((sent) => ({
      title: required(string(255)), basmala: nullable(string(255)), sign_first: nullable(string(100)), sign_second: nullable(string(100)),
      fields: required(list, (value, label) => (Object.keys(value as object).every((key) => FIELDS.includes(key)) ? null : `تنسيق ${label} غير صحيح.`)),
      // Named by their place, as entries of a list are.
      ...Object.fromEntries(Object.entries({ ...eachOf(sent, 'fields', { '': () => nullable(brief) }), 'fields.date': nullable(every(date, brief)), 'fields.total': nullable(amount(0, Infinity)), ...Object.fromEntries(['pct1', 'pct2', 'fee_pct', 'finishing_pct', 'furniture_pct'].map((field): [string, Rule] => [`fields.${field}`, nullable(share)])) }).map(([field, checks]) => [field, called(field, checks)])),
      sections: required(list, maxItems(100), eachWritten), ...eachOf(sent, 'sections', { heading: () => nullable(string(255)), body: () => nullable(string(20_000)) }),
    }));
    return {
      ...Object.fromEntries(['title', 'basmala', 'sign_first', 'sign_second'].filter((key) => body[key] !== undefined).map((key) => [key, text(body[key])])),
      fields: Object.fromEntries(Object.entries(body.fields as Row).map(([key, value]) => [key, text(value)])), sections: (Object.values(body.sections as object) as Row[]).map(({ heading, body: words }) => ({ heading: text(heading), body: text(words) })),
    };
  }

  @Put('contracts/:id/boq-document') @RequirePermission(VIEW, EDIT)
  async update(@Param('id') id: string, @Res() _res: Response) {
    const contract = await this.open(id);
    const document = { ...(await this.form()), kind: contract.execution_type };
    // The text says nothing new of the contract itself, so nothing follows from it.
    await context().db.contracts.update({ where: { id: contract.id }, data: { boq_document: document, updated_at: this.records.now() } });
    return this.web.back({ success: `تم حفظ ${KINDS[contract.execution_type].title}` });
  }

  @Put('contracts/:id/boq-document/template') @RequirePermission(VIEW, EDIT, TEMPLATE)
  async template(@Param('id') id: string, @Res() _res: Response) {
    const contract = await this.open(id);
    const document = await this.form();
    const fields = Object.fromEntries(Object.entries(document.fields).filter(([key]) => SHARED.includes(key)));
    await saveSetting(context().db, KINDS[contract.execution_type].setting, { ...document, fields }, this.records.now());
    await settingsChanged();
    return this.web.back({ success: 'تم حفظ القالب الافتراضي للعقود القادمة' });
  }
}
