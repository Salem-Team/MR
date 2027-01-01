import { randomBytes } from 'node:crypto';
import { Controller, Get, HttpCode, Param, Post, Put, Res } from '@nestjs/common';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { PDF_FAILED } from '../../common/exports.service';
import { NOT_FOUND_MESSAGE, ValidationError } from '../../common/errors';
import { called, amount, Check, date, eachOf, every, list, maxItems, nullable, oneOf, plainForm, required, Rule, string, text } from '../../common/fields';
import { float } from '../../common/numbers';
import { PublicFiles } from '../../common/public-files';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { flagged } from '../inventory/lookups';
import { ClientScope } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { saveSetting, settingsChanged } from '../crm/forms';
import { ContractPapers, Doc, Documented, FIELDS, KINDS, SHARED } from './contract-paper.service';
import { Contracts, isDocumented, Row } from './contracts.service';

const VIEW = 'work.contracts.view';
const [EDIT, TEMPLATE] = ['work.contracts.edit', 'settings.system.edit'];

const numeric = amount(-Infinity, Infinity);
const share: Check = async (value, label) => (await numeric(value, label)) ?? (float(value) < 0 || float(value) > 100 ? `يجب أن تكون قيمة ${label} بين 0 و 100.` : null);
/** A short text or a number. */
const brief: Check = (value, label) => string(500)(typeof value === 'number' ? String(value) : value, label);

/** A section that says nothing would take the place of a written one: Laravel fails on it, so nothing is lost there either. */
const eachWritten: Check = (value, label) => (Object.values(value as object).every((section) => section !== null && typeof section === 'object' && ('heading' in section || 'body' in section)) ? null : `تنسيق ${label} غير صحيح.`);

/** The text of a contract as it is written and filled in. */
@Controller('work')
@Screen('signed-in')
@RequirePermission(VIEW)
export class ContractDocumentsController {
  constructor(
    private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly scope: ClientScope, private readonly contracts: Contracts, private readonly records: ClientRecords,
    private readonly papers: ContractPapers, private readonly files: PublicFiles,
  ) {}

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
    const auto = await this.papers.known(contract);
    const user = currentUser();
    return this.web.page('Work/Contracts/BoqDocument', {
      contract: { id: contract.id, contract_number: contract.contract_number, client_id: contract.client_id, client_name: (await this.contracts.clientOf(contract))?.name ?? null },
      title: KINDS[contract.execution_type].title, document: await this.papers.document(contract, auto), auto, canEdit: user.can(EDIT), canSaveTemplate: user.can(TEMPLATE),
    });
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

  /** As it will be printed, or with its blanks open to be written in. */
  @Get('contracts/:id/boq-document/preview')
  async preview(@Param('id') id: string, @Res() _res: Response) {
    const contract = await this.open(id);
    return this.web.file('text/html; charset=utf-8', String(await this.papers.documentPage(contract, { edit: flagged(web().req.query.edit) && currentUser().can(EDIT) })));
  }
  /** For the editor: what follows from values that are not saved yet, and the page itself when its sections changed. */
  @Post('contracts/:id/boq-document/render') @RequirePermission(VIEW, EDIT)
  async render(@Param('id') id: string, @Res() _res: Response) {
    const contract = await this.open(id);
    const sent = await this.form();
    const doc = { ...sent, fields: { ...Object.fromEntries(FIELDS.map((field) => [field, ''])), ...sent.fields } };
    const html = flagged((web().req.body as Row).html);
    return this.web.json({ values: this.papers.values(doc.fields), html: html ? String(await this.papers.documentPage(contract, { edit: true, fonts: false, doc })) : null });
  }
  @Get('contracts/:id/boq-document/pdf')
  async pdf(@Param('id') id: string, @Res() _res: Response) {
    const contract = await this.open(id);
    const bytes = await this.papers.documentPdf(contract);
    return bytes ? this.web.download(await this.papers.named(`${KINDS[contract.execution_type].print}_${contract.contract_number ?? ''}`), 'application/pdf', bytes) : this.web.back({ error: PDF_FAILED });
  }
  /** Keeps a printed copy among the client's documents. */
  @Post('contracts/:id/boq-document/client-document') @RequirePermission(VIEW, EDIT) @HttpCode(302)
  async keep(@Param('id') id: string, @Res() _res: Response) {
    const contract = await this.open(id);
    const client = await this.contracts.clientOf(contract);
    if (!client) throw new ValidationError({ error: ['العقد غير مرتبط بعميل'] });
    const bytes = await this.papers.documentPdf(contract);
    if (!bytes) return this.web.back({ error: PDF_FAILED });
    const { title, file } = KINDS[contract.execution_type];
    const [now, filename] = [this.records.now(), `${Math.floor(Date.now() / 1000)}_${randomBytes(5).toString('hex')}.pdf`];
    const path = `clients/documents/${filename}`;
    const name = `${title} ${contract.contract_number ?? ''}`;
    await this.files.put(path, bytes);
    await this.records.transaction(async (work) => {
      (work.undo ??= []).push(() => this.files.remove(path));
      await work.tx.client_documents.create({ data: {
        tenant_id: client.tenant_id, client_id: client.id, name, filename, original_filename: `${file}-${contract.contract_number ?? ''}.pdf`, file_path: path, file_size: bytes.length, mime_type: 'application/pdf', file_type: 'عقد', uploaded_by: currentUser().id, created_at: now, updated_at: now,
      } });
      await this.records.log(work, client.id, { action: 'document_uploaded', description: `تم رفع مستند: ${name}`, subject: ['ClientDocument'] });
    });
    return this.web.back({ success: 'تم حفظ العقد في مستندات العميل' });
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
