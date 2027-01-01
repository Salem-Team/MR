import { Injectable } from '@nestjs/common';
import { contract_attachments, contracts, Prisma } from '@prisma/client';
import { context, currentUser } from '../../common/context';
import { NOT_FOUND_MESSAGE, ValidationError } from '../../common/errors';
import { amount, Check, date, eachOf, every, exists, formBody, integer, list, nullable, oneOf, parseDay, required, Rule, sometimes, string, text, validForm } from '../../common/fields';
import { NotificationsService } from '../../common/notifications.service';
import { PublicFiles } from '../../common/public-files';
import { file, kinds, maxKilobytes, storedAs, Upload } from '../../common/uploads';
import { NotFound } from '../../web/web-errors';
import { idOf } from '../clients/checks';
import { ClientRecords, Work } from '../clients/records.service';
import { Contracts } from './contracts.service';
import { CONTRACT_STATUSES } from './labels';

const PICTURES = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
/** What may be added to a contract that exists. A new one takes Word files as well. */
export const CONTRACT_UPLOAD: Check[] = [file, maxKilobytes(10_240), kinds('pdf', ...PICTURES)];
const FIRST_UPLOAD: Check[] = [file, maxKilobytes(10_240), kinds('pdf', 'doc', 'docx', ...PICTURES)];
const TEXTS = ['subject', 'title', 'location_link', 'party_type', 'party_name', 'type', 'currency', 'status', 'description', 'terms', 'execution_type'] as const;

/** A contract's form, for a new one and for changes, and the files kept with it. */
@Injectable()
export class ContractForms {
  constructor(
    private readonly contracts: Contracts, private readonly records: ClientRecords, private readonly notifications: NotificationsService, private readonly files: PublicFiles,
  ) {}

  private async read(contract: contracts | null) {
    const sent = formBody();
    const full = contract !== null || (sent.create_mode ?? 'full') === 'full';
    const must = contract ? required : nullable;
    const ours = { tenant_id: currentUser().tenantId };
    const free: Check = async (value, label) => ((await context().db.contracts.count({ where: { contract_number: text(value), ...(contract && { id: { not: contract.id } }) } })) ? `قيمة ${label} مستخدمة من قبل.` : null);
    const start = parseDay(sent.start_date);
    await validForm({
      ...(!contract && { create_mode: nullable(oneOf('upload_only', 'full')) }), contract_number: contract ? required(string(), free) : nullable(string(100), free),
      subject: required(string(255)), title: nullable(string(500)), location_link: nullable(string(1000)), location_type: nullable(oneOf('branch', 'site', 'manual')), location_id: nullable(every(integer, amount(1, Infinity))),
      client_id: nullable(exists('clients', ours)), party_type: must(oneOf('template', 'client', 'employee', 'other')), party_id: nullable(integer), party_name: nullable(string(500)), type: must(oneOf('service', 'maintenance', 'consulting', 'support', 'other')),
      value: nullable(amount(0, Infinity)), currency: nullable(string(3)), start_date: nullable(date), end_date: nullable(every(date, (value, label) => (!start || (parseDay(value) ?? 0) >= start ? null : `يجب أن يكون ${label} بعد أو يساوي تاريخ البدء.`))),
      status: must(oneOf(...Object.keys(CONTRACT_STATUSES))), description: nullable(string()), terms: nullable(string()), execution_type: nullable(oneOf('cost_plus', 'boq', 'lump_sum')), fee_percent: nullable(amount(0, 100)),
      attachments: nullable(list), ...eachOf(sent, 'attachments', { '': () => sometimes(...(contract ? CONTRACT_UPLOAD : FIRST_UPLOAD)) }),
    });
    const party = sent.party_type ?? (full ? 'client' : null);
    const other: Record<string, Rule> = party === 'client' ? { party_id: required(exists('clients', ours)), execution_type: (contract && sent.execution_type === undefined ? nullable : required)() } : party === 'employee' ? { party_id: required(exists('users', { ...ours, deleted_at: null })) } : party === 'other' ? { party_name: required(string(500)) } : {};
    if (full) await validForm(other, { execution_type: 'اختر نوع العقد: Cost Plus أو BOQ.', party_id: contract ? 'يرجى اختيار العميل أو الموظف.' : 'يرجى اختيار العميل أو الموظف حسب نوع العقد.', party_name: 'يرجى إدخال اسم الطرف الخارجي.' });

    const has = (key: string) => sent[key] !== undefined;
    const money = (key: string) => (sent[key] === null ? null : new Prisma.Decimal(text(sent[key])));
    const given: Partial<contracts> = {
      ...Object.fromEntries(TEXTS.filter((key) => has(key) && !(key === 'currency' && sent[key] === null)).map((key) => [key, sent[key]])), ...(party !== null && { party_type: text(party) }), ...(has('client_id') && { client_id: idOf(sent.client_id) }), ...(has('party_id') && { party_id: idOf(sent.party_id) }),
      ...(has('value') && { value: money('value') }), ...(has('fee_percent') && { fee_percent: money('fee_percent') }), ...(has('start_date') && { start_date: start }), ...(has('end_date') && { end_date: parseDay(sent.end_date) }),
      ...(text(sent.contract_number) && { contract_number: text(sent.contract_number) }),
    };
    if (party === 'client' && given.party_id) given.client_id = given.party_id;
    if (['employee', 'other', 'template'].includes(text(party))) given.client_id = null;
    if (party === 'other' || party === 'template') given.party_id = null;
    if (party === 'template') given.party_name = null;
    return { given: { ...given, ...(await this.place(sent)) }, files: Object.values((sent.attachments ?? {}) as Record<string, Upload>) };
  }

  /** Where it is signed: one of our branches, an address we publish, or what was typed. What was typed is never replaced, only completed. */
  private async place(sent: Record<string, unknown>): Promise<Partial<contracts>> {
    const [type, id, title, link] = [text(sent.location_type), idOf(sent.location_id), text(sent.title).trim(), text(sent.location_link).trim()];
    if (!id || !['branch', 'site'].includes(type)) return { location_type: title || link ? 'manual' : null, location_id: null };
    const places = await this.contracts.places();
    const found = type === 'branch' ? places.branches.find((one) => one.value === id) : places.sites.find((one) => one.value === id);
    if (!found) throw new ValidationError({ location_id: ['الموقع المختار غير موجود أو غير مُفعّل. اختر موقعاً آخر أو أدخل الموقع يدوياً.'] });
    const address = (found.address ?? '').trim();
    return { location_type: type, location_id: id, title: title || (address ? `${found.name} — ${address}` : found.name), location_link: link || (found.map_url ?? '') };
  }

  /** Stores files with their rows, where everyone with the address may open them. When the work fails, none stays. */
  async keep(work: Work, contractId: bigint, files: Upload[]) {
    const now = this.records.now();
    const folder = `contract-attachments/${contractId}`;
    for (const sent of files) {
      const filename = storedAs(sent);
      (work.undo ??= []).push(() => this.files.remove(`${folder}/${filename}`));
      await this.files.keep(sent, folder, filename);
      await work.tx.contract_attachments.create({ data: {
        contract_id: contractId, filename, original_filename: sent.name, file_path: `${folder}/${filename}`, file_size: BigInt(sent.size), mime_type: sent.mime, uploaded_by: currentUser().id, created_at: now, updated_at: now,
      } });
    }
  }
  async find(contract: contracts, id: string): Promise<contract_attachments> {
    const row = await context().db.contract_attachments.findUnique({ where: { id: BigInt(id) } });
    if (!row) throw new NotFound();
    if (row.contract_id !== contract.id) throw new NotFound(NOT_FOUND_MESSAGE);
    return row;
  }
  async bytes(row: contract_attachments): Promise<Buffer> {
    if (!(await this.files.has(row.file_path))) throw new NotFound(NOT_FOUND_MESSAGE);
    return this.files.read(row.file_path);
  }
  async remove(row: contract_attachments) {
    await context().db.contract_attachments.delete({ where: { id: row.id } });
    await this.files.remove(row.file_path);
  }

  private tell = (contract: contracts, type: 'activity' | 'success', title: string) => this.notifications.sendToHolders('work.contracts.view', { type, title, message: `${contract.subject} - ${contract.contract_number ?? ''}`, path: `/work/contracts/${contract.id}`, label: 'عرض العقد' }, null);
  activated = (contract: contracts) => this.tell(contract, 'success', 'تم تفعيل العقد');
  logUpdated = async (work: Work, { id, client_id, contract_number, subject }: contracts) => {
    if (client_id) await this.records.log(work, client_id, { action: 'contract_updated', description: `تم تحديث عقد: ${contract_number ?? ''} - ${subject}`, new: contract_number ?? undefined, subject: ['Contract', id] });
  };

  /** Two who take one number at once: the second is told. */
  private async once<T>(save: () => Promise<T>): Promise<T> {
    try { return await save(); } catch (error) {
      if (error instanceof Prisma.PrismaClientKnownRequestError && error.code === 'P2002' && JSON.stringify(error.meta ?? {}).includes('contract_number')) throw new ValidationError({ contract_number: ['قيمة رقم العقد مستخدمة من قبل.'] });
      throw error;
    }
  }
  async create(): Promise<contracts> {
    const { given, files } = await this.read(null);
    const contract = await this.once(() => this.records.transaction(async (work) => {
      const saved = await this.contracts.save(work, null, { ...given, contract_number: given.contract_number ?? this.contracts.newNumber(), type: given.type ?? 'other', currency: given.currency ?? 'EGP', status: given.status ?? 'draft', created_by: currentUser().id });
      if (saved.client_id) await this.records.log(work, saved.client_id, { action: 'contract_created', description: `تم إنشاء عقد: ${saved.contract_number ?? ''} - ${saved.subject}`, new: saved.contract_number ?? undefined, subject: ['Contract', saved.id] });
      await this.keep(work, saved.id, files);
      return saved;
    }));
    await this.tell(contract, 'activity', 'تم إنشاء عقد جديد');
    return contract;
  }
  async update(contract: contracts) {
    const { given, files } = await this.read(contract);
    const saved = await this.once(() => this.records.transaction(async (work) => {
      const after = await this.contracts.save(work, contract, given);
      await this.logUpdated(work, after);
      await this.keep(work, contract.id, files);
      return after;
    }));
    if (contract.status !== 'active' && saved.status === 'active') await this.activated(saved);
  }
}
