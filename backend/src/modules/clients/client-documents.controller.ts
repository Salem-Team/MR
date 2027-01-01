import { Controller, Delete, Param, Patch, Post, Res } from '@nestjs/common';
import { client_documents, clients } from '@prisma/client';
import type { Response } from 'express';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { Check, date, every, flag, formBody, nullable, parseDay, required, string, text, validForm } from '../../common/fields';
import { NotificationsService } from '../../common/notifications.service';
import { truthy } from '../../common/numbers';
import { PublicFiles } from '../../common/public-files';
import { file, kinds, maxKilobytes, named, Upload } from '../../common/uploads';
import { Screen } from '../../web/screen';
import { Denied, NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { NOT_YOURS } from './client-actions.controller';
import { ClientScope } from './client-scope';
import { DocumentRules, REQUIREMENT_TYPES, STAGE_FILES } from './documents';
import { JourneyCompletion } from './journey-completion.service';
import { Journey, JourneyService, mayReassign } from './journey.service';
import { ClientRecords, Work } from './records.service';
import { JOURNEY, STAGE_LABELS } from './stages';

const stageOf = (type: string | null) => Object.keys(STAGE_LABELS).find((key) => STAGE_LABELS[key] === type) ?? null;
/** Named after a stage, or one of the designs. */
const isStageFile = (type: string | null) => type !== null && [...Object.values(JOURNEY), ...Object.values(STAGE_LABELS), '2d', '3d'].includes(type);
const xhr = () => web().req.get('x-requested-with') === 'XMLHttpRequest';

/** A client's files, and the days on which they are to be renewed. */
@Controller('leads/:id/documents')
@Screen('signed-in')
@RequirePermission(OWN_RULE)
export class ClientDocumentsController {
  constructor(
    private readonly web: WebService, private readonly scope: ClientScope, private readonly records: ClientRecords, private readonly journeys: JourneyService, private readonly completion: JourneyCompletion, private readonly rules: DocumentRules,
    private readonly files: PublicFiles, private readonly notifications: NotificationsService,
  ) {}

  /** A stage's files belong to the open stage and to whoever holds it. A client without a journey has no such limits. */
  private assertOutputs(journey: Journey, type: string | null) {
    const user = currentUser();
    if (type !== null && this.rules.hiddenTypes(false).includes(type)) throw new Refused();
    const { open } = journey;
    if (!open || mayReassign(user)) return;
    const stage = stageOf(type);
    if (stage && open.stage !== stage && !journey.merged(open.stage).includes(stage)) throw new Refused('هذه المرحلة ليست مفتوحة');
    if (!journey.holds(user)) throw new Refused(NOT_YOURS);
  }

  @Post()
  async upload(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id);
    const user = currentUser();
    const type = text(formBody().file_type) || null;
    const journey = await this.journeys.load(client);
    // Who sees no files of clients adds only to the stage they hold.
    if (user.hidesProfiles && !journey.held(user).some((key) => this.journeys.label(journey, key) === type)) throw new Refused(NOT_YOURS);
    const forStage = user.hidesProfiles || isStageFile(type);
    if (forStage) {
      let stage = stageOf(type);
      // The right to a merged stage is that of the stage it went into.
      for (let into = stage; into; into = journey.stages[into]?.merged_into ?? null) stage = into;
      if (stage && !journey.can(user, stage, 'act')) throw new Refused('لا تملك صلاحية هذا الإجراء في المرحلة');
      this.assertOutputs(journey, type);
    }
    // Drawings go by their name, the rest by what is in them.
    const [kind, limit]: [Check, Check] = REQUIREMENT_TYPES.includes(type ?? '') ? [named(...STAGE_FILES, 'gif', 'mp4', 'mov', 'webm', 'm4v'), maxKilobytes(this.files.maxKilobytes)]
      : forStage ? [named(...STAGE_FILES), maxKilobytes(51_200)] : [kinds('pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx', 'zip'), maxKilobytes(10_240)];
    const body = await validForm({
      file: required(every(file, kind), limit), name: nullable(string(255)), file_type: nullable(string(50)), notes: nullable(string(5000)), renew_at: nullable(date), renewal_title: nullable(string(255)), renewal_description: nullable(string(5000)),
    });
    const sent = body.file as Upload;
    const name = text(body.name) || sent.name;
    const kept: string[] = [];
    try {
      await this.records.transaction(async (work) => {
        await this.completion.store(work, client, sent, { name, file_type: type, notes: (body.notes ?? null) as string | null }, kept);
        await this.records.log(work, client.id, { action: 'document_uploaded', description: `تم رفع مستند: ${name}`, new: sent.name, subject: ['ClientDocument'] });
        work.after.push(() => this.notifications.send([user.id], {
          type: 'success', title: 'تم رفع مستند', message: `${name} — ${client.name}`, path: `/leads/${client.id}`, label: 'عرض العميل', meta: { category: 'client', event: 'client_document_uploaded' },
        }));
      });
    } catch (error) { await this.files.remove(...kept); throw error; }
    if (!web().inertia && (xhr() || web().expectsJson)) return this.web.json({ ok: true, message: 'تم رفع المستند بنجاح.' });
    return this.web.redirect(`/leads/${client.id}`, { success: 'تم رفع المستند بنجاح' });
  }

  private async open(id: string, documentId: string) {
    const client = await this.scope.find(id);
    const document = await context().db.client_documents.findUnique({ where: { id: BigInt(documentId) } });
    if (!document || document.tenant_id !== client.tenant_id) throw new NotFound();
    if (!(await this.scope.may('update', client))) throw new Denied();
    if (document.client_id !== client.id) throw new Refused('المستند لا ينتمي لهذا العميل.');
    return { client, document };
  }

  /** When it is to be renewed, which also shows in the calendar. */
  @Patch(':document') @RequirePermission('clients.edit')
  async update(@Res() _res: Response, @Param('id') id: string, @Param('document') documentId: string) {
    const { client, document } = await this.open(id, documentId);
    const body = await validForm({ renew_at: nullable(date), renewal_title: nullable(string(255)), renewal_description: nullable(string(5000)), reset_renewal_notifications: nullable(flag) });
    const words = (key: string) => (body[key] ?? null) as string | null;
    await this.records.transaction(async (work) => {
      const saved = await work.tx.client_documents.update({ where: { id: document.id }, data: {
        renew_at: parseDay(body.renew_at), renewal_title: words('renewal_title'), renewal_description: words('renewal_description'), updated_at: this.records.now(),
        ...(truthy(body.reset_renewal_notifications) && { renewal_week_before_notified_at: null, renewal_due_notified_at: null }),
      } });
      await this.remind(work, client, saved);
    });
    if (xhr() || web().expectsJson) return this.web.json({ ok: true, message: 'تم حفظ موعد التجديد. يظهر في التقويم عند تعيين تاريخ.' });
    return this.web.back({ success: 'تم حفظ موعد التجديد والتذكير في التقويم' });
  }

  @Delete(':document') @RequirePermission('clients.edit')
  async remove(@Res() _res: Response, @Param('id') id: string, @Param('document') documentId: string) {
    const { client, document } = await this.open(id, documentId);
    if (isStageFile(document.file_type)) this.assertOutputs(await this.journeys.load(client), document.file_type);
    await this.records.transaction(async (work) => {
      await this.forget(work, document);
      await this.records.log(work, client.id, { action: 'document_deleted', description: `تم حذف مستند: ${document.name}`, old: document.name, subject: ['ClientDocument', document.id] });
      await work.tx.client_documents.delete({ where: { id: document.id } });
      work.after.push(() => this.files.remove(document.file_path));
    });
    return this.web.back({ success: 'تم حذف المستند بنجاح' });
  }

  // The reminder in the calendar.
  private async forget({ tx }: Work, document: client_documents) {
    if (!document.calendar_event_id) return;
    const now = this.records.now();
    await tx.client_documents.update({ where: { id: document.id }, data: { calendar_event_id: null, updated_at: now } });
    await tx.calendar_events.updateMany({ where: { id: document.calendar_event_id, deleted_at: null }, data: { deleted_at: now, updated_at: now } });
  }
  private async remind(work: Work, client: clients, document: client_documents) {
    if (!document.renew_at) return this.forget(work, document);
    const { tx } = work;
    const now = this.records.now();
    const day = document.renew_at.toISOString().slice(0, 10);
    const event = {
      tenant_id: document.tenant_id ?? client.tenant_id, title: document.renewal_title || `تجديد / مراجعة مستند: ${document.name}`,
      description: [(document.renewal_description ?? '').trim(), client.name && `العميل: ${client.name}`, `${web().origin}/leads/${client.id}#documents`].filter(Boolean).join('\n\n'),
      type: 'reminder', start_date: new Date(`${day}T00:00:00Z`), end_date: new Date(`${day}T23:59:59Z`), color: '#CA8A04', all_day: true, user_id: document.uploaded_by, is_public: true, client_document_id: document.id, updated_at: now,
    };
    if (document.calendar_event_id && (await tx.calendar_events.updateMany({ where: { id: document.calendar_event_id, deleted_at: null }, data: event })).count) return;
    const { id } = await tx.calendar_events.create({ data: { ...event, created_at: now } });
    await tx.client_documents.update({ where: { id: document.id }, data: { calendar_event_id: id } });
  }
}
