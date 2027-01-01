import { Controller, Delete, Get, Param, Post, Res } from '@nestjs/common';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { ActivityService } from '../../common/activity.service';
import { currentUser } from '../../common/context';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { every, nullable, oneOf, required, string, text, validForm } from '../../common/fields';
import { PrivateFiles } from '../../common/public-files';
import { file, kinds, maxKilobytes, storedAs, Upload } from '../../common/uploads';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { EmployeesService } from './employees.service';
import { HrService } from './hr.service';

export const DOCUMENT_TYPES: Record<string, string> = { id_card: 'صورة البطاقة', passport: 'جواز السفر', contract: 'عقد العمل', certificate: 'شهادة', cv: 'السيرة الذاتية', other: 'أخرى' };
const [VIEW, EDIT] = ['hr.employees.view', 'hr.employees.edit'];
const typeName = (type: string) => DOCUMENT_TYPES[type] ?? DOCUMENT_TYPES.other;

/** The papers in an employee's file. No address leads to them but these, which ask who is calling. */
@Controller('hr/employees/:id/documents')
@Screen('signed-in')
@RequirePermission(VIEW)
export class EmployeeDocumentsController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService, private readonly employees: EmployeesService, private readonly files: PrivateFiles, private readonly activity: ActivityService) {}

  private async find(id: string, documentId: string) {
    // As Laravel looks them up: both must exist before it is asked whose they are.
    const [person, document] = [await this.employees.find(id), await this.prisma.db.employee_documents.findFirst({ where: { id: BigInt(documentId) } })];
    if (!document) throw new NotFound();
    await this.employees.findInBranch(id);
    if (document.user_id !== person.id) throw new Refused('المستند لا ينتمي لهذا الموظف.');
    return { person, document };
  }

  @Post() @RequirePermission(EDIT)
  async store(@Res() _res: Response, @Param('id') id: string) {
    const person = await this.employees.findInBranch(id);
    const body = await validForm({
      file: required(every(file, kinds('pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'zip'), maxKilobytes(10_240))), document_type: required(string(Infinity), oneOf(...Object.keys(DOCUMENT_TYPES))), name: nullable(string(255)), notes: nullable(string(2000)),
    });
    const sent = body.file as Upload;
    const now = this.hr.now();
    const filename = storedAs(sent).replace(/[^.]+$/, (ending) => ending.toLowerCase());
    const path = await this.files.keep(sent, `employees/documents/${person.id}`, filename);
    const type = text(body.document_type);
    const original = [...sent.name].slice(0, 255).join('');
    let saved;
    try {
      saved = await this.prisma.db.employee_documents.create({ data: {
        user_id: person.id, document_type: type, name: text(body.name).trim() || original, filename, original_filename: original, file_path: path, file_size: BigInt(sent.size), mime_type: sent.mime, uploaded_by: currentUser().id, notes: text(body.notes) || null, created_at: now, updated_at: now,
      } });
    } catch (error) { await this.files.remove(path); throw error; }
    await this.activity.audit({ type: 'employee_document', id: saved.id, action: 'uploaded', after: { employee_id: Number(person.id), type, name: saved.name }, description: `رفع مستند «${saved.name}» (${typeName(type)}) للموظف «${person.name}»` });
    return this.web.back({ success: 'تم رفع المستند بنجاح' });
  }

  private async send(id: string, documentId: string, inline: boolean) {
    const { document } = await this.find(id, documentId);
    if (!(await this.files.has(document.file_path))) throw new NotFound(NOT_FOUND_MESSAGE);
    return this.web.download(document.original_filename, document.mime_type, await this.files.read(document.file_path), { inline });
  }
  @Get(':document/view')
  view(@Res() _res: Response, @Param('id') id: string, @Param('document') document: string) { return this.send(id, document, true); }
  @Get(':document/download')
  download(@Res() _res: Response, @Param('id') id: string, @Param('document') document: string) { return this.send(id, document, false); }

  @Delete(':document') @RequirePermission(EDIT)
  async destroy(@Res() _res: Response, @Param('id') id: string, @Param('document') documentId: string) {
    const { person, document } = await this.find(id, documentId);
    // The file stays: the document can be restored from the trash.
    await this.prisma.db.employee_documents.update({ where: { id: document.id }, data: { deleted_at: this.hr.now(), updated_at: this.hr.now() } });
    await this.activity.audit({ type: 'employee_document', id: document.id, action: 'deleted', before: { employee_id: Number(person.id), name: document.name }, description: `حذف مستند «${document.name}» (${typeName(document.document_type)}) من ملف الموظف «${person.name}»` });
    return this.web.back({ success: 'تم حذف المستند بنجاح' });
  }
}
