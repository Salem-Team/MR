import { Injectable } from '@nestjs/common';
import { client_assignments, clients, payments, Prisma } from '@prisma/client';
import { currentUser } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { amount, called, every, Check, eachOf, flag, formBody, inPlainWords, integer, list, matches, maxItems, oneOf, positive, Rule, say, sometimes, string, text, wrongFields } from '../../common/fields';
import { float, round, truthy } from '../../common/numbers';
import { PublicFiles } from '../../common/public-files';
import { file, maxKilobytes, named, Upload } from '../../common/uploads';
import { Denied } from '../../web/web-errors';
import { ClientForms } from '../crm/forms';
import { LedgerService } from '../finance/ledger.service';
import { PapersService } from '../finance/papers.service';
import { boqTotals } from './boq';
import { PIASTRES, realTime } from './checks';
import { STAGE_FILES } from './documents';
import { InspectionCard } from './inspection-card.service';
import { has, Journey, JourneyService, mayConfirmFees, Meta } from './journey.service';
import { ClientRecords, filled, Tx, Work } from './records.service';
import { HIDDEN_FROM_BLIND, metaOf, STAGE_LABELS, StageField } from './stages';
import { ClientScope } from './client-scope';

const refuse = (field: string, message: string): never => { throw new ValidationError({ [field]: [message] }); };
/** A file of a stage's own field. A neutral type, so that it does not count as a version of a design. */
const FILE_TYPE = 'مرفق مرحلة';
const NOT_OPEN = 'هذه المرحلة ليست مفتوحة الآن، حدّث الصفحة';
const CHANGED = 'تغيّر المبلغ المسجل، حدّث الصفحة وراجعه';
const MOVIES = ['mp4', 'mov', 'webm', 'm4v'];
export interface Via { payment_method?: unknown; bank_account_id?: unknown }
export const isFileField = ({ type }: Pick<StageField, 'type'>) => type === 'files' || type === 'video';
const visibleFields = (journey: Journey, stage: string) => (journey.all[stage]?.fields ?? []).filter((field) => field.state !== 'hidden');
/** An amount of a stage's field is taken once per client, even if the stage is done again. The payment with this key is what says it was. */
const amountKey = (clientId: bigint, field: string) => `stage-amount-${clientId}-${field}`;

/** Ends the open stage once its conditions are met, and takes the money written down on the way: App\Services\ClientWorkflowService and StageFieldsService. */
@Injectable()
export class JourneyCompletion {
  constructor(
    private readonly journeys: JourneyService, private readonly records: ClientRecords, private readonly scope: ClientScope, private readonly forms: ClientForms, private readonly card: InspectionCard, private readonly papers: PapersService,
    private readonly ledger: LedgerService, private readonly files: PublicFiles,
  ) {}
  private stamp = () => this.records.iso(this.records.now());

  /** The stage that opened next, if one did. `stage` is the one the user saw: one that is done already changes nothing, one not reached yet is refused. */
  complete = (client: clients, stage: string | null, meta: Meta = {}): Promise<client_assignments | null> => this.journeys.change(client, async (journey, work) => {
    const user = currentUser();
    const { open, keys } = journey;
    if (!open || (stage !== null && open.stage !== stage)) {
      const passed = open && keys.indexOf(stage!) < keys.indexOf(open.stage);
      if (stage !== null && !passed && !journey.rows.some((row) => row.stage === stage && row.completed_at)) refuse('stage', NOT_OPEN);
      return null;
    }
    if (!user.isAdmin && !journey.holds(user)) throw new Denied();
    open.meta = { ...metaOf(open), ...meta } as client_assignments['meta'];
    await this.assertCanComplete(work.tx, journey, open);
    await this.journeys.setRow(work, open.id, { completed_at: this.records.now(), meta: { ...metaOf(open), returned: false } });
    await this.journeys.log(work, client, `أنهى مرحلة «${this.journeys.label(journey, open.stage)}»`);
    const next = journey.next(open.stage);
    // Stages of contracting and execution may follow the offer.
    if (open.stage === 'offer' || !next) await this.journeys.followUp(work, journey.client);
    if (next) return this.journeys.begin(work, journey, next, user);
    await this.journeys.setRow(work, open.id, { meta: { ...metaOf(open), returned: false, finished: true } });
    return null;
  });

  private async assertCanComplete(tx: Tx, journey: Journey, open: client_assignments) {
    const { client } = journey;
    const fail = (message: string) => refuse('stage', message);
    // A condition that was switched off stops nobody, and a renamed one is named that way.
    const conditions = journey.all[open.stage]?.conditions ?? {};
    const must = async (name: string, met: () => unknown, message: string) => {
      if (conditions[name]?.off || (await met())) return;
      const label = conditions[name]?.label;
      fail(label ? `لا يمكن إنهاء المرحلة: ${label}` : message);
    };
    const meta = metaOf(open);
    const approved = async (type: string) => (await tx.client_documents.findFirst({ where: { client_id: client.id, file_type: type }, orderBy: { id: 'desc' }, select: { review_status: true } }))?.review_status === 'approved';
    switch (open.stage) {
      case 'data': {
        const { fields } = await this.forms.get((await this.scope.isPotential(client)) ? 'lead' : 'client', client.tenant_id);
        const missing = fields.some((field) => ['name', 'phone', 'unit_type', 'unit_location'].includes(field.key) && field.visible && field.required && !filled(client[field.key as 'name']));
        if (missing || !client.is_qualified) fail(`أكمل الاسم والموبايل و${fields.filter(({ key }) => key === 'unit_type' || key === 'unit_location').map(({ label }) => label).join(' و')} وتأهيل العميل أولاً`);
        break;
      }
      case 'booking': if (!filled(meta.visit_at)) fail('حدد تاريخ المعاينة أولاً'); break;
      case 'visit': {
        // Whether the accountant has received the fee holds nobody up.
        const fee = metaOf(journey.visitFee);
        await must('visit_fee', () => has(fee.fee_free) || has(fee.fee_amount), 'سجّل رسوم المعاينة المحصّلة من العميل أولاً');
        const blocker = conditions.inspection_card?.off ? null : await this.card.blocker(journey);
        await must('inspection_card', () => !blocker, blocker!);
        break;
      }
      case 'design2d': await must('approval_2d', () => approved('2d'), 'لا يمكن إنهاء تصميم 2D قبل موافقة العميل على آخر نسخة منه'); break;
      case 'meeting': await must('meeting', () => [meta.meeting_at, meta.held_at, meta.cost_type].every(filled), 'سجّل موعد الاجتماع وأكد أنه تم وحدد طريقة التسعير أولاً'); break;
      case 'price3d': await must('payment_3d', () => has(metaOf(journey.price3d).paid_at), 'لازم يدفع الأول: سجّل مبلغ عرض سعر 3D واستلامه من العميل'); break;
      case 'design3d': await must('approval_3d', () => approved(STAGE_LABELS.design3d!), 'لا يمكن إنهاء التصميم قبل موافقة العميل على آخر نسخة من تصميم 3D'); break;
      case 'materials': {
        const materials = await tx.client_materials.findMany({ where: { client_id: client.id }, select: { availability: true, supply_order_id: true } });
        await must('materials', () => materials.length, 'أضف خامة واحدة على الأقل');
        await must('materials', () => materials.every((row) => row.availability === 'available' || row.supply_order_id), 'اربط كل خامة ناقصة بأمر توريد');
        break;
      }
      case 'boq_pricing': await must('boq_priced', async () => {
        const boq = await tx.client_boqs.findFirst({ where: { client_id: client.id }, include: { client_boq_items: { orderBy: [{ group_no: 'asc' }, { sort: 'asc' }] } } });
        return boq && boqTotals(boq, boq.client_boq_items).total > 0;
      }, 'سعّر بنود المقايسة أولاً: لازم يكون فيها بنود بإجمالي أكبر من صفر'); break;
      // A client with a running contract has accepted the offer already.
      case 'offer': await must('offer_sent', async () => (await tx.contracts.count({ where: { client_id: client.id, status: 'active', execution_type: { not: null }, deleted_at: null } })) > 0
        || (has(meta.sent_to_client) && (await this.journeys.hasOfferDocument(journey))), 'أضف عرض سعر بإجمالي أكبر من صفر وأكد إرساله للعميل');
    }
    await this.assertFilled(tx, journey, open);
  }
  private async assertFilled(tx: Tx, journey: Journey, open: client_assignments) {
    const held = (metaOf(open).fields ?? {}) as Meta;
    for (const field of visibleFields(journey, open.stage).filter(({ state }) => state === 'required')) {
      const value = held[field.id];
      // A file removed from the client's documents does not count.
      const done = isFileField(field) ? has(value) && (await tx.client_documents.count({ where: { client_id: journey.client.id, id: { in: Object.values(value as object).map((id) => BigInt(id as string)) } } })) > 0
        : field.type === 'checkbox' ? truthy(value) : filled(value);
      if (!done) refuse('stage', `أكمل الحقل المطلوب «${field.label}» أولاً`);
    }
  }

  // The stage's own fields.
  private rulesOf(field: StageField): Rule {
    const { label } = field;
    const worded = (message: string, check: Check) => say(message, check);
    const tooBig = `«${label}» أكبر من المسموح`;
    const isNumber = worded(`«${label}» لازم يكون رقماً`, amount(-Infinity, Infinity));
    const checks: Record<string, () => Check[]> = {
      datetime: () => [worded(`تاريخ غير صالح في «${label}»`, realTime)], number: () => [isNumber, worded(`يجب أن تكون قيمة ${label} بين -999999999999 و 999999999999.`, amount(-999_999_999_999, 999_999_999_999))],
      money: () => [every(isNumber, worded(`«${label}» يقبل قرشين فقط بعد العلامة`, matches(PIASTRES)), worded(`«${label}» لازم يكون أكبر من صفر`, positive)), worded(tooBig, amount(-Infinity, 999_999_999))],
      checkbox: () => [flag], choice: () => [string(), worded(`اختر قيمة من القائمة في «${label}»`, oneOf(...field.options))], location: () => [string(), worded(tooBig, string(2048))],
      link: () => [worded(`«${label}» لازم يكون لينك كامل يبدأ بـ https://`, (value) => (/^https?:\/\/[^\s/?#]+\S*$/i.test(text(value)) && URL.canParse(text(value)) ? null : 'x')), worded(tooBig, string(2048))],
    };
    return called(label, { presence: 'nullable', checks: (checks[field.type] ?? (() => [string(), worded(tooBig, string(5000))]))() });
  }
  /** Saves only what was sent: values[id] replaces, files[id][] adds, and remove[] takes files off the field. They stay among the client's documents. */
  async saveFields(client: clients, stage: string) {
    const body = formBody();
    const fields = visibleFields(await this.journeys.load(client), stage);
    const rules: Record<string, Rule> = {};
    for (const field of fields) {
      if (!isFileField(field)) { rules[`values.${field.id}`] = this.rulesOf(field); continue; }
      const key = `files.${field.id}`;
      const [endings, kilobytes] = field.type === 'video' ? [MOVIES, this.files.maxKilobytes] : [[...STAGE_FILES, 'gif'], 51_200];
      rules[key] = called(field.label, sometimes(list, say(`«${field.label}» أكبر من المسموح`, maxItems(10))));
      for (const [path] of Object.entries(eachOf(body, key, { '': () => sometimes() }))) {
        rules[path] = called(field.label, sometimes(every(file, say(`نوع ملف غير مسموح في «${field.label}»`, named(...endings))), say(`«${field.label}» أكبر من المسموح`, maxKilobytes(kilobytes))));
      }
    }
    const errors = await wrongFields(body, { ...rules, remove: sometimes(list), ...eachOf(body, 'remove', { '': () => sometimes(integer) }) });
    if (Object.keys(errors).length) throw new ValidationError(inPlainWords(errors));
    const [values, files, removed] = [(body.values ?? {}) as Meta, (body.files ?? {}) as Record<string, Record<string, Upload> | undefined>, Object.values(body.remove ?? {}).map(Number)];
    const kept: string[] = [];
    try {
      await this.journeys.change(client, async (journey, work) => {
        const user = currentUser();
        const { open } = journey;
        if (open?.stage !== stage) return refuse('stage', NOT_OPEN);
        if (!user.isAdmin && !journey.holds(user)) throw new Denied();
        const held = { ...((metaOf(open).fields ?? {}) as Meta) };
        const amounts: string[] = [];
        for (const field of fields) {
          const { id, label } = field;
          if (isFileField(field)) {
            const ids = Object.values((held[id] ?? {})).map(Number).filter((key) => !removed.includes(key));
            for (const sent of Object.values(files[id] ?? {})) ids.push(Number((await this.store(work, client, sent, { file_type: HIDDEN_FROM_BLIND.includes(stage) ? STAGE_LABELS[stage] : FILE_TYPE }, kept)).id));
            held[id] = ids;
          } else if (id in values) {
            if (field.type === 'money' && float(held[id]) !== float(values[id])) {
              if (await this.isPaid(work.tx, client, id)) refuse(`values.${id}`, `أكد المحاسب استلام «${label}» ولا يمكن تعديله`);
              if (truthy(values[id])) amounts.push(label);
            }
            held[id] = values[id];
          }
        }
        await this.journeys.setRow(work, open.id, { meta: { ...metaOf(open), fields: Object.keys(held).length ? held : [] } });
        if (!amounts.length) return;
        const names = `«${amounts.join('»، «')}»`;
        // Without the amount: people who may not see amounts read the log.
        await this.journeys.log(work, client, `سجّل مبلغ ${names}`);
        await this.journeys.tellAccountants(work, client, 'مبلغ بانتظار الاستلام', `${names} للعميل ${client.name} بانتظار تأكيد استلامك`);
      });
    } catch (error) { await this.files.remove(...kept); throw error; }
  }
  /** Puts a sent file among the client's documents. `kept` collects what is on the disk, to be removed if the rest fails. */
  async store({ tx }: Work, client: clients, sent: Upload, data: { name?: string; file_type?: string | null; notes?: string | null }, kept: string[]) {
    const path = await this.files.keep(sent, 'clients/documents');
    kept.push(path);
    const now = this.records.now();
    return tx.client_documents.create({ data: {
      tenant_id: client.tenant_id, client_id: client.id, name: sent.name, filename: path.split('/').at(-1)!, original_filename: sent.name, file_path: path, file_size: sent.size, mime_type: sent.mime, uploaded_by: currentUser().id, ...data, created_at: now, updated_at: now,
    } });
  }

  // Money.
  private isPaid = async (tx: Tx, client: Pick<clients, 'id' | 'tenant_id'>, field: string) => (await tx.payments.count({ where: { tenant_id: client.tenant_id, idempotency_key: amountKey(client.id, field), deleted_at: null } })) > 0;
  private async receive(work: Work, client: clients, value: number, description: string, key: string, via: Via): Promise<payments> {
    const now = this.records.now();
    // Without a period the entry cannot be posted, so nothing is stored at all.
    const period = await this.ledger.periodOf(work.tx, now);
    if (!period) return refuse('amount', 'لا توجد فترة مالية لتاريخ اليوم، أنشئها من «الفترات المالية» أولاً');
    return this.papers.savePayment(work, null, {
      tenant_id: client.tenant_id, client_id: client.id, client_name: client.name, amount: new Prisma.Decimal(value), currency: 'EGP', status: 'completed', payment_method: text(via.payment_method) || 'cash',
      bank_account_id: text(via.bank_account_id) ? BigInt(text(via.bank_account_id)) : null, payment_date: new Date(now.toISOString().slice(0, 10)), processed_at: now, description, fiscal_period_id: period.id, idempotency_key: key,
    });
  }
  /** `value` is what the accountant saw. */
  private same = (recorded: unknown, value: number) => filled(recorded) && round(float(recorded)) === round(value);

  /** The client paid for the 3D design. Whoever took the money ends the stage. */
  payPrice3d = (client: clients, value: number, via: Via) => this.journeys.change(client, async (journey, work) => {
    const user = currentUser();
    if (!mayConfirmFees(user)) throw new Denied();
    if (journey.open?.stage !== 'price3d') return refuse('amount', 'العميل ليس في مرحلة عرض سعر 3D');
    const row = journey.price3d ?? journey.open;
    const { reopened_at: _, ...meta } = metaOf(row);
    if (has(meta.paid_at)) return;
    if (!this.same(meta.price_amount, value)) refuse('amount', CHANGED);
    const payment = await this.receive(work, journey.client, float(meta.price_amount), 'عرض سعر 3D', `price-3d-${row.id}`, via);
    await this.journeys.setRow(work, row.id, { ...(user.hasRole('accountant') && !user.isSuperAdmin && { user_id: user.id }), meta: { ...meta, paid_at: this.stamp(), paid_by: Number(user.id), payment_id: Number(payment.id) } });
    await this.journeys.log(work, client, 'أكد استلام مبلغ عرض سعر 3D');
  });

  /** From the accountant's list: the fee of a visit, or a 3D price whose payment was cancelled after its stage had passed. */
  confirmFee = (assignment: client_assignments, value: number, via: Via) => this.onAssignment(assignment, async (journey, work) => {
    const row = journey.rows.find(({ id }) => id === assignment.id);
    if (!row) return refuse('amount', CHANGED);
    const { reopened_at: reopened, ...meta } = metaOf(row);
    const is3d = row.stage === 'price3d';
    if (has(meta[is3d ? 'paid_at' : 'fee_confirmed_at'])) return;
    // After a payment was cancelled the accountant corrects the amount while taking it.
    const again = has(reopened) && value > 0;
    if (again) meta[is3d ? 'price_amount' : 'fee_amount'] = value;
    if (is3d ? !again : row.stage !== 'visit' || !this.same(meta.fee_amount, value)) refuse('amount', CHANGED);
    const by = Number(currentUser().id);
    if (is3d) {
      const payment = await this.receive(work, journey.client, value, 'عرض سعر 3D', `price-3d-${row.id}`, via);
      await this.journeys.setRow(work, row.id, { meta: { ...meta, paid_at: this.stamp(), paid_by: by, payment_id: Number(payment.id) } });
    } else {
      const payment = await this.receive(work, journey.client, float(meta.fee_amount), 'رسوم معاينة', `visit-fee-${row.id}`, via);
      await this.journeys.setRow(work, row.id, { meta: { ...meta, fee_confirmed_at: this.stamp(), fee_confirmed_by: by, fee_payment_id: Number(payment.id) } });
    }
    await this.journeys.log(work, journey.client, is3d ? 'أكد استلام مبلغ عرض سعر 3D' : 'أكد استلام رسوم المعاينة');
  });

  /** An amount written in a stage's own field. Only the client's last time at that stage counts. */
  confirmAmount = (assignment: client_assignments, field: string, value: number, via: Via) => this.onAssignment(assignment, async (journey, work) => {
    const { client } = journey;
    if (await this.isPaid(work.tx, client, field)) return;
    const row = journey.last(assignment.stage);
    const own = visibleFields(journey, assignment.stage).find(({ id, type }) => id === field && type === 'money');
    const held = float(((metaOf(row).fields ?? {}) as Meta)[field]);
    if (!own || row?.id !== assignment.id || held <= 0 || !this.same(held, value)) return refuse('amount', CHANGED);
    await this.receive(work, client, held, own.label, amountKey(client.id, field), via);
    await this.journeys.log(work, client, `أكد استلام مبلغ «${own.label}»`);
  });
  private onAssignment(assignment: client_assignments, work: (journey: Journey, work: Work) => Promise<void>) {
    if (!mayConfirmFees(currentUser())) throw new Denied();
    return this.journeys.change({ id: assignment.client_id }, work);
  }
}
